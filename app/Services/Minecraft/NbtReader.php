<?php

namespace App\Services\Minecraft;

use RuntimeException;

class NbtReader
{
    private string $data = '';
    private int $offset = 0;
    private int $length = 0;

    private const MAX_DEPTH = 64;
    private const MAX_ARRAY_LENGTH = 2_000_000;

    /**
     * Komprimierte NBT-Datei einlesen.
     */
    public function decompressFile(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException(
                'NBT-Datei nicht lesbar: ' . $path
            );
        }

        $compressed = file_get_contents($path);

        if ($compressed === false) {
            throw new RuntimeException(
                'NBT-Datei konnte nicht gelesen werden.'
            );
        }

        $data = gzdecode($compressed, 64 * 1024 * 1024);

        if ($data === false) {
            throw new RuntimeException(
                'NBT-Dekompression fehlgeschlagen.'
            );
        }

        return $data;
    }

    /**
     * Komprimierte NBT-Datei vollständig interpretieren.
     */
    public function readFile(string $path): array
    {
        return $this->parse(
            $this->decompressFile($path)
        );
    }

    /**
     * Binäre, bereits dekomprimierte NBT-Daten interpretieren.
     */
    public function parse(string $data): array
    {
        $this->data = $data;
        $this->offset = 0;
        $this->length = strlen($data);

        $type = $this->readUnsignedByte();

        if ($type !== 10) {
            throw new RuntimeException(
                'Ungültiger NBT-Root-Tag: ' . $type
            );
        }

        $name = $this->readString();

        return [
            'name' => $name,
            'data' => $this->readPayload($type, 0),
        ];
    }

    private function readPayload(
        int $type,
        int $depth
    ): mixed {
        if ($depth > self::MAX_DEPTH) {
            throw new RuntimeException(
                'Maximale NBT-Verschachtelung überschritten.'
            );
        }

        return match ($type) {
            0 => null,
            1 => $this->readByte(),
            2 => $this->readShort(),
            3 => $this->readInt(),
            4 => $this->readLong(),
            5 => $this->readFloat(),
            6 => $this->readDouble(),
            7 => $this->readByteArray(),
            8 => $this->readString(),
            9 => $this->readList($depth),
            10 => $this->readCompound($depth),
            11 => $this->readIntArray(),
            12 => $this->readLongArray(),

            default => throw new RuntimeException(
                'Unbekannter NBT-Datentyp: ' . $type
            ),
        };
    }

    private function readBytes(int $length): string
    {
        if (
            $length < 0
            || $length > $this->length - $this->offset
        ) {
            throw new RuntimeException(
                'Unerwartetes Ende der NBT-Daten bei Byte '
                . $this->offset
            );
        }

        $value = substr(
            $this->data,
            $this->offset,
            $length
        );

        $this->offset += $length;

        return $value;
    }

    private function readUnsignedByte(): int
    {
        return ord($this->readBytes(1));
    }

    private function readByte(): int
    {
        return unpack('c', $this->readBytes(1))[1];
    }

    private function readUnsignedShort(): int
    {
        return unpack('n', $this->readBytes(2))[1];
    }

    private function readShort(): int
    {
        $value = $this->readUnsignedShort();

        return $value >= 0x8000
            ? $value - 0x10000
            : $value;
    }

    private function readInt(): int
    {
        $value = unpack('N', $this->readBytes(4))[1];

        return $value >= 0x80000000
            ? $value - 0x100000000
            : $value;
    }

    private function readLong(): int
    {
        if (PHP_INT_SIZE !== 8) {
            throw new RuntimeException(
                'NBT-Long benötigt eine 64-Bit-PHP-Version.'
            );
        }

        $parts = unpack(
            'Nhigh/Nlow',
            $this->readBytes(8)
        );

        return ($parts['high'] << 32) | $parts['low'];
    }

    private function readFloat(): float
    {
        return unpack('G', $this->readBytes(4))[1];
    }

    private function readDouble(): float
    {
        return unpack('E', $this->readBytes(8))[1];
    }

    private function readString(): string
    {
        $length = $this->readUnsignedShort();

        return $this->readBytes($length);
    }

    private function readArrayLength(): int
    {
        $length = $this->readInt();

        if (
            $length < 0
            || $length > self::MAX_ARRAY_LENGTH
        ) {
            throw new RuntimeException(
                'Ungültige NBT-Array-Länge: ' . $length
            );
        }

        return $length;
    }

    private function readByteArray(): string
    {
        return $this->readBytes(
            $this->readArrayLength()
        );
    }

    private function readIntArray(): array
    {
        $length = $this->readArrayLength();
        $result = [];

        for ($i = 0; $i < $length; $i++) {
            $result[] = $this->readInt();
        }

        return $result;
    }

    private function readLongArray(): array
    {
        $length = $this->readArrayLength();
        $result = [];

        for ($i = 0; $i < $length; $i++) {
            $result[] = $this->readLong();
        }

        return $result;
    }

    private function readList(int $depth): array
    {
        $type = $this->readUnsignedByte();
        $length = $this->readArrayLength();

        if ($type > 12 || ($type === 0 && $length > 0)) {
            throw new RuntimeException(
                'Ungültiger NBT-Listentyp.'
            );
        }

        $result = [];

        for ($i = 0; $i < $length; $i++) {
            $result[] = $this->readPayload(
                $type,
                $depth + 1
            );
        }

        return $result;
    }

    private function readCompound(int $depth): array
    {
        $result = [];

        while (true) {
            $type = $this->readUnsignedByte();

            if ($type === 0) {
                break;
            }

            $name = $this->readString();

            $result[$name] = $this->readPayload(
                $type,
                $depth + 1
            );
        }

        return $result;
    }

    /**
     * Bisherige Diagnosefunktion beibehalten.
     */
    public function inspect(string $path): array
    {
        $data = $this->decompressFile($path);

        return [
            'compressed_size' => filesize($path),
            'decompressed_size' => strlen($data),
            'root_tag' => ord($data[0]),
            'header_hex' => bin2hex(substr($data, 0, 32)),
        ];
    }
}
