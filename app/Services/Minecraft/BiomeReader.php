<?php

namespace App\Services\Minecraft;

use RuntimeException;

class BiomeReader
{
    public function getSections(array $chunk): array
    {
        $sections = $chunk['nbt']['data']['sections'] ?? [];

        $result = [];

        foreach ($sections as $section) {

            if (isset($section['Y'])) {

                $result[(int) $section['Y']] = $section;

            }

        }

        return $result;
    }

    public function getBiome(
        array $sections,
        int $x,
        int $y,
        int $z
    ): ?string {

        if ($x < 0 || $x > 15 || $z < 0 || $z > 15) {

            throw new RuntimeException(
                'Ungültige lokale Biomkoordinaten.'
            );

        }

        // Zuständige Sektion bestimmen
        $sectionY = (int) floor($y / 16);
        $localY = $y - ($sectionY * 16);

        if (!isset($sections[$sectionY])) {
            return null;
        }

        $biomes = $sections[$sectionY]['biomes'] ?? [];

        $palette = $biomes['palette'] ?? [];
        $data = $biomes['data'] ?? [];

        $paletteSize = count($palette);

        if ($paletteSize === 0) {
            return null;
        }

        // Gesamte Sektion besteht aus einem Biom
        if ($paletteSize === 1) {
            return $this->getBiomeName($palette[0]);
        }

        // Benötigte Anzahl der Bits pro Biom
        $bitsPerBiome = max(
            1,
            (int) ceil(log($paletteSize, 2))
        );

        $valuesPerLong = intdiv(64, $bitsPerBiome);

        // Altes Minecraft-Datenformat
        $legacyLength = (int) ceil(
            64 / $valuesPerLong
        );

        // Neues blockgenaues Datenformat
        $modernLength = (int) ceil(
            4096 / $valuesPerLong
        );

        $actualLength = count($data);

        if ($actualLength === $modernLength) {

            // 16 × 16 × 16 Biompositionen
            $index = ($localY * 256)
                + ($z * 16)
                + $x;

        } elseif ($actualLength === $legacyLength) {

            // 4 × 4 × 4 Biompositionen
            $biomeX = intdiv($x, 4);
            $biomeY = intdiv($localY, 4);
            $biomeZ = intdiv($z, 4);

            $index = ($biomeY * 16)
                + ($biomeZ * 4)
                + $biomeX;

        } else {

            throw new RuntimeException(
                'Unbekannte Länge der Biomdaten: '
                . $actualLength
            );

        }

        // Palettenindex aus den gepackten Daten ermitteln
        $longIndex = intdiv($index, $valuesPerLong);

        $bitOffset = ($index % $valuesPerLong)
            * $bitsPerBiome;

        $mask = (1 << $bitsPerBiome) - 1;

        $paletteIndex = (
                $data[$longIndex] >> $bitOffset
            ) & $mask;

        if (!isset($palette[$paletteIndex])) {

            throw new RuntimeException(
                'Ungültiger Biom-Palettenindex: '
                . $paletteIndex
            );

        }

        return $this->getBiomeName(
            $palette[$paletteIndex]
        );
    }

    private function getBiomeName(mixed $entry): string
    {
        if (is_string($entry) && $entry !== '') {
            return $entry;
        }

        throw new RuntimeException(
            'Unbekanntes Biompalettenformat.'
        );
    }
}
