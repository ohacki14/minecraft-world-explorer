<?php

namespace App\Services\Minecraft;

use RuntimeException;

class RegionMapDataRenderer
{
    private const REGION_SIZE = 512;

    private const BYTES_PER_BLOCK = 4;

    private const MISSING_HEIGHT = -32768;

    private const MISSING_BIOME = 65535;

    public function __construct(
        private readonly RegionReader $regionReader,
        private readonly ChunkReader $chunkReader,
        private readonly HeightmapReader $heightmapReader,
        private readonly BiomeReader $biomeReader,
        private readonly BiomeRegistry $biomeRegistry
    ) {
    }

    public function render(
        string $regionPath,
        string $outputPath
    ): array {

        $startTime = microtime(true);

        $region = $this->regionReader->read($regionPath);

        // Binärdaten für noch nicht vorhandene Blöcke
        $emptyBlock = pack(
            'vv',
            self::MISSING_HEIGHT & 0xFFFF,
            self::MISSING_BIOME
        );

        $binary = str_repeat(
            $emptyBlock,
            self::REGION_SIZE * self::REGION_SIZE
        );

        $palette = [];
        $paletteIndexes = [];
        $biomeCounts = [];

        $renderedChunks = 0;
        $skippedChunks = 0;
        $renderedPixels = 0;
        $missingBiomes = 0;

        $minHeight = null;
        $maxHeight = null;

        $errors = [];

        foreach ($region['chunks'] as $chunkInfo) {

            try {

                $chunk = $this->chunkReader->read(
                    $regionPath,
                    $chunkInfo
                );

                $data = $chunk['nbt']['data'];

                $status = $data['status']
                    ?? $data['Status']
                    ?? 'unknown';

                if (!isset(
                    $data['Heightmaps']['WORLD_SURFACE']
                )) {

                    if (!in_array(
                        $status,
                        ['minecraft:full', 'full', 'unknown'],
                        true
                    )) {

                        $skippedChunks++;
                        continue;

                    }

                    throw new RuntimeException(
                        'WORLD_SURFACE fehlt.'
                    );

                }

                $heightmap = $this->heightmapReader->read(
                    $chunk,
                    'WORLD_SURFACE'
                );

                $sections = $this->biomeReader->getSections(
                    $chunk
                );

                $pixels = [];

                foreach ($heightmap['heights'] as $height) {

                    $localX = $height['local_x'];
                    $localZ = $height['local_z'];
                    $y = $height['y'];

                    $x = $chunkInfo['local_x'] * 16
                        + $localX;

                    $z = $chunkInfo['local_z'] * 16
                        + $localZ;

                    $biome = $this->biomeReader->getBiome(
                        $sections,
                        $localX,
                        $y,
                        $localZ
                    );

                    $pixels[] = [
                        'x' => $x,
                        'z' => $z,
                        'y' => $y,
                        'biome' => $biome,
                    ];

                }

                // Erst nach erfolgreicher Dekodierung
                // des gesamten Chunks Daten übernehmen.
                foreach ($pixels as $pixel) {

                    $x = $pixel['x'];
                    $z = $pixel['z'];
                    $y = $pixel['y'];
                    $biome = $pixel['biome'];

                    $biomeIndex = self::MISSING_BIOME;

                    if ($biome !== null) {

                        if (!isset($paletteIndexes[$biome])) {

                            $index = count($palette);

                            if ($index >= self::MISSING_BIOME) {
                                throw new RuntimeException(
                                    'Biompalette ist zu groß.'
                                );
                            }

                            $paletteIndexes[$biome] = $index;

                            $palette[] = [
                                'id' => $biome,
                                'name' => $this->biomeRegistry
                                    ->getName($biome),
                                'color' => $this->biomeRegistry
                                    ->getHexColor($biome),
                            ];

                        }

                        $biomeIndex = $paletteIndexes[$biome];

                        $biomeCounts[$biome] =
                            ($biomeCounts[$biome] ?? 0) + 1;

                    } else {

                        $missingBiomes++;

                    }

                    // Position innerhalb der Binärdatei
                    $offset = (
                            $z * self::REGION_SIZE + $x
                        ) * self::BYTES_PER_BLOCK;

                    // Little-Endian: 2 Bytes Höhe,
                    // anschließend 2 Bytes Biomindex.
                    $packed = pack(
                        'vv',
                        $y & 0xFFFF,
                        $biomeIndex
                    );

                    for ($i = 0; $i < 4; $i++) {

                        $binary[$offset + $i] = $packed[$i];

                    }

                    $minHeight = $minHeight === null
                        ? $y
                        : min($minHeight, $y);

                    $maxHeight = $maxHeight === null
                        ? $y
                        : max($maxHeight, $y);

                    $renderedPixels++;

                }

                $renderedChunks++;

            } catch (RuntimeException $exception) {

                $errors[] = [
                    'chunk_x' => $chunkInfo['chunk_x'],
                    'chunk_z' => $chunkInfo['chunk_z'],
                    'message' => $exception->getMessage(),
                ];

            }

        }

        arsort($biomeCounts);

        $directory = dirname($outputPath);

        if (
            !is_dir($directory)
            && !mkdir($directory, 0755, true)
            && !is_dir($directory)
        ) {

            throw new RuntimeException(
                'Zielverzeichnis konnte nicht erstellt werden.'
            );

        }

        $written = file_put_contents(
            $outputPath,
            $binary
        );

        if ($written !== strlen($binary)) {

            throw new RuntimeException(
                'Binärdatei konnte nicht vollständig gespeichert werden.'
            );

        }

        $metadataPath = $directory . '/'
            . pathinfo($outputPath, PATHINFO_FILENAME)
            . '.json';

        $result = [

            'format_version' => 1,

            'region' => $region['filename'],

            'region_x' => $region['region_x'],
            'region_z' => $region['region_z'],

            'width' => self::REGION_SIZE,
            'height' => self::REGION_SIZE,

            'bytes_per_block' => self::BYTES_PER_BLOCK,
            'byte_order' => 'little_endian',

            'missing_height' => self::MISSING_HEIGHT,
            'missing_biome' => self::MISSING_BIOME,

            'stored_chunks' => count($region['chunks']),
            'rendered_chunks' => $renderedChunks,
            'skipped_chunks' => $skippedChunks,

            'rendered_pixels' => $renderedPixels,
            'missing_biomes' => $missingBiomes,

            'min_height' => $minHeight,
            'max_height' => $maxHeight,

            'unique_biomes' => count($palette),

            'palette' => $palette,
            'biome_counts' => $biomeCounts,

            'file_size' => strlen($binary),

            'error_count' => count($errors),
            'errors' => $errors,

            'render_time' => round(
                microtime(true) - $startTime,
                3
            ),

        ];

        $json = json_encode(
            $result,
            JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_THROW_ON_ERROR
        );

        if (
            file_put_contents($metadataPath, $json)
            !== strlen($json)
        ) {

            throw new RuntimeException(
                'Metadaten konnten nicht vollständig gespeichert werden.'
            );

        }

        return $result;
    }
}
