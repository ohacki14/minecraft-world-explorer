<?php

namespace App\Services\Minecraft;

use RuntimeException;

class BlockStateReader
{
    private const SECTION_SIZE = 16;
    private const BLOCKS_PER_SECTION = 4096;

    /**
     * Sections anhand ihrer Y-Koordinate indexieren.
     */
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

    /**
     * Block an einer bestimmten Position auslesen.
     *
     * X und Z sind lokale Chunk-Koordinaten (0 bis 15).
     * Y ist die absolute Welthöhe.
     */
    public function getBlock(
        array $sections,
        int $x,
        int $y,
        int $z
    ): string {
        return $this->getBlockName($this->getPaletteEntry($sections, $x, $y, $z));
    }

    /** Return the block name plus NBT state properties without changing getBlock(). */
    public function getBlockState(array $sections, int $x, int $y, int $z): array
    {
        $entry = $this->getPaletteEntry($sections, $x, $y, $z);
        $properties = is_array($entry) ? ($entry['properties'] ?? $entry['Properties'] ?? []) : [];
        if (!is_array($properties)) {
            throw new RuntimeException('Ungueltige Blockeigenschaften.');
        }
        $properties = array_filter($properties, fn ($value) => is_scalar($value));
        ksort($properties, SORT_STRING);
        return ['name' => $this->getBlockName($entry), 'properties' => $properties];
    }

    private function getPaletteEntry(array $sections, int $x, int $y, int $z): mixed
    {
        if ($x < 0 || $x > 15 || $z < 0 || $z > 15) {
            throw new RuntimeException(
                'Ungültige lokale Blockkoordinaten.'
            );
        }

        $sectionY = (int) floor($y / self::SECTION_SIZE);

        $localY = $y - ($sectionY * self::SECTION_SIZE);

        if (!isset($sections[$sectionY])) {
            return 'minecraft:air';
        }

        $section = $sections[$sectionY];

        $blockStates = $section['block_states'] ?? [];

        $palette = $blockStates['palette'] ?? [];

        $paletteSize = count($palette);

        if ($paletteSize === 0) {
            return 'minecraft:air';
        }

        // Besteht die Section nur aus einem Blocktyp,
        // werden keine kodierten Blockverweise benötigt.
        if ($paletteSize === 1) {
            return $palette[0];
        }

        $data = $blockStates['data'] ?? [];

        $bitsPerBlock = max(
            4,
            (int) ceil(log($paletteSize, 2))
        );

        $valuesPerLong = intdiv(64, $bitsPerBlock);

        $expectedLength = (int) ceil(
            self::BLOCKS_PER_SECTION / $valuesPerLong
        );

        if (count($data) !== $expectedLength) {
            throw new RuntimeException(
                'Ungültige Länge der BlockState-Daten.'
            );
        }

        // Minecraft-Reihenfolge: X, Z, Y.
        $index = ($localY * 256) + ($z * 16) + $x;

        $longIndex = intdiv($index, $valuesPerLong);

        $bitOffset = ($index % $valuesPerLong)
            * $bitsPerBlock;

        $mask = (1 << $bitsPerBlock) - 1;

        $paletteIndex = ($data[$longIndex] >> $bitOffset)
            & $mask;

        if (!isset($palette[$paletteIndex])) {
            throw new RuntimeException(
                'Ungültiger Block-Palettenindex: '
                . $paletteIndex
            );
        }

        return $palette[$paletteIndex];
    }

    /**
     * Unterschiedliche Palettenformate normalisieren.
     */
    private function getBlockName(mixed $entry): string
    {
        if (is_string($entry)) {
            return $entry;
        }

        if (is_array($entry)) {
            $name = $entry['id']
                ?? $entry['Name']
                ?? $entry['']
                ?? null;

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        throw new RuntimeException(
            'Unbekanntes Blockpalettenformat.'
        );
    }
}
