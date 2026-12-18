<?php

namespace App\Services\Minecraft;

class UndergroundBlockRegistry
{
    private const BLOCKS = [

        // Luft und Hohlräume
        'air' => ['Luft', '#101218', 'air'],
        'cave_air' => ['Höhlenluft', '#101218', 'air'],
        'void_air' => ['Leere', '#101218', 'air'],

        // Gestein
        'stone' => ['Stein', '#808080', 'rock'],
        'deepslate' => ['Tiefenschiefer', '#484850', 'rock'],
        'bedrock' => ['Grundgestein', '#29292E', 'rock'],
        'tuff' => ['Tuffstein', '#74786D', 'rock'],
        'granite' => ['Granit', '#AA8270', 'rock'],
        'diorite' => ['Diorit', '#C9C9C9', 'rock'],
        'andesite' => ['Andesit', '#96969D', 'rock'],
        'calcite' => ['Calcit', '#E5E5DC', 'rock'],
        'dripstone_block' => ['Tropfsteinblock', '#96765B', 'rock'],
        'obsidian' => ['Obsidian', '#35254B', 'rock'],

        // Erde und Sedimente
        'dirt' => ['Erde', '#866343', 'ground'],
        'grass_block' => ['Grasblock', '#769C48', 'ground'],
        'gravel' => ['Kies', '#A4A0A0', 'ground'],
        'sand' => ['Sand', '#E9D9A5', 'ground'],
        'red_sand' => ['Roter Sand', '#CE914F', 'ground'],
        'clay' => ['Ton', '#A3ADBE', 'ground'],
        'mud' => ['Schlamm', '#514B54', 'ground'],
        'moss_block' => ['Moosblock', '#819C42', 'ground'],

        // Flüssigkeiten
        'water' => ['Wasser', '#347ED8', 'liquid'],
        'lava' => ['Lava', '#FF8700', 'liquid'],

        // Erze
        'coal_ore' => ['Kohleerz', '#252525', 'ore'],
        'iron_ore' => ['Eisenerz', '#F0D0B0', 'ore'],
        'copper_ore' => ['Kupfererz', '#D98C55', 'ore'],
        'gold_ore' => ['Golderz', '#FFD700', 'ore'],
        'redstone_ore' => ['Redstone-Erz', '#EF55B5', 'ore'],
        'lapis_ore' => ['Lapislazulierz', '#4068FF', 'ore'],
        'diamond_ore' => ['Diamanterz', '#35F5ED', 'ore'],
        'emerald_ore' => ['Smaragderz', '#95E850', 'ore'],

        // Tiefenschiefer-Erze
        'deepslate_coal_ore' => [
            'Tiefenschiefer-Kohleerz', '#252525', 'ore'
        ],
        'deepslate_iron_ore' => [
            'Tiefenschiefer-Eisenerz', '#F0D0B0', 'ore'
        ],
        'deepslate_copper_ore' => [
            'Tiefenschiefer-Kupfererz', '#D98C55', 'ore'
        ],
        'deepslate_gold_ore' => [
            'Tiefenschiefer-Golderz', '#FFD700', 'ore'
        ],
        'deepslate_redstone_ore' => [
            'Tiefenschiefer-Redstone-Erz', '#EF55B5', 'ore'
        ],
        'deepslate_lapis_ore' => [
            'Tiefenschiefer-Lapislazulierz', '#4068FF', 'ore'
        ],
        'deepslate_diamond_ore' => [
            'Tiefenschiefer-Diamanterz', '#35F5ED', 'ore'
        ],
        'deepslate_emerald_ore' => [
            'Tiefenschiefer-Smaragderz', '#95E850', 'ore'
        ],

        // Besondere Höhlenblöcke
        'sculk' => ['Sculk', '#174854', 'special'],
        'sculk_vein' => ['Sculk-Ader', '#28606A', 'special'],
        'sculk_sensor' => ['Sculk-Sensor', '#438A99', 'special'],
        'sculk_shrieker' => ['Sculk-Kreischer', '#B4CBCB', 'special'],
        'sculk_catalyst' => ['Sculk-Katalysator', '#9EAFAB', 'special'],
        'amethyst_block' => ['Amethystblock', '#A776DF', 'special'],
        'budding_amethyst' => ['Amethystknospenblock', '#BD90F0', 'special'],
        'pointed_dripstone' => ['Spitzer Tropfstein', '#BC9670', 'special'],

        // Nether
        'netherrack' => ['Netherrack', '#914849', 'rock'],
        'basalt' => ['Basalt', '#55555E', 'rock'],
        'blackstone' => ['Schwarzstein', '#36313C', 'rock'],
        'ancient_debris' => ['Antiker Schrott', '#D7A177', 'ore'],
        'nether_gold_ore' => ['Nethergolderz', '#FFD700', 'ore'],
        'nether_quartz_ore' => ['Netherquarzerz', '#FFF1DD', 'ore'],

    ];

    public function __construct(
        private readonly BlockColorRegistry $surfaceRegistry
    ) {
    }

    public function get(string $block): array
    {
        $key = $this->normalize($block);

        if (isset(self::BLOCKS[$key])) {

            return [
                'id' => $block,
                'name' => self::BLOCKS[$key][0],
                'color' => self::BLOCKS[$key][1],
                'category' => self::BLOCKS[$key][2],
            ];

        }

        return [
            'id' => $block,
            'name' => $block,
            'color' => $this->surfaceRegistry->getHexColor($block),
            'category' => 'other',
        ];
    }

    public function getName(string $block): string
    {
        return $this->get($block)['name'];
    }

    public function getHexColor(string $block): string
    {
        return $this->get($block)['color'];
    }

    public function getCategory(string $block): string
    {
        return $this->get($block)['category'];
    }

    public function isOre(string $block): bool
    {
        return $this->getCategory($block) === 'ore';
    }

    public function count(): int
    {
        return count(self::BLOCKS);
    }

    private function normalize(string $block): string
    {
        return str_starts_with($block, 'minecraft:')
            ? substr($block, 10)
            : $block;
    }
}
