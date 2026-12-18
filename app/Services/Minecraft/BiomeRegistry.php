<?php

namespace App\Services\Minecraft;

class BiomeRegistry
{
    private const DEFAULT_COLOR = [170, 140, 180];

    private const BIOMES = [

        // Ebenen
        'plains' => ['Ebene', [170, 205, 105]],
        'sunflower_plains' => ['Sonnenblumenebene', [225, 215, 90]],
        'snowy_plains' => ['Verschneite Ebene', [235, 245, 255]],
        'ice_spikes' => ['Eiszapfenebene', [155, 210, 245]],

        // Wälder
        'forest' => ['Wald', [65, 145, 65]],
        'flower_forest' => ['Blumenwald', [210, 140, 190]],
        'birch_forest' => ['Birkenwald', [145, 190, 100]],
        'old_growth_birch_forest' => ['Alter Birkenwald', [190, 210, 130]],
        'dark_forest' => ['Dunkler Wald', [35, 75, 50]],
        'pale_garden' => ['Blasser Garten', [170, 175, 165]],

        // Taiga
        'taiga' => ['Taiga', [65, 125, 115]],
        'snowy_taiga' => ['Verschneite Taiga', [145, 185, 190]],
        'old_growth_pine_taiga' => ['Alte Kiefern-Taiga', [55, 100, 95]],
        'old_growth_spruce_taiga' => ['Alte Fichten-Taiga', [35, 85, 80]],

        // Dschungel
        'jungle' => ['Dschungel', [45, 170, 70]],
        'sparse_jungle' => ['Lichter Dschungel', [110, 185, 80]],
        'bamboo_jungle' => ['Bambusdschungel', [145, 205, 65]],

        // Sümpfe
        'swamp' => ['Sumpf', [95, 105, 65]],
        'mangrove_swamp' => ['Mangrovensumpf', [75, 100, 85]],

        // Trockene Biome
        'desert' => ['Wüste', [240, 220, 150]],
        'savanna' => ['Savanne', [205, 185, 95]],
        'savanna_plateau' => ['Savannenplateau', [185, 160, 80]],
        'badlands' => ['Tafelberge', [200, 105, 65]],
        'wooded_badlands' => ['Bewaldete Tafelberge', [160, 125, 80]],
        'eroded_badlands' => ['Zerklüftete Tafelberge', [220, 135, 85]],

        // Berge
        'meadow' => ['Bergwiese', [160, 215, 165]],
        'cherry_grove' => ['Kirschhain', [245, 165, 205]],
        'grove' => ['Hain', [190, 215, 215]],
        'snowy_slopes' => ['Verschneite Hänge', [245, 245, 250]],
        'frozen_peaks' => ['Gefrorene Gipfel', [175, 215, 250]],
        'jagged_peaks' => ['Zerklüftete Gipfel', [195, 195, 205]],
        'stony_peaks' => ['Steinige Gipfel', [145, 145, 150]],
        'windswept_hills' => ['Windgepeitschte Hügel', [125, 150, 125]],
        'windswept_gravelly_hills' => ['Windgepeitschte Kieshügel', [145, 140, 135]],
        'windswept_forest' => ['Windgepeitschter Wald', [85, 125, 90]],
        'windswept_savanna' => ['Windgepeitschte Savanne', [195, 165, 105]],

        // Küsten
        'beach' => ['Strand', [245, 230, 180]],
        'snowy_beach' => ['Verschneiter Strand', [220, 235, 245]],
        'stony_shore' => ['Steinküste', [135, 140, 145]],

        // Flüsse
        'river' => ['Fluss', [65, 145, 230]],
        'frozen_river' => ['Gefrorener Fluss', [150, 205, 250]],

        // Ozeane
        'ocean' => ['Ozean', [45, 105, 195]],
        'deep_ocean' => ['Tiefsee', [25, 55, 135]],
        'warm_ocean' => ['Warmer Ozean', [65, 205, 205]],
        'lukewarm_ocean' => ['Lauwarmer Ozean', [55, 165, 205]],
        'deep_lukewarm_ocean' => ['Lauwarme Tiefsee', [35, 120, 165]],
        'cold_ocean' => ['Kalter Ozean', [65, 100, 175]],
        'deep_cold_ocean' => ['Kalte Tiefsee', [35, 55, 110]],
        'frozen_ocean' => ['Gefrorener Ozean', [135, 185, 235]],
        'deep_frozen_ocean' => ['Gefrorene Tiefsee', [90, 135, 195]],

        // Besondere Biome
        'mushroom_fields' => ['Pilzland', [175, 95, 185]],
        'lush_caves' => ['Üppige Höhlen', [105, 185, 90]],
        'dripstone_caves' => ['Tropfsteinhöhlen', [175, 135, 95]],
        'deep_dark' => ['Tiefes Dunkel', [25, 55, 65]],

        // Nether
        'nether_wastes' => ['Nether-Ödland', [145, 55, 45]],
        'soul_sand_valley' => ['Seelensandtal', [110, 95, 85]],
        'crimson_forest' => ['Karmesinwald', [195, 65, 85]],
        'warped_forest' => ['Wirrwald', [55, 180, 175]],
        'basalt_deltas' => ['Basaltdeltas', [85, 85, 95]],

        // Ende
        'the_end' => ['Das Ende', [220, 220, 150]],
        'end_highlands' => ['End-Hochland', [205, 205, 130]],
        'end_midlands' => ['End-Mittelland', [185, 185, 115]],
        'end_barrens' => ['End-Ödland', [155, 155, 105]],
        'small_end_islands' => ['Kleine Endinseln', [175, 175, 125]],

        'the_void' => ['Die Leere', [35, 35, 45]],

    ];

    public function getName(string $biome): string
    {
        $key = $this->normalize($biome);

        return self::BIOMES[$key][0] ?? $biome;
    }

    public function getColor(string $biome): array
    {
        $key = $this->normalize($biome);

        return self::BIOMES[$key][1] ?? self::DEFAULT_COLOR;
    }

    public function getHexColor(string $biome): string
    {
        return sprintf(
            '#%02X%02X%02X',
            ...$this->getColor($biome)
        );
    }

    public function hasBiome(string $biome): bool
    {
        return isset(
            self::BIOMES[$this->normalize($biome)]
        );
    }

    public function count(): int
    {
        return count(self::BIOMES);
    }

    public function all(): array
    {
        $result = [];

        foreach (self::BIOMES as $id => $biome) {

            $result['minecraft:' . $id] = [
                'name' => $biome[0],
                'color' => $biome[1],
                'hex' => sprintf('#%02X%02X%02X', ...$biome[1]),
            ];

        }

        return $result;
    }

    private function normalize(string $biome): string
    {
        return str_starts_with($biome, 'minecraft:')
            ? substr($biome, 10)
            : $biome;
    }
}
