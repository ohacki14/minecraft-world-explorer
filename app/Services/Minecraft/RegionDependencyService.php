<?php

namespace App\Services\Minecraft;

use RuntimeException;

class RegionDependencyService
{
    public function getDependencies(
        string $regionPath,
        bool $includeNeighbors = false
    ): array {

        if (!$includeNeighbors) {

            return [
                basename($regionPath) => $this->getFileSignature(
                    $regionPath
                ),
            ];

        }

        $filename = basename($regionPath);

        if (!preg_match(
            '/^r\.(-?\d+)\.(-?\d+)\.mca$/',
            $filename,
            $matches
        )) {
            throw new RuntimeException(
                'Ungültiger Regionsdateiname.'
            );
        }

        $regionX = (int) $matches[1];
        $regionZ = (int) $matches[2];

        $directory = dirname($regionPath);

        $dependencies = [];

        for ($offsetZ = -1; $offsetZ <= 1; $offsetZ++) {

            for ($offsetX = -1; $offsetX <= 1; $offsetX++) {

                $x = $regionX + $offsetX;
                $z = $regionZ + $offsetZ;

                $name = "r.{$x}.{$z}.mca";

                $path = $directory
                    . DIRECTORY_SEPARATOR
                    . $name;

                $dependencies[$name] =
                    $this->getFileSignature($path);

            }

        }

        ksort($dependencies);

        return $dependencies;
    }

    private function getFileSignature(
        string $path
    ): array {

        clearstatcache(true, $path);

        if (!is_file($path)) {

            return [
                'exists' => false,
                'modified' => null,
                'size' => null,
            ];

        }

        $modified = filemtime($path);
        $size = filesize($path);

        if ($modified === false || $size === false) {

            throw new RuntimeException(
                'Regionsdatei konnte nicht geprüft werden: '
                . basename($path)
            );

        }

        return [
            'exists' => true,
            'modified' => $modified,
            'size' => $size,
        ];
    }
}
