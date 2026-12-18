<?php

namespace App\Http\Controllers;

use App\Services\Minecraft\MapCacheService;
use App\Services\Minecraft\WorldScanner;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class MinecraftWaypointController extends Controller
{
    private function path(Request $request, WorldScanner $scanner, MapCacheService $cache): string
    {
        $name = $request->validate(['world' => 'required|string'])['world'];
        $world = collect($scanner->scan())->firstWhere('name', $name);
        abort_if($world === null, 404, 'Welt nicht gefunden.');
        return storage_path('app/minecraft/waypoints/' . $cache->worldId($world['path']) . '.json');
    }

    private function access(string $path, ?callable $change = null): array
    {
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true) && !is_dir(dirname($path))) {
            throw new RuntimeException('Wegpunktverzeichnis konnte nicht erstellt werden.');
        }
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) throw new RuntimeException('Wegpunktsperre konnte nicht geöffnet werden.');
        $tmp = null;
        try {
            if (!flock($lock, $change ? LOCK_EX : LOCK_SH)) throw new RuntimeException('Wegpunktsperre fehlgeschlagen.');
            clearstatcache(true, $path);
            $items = [];
            if (is_file($path)) {
                $raw = file_get_contents($path);
                if ($raw === false) throw new RuntimeException('Wegpunkte konnten nicht gelesen werden.');
                $doc = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($doc['version'] ?? null) !== 1 || !is_array($doc['waypoints'] ?? null) || !array_is_list($doc['waypoints'])) {
                    throw new RuntimeException('Ungültige Wegpunktdatei.');
                }
                $items = $doc['waypoints'];
            }
            if ($change) {
                $items = $change($items);
                $json = json_encode(['version'=>1, 'waypoints'=>array_values($items)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $tmp = tempnam(dirname($path), 'wp_');
                if ($tmp === false || file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) {
                    throw new RuntimeException('Wegpunkte konnten nicht gespeichert werden.');
                }
                $tmp = null;
            }
            return array_values($items);
        } finally {
            if (is_string($tmp) && is_file($tmp)) unlink($tmp);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function index(Request $request, WorldScanner $scanner, MapCacheService $cache)
    {
        return response()->json(['waypoints' => $this->access($this->path($request, $scanner, $cache))])->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, WorldScanner $scanner, MapCacheService $cache)
    {
        $path = $this->path($request, $scanner, $cache);
        $data = $request->validate([
            'id' => 'nullable|uuid', 'name' => 'required|string|max:80',
            'category' => 'required|in:general,home,village,mine,find,portal',
            'description' => 'nullable|string|max:1000', 'color' => 'required|in:blue,purple,orange,white,yellow,cyan',
            'x' => 'required|integer|between:-30000000,30000000', 'z' => 'required|integer|between:-30000000,30000000',
            'y' => 'required|integer|between:-64,320',
        ]);
        $items = $this->access($path, function (array $items) use ($data) {
            $id = $data['id'] ?? null;
            $item = ['id'=>$id ?? (string) Str::uuid(), 'name'=>$data['name'], 'category'=>$data['category'], 'description'=>$data['description'] ?? '', 'color'=>$data['color'], 'x'=>(int)$data['x'], 'y'=>(int)$data['y'], 'z'=>(int)$data['z']];
            if ($id !== null) {
                foreach ($items as $i => $old) {
                    if ($old['id'] === $id) { $items[$i] = $item; return $items; }
                }
                abort(404, 'Wegpunkt nicht gefunden.');
            }
            abort_if(count($items) >= 5000, 422, 'Maximal 5000 Wegpunkte pro Welt.');
            $items[] = $item;
            return $items;
        });
        return response()->json(['waypoints'=>$items]);
    }

    public function import(Request $request, WorldScanner $scanner, MapCacheService $cache)
    {
        $path = $this->path($request, $scanner, $cache);
        $data = $request->validate([
            'version' => 'required|integer|in:1',
            'waypoints' => 'present|array|max:5000',
            'waypoints.*' => 'required|array:id,name,category,description,color,x,y,z',
            'waypoints.*.id' => 'required|uuid|distinct:ignore_case',
            'waypoints.*.name' => 'required|string|max:80',
            'waypoints.*.category' => 'required|in:general,home,village,mine,find,portal',
            'waypoints.*.description' => 'nullable|string|max:1000',
            'waypoints.*.color' => 'required|in:blue,purple,orange,white,yellow,cyan',
            'waypoints.*.x' => 'required|integer|between:-30000000,30000000',
            'waypoints.*.z' => 'required|integer|between:-30000000,30000000',
            'waypoints.*.y' => 'required|integer|between:-64,320',
        ]);
        abort_unless(array_is_list($data['waypoints']), 422, 'Wegpunkte müssen eine JSON-Liste sein.');
        $added = 0;
        $skipped = 0;
        $items = $this->access($path, function (array $items) use ($data, &$added, &$skipped) {
            $known = [];
            foreach ($items as $item) $known[strtolower($item['id'])] = true;
            foreach ($data['waypoints'] as $entry) {
                $id = strtolower($entry['id']);
                if (isset($known[$id])) { $skipped++; continue; }
                $items[] = [
                    'id' => $id, 'name' => $entry['name'], 'category' => $entry['category'],
                    'description' => $entry['description'] ?? '', 'color' => $entry['color'],
                    'x' => (int) $entry['x'], 'y' => (int) $entry['y'], 'z' => (int) $entry['z'],
                ];
                $known[$id] = true;
                $added++;
            }
            abort_if(count($items) > 5000, 422, 'Import abgebrochen: maximal 5000 Wegpunkte pro Welt.');
            return $items;
        });
        return response()->json(['waypoints' => $items, 'added' => $added, 'skipped' => $skipped]);
    }

    public function destroy(Request $request, WorldScanner $scanner, MapCacheService $cache)
    {
        $path = $this->path($request, $scanner, $cache);
        $id = $request->validate(['id'=>'required|uuid'])['id'];
        return response()->json(['waypoints'=>$this->access($path, fn(array $items) => array_values(array_filter($items, fn($item) => $item['id'] !== $id)))]);
    }
}
