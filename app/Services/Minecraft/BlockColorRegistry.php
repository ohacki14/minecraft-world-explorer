<?php

namespace App\Services\Minecraft;

class BlockColorRegistry
{
    private const DEFAULT_COLOR = [170, 140, 180];

    private const COLORS = [

        // Gras und Pflanzen
        'grass_block'        => [126, 177, 75],
        'short_grass'        => [126, 177, 75],
        'tall_grass'         => [126, 177, 75],
        'fern'               => [101, 156, 65],
        'large_fern'         => [101, 156, 65],
        'moss_block'         => [109, 145, 58],
        'moss_carpet'        => [109, 145, 58],
        'leaf_litter'        => [156, 131, 76],

        // Bäume und Blätter
        'oak_leaves'         => [78, 136, 58],
        'dark_oak_leaves'    => [45, 85, 49],
        'birch_leaves'       => [143, 180, 90],
        'spruce_leaves'      => [48, 96, 88],
        'jungle_leaves'      => [45, 125, 48],
        'acacia_leaves'      => [121, 145, 67],
        'cherry_leaves'      => [235, 160, 190],
        'mangrove_leaves'    => [78, 115, 59],
        'pale_oak_leaves'    => [158, 168, 155],
        'azalea_leaves'      => [88, 140, 63],

        // Holz
        'oak_log'            => [133, 105, 65],
        'dark_oak_log'       => [75, 55, 37],
        'birch_log'          => [210, 205, 185],
        'spruce_log'         => [105, 82, 50],

        // Erde
        'dirt'               => [134, 98, 65],
        'coarse_dirt'        => [119, 87, 60],
        'rooted_dirt'        => [145, 108, 78],
        'podzol'             => [110, 82, 43],
        'mud'                => [87, 78, 75],
        'farmland'           => [115, 78, 48],
        'dirt_path'          => [175, 145, 90],

        // Gestein
        'stone'              => [132, 132, 132],
        'cobblestone'        => [120, 120, 120],
        'deepslate'          => [65, 65, 72],
        'granite'            => [157, 111, 95],
        'diorite'            => [195, 195, 190],
        'andesite'           => [140, 140, 135],
        'tuff'               => [105, 110, 102],
        'bedrock'            => [45, 45, 45],
        'calcite'            => [220, 220, 210],

        // Sand und Kies
        'sand'               => [232, 219, 164],
        'red_sand'           => [194, 125, 65],
        'sandstone'          => [217, 200, 145],
        'gravel'             => [145, 140, 138],
        'clay'               => [158, 167, 180],

        // Wasser und Lava
        'water'              => [46, 105, 200],
        'bubble_column'      => [46, 105, 200],
        'lava'               => [255, 115, 20],
        'seagrass'           => [46, 105, 200],
        'tall_seagrass'      => [46, 105, 200],
        'kelp'               => [46, 105, 200],
        'kelp_plant'         => [46, 105, 200],

        // Schnee und Eis
        'snow'               => [245, 248, 255],
        'snow_block'         => [245, 248, 255],
        'powder_snow'        => [235, 242, 250],
        'ice'                => [150, 195, 235],
        'packed_ice'         => [125, 170, 225],
        'blue_ice'           => [95, 155, 230],

        // Blumen
        'wildflowers'        => [240, 220, 110],
        'dandelion'          => [245, 215, 50],
        'poppy'              => [210, 70, 60],
        'cornflower'         => [90, 135, 235],
        'oxeye_daisy'        => [240, 240, 220],
        'blue_orchid'        => [65, 180, 225],
        'lily_of_the_valley' => [245, 245, 235],
        'pink_petals'        => [235, 160, 190],

        // Pilze
        'brown_mushroom'       => [155, 115, 80],
        'red_mushroom'         => [200, 70, 60],
        'brown_mushroom_block' => [155, 115, 80],
        'red_mushroom_block'   => [200, 70, 60],
        'mushroom_stem'        => [210, 205, 185],

        // Sonstiges
        'obsidian'           => [45, 35, 65],
        'chest'              => [175, 125, 55],
        'glass'              => [185, 210, 220],

        // Weitere Vegetation
        'vine'               => [65, 110, 48],
        'bush'               => [98, 148, 65],
        'bamboo'             => [110, 165, 75],
        'sugar_cane'         => [155, 195, 95],
        'firefly_bush'       => [85, 125, 70],
        'jungle_log'         => [124, 95, 55],

// Weitere Blumen
        'peony'              => [225, 160, 195],
        'rose_bush'          => [190, 65, 75],
        'lilac'              => [185, 140, 205],

// Nutzpflanzen
        'melon'              => [175, 190, 65],
        'pumpkin'            => [235, 155, 45],

// Erze
        'coal_ore'           => [85, 85, 85],
        'copper_ore'         => [160, 130, 105],
        'iron_ore'           => [175, 160, 145],

// Nether-Blöcke
        'netherrack'         => [115, 65, 65],
        'magma_block'        => [190, 85, 35],
        'crying_obsidian'    => [85, 45, 115],
        'gold_block'         => [245, 215, 65],

// Gebäude und Gegenstände
        'white_wool_stairs'  => [235, 235, 235],
        'stone_bricks'       => [125, 125, 125],
        'stone_brick_stairs' => [125, 125, 125],
        'birch_stairs'       => [215, 195, 145],
        'crafting_table'     => [145, 105, 60],
        'furnace'            => [95, 95, 95],
        'cobweb'             => [225, 225, 230],
        'torch'              => [255, 215, 85],
        'wall_torch'         => [255, 215, 85],
        'fire'               => [255, 145, 30],
    ];

    /**
     * RGB-Farbe eines Minecraft-Blocks zurückgeben.
     */
    public function getColor(string $blockName): array
    {
        $name = $this->normalize($blockName);

        return self::COLORS[$name] ?? self::DEFAULT_COLOR;
    }

    /**
     * Prüfen, ob ein Block eine bekannte Farbe besitzt.
     */
    public function hasColor(string $blockName): bool
    {
        return isset(
            self::COLORS[$this->normalize($blockName)]
        );
    }

    /**
     * Farbe als Hexadezimalwert zurückgeben.
     */
    public function getHexColor(string $blockName): string
    {
        [$red, $green, $blue] = $this->getColor($blockName);

        return sprintf(
            '#%02X%02X%02X',
            $red,
            $green,
            $blue
        );
    }

    /**
     * Anzahl der bekannten Blockfarben.
     */
    public function count(): int
    {
        return count(self::COLORS);
    }

    /**
     * Minecraft-Namespace entfernen.
     */
    private function normalize(string $blockName): string
    {
        return str_starts_with($blockName, 'minecraft:')
            ? substr($blockName, 10)
            : $blockName;
    }
}
