<?php

namespace App\Http\Controllers;

use App\Services\Minecraft\WorldScanner;
use App\Services\Minecraft\UndergroundMapCache;
use Illuminate\Http\Request;
use RuntimeException;

class MinecraftUndergroundController extends Controller
{
    public function show(Request $request, WorldScanner $scanner, UndergroundMapCache $cache)
    {
        $data = $request->validate([
            'world' => 'required|string',
            'region' => ['required','string','regex:/^r\.-?\d{1,6}\.-?\d{1,6}\.mca$/D'],
            'y' => 'required|integer|min:-64|max:319',
        ]);
        $world = collect($scanner->scan())->firstWhere('name', $data['world']);
        abort_if($world === null, 404, 'Welt nicht gefunden.');
        $dir = $world['path'] . '/dimensions/minecraft/overworld/region';
        if (!is_dir($dir)) $dir = $world['path'] . '/region';
        $path = $dir . '/' . $data['region'];
        abort_unless(is_file($path), 404, 'Region nicht gefunden.');
        try {
            $result = $cache->get($world['path'], $path, (int) $data['y']);
        } catch (RuntimeException $e) {
            report($e);
            return response()->json(['message'=>'Region konnte nicht berechnet werden. Bitte erneut versuchen.'], 503)->header('Cache-Control','no-store');
        }
        unset($result['output_path'], $result['errors']);
        return response()->json($result)->header('Cache-Control','no-store');
    }
}
