<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Facades\File;
use RuntimeException;

class RegionScanner
{
    public function __construct(
        private readonly RegionReader $regionReader
    ) {
    }

    public function scan(string $worldPath): array
    {
        $possiblePaths = [
            $worldPath . '/dimensions/minecraft/overworld/region',
            $worldPath . '/region',
        ];

        $regionPath = null;

        foreach ($possiblePaths as $path) {
            if (is_dir($path)) {
                $regionPath = $path;
                break;
            }
        }

        if ($regionPath === null) {
            throw new RuntimeException(
                'Kein Region-Verzeichnis gefunden.'
            );
        }

        $regions = [];
        $errors = [];

        $totalChunks = 0;
        $totalBytes = 0;
        $totalInvalidEntries = 0;

        foreach (File::files($regionPath) as $file) {

            if (!preg_match(
                '/^r\.(-?\d+)\.(-?\d+)\.mca$/',
                $file->getFilename()
            )) {
                continue;
            }

            try {
                $region = $this->regionReader->read(
                    $file->getPathname()
                );

                $regions[] = $region;

                $totalChunks += $region['chunk_count'];
                $totalBytes += $region['file_size'];
                $totalInvalidEntries += $region['invalid_entries'];

            } catch (RuntimeException $exception) {

                $errors[] = [
                    'filename' => $file->getFilename(),
                    'message' => $exception->getMessage(),
                ];
            }
        }

        usort($regions, fn ($a, $b) =>
        ($a['region_z'] <=> $b['region_z'])
            ?: ($a['region_x'] <=> $b['region_x'])
        );

        return [
            'region_path' => str_replace('\\', '/', $regionPath),

            'region_count' => count($regions),
            'chunk_count' => $totalChunks,

            'total_bytes' => $totalBytes,

            'total_mb' => round(
                $totalBytes / 1024 / 1024,
                2
            ),

            'area_blocks' => $totalChunks * 256,

            'area_km2' => round(
                $totalChunks * 256 / 1000000,
                4
            ),

            'invalid_entries' => $totalInvalidEntries,

            'error_count' => count($errors),
            'errors' => $errors,

            'regions' => $regions,
        ];
    }
}
