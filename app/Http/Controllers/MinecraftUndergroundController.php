<?php

namespace App\Http\Controllers;

use App\Services\Minecraft\WorldScanner;
use App\Services\Minecraft\UndergroundMapCache;
use App\Services\Minecraft\DimensionResolver;
use App\Services\Minecraft\RegionScanner;
use App\Services\Minecraft\PlayerPositionReader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MinecraftUndergroundController extends Controller
{
    public function show(Request $request, WorldScanner $scanner, UndergroundMapCache $cache, DimensionResolver $dimensions)
    {
        $data = $request->validate([
            'world' => 'required|string',
            'region' => ['required','string','regex:/^r\.-?\d{1,6}\.-?\d{1,6}\.mca$/D'],
            'y' => 'required|integer|min:-64|max:319',
            'dimension' => ['sometimes', 'required', 'string', Rule::in([DimensionResolver::OVERWORLD, DimensionResolver::NETHER])],
        ]);
        $dimension = $data['dimension'] ?? DimensionResolver::OVERWORLD;
        [$min, $max] = DimensionResolver::sliceRange($dimension);
        if ((int) $data['y'] < $min || (int) $data['y'] > $max) {
            throw ValidationException::withMessages(['y' => "Y muss zwischen $min und $max liegen."]);
        }
        $world = collect($scanner->scan())->firstWhere('name', $data['world']);
        abort_if($world === null, 404, 'Welt nicht gefunden.');
        $resolved = $dimensions->resolve($world['path'], $dimension);
        abort_if($resolved === null, 404, 'Dimension nicht gefunden.');
        $path = $resolved['region_path'] . '/' . $data['region'];
        abort_unless(is_file($path), 404, 'Region nicht gefunden.');
        try {
            $result = $dimension === DimensionResolver::OVERWORLD
                ? $cache->get($world['path'], $path, (int) $data['y'])
                : $cache->get($world['path'], $path, (int) $data['y'], dimension: $dimension);
        } catch (RuntimeException $e) {
            report($e);
            return response()->json(['message'=>'Region konnte nicht berechnet werden. Bitte erneut versuchen.'], 503)->header('Cache-Control','no-store');
        }
        unset($result['output_path'], $result['errors']);
        return response()->json($result)->header('Cache-Control','no-store');
    }

    public function nether(Request $request, WorldScanner $scanner, DimensionResolver $dimensions, RegionScanner $regions, PlayerPositionReader $players)
    {
        $data = $request->validate(['world'=>'required|string', 'y'=>'nullable|integer|between:0,255']);
        $world = collect($scanner->scan())->firstWhere('name', $data['world']);
        abort_if($world === null, 404, 'Welt nicht gefunden.');
        abort_if($dimensions->resolve($world['path'], DimensionResolver::NETHER) === null, 404, 'Nether nicht gefunden.');
        $statistics = $regions->scan($world['path'], DimensionResolver::NETHER);
        $player = null;
        try {
            $position = $players->read($world['path']);
            if (($position['available'] ?? false) && in_array($position['dimension'] ?? null, ['minecraft:the_nether', -1, '-1'], true)) {
                $player = $position['block_position'] + ['projected'=>false];
            } elseif (($position['available'] ?? false) && ($position['is_overworld'] ?? false)) {
                // Only X/Z convert between dimensions. No Nether Y or portal is implied.
                $player = [
                    'x'=>(int) floor($position['block_position']['x'] / 8),
                    'y'=>null,
                    'z'=>(int) floor($position['block_position']['z'] / 8),
                    'projected'=>true,
                ];
            }
        } catch (\Exception $exception) {
            // The map still works when level.dat cannot provide a saved player position.
        }
        [$min, $max] = DimensionResolver::sliceRange(DimensionResolver::NETHER);
        $initialY = isset($data['y']) ? (int) $data['y'] : max($min, min($max, $player['y'] ?? 64));
        $mapRegions = array_map(static fn ($region) => array_intersect_key($region, array_flip(['region_x', 'region_z'])), $statistics['regions']);
        return response()->view('worlds.nether', compact('world', 'statistics', 'mapRegions', 'player', 'initialY', 'min', 'max'))->header('Cache-Control','no-store');
    }
}
