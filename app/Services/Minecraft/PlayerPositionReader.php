<?php

namespace App\Services\Minecraft;

use RuntimeException;

class PlayerPositionReader
{
    public function __construct(
        private readonly NbtReader $nbtReader
    ) {
    }

    public function read(string $worldPath): array
    {
        $levelPath = $worldPath . '/level.dat';

        if (!is_file($levelPath)) {
            throw new RuntimeException(
                'level.dat wurde nicht gefunden.'
            );
        }

        $level = $this->nbtReader->readFile($levelPath);
        $data = $level['data']['Data'] ?? [];

        $uuid = $this->normalizeUuid(
            $data['singleplayer_uuid'] ?? null
        );

        $player = null;
        $source = null;

        // Neues und älteres Spielerdaten-Verzeichnis
        if ($uuid !== null) {

            $paths = [
                $worldPath . '/players/data/' . $uuid . '.dat',
                $worldPath . '/playerdata/' . $uuid . '.dat',
            ];

            foreach ($paths as $path) {

                if (is_file($path)) {

                    $nbt = $this->nbtReader->readFile($path);

                    $player = $nbt['data'] ?? null;
                    $source = $path;

                    break;
                }

            }

        }

        // Ältere Einzelspielerwelten
        if ($player === null && isset($data['Player'])) {

            $player = $data['Player'];
            $source = $levelPath;

        }

        // Keine Spielerdaten vorhanden
        if (!is_array($player)) {

            return [
                'available' => false,
                'message' => 'Keine Spielerdaten gefunden.',
                'world_spawn' => $data['spawn'] ?? null,
            ];

        }

        $position = $player['Pos'] ?? null;
        $rotation = $player['Rotation'] ?? [];

        if (
            !is_array($position)
            || count($position) !== 3
            || !is_numeric($position[0])
            || !is_numeric($position[1])
            || !is_numeric($position[2])
        ) {
            return [
                'available' => false,
                'message' => 'Keine gültige Spielerposition gefunden.',
                'world_spawn' => $data['spawn'] ?? null,
            ];
        }

        $x = (float) $position[0];
        $y = (float) $position[1];
        $z = (float) $position[2];

        $yaw = (float) ($rotation[0] ?? 0);
        $pitch = (float) ($rotation[1] ?? 0);

        $dimension = $player['Dimension'] ?? 'unknown';

        clearstatcache(true, $source);

        $modified = filemtime($source);

        return [
            'available' => true,

            'uuid' => $uuid,

            'position' => [
                'x' => $x,
                'y' => $y,
                'z' => $z,
            ],

            'block_position' => [
                'x' => (int) floor($x),
                'y' => (int) floor($y),
                'z' => (int) floor($z),
            ],

            'rotation' => [
                'yaw' => $yaw,
                'pitch' => $pitch,
            ],

            'direction' => $this->getDirection($yaw),

            'dimension' => $dimension,

            'is_overworld' => in_array(
                $dimension,
                ['minecraft:overworld', 0, '0'],
                true
            ),

            'world_spawn' => $data['spawn'] ?? null,

            'respawn' => $player['respawn'] ?? null,

            'last_modified' => $modified !== false
                ? date('d.m.Y H:i:s', $modified)
                : null,

            'source' => str_replace('\\', '/', $source),

            'teleport_command' => sprintf(
                '/tp @s %.3F %.3F %.3F',
                $x,
                $y,
                $z
            ),
        ];
    }

    /**
     * Minecraft-UUID in die Standard-Schreibweise umwandeln.
     */
    private function normalizeUuid(mixed $value): ?string
    {
        if (is_array($value) && count($value) === 4) {

            foreach ($value as $part) {
                if (!is_int($part)) {
                    return null;
                }
            }

            $hex = bin2hex(pack('N4', ...$value));

            return vsprintf(
                '%s%s-%s-%s-%s-%s%s%s',
                str_split($hex, 4)
            );
        }

        if (
            is_string($value)
            && preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
                $value
            )
        ) {
            return strtolower($value);
        }

        return null;
    }

    /**
     * Minecraft-Yaw in eine Himmelsrichtung umwandeln.
     */
    private function getDirection(float $yaw): string
    {
        $angle = fmod($yaw + 180.0, 360.0);

        if ($angle < 0) {
            $angle += 360.0;
        }

        $directions = [
            'Norden',
            'Nordosten',
            'Osten',
            'Südosten',
            'Süden',
            'Südwesten',
            'Westen',
            'Nordwesten',
        ];

        $index = (int) round($angle / 45.0) % 8;

        return $directions[$index];
    }
}
