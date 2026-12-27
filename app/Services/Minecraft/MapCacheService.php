<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Facades\File;
use RuntimeException;

class MapCacheService
{
    public function __construct(
        private readonly RegionDependencyService $dependencies,
        private readonly DimensionResolver $dimensions
    ) {
    }

    public function reliefIntensity(): float
    {
        return max(0.0, min(1.0, (float) config('minecraft.map.renderers.relief.intensity', 0.65)));
    }

    public function relativeDirectory(string $worldPath, string $type, string $dimension = DimensionResolver::OVERWORLD): string
    {
        $type = strtolower($type);
        if (!in_array($dimension, DimensionResolver::IDS, true) || !in_array($type, CacheCleanup::TYPES, true)) {
            throw new RuntimeException('Ungültiger Cache-Pfad.');
        }
        return 'maps/cache/' . $this->worldId($worldPath) . '/'
            . ($dimension === DimensionResolver::OVERWORLD ? '' : $dimension . '/') . $type;
    }

    public function directory(string $worldPath, string $type, string $dimension = DimensionResolver::OVERWORLD): string
    {
        return public_path($this->relativeDirectory($worldPath, $type, $dimension));
    }

    public function assertRegionDimension(string $worldPath, string $regionPath, string $dimension = DimensionResolver::OVERWORLD): void
    {
        if (!$this->dimensions->matchesRegionPath($worldPath, $regionPath, $dimension)) {
            throw new RuntimeException('Regionsdatei gehört nicht zur ausgewählten Dimension.');
        }
    }

    public function worldId(string $worldPath): string
    {
        $path = realpath($worldPath);

        if ($path === false) {
            throw new RuntimeException('Weltverzeichnis nicht gefunden.');
        }

        return substr(
            hash('sha256', str_replace('\\', '/', $path)),
            0,
            24
        );
    }

    public function imagePath(
        string $worldPath,
        string $regionPath,
        string $type,
        string $dimension = DimensionResolver::OVERWORLD
    ): string {
        $this->assertRegionDimension($worldPath, $regionPath, $dimension);
        $filename = pathinfo($regionPath, PATHINFO_FILENAME);

        return $this->directory($worldPath, $type, $dimension)
            . '/' . $filename . '.png';
    }

    public function metadataPath(
        string $worldPath,
        string $regionPath,
        string $type,
        string $dimension = DimensionResolver::OVERWORLD
    ): string {
        $this->assertRegionDimension($worldPath, $regionPath, $dimension);
        $filename = pathinfo($regionPath, PATHINFO_FILENAME);

        return $this->directory($worldPath, $type, $dimension)
            . '/' . $filename . '.json';
    }

    public function signature(string $regionPath, string $type = 'WORLD_SURFACE'): array
    {
        $isRelief = $type === 'RELIEF';
        $isSurface = $type === 'SURFACE' || $isRelief;
        $dependencies = $this->dependencies->getDependencies($regionPath, $isRelief);

        if (!($dependencies[basename($regionPath)]['exists'] ?? false)) {
            throw new RuntimeException('Regionsdatei nicht gefunden.');
        }

        $signature = [
            'cache_version' => (int) config('minecraft.map.cache.version', 1),
            'type' => $type,
            'dependencies' => $dependencies,
        ];

        if ($type === 'MAP_DATA') {
            $signature['map_data_version'] = (int) config('minecraft.map.renderers.map_data.version', 1);
            $signature['biome_version'] = (int) config('minecraft.map.biomes.version', 1);
            $signature['heightmap_version'] = (int) config('minecraft.map.renderers.heightmap.version', 1);
        } elseif ($isSurface) {
            $signature['surface_version'] = (int) config('minecraft.map.renderers.surface.version', 1);
            $signature['palette_version'] = (int) config('minecraft.map.palette.version', 1);
        } else {
            $signature['heightmap_version'] = (int) config('minecraft.map.renderers.heightmap.version', 1);
        }

        if ($isRelief) {
            $signature['relief_version'] = (int) config('minecraft.map.renderers.relief.version', 1);
            $signature['intensity'] = $this->reliefIntensity();
        }

        return $signature;
    }

    public function forgetMetadata(string $worldPath, string $regionPath, string $type, string $dimension = DimensionResolver::OVERWORLD): void
    {
        $path = $this->metadataPath($worldPath, $regionPath, $type, $dimension);
        if (is_file($path) && !File::delete($path)) {
            throw new RuntimeException('Cache-Metadaten konnten nicht entfernt werden.');
        }
    }

    /** Read existing images even if their source signature is outdated. */
    public function inspect(string $worldPath, string $regionPath, string $type, string $dimension = DimensionResolver::OVERWORLD): ?array
    {
        $image = $this->imagePath($worldPath, $regionPath, $type, $dimension);
        $metadata = $this->metadataPath($worldPath, $regionPath, $type, $dimension);
        clearstatcache(true, $image);

        if (!is_file($image) || !is_file($metadata)) {
            return null;
        }

        $data = json_decode(File::get($metadata), true);
        if (!is_array($data) || !is_array($data['result'] ?? null)) {
            return null;
        }

        foreach (['rendered_chunks', 'skipped_chunks', 'rendered_pixels', 'error_count'] as $key) {
            if (!isset($data['result'][$key])) {
                return null;
            }
        }

        return [
            'result' => $data['result'],
            'current' => ($data['signature'] ?? null) === $this->signature($regionPath, $type),
            'created_at' => $data['created_at'] ?? null,
        ];
    }

    public function get(string $worldPath, string $regionPath, string $type, string $dimension = DimensionResolver::OVERWORLD): ?array
    {
        $entry = $this->inspect($worldPath, $regionPath, $type, $dimension);
        return ($entry['current'] ?? false) ? $entry['result'] : null;
    }

    public function put(
        string $worldPath,
        string $regionPath,
        string $type,
        array $result,
        array $signature,
        string $dimension = DimensionResolver::OVERWORLD
    ): void {
        $metadata = $this->metadataPath($worldPath, $regionPath, $type, $dimension);
        $directory = $this->directory($worldPath, $type, $dimension);

        File::ensureDirectoryExists($directory);

        $written = File::put(
            $metadata,
            json_encode([
                'signature' => $signature,
                'created_at' => now()->toDateTimeString(),
                'result' => $result,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)
        );
        if ($written === false) {
            throw new RuntimeException('Cache-Metadaten konnten nicht gespeichert werden.');
        }
    }
}
