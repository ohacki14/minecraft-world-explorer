<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Facades\File;
use RuntimeException;

class WorldScanner
{
    public function __construct(private readonly DimensionResolver $dimensions)
    {
    }

    public function scan(): array
    {
        $path = config('minecraft.saves_path');

        if (!$path || !File::isDirectory($path)) {
            throw new RuntimeException(
                'Das Minecraft-Spielstandverzeichnis wurde nicht gefunden.'
            );
        }

        $worlds = [];

        foreach (File::directories($path) as $directory) {

            if (!File::isFile($directory . '/level.dat')) {
                continue;
            }

            $worlds[] = [
                'name' => basename($directory),
                'path' => str_replace('\\', '/', $directory),
                'has_icon' => File::isFile($directory . '/icon.png'),
                'dimensions' => $this->dimensions->available($directory),
                'last_modified' => date(
                    'd.m.Y H:i:s',
                    File::lastModified($directory . '/level.dat')
                ),
            ];
        }

        usort($worlds, fn ($a, $b) =>
        strnatcasecmp($a['name'], $b['name'])
        );

        return $worlds;
    }
}
