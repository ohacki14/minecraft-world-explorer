<?php

namespace App\Services\Minecraft;

use RuntimeException;

class ChunkReader
{
    public function __construct(
        private readonly NbtReader $nbtReader
    ) {
    }

    public function read(
        string $regionPath,
        array $chunk
    ): array {
        if (!is_file($regionPath)) {
            throw new RuntimeException(
                'Region-Datei nicht gefunden.'
            );
        }

        $handle = fopen($regionPath, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                'Region-Datei konnte nicht geöffnet werden.'
            );
        }

        try {
            if (fseek($handle, $chunk['byte_offset']) !== 0) {
                throw new RuntimeException(
                    'Chunk-Position konnte nicht erreicht werden.'
                );
            }

            // Vier Bytes: Länge
            // Ein Byte: Kompressionsverfahren
            $header = $this->readExact($handle, 5);

            $length = unpack(
                'N',
                substr($header, 0, 4)
            )[1];

            $compression = ord($header[4]);

            if (
                $length < 1
                || $length + 4 > $chunk['allocated_bytes']
            ) {
                throw new RuntimeException(
                    'Ungültige Chunk-Datenlänge.'
                );
            }

            // Extern gespeicherte Chunks werden später unterstützt.
            if (($compression & 0x80) !== 0) {
                throw new RuntimeException(
                    'Extern gespeicherter Chunk wird noch nicht unterstützt.'
                );
            }

            $compressed = $this->readExact(
                $handle,
                $length - 1
            );

        } finally {
            fclose($handle);
        }

        $data = match ($compression) {
            1 => gzdecode($compressed, 64 * 1024 * 1024),
            2 => gzuncompress($compressed, 64 * 1024 * 1024),
            3 => $compressed,

            default => throw new RuntimeException(
                'Nicht unterstützte Chunk-Kompression: '
                . $compression
            ),
        };

        if ($data === false) {
            throw new RuntimeException(
                'Chunk-Dekompression fehlgeschlagen.'
            );
        }

        return [
            'chunk_x' => $chunk['chunk_x'],
            'chunk_z' => $chunk['chunk_z'],

            'compression' => $compression,

            'compressed_size' => strlen($compressed),
            'decompressed_size' => strlen($data),

            'nbt' => $this->nbtReader->parse($data),
        ];
    }

    private function readExact($handle, int $length): string
    {
        $data = '';

        while (strlen($data) < $length) {
            $part = fread(
                $handle,
                $length - strlen($data)
            );

            if ($part === false || $part === '') {
                throw new RuntimeException(
                    'Chunk-Daten sind unvollständig.'
                );
            }

            $data .= $part;
        }

        return $data;
    }
}
