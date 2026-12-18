<?php

namespace App\Services\Minecraft;

use RuntimeException;

class SurfaceMapRenderer
{
    private const REGION_SIZE = 512;

    public function __construct(
        private readonly RegionReader $regionReader,
        private readonly ChunkReader $chunkReader,
        private readonly HeightmapReader $heightmapReader,
        private readonly BlockStateReader $blockStateReader,
        private readonly BlockColorRegistry $blockColorRegistry
    ) {
    }

    public function render(
        string $regionPath,
        string $outputPath
    ): array {
        $startTime = microtime(true);

        if (!extension_loaded('gd')) {
            throw new RuntimeException(
                'Die PHP-GD-Erweiterung ist nicht verfügbar.'
            );
        }

        $region = $this->regionReader->read($regionPath);

        $image = imagecreatetruecolor(
            self::REGION_SIZE,
            self::REGION_SIZE
        );

        if ($image === false) {
            throw new RuntimeException(
                'Das Kartenbild konnte nicht erstellt werden.'
            );
        }

        // Transparenter Hintergrund
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha(
            $image, 0, 0, 0, 127
        );

        imagefill($image, 0, 0, $transparent);

        $renderedChunks = 0;
        $renderedPixels = 0;
        $skippedChunks = 0;

        $blockCounts = [];
        $unknownBlocks = [];
        $allocatedColors = [];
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

                    // Noch nicht vollständig generierte Chunks
                    if (!isset($data['Heightmaps']['WORLD_SURFACE'])) {
                        if (!in_array(
                            $status,
                            ['minecraft:full', 'full', 'unknown'],
                            true
                        )) {
                            $skippedChunks++;
                            continue;
                        }

                        throw new RuntimeException(
                            'WORLD_SURFACE Heightmap fehlt.'
                        );
                    }

                    $heightmap = $this->heightmapReader->read(
                        $chunk,
                        'WORLD_SURFACE'
                    );

                    $sections = $this->blockStateReader
                        ->getSections($chunk);

                    // Chunk zunächst vollständig auswerten
                    $pixels = [];

                    foreach ($heightmap['heights'] as $height) {
                        $localX = $height['local_x'];
                        $localZ = $height['local_z'];
                        $y = $height['y'];

                        $blockName = $this->blockStateReader
                            ->getBlock(
                                $sections,
                                $localX,
                                $y,
                                $localZ
                            );

                        if (!isset($allocatedColors[$blockName])) {
                            [$red, $green, $blue] =
                                $this->blockColorRegistry
                                    ->getColor($blockName);

                            $allocatedColors[$blockName] =
                                imagecolorallocate(
                                    $image,
                                    $red,
                                    $green,
                                    $blue
                                );
                        }

                        $pixels[] = [
                            'x' => $chunkInfo['local_x'] * 16
                                + $localX,

                            'z' => $chunkInfo['local_z'] * 16
                                + $localZ,

                            'y' => $y,
                            'block' => $blockName,
                            'color' => $allocatedColors[$blockName],
                        ];
                    }

                    // Erst nach erfolgreicher Auswertung zeichnen
                    foreach ($pixels as $pixel) {
                        imagesetpixel(
                            $image,
                            $pixel['x'],
                            $pixel['z'],
                            $pixel['color']
                        );

                        $blockName = $pixel['block'];
                        $y = $pixel['y'];

                        $blockCounts[$blockName] =
                            ($blockCounts[$blockName] ?? 0) + 1;

                        if (!$this->blockColorRegistry
                            ->hasColor($blockName)) {

                            $unknownBlocks[$blockName] =
                                ($unknownBlocks[$blockName] ?? 0) + 1;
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

            // Zielverzeichnis anlegen
            $directory = dirname($outputPath);

            if (
                !is_dir($directory)
                && !mkdir($directory, 0755, true)
                && !is_dir($directory)
            ) {
                throw new RuntimeException(
                    'Das Kartenverzeichnis konnte nicht erstellt werden.'
                );
            }

            // PNG speichern
            if (!imagepng($image, $outputPath)) {
                throw new RuntimeException(
                    'Die Landschaftskarte konnte nicht gespeichert werden.'
                );
            }

        } finally {
            imagedestroy($image);
        }

        arsort($blockCounts);
        arsort($unknownBlocks);

        return [
            'region' => $region['filename'],
            'map_type' => 'SURFACE',

            'width' => self::REGION_SIZE,
            'height' => self::REGION_SIZE,

            'stored_chunks' => count($region['chunks']),
            'rendered_chunks' => $renderedChunks,
            'skipped_chunks' => $skippedChunks,
            'rendered_pixels' => $renderedPixels,

            'min_height' => $minHeight,
            'max_height' => $maxHeight,

            'unique_blocks' => count($blockCounts),
            'registered_colors' => $this->blockColorRegistry->count(),

            'unknown_block_count' => count($unknownBlocks),
            'unknown_block_pixels' => array_sum($unknownBlocks),

            'block_counts' => $blockCounts,
            'unknown_blocks' => $unknownBlocks,

            'output_path' => str_replace('\\', '/', $outputPath),

            'error_count' => count($errors),
            'errors' => $errors,

            'render_time' => round(
                microtime(true) - $startTime,
                3
            ),
        ];
    }
}
