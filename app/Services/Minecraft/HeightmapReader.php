<?php

namespace App\Services\Minecraft;

use RuntimeException;

class HeightmapReader
{
    private const CHUNK_WIDTH = 16;
    private const VALUES_PER_CHUNK = 256;

    /**
     * Dekodiert die Heightmap eines Chunks.
     */
    public function read(
        array $chunk,
        string $type = 'WORLD_SURFACE',
        int $minY = -64,
        int $worldHeight = 384
    ): array {
        $data = $chunk['nbt']['data'];

        $heightmaps = $data['Heightmaps'] ?? [];

        if (!isset($heightmaps[$type])) {
            throw new RuntimeException(
                'Heightmap nicht gefunden: ' . $type
            );
        }

        $packed = $heightmaps[$type];

        $bitsPerValue = (int) ceil(
            log($worldHeight + 1, 2)
        );

        $valuesPerLong = intdiv(64, $bitsPerValue);

        $expectedLongs = (int) ceil(
            self::VALUES_PER_CHUNK / $valuesPerLong
        );

        if (count($packed) !== $expectedLongs) {
            throw new RuntimeException(
                'Unerwartete Heightmap-Länge: '
                . count($packed)
                . ' statt '
                . $expectedLongs
            );
        }

        $mask = (1 << $bitsPerValue) - 1;

        $heights = [];

        for ($i = 0; $i < self::VALUES_PER_CHUNK; $i++) {

            $longIndex = intdiv($i, $valuesPerLong);

            $bitOffset =
                ($i % $valuesPerLong) * $bitsPerValue;

            $value =
                ($packed[$longIndex] >> $bitOffset) & $mask;

            if ($value > $worldHeight) {
                throw new RuntimeException(
                    'Ungültiger Höhenwert: ' . $value
                );
            }

            // Minecraft speichert die Höhe oberhalb
            // des jeweils relevanten Blocks.
            $y = $value + $minY - 1;

            $localX = $i % self::CHUNK_WIDTH;
            $localZ = intdiv($i, self::CHUNK_WIDTH);

            $heights[] = [
                'local_x' => $localX,
                'local_z' => $localZ,

                'block_x' =>
                    $chunk['chunk_x'] * 16 + $localX,

                'block_z' =>
                    $chunk['chunk_z'] * 16 + $localZ,

                'y' => $y,
            ];
        }

        $values = array_column($heights, 'y');

        return [
            'type' => $type,

            'chunk_x' => $chunk['chunk_x'],
            'chunk_z' => $chunk['chunk_z'],

            'bits_per_value' => $bitsPerValue,
            'values_per_long' => $valuesPerLong,

            'packed_length' => count($packed),
            'height_count' => count($heights),

            'min_height' => min($values),
            'max_height' => max($values),

            'average_height' => round(
                array_sum($values) / count($values),
                2
            ),

            'heights' => $heights,
        ];
    }
}
