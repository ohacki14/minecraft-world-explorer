<?php

namespace App\Services\Minecraft;

use RuntimeException;

class RegionReader
{
    private const SECTOR_SIZE = 4096;
    private const HEADER_SIZE = 8192;
    private const CHUNKS_PER_REGION = 1024;
    private const REGION_WIDTH = 32;
    private const CHUNK_WIDTH = 16;

    /**
     * Liest den Header einer Minecraft-Region-Datei.
     */
    public function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException(
                'Region-Datei nicht gefunden oder nicht lesbar: ' . $path
            );
        }

        $filename = basename($path);

        if (!preg_match('/^r\.(-?\d+)\.(-?\d+)\.mca$/', $filename, $matches)) {
            throw new RuntimeException(
                'Ungültiger Region-Dateiname: ' . $filename
            );
        }

        $regionX = (int) $matches[1];
        $regionZ = (int) $matches[2];

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                'Region-Datei konnte nicht geöffnet werden.'
            );
        }

        try {
            $header = fread($handle, self::HEADER_SIZE);
            $stat = fstat($handle);
        } finally {
            fclose($handle);
        }

        if ($header === false || strlen($header) !== self::HEADER_SIZE) {
            throw new RuntimeException(
                'Region-Header ist unvollständig.'
            );
        }

        if ($stat === false) {
            throw new RuntimeException(
                'Dateigröße konnte nicht ermittelt werden.'
            );
        }

        $fileSize = $stat['size'];

        $chunks = [];
        $invalidEntries = 0;

        for ($i = 0; $i < self::CHUNKS_PER_REGION; $i++) {

            $position = $i * 4;

            // Die ersten drei Bytes enthalten den Sektor-Offset.
            $sectorOffset =
                (ord($header[$position]) << 16)
                | (ord($header[$position + 1]) << 8)
                | ord($header[$position + 2]);

            // Das vierte Byte enthält die Anzahl der Sektoren.
            $sectorCount = ord($header[$position + 3]);

            // Nicht belegter Chunk.
            if ($sectorOffset === 0 && $sectorCount === 0) {
                continue;
            }

            // Ungültige Speicherpositionen erkennen.
            if (
                $sectorOffset < 2
                || $sectorCount === 0
                || ($sectorOffset + $sectorCount)
                * self::SECTOR_SIZE > $fileSize
            ) {
                $invalidEntries++;
                continue;
            }

            // Lokale Chunk-Koordinaten innerhalb der Region.
            $localX = $i % self::REGION_WIDTH;
            $localZ = intdiv($i, self::REGION_WIDTH);

            // Globale Chunk-Koordinaten.
            $chunkX = $regionX * self::REGION_WIDTH + $localX;
            $chunkZ = $regionZ * self::REGION_WIDTH + $localZ;

            // Zeitstempel aus dem zweiten Header-Bereich.
            $timestampPosition = self::SECTOR_SIZE + ($i * 4);

            $timestamp = unpack(
                'N',
                substr($header, $timestampPosition, 4)
            )[1];

            $chunks[] = [
                'local_x' => $localX,
                'local_z' => $localZ,

                'chunk_x' => $chunkX,
                'chunk_z' => $chunkZ,

                'block_x' => $chunkX * self::CHUNK_WIDTH,
                'block_z' => $chunkZ * self::CHUNK_WIDTH,

                'sector_offset' => $sectorOffset,
                'sector_count' => $sectorCount,

                'byte_offset' => $sectorOffset * self::SECTOR_SIZE,
                'allocated_bytes' => $sectorCount * self::SECTOR_SIZE,

                'timestamp' => $timestamp,

                'last_modified' => $timestamp > 0
                    ? date('d.m.Y H:i:s', $timestamp)
                    : null,
            ];
        }

        $chunkCount = count($chunks);

        return [
            'filename' => $filename,

            'region_x' => $regionX,
            'region_z' => $regionZ,

            'file_size' => $fileSize,

            'chunk_count' => $chunkCount,

            'empty_chunks' => self::CHUNKS_PER_REGION
                - $chunkCount
                - $invalidEntries,

            'invalid_entries' => $invalidEntries,

            'occupancy_percent' => round(
                $chunkCount / self::CHUNKS_PER_REGION * 100,
                2
            ),

            'area_blocks' => $chunkCount * 256,

            'chunks' => $chunks,
        ];
    }
}
