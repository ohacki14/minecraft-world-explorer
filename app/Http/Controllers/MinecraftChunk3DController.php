<?php

namespace App\Http\Controllers;

use App\Services\Minecraft\{WorldScanner, PlayerPositionReader, RegionReader, ChunkReader, ChunkVolumeReader, DimensionResolver};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class MinecraftChunk3DController extends Controller
{
    public function show(Request $request, WorldScanner $scanner, PlayerPositionReader $player, DimensionResolver $dimensions, RegionReader $regions)
    {
        $data = $request->validate([
            'world' => 'nullable|string|max:255',
            'cx' => 'nullable|required_with:cz|integer|min:-1875000|max:1875000',
            'cz' => 'nullable|required_with:cx|integer|min:-1875000|max:1875000',
            'dimension' => ['sometimes','required','string',Rule::in([DimensionResolver::OVERWORLD,DimensionResolver::NETHER])],
            'size' => ['sometimes','required','integer',Rule::in([1,3,5,7])],
            'y' => 'nullable|integer|between:-64,319',
        ]);
        $worlds = $scanner->scan();
        $world = isset($data['world'])
            ? collect($worlds)->firstWhere('name', $data['world'])
            : ($worlds[0] ?? null);
        abort_if($world === null, 404, 'Welt nicht gefunden.');
        $dimension = $data['dimension'] ?? DimensionResolver::OVERWORLD;
        $resolved = $dimensions->resolve($world['path'],$dimension);
        abort_if($resolved === null,404,'Dimension nicht gefunden.');
        [$minY,$maxY] = DimensionResolver::sliceRange($dimension);
        if (isset($data['y']) && ((int) $data['y'] < $minY || (int) $data['y'] > $maxY)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['y' => "Y muss zwischen $minY und $maxY liegen."]);
        }
        $areaSize = (int) ($data['size'] ?? 3);
        $cx = $data['cx'] ?? null;
        $cz = $data['cz'] ?? null;
        $fromPlayer = false;
        $playerPosition = null;
        try {
            $position = $player->read($world['path']);
            $matches = $dimension === DimensionResolver::OVERWORLD
                ? ($position['is_overworld'] ?? false)
                : in_array($position['dimension'] ?? null,['minecraft:the_nether',-1,'-1'],true);
            if (($position['available'] ?? false) && $matches) {
                $playerPosition = $position['position'];
            }
        } catch (\Exception $e) {
            // The viewer also works when no readable player data is saved.
        }
        if ($cx === null && $cz === null && $playerPosition !== null) {
            $cx = (int) floor($playerPosition['x'] / 16);
            $cz = (int) floor($playerPosition['z'] / 16);
            $fromPlayer = true;
        }
        $fallback = false;
        if ($cx === null && $cz === null) {
            foreach (glob($resolved['region_path'].'/r.*.mca') ?: [] as $path) {
                if (!$dimensions->matchesRegionPath($world['path'],$path,$dimension)) continue;
                try { $entry = $regions->read($path)['chunks'][0] ?? null; }
                catch (RuntimeException $e) { continue; }
                if ($entry !== null) {
                    $cx = $entry['chunk_x']; $cz = $entry['chunk_z']; $fallback = true; break;
                }
            }
        }
        $cx ??= 0;
        $cz ??= 0;
        $initialTop = $dimension === DimensionResolver::NETHER ? max(80,min($maxY,(int)floor(($playerPosition['y'] ?? 64)+12))) : $maxY;
        if (isset($data['y'])) {
            $initialTop = min($maxY, (int) $data['y'] + 12);
        }
        return view('worlds.chunk-3d', compact('worlds','world','cx','cz','fromPlayer','fallback','dimension','resolved','areaSize','minY','maxY','initialTop','playerPosition'));
    }

    public function data(Request $request, WorldScanner $scanner, RegionReader $regions, ChunkReader $chunks, ChunkVolumeReader $volume, DimensionResolver $dimensions)
    {
        $input = $request->validate([
            'world' => 'required|string|max:255',
            'cx' => 'required|integer|min:-1875000|max:1875000',
            'cz' => 'required|integer|min:-1875000|max:1875000',
            'dimension' => ['sometimes','required','string',Rule::in([DimensionResolver::OVERWORLD,DimensionResolver::NETHER])],
        ]);
        $world = collect($scanner->scan())->firstWhere('name', $input['world']);
        if (!$world) return response()->json(['message' => 'Welt nicht gefunden.'], 404);
        $cx = (int) $input['cx'];
        $cz = (int) $input['cz'];
        $dimension = $input['dimension'] ?? DimensionResolver::OVERWORLD;
        $resolved = $dimensions->resolve($world['path'],$dimension);
        if ($resolved === null) return response()->json(['message'=>'Dimension nicht gespeichert.'],404);
        $path = $resolved['region_path'].'/r.'.(int) floor($cx / 32).'.'.(int) floor($cz / 32).'.mca';
        if (!$dimensions->matchesRegionPath($world['path'],$path,$dimension)) return response()->json(['message' => 'Region nicht gespeichert.'], 404);
        try {
            $region = $regions->read($path);
            $entry = collect($region['chunks'])->first(fn ($entry) => $entry['chunk_x'] === $cx && $entry['chunk_z'] === $cz);
            if (!$entry) return response()->json(['message' => 'Chunk nicht gespeichert.'], 404);
            $data = $volume->decode($chunks->read($path, $entry),$dimension);
        } catch (RuntimeException $e) {
            report($e);
            return response()->json(['message' => 'Chunk nicht vollstaendig oder nicht lesbar. Bitte einen anderen Chunk waehlen oder Minecraft speichern.'], 422);
        }
        return response()->json($data)->header('Cache-Control', 'no-store');
    }
}
