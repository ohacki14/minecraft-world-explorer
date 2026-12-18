<?php

namespace App\Http\Controllers;

use App\Services\Minecraft\WorldScanner;
use App\Services\Minecraft\RegionScanner;
use Illuminate\Http\Request;
use App\Services\Minecraft\PlayerPositionReader;
use RuntimeException;
use App\Services\Minecraft\WorldMapRenderer;

class MapController extends Controller
{
    public function show(
        Request $request,
        WorldScanner $worldScanner,
        RegionScanner $regionScanner,
        WorldMapRenderer $worldMapRenderer,
        PlayerPositionReader $playerPositionReader
    )
    {
        $world = collect($worldScanner->scan())
            ->firstWhere('name', $request->query('world'));

        abort_if($world === null, 404, 'Welt nicht gefunden.');

        $statistics = $regionScanner->scan($world['path']);

        $heightmap = $worldMapRenderer->cached(
            $world['path'],
            'WORLD_SURFACE',
            $statistics
        );

        $surface = $worldMapRenderer->cached(
            $world['path'],
            'SURFACE',
            $statistics
        );

        $relief = $worldMapRenderer->cached(
            $world['path'],
            'RELIEF',
            $statistics
        );

        $mapData = $worldMapRenderer->cached($world['path'], 'MAP_DATA', $statistics);
        $imageMaps = [$heightmap, $surface, $relief];
        $maps = [...$imageMaps, $mapData];
        $pending = array_unique(array_merge(...array_column($maps, 'pending_files')));
        $dates = array_filter(array_column($imageMaps, 'last_rendered_at'));
        $mapStatus = [
            'pending' => count($pending),
            'cached' => count(array_unique(array_merge(...array_map(
                static fn ($map) => array_column($map['regions'], 'filename'), $imageMaps
            )))),
            'last_rendered_at' => $dates ? max($dates) : null,
            'errors' => array_sum(array_column($maps, 'error_count')),
        ];

        // Spielerposition unabhängig vom Karten-Cache lesen.
        try {
            $player = $playerPositionReader->read($world['path']);
        } catch (RuntimeException $exception) {
            $player = ['available' => false, 'message' => 'Spielerdaten konnten nicht gelesen werden.'];
        }

        $spawns = [
            'world' => $this->normalizeSpawn($player['world_spawn'] ?? null),
            'personal' => $this->normalizeSpawn($player['respawn'] ?? null),
        ];

        // Nur für die Anzeige benötigte Felder an den Browser übergeben.
        $player = array_intersect_key($player, array_flip([
            'available', 'message', 'position', 'block_position', 'rotation',
            'direction', 'dimension', 'is_overworld', 'last_modified', 'teleport_command',
        ]));

        return view('worlds.map', [
            'world' => $world,
            'statistics' => $statistics,
            'heightmap' => $heightmap,
            'surface' => $surface,
            'relief' => $relief,
            'mapStatus' => $mapStatus,
            'player' => $player,
            'spawns' => $spawns,
            'mapData' => $mapData,
        ]);
    }
    private function normalizeSpawn(mixed $spawn): ?array
    {
        if (!is_array($spawn) || !is_array($spawn['pos'] ?? null)
            || count($spawn['pos']) !== 3 || !is_string($spawn['dimension'] ?? null)) {
            return null;
        }
        $pos = $spawn['pos'];
        foreach ([0, 1, 2] as $i) {
            if (!isset($pos[$i]) || !is_int($pos[$i])) {
                return null;
            }
        }
        [$x, $y, $z] = $pos;
        $dimension = $spawn['dimension'];
        $overworld = $dimension === 'minecraft:overworld';
        return [
            'position' => compact('x', 'y', 'z'),
            'dimension' => $dimension,
            'is_overworld' => $overworld,
            'teleport_command' => $overworld
                ? sprintf('/tp @s %.1F %d %.1F', $x + 0.5, $y, $z + 0.5)
                : null,
        ];
    }

    public function update(Request $request, WorldScanner $worldScanner, WorldMapRenderer $worldMapRenderer)
    {
        $request->merge(['mode' => $request->input('action', $request->input('mode'))]);
        $validated = $request->validate([
            'world' => ['required', 'string'],
            'mode' => ['required', 'in:update,force'],
        ]);
        $world = collect($worldScanner->scan())->firstWhere('name', $validated['world']);
        abort_if($world === null, 404, 'Welt nicht gefunden.');

        // Rendering can take longer than PHP's default execution limit.
        set_time_limit(0);
        $rendered = 0;
        $cached = 0;
        $errors = 0;
        $details = [];
        $dataRendered = 0;
        $dataCached = 0;
        foreach (['WORLD_SURFACE', 'SURFACE', 'RELIEF', 'MAP_DATA'] as $type) {
            $result = $worldMapRenderer->render($world['path'], $type, $validated['mode'] === 'force');
            if ($type === 'MAP_DATA') {
                $dataRendered = $result['rendered_regions'];
                $dataCached = $result['cached_regions'];
            } else {
                $rendered += $result['rendered_regions'];
                $cached += $result['cached_regions'];
            }
            $errors += $result['error_count'];
            foreach ($result['errors'] as $error) {
                $details[] = $type . ' / ' . $error['region'] . ': ' . $error['message'];
            }
        }
        return redirect()->route('worlds.map', ['world' => $world['name']])
            ->with('map_update', compact('rendered', 'cached', 'errors', 'details', 'dataRendered', 'dataCached'));
    }
}
