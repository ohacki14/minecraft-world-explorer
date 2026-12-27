<?php

namespace App\Services\Minecraft;

use RuntimeException;

class ChunkVolumeReader
{
    public const MIN_Y = -64;
    public const MAX_Y = 319;
    public const WIDTH = 16;

    public function __construct(
        private readonly BlockStateReader $blocks,
        private readonly BlockColorRegistry $colors,
    ) {}

    // One uint16 (little endian) per block, index = ((y-minY)*16+z)*16+x.
    public function decode(array $chunk, string $dimension = DimensionResolver::OVERWORLD): array
    {
        [$minY, $maxY] = DimensionResolver::sliceRange($dimension);
        $data = $chunk['nbt']['data'] ?? [];

        if (!in_array($data['status'] ?? $data['Status'] ?? null, ['minecraft:full', 'full'], true))
        {
            throw new RuntimeException('Der Chunk ist noch nicht vollstaendig generiert.');
        }
        if (($data['xPos'] ?? null) !== $chunk['chunk_x'] ||
            ($data['zPos'] ?? null) !== $chunk['chunk_z']) {
            throw new RuntimeException('Chunk-Koordinaten stimmen nicht ueberein.');
        }
        $sections = $this->blocks->getSections($chunk);
        if (!$sections) {
            throw new RuntimeException('Der Chunk enthaelt keine Sections.');
        }

        $palette = [['name' => 'minecraft:air', 'color' => '#000000', 'known' => true, 'properties' => []]];
        $ids = [];
        $binary = '';
        $solid = 0;
        $top = null;
        $bottom = null;
        $unknown = 0;
        for ($y = $minY; $y <= $maxY; $y++) {
            // Preserve the existing empty-section convention without 256 palette lookups.
            if (!isset($sections[(int) floor($y / 16)])) {
                $binary .= str_repeat("\0", 512);
                continue;
            }
            $layer = [];
            for ($z = 0; $z < 16; $z++) {
                for ($x = 0; $x < 16; $x++) {
                    $state = $this->blocks->getBlockState($sections, $x, $y, $z);
                    $name = $state['name'];
                    if (in_array($name, ['minecraft:air', 'minecraft:cave_air', 'minecraft:void_air'], true)) {
                        $id = 0;
                    } else {
                        $key = $name . '|' . json_encode($state['properties'], JSON_THROW_ON_ERROR);
                        if (!isset($ids[$key])) {
                            if (count($palette) > 65535) {
                                throw new RuntimeException('Zu viele Blockzustaende fuer diesen Chunk.');
                            }
                            $ids[$key] = count($palette);
                            $known = $this->colors->hasColor($name);
                            $palette[] = [
                                'name' => $name,
                                'properties' => $state['properties'],
                                'color' => $this->displayColor($name, $known),
                                'known' => $known,
                            ];
                        }
                        $id = $ids[$key];
                    }
                    $layer[] = $id;
                    if ($id !== 0) {
                        $solid++;
                        $bottom ??= $y;
                        $top = $y;
                        if (!$palette[$id]['known']) $unknown++;
                    }
                }
            }
            $binary .= pack('v*', ...$layer);
        }
        return [
            'chunk_x' => $chunk['chunk_x'], 'chunk_z' => $chunk['chunk_z'],
            'dimension' => $dimension,
            'min_y' => $minY, 'max_y' => $maxY,
            'min_block_y' => $bottom, 'max_block_y' => $top,
            'width' => self::WIDTH, 'palette' => $palette,
            'block_count' => $solid, 'unknown_color_count' => $unknown,
            'encoding' => 'uint16le-base64', 'blocks' => base64_encode($binary),
        ];
    }

    // Only the 3D fallback palette is affected; the 2D color registry is unchanged.
    private function displayColor(string $name, bool $known): string
    {
        if ($known) return $this->colors->getHexColor($name);
        $base = preg_replace('/_(stairs|slab|wall)$/', '', $name);
        foreach ([$base, $base.'s', $base.'_planks'] as $candidate) {
            if ($this->colors->hasColor($candidate)) return $this->colors->getHexColor($candidate);
        }
        if (str_starts_with($name,'minecraft:deepslate_') || str_starts_with($name,'minecraft:polished_deepslate') ||
            str_starts_with($name,'minecraft:cobbled_deepslate')) return $this->colors->getHexColor('minecraft:deepslate');
        if (str_starts_with($name,'minecraft:tuff_') || str_starts_with($name,'minecraft:polished_tuff')) return $this->colors->getHexColor('minecraft:tuff');
        if (str_starts_with($name,'minecraft:cherry_')) return '#C28A81';
        return $this->colors->getHexColor($name);
    }
}
