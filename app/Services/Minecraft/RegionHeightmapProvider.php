<?php

namespace App\Services\Minecraft;

use RuntimeException;

class RegionHeightmapProvider
{
    private const REGION_SIZE = 512;

    public function __construct(
        private readonly RegionHeightmapReader $reader
    ) {
    }

    public function read(
        string $regionPath,
        string $type = 'WORLD_SURFACE'
    ): array {

        $startTime = microtime(true);

        $filename = basename($regionPath);

        if (!preg_match(
            '/^r\.(-?\d+)\.(-?\d+)\.mca$/',
            $filename,
            $matches
        )) {
            throw new RuntimeException(
                'Ungültiger Regionsdateiname.'
            );
        }

        $regionX = (int) $matches[1];
        $regionZ = (int) $matches[2];

        $directory = dirname($regionPath);

        // Region inklusive eines Blocks Überlappung.
        $bounds = [
            'min_x' => $regionX * self::REGION_SIZE - 1,
            'min_z' => $regionZ * self::REGION_SIZE - 1,

            'max_x' => ($regionX + 1)
                * self::REGION_SIZE,

            'max_z' => ($regionZ + 1)
                * self::REGION_SIZE,
        ];

        $heights = [];
        $errors = [];

        $loadedRegions = 0;
        $missingRegions = 0;
        $failedRegions = 0;

        // Eigentliche Region und acht Nachbarregionen.
        for ($offsetZ = -1; $offsetZ <= 1; $offsetZ++) {

            for ($offsetX = -1; $offsetX <= 1; $offsetX++) {

                $neighborX = $regionX + $offsetX;
                $neighborZ = $regionZ + $offsetZ;

                $neighborPath = $directory
                    . DIRECTORY_SEPARATOR
                    . "r.{$neighborX}.{$neighborZ}.mca";

                if (!is_file($neighborPath)) {

                    if ($offsetX === 0 && $offsetZ === 0) {
                        throw new RuntimeException(
                            'Die ausgewählte Region fehlt.'
                        );
                    }

                    $missingRegions++;
                    continue;
                }

                try {

                    $result = $this->reader->read(
                        $neighborPath,
                        $type,
                        $bounds
                    );

                    foreach ($result['heights'] as $z => $row) {

                        foreach ($row as $x => $y) {

                            $heights[$z][$x] = $y;

                        }

                    }

                    foreach ($result['errors'] as $error) {

                        $errors[] = array_merge(
                            ['region' => basename($neighborPath)],
                            $error
                        );

                    }

                    $loadedRegions++;

                    unset($result);

                } catch (RuntimeException $exception) {

                    if ($offsetX === 0 && $offsetZ === 0) {
                        throw $exception;
                    }

                    $failedRegions++;

                    $errors[] = [
                        'region' => basename($neighborPath),
                        'message' => $exception->getMessage(),
                    ];

                }

            }

        }

        return [
            'region' => $filename,

            'region_x' => $regionX,
            'region_z' => $regionZ,

            'width' => 514,
            'height' => 514,

            'bounds' => $bounds,

            'loaded_regions' => $loadedRegions,
            'missing_regions' => $missingRegions,
            'failed_regions' => $failedRegions,

            'height_count' => array_sum(
                array_map('count', $heights)
            ),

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
