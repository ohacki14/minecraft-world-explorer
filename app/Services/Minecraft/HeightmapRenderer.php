<?php

namespace App\Services\Minecraft;

use RuntimeException;

class HeightmapRenderer
{
    private const REGION_SIZE = 512;

    public function __construct(
        private readonly RegionReader $regionReader,
        private readonly ChunkReader $chunkReader,
        private readonly HeightmapReader $heightmapReader
    ) {
    }

    public function render(
        string $regionPath,
        string $outputPath,
        string $type = 'WORLD_SURFACE'
    ): array {

        if (!extension_loaded('gd')) {
            throw new RuntimeException(
                'Die PHP-GD-Erweiterung ist nicht aktiviert.'
            );
        }

        $region = $this->regionReader->read($regionPath);

        $image = imagecreatetruecolor(
            self::REGION_SIZE,
            self::REGION_SIZE
        );

        if ($image === false) {
            throw new RuntimeException(
                'Kartenbild konnte nicht erzeugt werden.'
            );
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha(
            $image, 0, 0, 0, 127
        );

        imagefill($image, 0, 0, $transparent);

        // Graustufen vorbereiten.
        $colors = [];

        for ($i = 0; $i <= 255; $i++) {
            $colors[$i] = imagecolorallocate(
                $image, $i, $i, $i
            );
        }

        $renderedChunks = 0;
        $renderedPixels = 0;

        $skippedChunks = 0;
        $chunkStatuses = [];
        $startTime = microtime(true);

        $errors = [];

        $minHeight = null;
        $maxHeight = null;

        try {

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

                    $chunkStatuses[$status] = ($chunkStatuses[$status] ?? 0) + 1;

                    if (
                        !isset($data['Heightmaps'][$type])
                        && $status !== 'unknown'
                        && !in_array($status, ['minecraft:full', 'full'], true)
                    ) {
                        $skippedChunks++;
                        continue;
                    }

                    $heightmap = $this->heightmapReader->read(
                        $chunk,
                        $type
                    );

                    foreach ($heightmap['heights'] as $height) {

                        $x = $chunkInfo['local_x'] * 16
                            + $height['local_x'];

                        $z = $chunkInfo['local_z'] * 16
                            + $height['local_z'];

                        $y = $height['y'];

                        // Höhenbereich für die erste Darstellung.
                        $gray = (int) round(
                            (($y - 40) / (180 - 40)) * 255
                        );

                        $gray = max(0, min(255, $gray));

                        imagesetpixel(
                            $image,
                            $x,
                            $z,
                            $colors[$gray]
                        );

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

            $directory = dirname($outputPath);

            if (
                !is_dir($directory)
                && !mkdir($directory, 0755, true)
                && !is_dir($directory)
            ) {
                throw new RuntimeException(
                    'Ausgabeverzeichnis konnte nicht erstellt werden.'
                );
            }

            if (!imagepng($image, $outputPath)) {
                throw new RuntimeException(
                    'Kartenbild konnte nicht gespeichert werden.'
                );
            }

        } finally {
            imagedestroy($image);
        }

        return [
            'region' => $region['filename'],
            'heightmap' => $type,
            'width' => self::REGION_SIZE,
            'height' => self::REGION_SIZE,

            'rendered_chunks' => $renderedChunks,
            'rendered_pixels' => $renderedPixels,

            'min_height' => $minHeight,
            'max_height' => $maxHeight,

            'output_path' => str_replace('\\', '/', $outputPath),

            'error_count' => count($errors),
            'errors' => $errors,
            'stored_chunks' => count($region['chunks']),
            'skipped_chunks' => $skippedChunks,
            'chunk_statuses' => $chunkStatuses,
            'render_time' => round(microtime(true) - $startTime, 3),
        ];
    }
}
