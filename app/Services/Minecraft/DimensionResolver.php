<?php

namespace App\Services\Minecraft;

use InvalidArgumentException;
use RuntimeException;

class DimensionResolver
{
    public const OVERWORLD = 'overworld';
    public const NETHER = 'nether';
    public const END = 'end';
    public const IDS = [self::OVERWORLD, self::NETHER, self::END];

    public static function sliceRange(string $dimension): array
    {
        return match ($dimension) {
            self::OVERWORLD => [-64, 319],
            self::NETHER => [0, 255],
            default => throw new InvalidArgumentException('Höhenschnitte für diese Dimension noch nicht verfügbar.'),
        };
    }

    private const DEFINITIONS = [
        self::OVERWORLD => [
            'name' => 'Oberwelt',
            'minecraft_id' => 'minecraft:overworld',
            'coordinate_scale' => 1,
            'paths' => ['dimensions/minecraft/overworld/region', 'region'],
        ],
        self::NETHER => [
            'name' => 'Nether',
            'minecraft_id' => 'minecraft:the_nether',
            'coordinate_scale' => 8,
            'paths' => ['dimensions/minecraft/the_nether/region', 'DIM-1/region'],
        ],
        self::END => [
            'name' => 'Das Ende',
            'minecraft_id' => 'minecraft:the_end',
            'coordinate_scale' => 1,
            'paths' => ['dimensions/minecraft/the_end/region', 'DIM1/region'],
        ],
    ];

    public function resolve(string $worldPath, string $dimension = self::OVERWORLD): ?array
    {
        $definition = self::DEFINITIONS[$dimension] ?? null;

        if ($definition === null) {
            throw new InvalidArgumentException('Unbekannte Minecraft-Dimension.');
        }

        foreach ($definition['paths'] as $relativePath) {
            $regionPath = rtrim(str_replace('\\', '/', $worldPath), '/') . '/' . $relativePath;

            if (is_dir($regionPath)) {
                return [
                    'id' => $dimension,
                    'name' => $definition['name'],
                    'minecraft_id' => $definition['minecraft_id'],
                    'coordinate_scale' => $definition['coordinate_scale'],
                    'region_path' => $regionPath,
                ];
            }
        }

        return null;
    }

    public function available(string $worldPath): array
    {
        $dimensions = [];

        foreach (array_keys(self::DEFINITIONS) as $dimension) {
            $resolved = $this->resolve($worldPath, $dimension);

            if ($resolved !== null) {
                $dimensions[] = $resolved;
            }
        }

        return $dimensions;
    }

    public function regionPath(string $worldPath, string $dimension = self::OVERWORLD): string
    {
        $resolved = $this->resolve($worldPath, $dimension);

        if ($resolved === null) {
            throw new RuntimeException('Kein Region-Verzeichnis gefunden.');
        }

        return $resolved['region_path'];
    }

    /** Both recognized layouts are valid sources, but not another dimension or world. */
    public function matchesRegionPath(string $worldPath, string $regionPath, string $dimension): bool
    {
        $definition = self::DEFINITIONS[$dimension] ?? null;
        if ($definition === null || !preg_match('/^r\.-?\d+\.-?\d+\.mca$/D', basename($regionPath))) {
            return false;
        }
        $actual = realpath($regionPath);
        $world = realpath($worldPath);
        if ($world === false || $actual === false || !is_file($actual) || is_link($regionPath)) return false;
        $normalize = static function (string $path): string {
            $path = str_replace('\\', '/', $path);
            return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
        };
        foreach ($definition['paths'] as $relativePath) {
            $expected = rtrim($normalize($world), '/') . '/' . $relativePath;
            if ($normalize(dirname($actual)) === $normalize($expected)) return true;
        }
        return false;
    }
}
