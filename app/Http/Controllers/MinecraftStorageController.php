<?php
namespace App\Http\Controllers;

use App\Services\Minecraft\StorageInventory;
use App\Services\Minecraft\CacheCleanup;
use App\Services\Minecraft\DimensionResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class MinecraftStorageController extends Controller
{
    public function index(StorageInventory $inventory)
    {
        return response()->view('worlds.storage', ['inventory'=>$inventory->inspect()])->header('Cache-Control', 'no-store');
    }

    private function target(Request $request): array
    {
        $data = $request->validate(['world_id'=>['required','string','regex:/^[a-f0-9]{24}$/D'], 'type'=>['required',Rule::in([...CacheCleanup::TYPES,'all','obsolete'])], 'y'=>['nullable','integer','between:-64,319'], 'dimension'=>['sometimes','required','string',Rule::in(DimensionResolver::IDS)]]);
        return [$data['world_id'], $data['type'], isset($data['y']) ? (int)$data['y'] : null, $data['dimension'] ?? DimensionResolver::OVERWORLD];
    }

    public function preview(Request $request, CacheCleanup $cleanup)
    {
        $target = $this->target($request);
        try { $plan = $cleanup->inspect(...$target); }
        catch (RuntimeException $e) { return redirect()->route('worlds.storage')->with('cleanup_error', $e->getMessage()); }
        return response()->view('worlds.storage-confirm', ['plan'=>$plan])->header('Cache-Control','no-store');
    }

    public function destroy(Request $request, CacheCleanup $cleanup)
    {
        $target = $this->target($request);
        $request->validate(['confirm'=>'accepted']);
        try { $result = $cleanup->delete(...$target); }
        catch (RuntimeException $e) { return redirect()->route('worlds.storage')->with('cleanup_error', $e->getMessage()); }
        return redirect()->route('worlds.storage')->with('cleanup_result', $result);
    }
}
