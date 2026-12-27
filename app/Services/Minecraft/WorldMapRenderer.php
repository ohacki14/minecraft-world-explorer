<?php

namespace App\Services\Minecraft;

use RuntimeException;

class WorldMapRenderer
{
    private const REGION_SIZE = 512;

    public function __construct(
        private readonly RegionScanner $regionScanner,
        private readonly HeightmapRenderer $heightmapRenderer,
        private readonly MapCacheService $cache,
        private readonly SurfaceMapRenderer $surfaceMapRenderer,
        private readonly ReliefMapRenderer $reliefMapRenderer,
        private readonly WorldMapDataCache $mapDataCache
    )
    {
    }

    public function cached(string $worldPath, string $type = 'WORLD_SURFACE', ?array $statistics = null): array
    {
        return $this->render($worldPath, $type, false, true, $statistics);
    }

    public function render(
        string $worldPath,
        string $type = 'WORLD_SURFACE',
        bool $force = false,
        bool $cacheOnly = false,
        ?array $statistics = null
    ): array {
        // Until cache keys include the dimension, never render another dimension here.
        if (($statistics['dimension'] ?? DimensionResolver::OVERWORLD) !== DimensionResolver::OVERWORLD) {
            throw new RuntimeException('Kartencache unterstützt derzeit nur die Oberwelt.');
        }

        if ($type === 'MAP_DATA') {
            return $this->mapDataCache->run($worldPath, $force, $cacheOnly, $statistics);
        }

        if (!in_array($type, [
            'WORLD_SURFACE',
            'OCEAN_FLOOR',
            'MOTION_BLOCKING',
            'MOTION_BLOCKING_NO_LEAVES',
            'SURFACE',
            'RELIEF',
        ], true)) {
            throw new RuntimeException('Ungültiger Kartentyp.');
        }

        $startTime = microtime(true);

        $statistics ??= $this->regionScanner->scan($worldPath);

        $regions = [];
        $errors = [];

        $renderedRegions = 0;
        $cachedRegions = 0;
        $renderedChunks = 0;
        $skippedChunks = 0;
        $storedChunks = 0;
        $renderedPixels = 0;
        $chunkErrors = 0;
        $missingRegions = 0;
        $staleRegions = 0;
        $lastRenderedAt = null;
        $pendingFiles = [];

        foreach ($statistics['regions'] as $region) {

            $filename = $region['filename'];

            $regionPath = $statistics['region_path']
                . '/' . $filename;

            $storedChunks += $region['chunk_count'];

            $temporaryPath = null;
            try {
                $outputPath = $this->cache->imagePath(
                    $worldPath,
                    $regionPath,
                    $type
                );

                $entry = $force && !$cacheOnly ? null : $this->cache->inspect($worldPath, $regionPath, $type);
                $result = $entry !== null && ($cacheOnly || $entry['current'])
                    ? $entry['result'] : null;
                $fromCache = $result !== null;

                if ($cacheOnly && $entry === null) {
                    $missingRegions++;
                    $pendingFiles[] = $filename;
                    continue;
                }

                if ($fromCache) {
                    $cachedRegions++;
                    if (!$entry['current']) {
                        $staleRegions++;
                        $pendingFiles[] = $filename;
                    }
                    $createdAt = $entry['created_at'];
                    if (is_string($createdAt) && ($lastRenderedAt === null || $createdAt > $lastRenderedAt)) {
                        $lastRenderedAt = $createdAt;
                    }
                } else {
                    $signature = $this->cache->signature($regionPath, $type);

                    $directory = dirname($outputPath);
                    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                        throw new RuntimeException('Cache-Verzeichnis konnte nicht erstellt werden.');
                    }
                    $temporaryPath = tempnam($directory, 'render_');
                    if ($temporaryPath === false) {
                        throw new RuntimeException('Temporäre Kartendatei konnte nicht erstellt werden.');
                    }

                    if ($type === 'RELIEF') {
                        $result = $this->reliefMapRenderer->render(
                            $regionPath,
                            $temporaryPath,
                            $this->cache->reliefIntensity()
                        );
                    } elseif ($type === 'SURFACE') {
                        $result = $this->surfaceMapRenderer->render(
                            $regionPath,
                            $temporaryPath
                        );
                    } else {
                        $result = $this->heightmapRenderer->render(
                            $regionPath,
                            $temporaryPath,
                            $type
                        );
                    }

                    if (
                        $signature !== $this->cache->signature($regionPath, $type)
                    ) {
                        throw new RuntimeException(
                            'Region, Abhängigkeiten oder Einstellungen wurden während des Renderns verändert.'
                        );
                    }

                    if ($result['error_count'] !== 0 || ($result['missing_height_pixels'] ?? 0) > 0) {
                        throw new RuntimeException('Renderfehler: ' . $result['error_count'] . ' Fehler, ggf. fehlende Höhenwerte. Bisherige Karte bleibt erhalten.');
                    }

                    $this->cache->forgetMetadata($worldPath, $regionPath, $type);
                    if (!rename($temporaryPath, $outputPath)) {
                        throw new RuntimeException('Kartenbild konnte nicht ersetzt werden.');
                    }
                    $temporaryPath = null;
                    $result['output_path'] = str_replace('\\', '/', $outputPath);
                    $this->cache->put($worldPath, $regionPath, $type, $result, $signature);

                    $renderedRegions++;
                }

                $regionX = $region['region_x'];
                $regionZ = $region['region_z'];

                $minX = $regionX * self::REGION_SIZE;
                $minZ = $regionZ * self::REGION_SIZE;

                $maxX = $minX + self::REGION_SIZE;
                $maxZ = $minZ + self::REGION_SIZE;

                clearstatcache(true, $outputPath);

                $imageUrl = asset(
                        $this->cache->relativeDirectory($worldPath, $type)
                        . '/' . basename($outputPath)
                    ) . '?v=' . filemtime($outputPath);

                $regions[] = [
                    'filename' => $filename,

                    'region_x' => $regionX,
                    'region_z' => $regionZ,

                    'min_x' => $minX,
                    'min_z' => $minZ,
                    'max_x' => $maxX,
                    'max_z' => $maxZ,

                    'image_url' => $imageUrl,

                    'from_cache' => $fromCache,

                    'rendered_chunks' => $result['rendered_chunks'],
                    'skipped_chunks' => $result['skipped_chunks'],
                    'rendered_pixels' => $result['rendered_pixels'],

                    'min_height' => $result['min_height'],
                    'max_height' => $result['max_height'],

                    'error_count' => $result['error_count'],
                ];

                $renderedChunks += $result['rendered_chunks'];
                $skippedChunks += $result['skipped_chunks'];
                $renderedPixels += $result['rendered_pixels'];
                $chunkErrors += $result['error_count'];

            } catch (RuntimeException $exception) {

                $errors[] = [
                    'region' => $filename,
                    'message' => $exception->getMessage(),
                ];
                if ($cacheOnly) {
                    $pendingFiles[] = $filename;
                }
            } finally {
                if (is_string($temporaryPath) && is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }
            }
        }

        return [
            'heightmap' => $type,

            'total_regions' => count($statistics['regions']),
            'rendered_regions' => $renderedRegions,
            'cached_regions' => $cachedRegions,
            'missing_regions' => $missingRegions,
            'stale_regions' => $staleRegions,
            'pending_files' => $pendingFiles,
            'last_rendered_at' => $lastRenderedAt,

            'stored_chunks' => $storedChunks,
            'rendered_chunks' => $renderedChunks,
            'skipped_chunks' => $skippedChunks,

            'rendered_pixels' => $renderedPixels,

            'area_km2' => round($renderedPixels / 1000000, 6),

            'region_error_count' => count($errors),
            'chunk_error_count' => $chunkErrors,
            'error_count' => count($errors) + $chunkErrors,

            'render_time' => round(microtime(true) - $startTime, 3),

            'regions' => $regions,
            'errors' => $errors,
        ];
    }
}
