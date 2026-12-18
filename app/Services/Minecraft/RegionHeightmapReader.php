<?php

namespace App\Services\Minecraft;

use RuntimeException;

class RegionHeightmapReader
{
    public function __construct(
        private readonly RegionReader $regionReader,
        private readonly ChunkReader $chunkReader,
        private readonly HeightmapReader $heightmapReader
    ) {
    }

    public function read(
        string $regionPath,
        string $type = 'WORLD_SURFACE',
        ?array $bounds = null
    ): array {

        $startTime = microtime(true);

        $region = $this->regionReader->read($regionPath);

        $heights = [];
        $errors = [];

        $processedChunks = 0;
        $skippedChunks = 0;

        $minHeight = null;
        $maxHeight = null;

        foreach ($region['chunks'] as $chunkInfo) {

            // Chunks außerhalb des benötigten Bereichs ignorieren.
            if ($bounds !== null) {

                $chunkMinX = $chunkInfo['block_x'];
                $chunkMinZ = $chunkInfo['block_z'];

                $chunkMaxX = $chunkMinX + 15;
                $chunkMaxZ = $chunkMinZ + 15;

                if (
                    $chunkMaxX < $bounds['min_x']
                    || $chunkMinX > $bounds['max_x']
                    || $chunkMaxZ < $bounds['min_z']
                    || $chunkMinZ > $bounds['max_z']
                ) {
                    continue;
                }
            }
            try {

                $chunk = $this->chunkReader->read(
                    $regionPath,
                    $chunkInfo
                );

                $data = $chunk['nbt']['data'];

                $status = $data['status']
                    ?? $data['Status']
                    ?? 'unknown';

                if (!isset($data['Heightmaps'][$type])) {

                    if (!in_array(
                        $status,
                        ['minecraft:full', 'full', 'unknown'],
                        true
                    )) {
                        $skippedChunks++;
                        continue;
                    }

                    throw new RuntimeException(
                        "Heightmap {$type} fehlt."
                    );
                }

                $heightmap = $this->heightmapReader->read(
                    $chunk,
                    $type
                );

                foreach ($heightmap['heights'] as $height) {

                    $x = $height['block_x'];
                    $z = $height['block_z'];
                    $y = $height['y'];

                    // Nur benötigte Höhenwerte übernehmen.
                    if ($bounds !== null) {

                        if (
                            $x < $bounds['min_x']
                            || $x > $bounds['max_x']
                            || $z < $bounds['min_z']
                            || $z > $bounds['max_z']
                        ) {
                            continue;
                        }
                    }

                    $heights[$z][$x] = $y;

                    $minHeight = $minHeight === null
                        ? $y
                        : min($minHeight, $y);

                    $maxHeight = $maxHeight === null
                        ? $y
                        : max($maxHeight, $y);

                }

                $processedChunks++;

            } catch (RuntimeException $exception) {

                $errors[] = [
                    'chunk_x' => $chunkInfo['chunk_x'],
                    'chunk_z' => $chunkInfo['chunk_z'],
                    'message' => $exception->getMessage(),
                ];

            }

        }

        return [
            'region' => $region['filename'],
            'region_x' => $region['region_x'],
            'region_z' => $region['region_z'],
            'heightmap' => $type,

            'processed_chunks' => $processedChunks,
            'skipped_chunks' => $skippedChunks,

            'height_count' => array_sum(
                array_map('count', $heights)
            ),

            'min_height' => $minHeight,
            'max_height' => $maxHeight,

            'heights' => $heights,

            'error_count' => count($errors),
            'errors' => $errors,

            'read_time' => round(
                microtime(true) - $startTime,
                3
            ),
        ];
    }

    public function getHeight(
        array $heights,
        int $x,
        int $z
    ): ?int {

        return $heights[$z][$x] ?? null;

    }
}
