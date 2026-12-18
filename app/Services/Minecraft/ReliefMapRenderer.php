<?php

namespace App\Services\Minecraft;

use RuntimeException;

class ReliefMapRenderer
{
    private const REGION_SIZE = 512;

    public function __construct(
        private readonly SurfaceMapRenderer $surfaceMapRenderer,
        private readonly RegionHeightmapProvider $heightmapProvider,
        private readonly HillshadeRenderer $hillshadeRenderer,
        private readonly BlockColorRegistry $blockColorRegistry
    ) {
    }

    public function render(
        string $regionPath,
        string $outputPath,
        float $intensity = 0.65
    ): array {

        $startTime = microtime(true);

        $intensity = max(0.0, min(1.0, $intensity));

        if (!extension_loaded('gd')) {
            throw new RuntimeException(
                'Die PHP-GD-Erweiterung ist nicht verfügbar.'
            );
        }

        // Temporäre Landschaftskarte erstellen
        $temporaryPath = tempnam(
            sys_get_temp_dir(),
            'minecraft_relief_'
        );

        if ($temporaryPath === false) {
            throw new RuntimeException(
                'Temporäre Datei konnte nicht erstellt werden.'
            );
        }

        $image = null;

        try {

            // Farbige Grundkarte erzeugen
            $surface = $this->surfaceMapRenderer->render(
                $regionPath,
                $temporaryPath
            );

            // Höhenwerte inklusive Nachbarregionen laden
            $heightmap = $this->heightmapProvider->read(
                $regionPath
            );

            $heights = $heightmap['heights'];

            $image = imagecreatefrompng($temporaryPath);

            if ($image === false) {
                throw new RuntimeException(
                    'Landschaftskarte konnte nicht geladen werden.'
                );
            }

            imagealphablending($image, false);
            imagesavealpha($image, true);

            $regionMinX = $heightmap['region_x']
                * self::REGION_SIZE;

            $regionMinZ = $heightmap['region_z']
                * self::REGION_SIZE;

            $shadedPixels = 0;
            $waterPixels = 0;
            $transparentPixels = 0;
            $missingHeightPixels = 0;

            $minFactor = null;
            $maxFactor = null;

            $waterColor = $this->blockColorRegistry
                ->getColor('minecraft:water');

            for ($z = 0; $z < self::REGION_SIZE; $z++) {

                for ($x = 0; $x < self::REGION_SIZE; $x++) {

                    $pixel = imagecolorat($image, $x, $z);

                    $alpha = ($pixel >> 24) & 0x7F;

                    // Nicht generierte Bereiche überspringen
                    if ($alpha === 127) {

                        $transparentPixels++;
                        continue;

                    }

                    $red = ($pixel >> 16) & 0xFF;
                    $green = ($pixel >> 8) & 0xFF;
                    $blue = $pixel & 0xFF;

                    // Wasserflächen unverändert lassen
                    if ([$red, $green, $blue] === $waterColor) {

                        $waterPixels++;
                        continue;

                    }

                    $worldX = $regionMinX + $x;
                    $worldZ = $regionMinZ + $z;

                    $center = $heights[$worldZ][$worldX]
                        ?? null;

                    if ($center === null) {

                        $missingHeightPixels++;
                        continue;

                    }

                    // Fehlende Nachbarhöhen durch die
                    // aktuelle Blockhöhe ersetzen.
                    $northWest =
                        $heights[$worldZ - 1][$worldX - 1]
                        ?? $center;

                    $north =
                        $heights[$worldZ - 1][$worldX]
                        ?? $center;

                    $northEast =
                        $heights[$worldZ - 1][$worldX + 1]
                        ?? $center;

                    $west =
                        $heights[$worldZ][$worldX - 1]
                        ?? $center;

                    $east =
                        $heights[$worldZ][$worldX + 1]
                        ?? $center;

                    $southWest =
                        $heights[$worldZ + 1][$worldX - 1]
                        ?? $center;

                    $south =
                        $heights[$worldZ + 1][$worldX]
                        ?? $center;

                    $southEast =
                        $heights[$worldZ + 1][$worldX + 1]
                        ?? $center;

                    // Beleuchtungsfaktor berechnen
                    $factor = $this->hillshadeRenderer->calculate(
                        $northWest,
                        $north,
                        $northEast,
                        $west,
                        $east,
                        $southWest,
                        $south,
                        $southEast,
                        $intensity
                    );

                    // Grundfarbe anpassen
                    [$red, $green, $blue] =
                        $this->hillshadeRenderer->apply(
                            [$red, $green, $blue],
                            $factor
                        );

                    $color = imagecolorallocatealpha(
                        $image,
                        $red,
                        $green,
                        $blue,
                        $alpha
                    );

                    imagesetpixel(
                        $image,
                        $x,
                        $z,
                        $color
                    );

                    $minFactor = $minFactor === null
                        ? $factor
                        : min($minFactor, $factor);

                    $maxFactor = $maxFactor === null
                        ? $factor
                        : max($maxFactor, $factor);

                    $shadedPixels++;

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
                    'Kartenverzeichnis konnte nicht erstellt werden.'
                );
            }

            if (!imagepng($image, $outputPath)) {
                throw new RuntimeException(
                    'Reliefkarte konnte nicht gespeichert werden.'
                );
            }

            $errors = array_merge(
                $surface['errors'],
                $heightmap['errors']
            );

            return array_merge($surface, [

                'map_type' => 'RELIEF',

                'intensity' => $intensity,

                'shaded_pixels' => $shadedPixels,
                'water_pixels' => $waterPixels,
                'transparent_pixels' => $transparentPixels,
                'missing_height_pixels' => $missingHeightPixels,

                'min_factor' => $minFactor === null
                    ? null
                    : round($minFactor, 4),

                'max_factor' => $maxFactor === null
                    ? null
                    : round($maxFactor, 4),

                'loaded_regions' => $heightmap['loaded_regions'],
                'missing_regions' => $heightmap['missing_regions'],
                'failed_regions' => $heightmap['failed_regions'],

                'error_count' => count($errors),
                'errors' => $errors,

                'output_path' => str_replace(
                    '\\',
                    '/',
                    $outputPath
                ),

                'render_time' => round(
                    microtime(true) - $startTime,
                    3
                ),

            ]);

        } finally {

            if ($image instanceof \GdImage) {
                imagedestroy($image);
            }

            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

        }

    }
}
