<?php

namespace App\Services\Minecraft;

class HillshadeRenderer
{
    private const DEFAULT_AZIMUTH = 315.0;
    private const DEFAULT_ALTITUDE = 45.0;
    private const DEFAULT_INTENSITY = 0.65;

    /**
     * Berechnet einen Helligkeitsfaktor anhand
     * der benachbarten Geländehöhen.
     */
    public function calculate(
        float $northWest,
        float $north,
        float $northEast,
        float $west,
        float $east,
        float $southWest,
        float $south,
        float $southEast,
        float $intensity = self::DEFAULT_INTENSITY
    ): float {

        $intensity = max(0.0, min(1.0, $intensity));

        // Höhenänderung von Westen nach Osten
        $dx = (
                ($northEast + 2 * $east + $southEast)
                - ($northWest + 2 * $west + $southWest)
            ) / 8.0;

        // Höhenänderung von Norden nach Süden
        $dz = (
                ($southWest + 2 * $south + $southEast)
                - ($northWest + 2 * $north + $northEast)
            ) / 8.0;

        // Virtuelle Lichtquelle
        $azimuth = deg2rad(self::DEFAULT_AZIMUTH);
        $altitude = deg2rad(self::DEFAULT_ALTITUDE);

        $lightX = sin($azimuth) * cos($altitude);
        $lightY = sin($altitude);
        $lightZ = -cos($azimuth) * cos($altitude);

        // Normalenvektor der Geländeoberfläche
        $normalX = -$dx;
        $normalY = 1.0;
        $normalZ = -$dz;

        $length = sqrt(
            $normalX ** 2
            + $normalY ** 2
            + $normalZ ** 2
        );

        $normalX /= $length;
        $normalY /= $length;
        $normalZ /= $length;

        // Beleuchtung berechnen
        $illumination =
            $normalX * $lightX
            + $normalY * $lightY
            + $normalZ * $lightZ;

        $illumination = max(
            0.0,
            min(1.0, $illumination)
        );

        // Ebene Flächen behalten ihre Grundhelligkeit
        $reference = sin($altitude);

        $factor = 1.0 + (
                ($illumination - $reference)
                * $intensity
            );

        return max(0.45, min(1.35, $factor));
    }

    /**
     * Schattierung auf eine RGB-Farbe anwenden.
     */
    public function apply(
        array $color,
        float $factor
    ): array {

        return array_map(
            static fn ($channel) => max(
                0,
                min(255, (int) round($channel * $factor))
            ),
            $color
        );
    }
}
