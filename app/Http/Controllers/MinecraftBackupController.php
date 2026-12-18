<?php
namespace App\Http\Controllers;

use App\Services\Minecraft\WaypointBackup;
use App\Services\Minecraft\WorldScanner;
use App\Services\Minecraft\MapCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MinecraftBackupController extends Controller
{
    public function download(WaypointBackup $backup, WorldScanner $scanner, MapCacheService $cache)
    {
        $path = null;
        try {
            $path = tempnam(storage_path('app'), 'mwe_backup_');
            if ($path === false) throw new RuntimeException('Temporäre Sicherungsdatei konnte nicht erstellt werden.');
            $backup->export($path, $backup->worlds($scanner,$cache));
            return response()->download($path, 'minecraft-waypoints-'.now()->format('Y-m-d_H-i-s').'.zip', ['Content-Type'=>'application/zip','Cache-Control'=>'no-store'])->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            if (is_string($path) && is_file($path)) @unlink($path);
            return $this->error($e);
        }
    }
    private function error(Throwable $e)
    {
        if (!$e instanceof RuntimeException) report($e);
        return redirect()->route('worlds.storage')->with('backup_error', $e instanceof RuntimeException ? $e->getMessage() : 'Sicherung konnte nicht verarbeitet werden. Bitte ZIP-Datei und Laravel-Protokoll prüfen.');
    }
    private function upload(Request $request): string
    {
        $request->validate(['backup'=>'required|file|max:32768']);
        $path = $request->file('backup')->getRealPath();
        if ($path === false) throw new RuntimeException('Upload nicht lesbar.');
        return $path;
    }
    public function preview(Request $request, WaypointBackup $backup, WorldScanner $scanner, MapCacheService $cache)
    {
        $path=$this->upload($request);
        try {
            $data=$backup->inspect($path);
            $worlds=$backup->worlds($scanner,$cache);
            $token=Str::random(48);
            $request->session()->put('waypoint_backup_preview', ['token'=>$token,'hash'=>hash_file('sha256',$path),'expires'=>time()+1800]);
            return response()->view('worlds.backup-preview', compact('data','worlds','token'))->header('Cache-Control','no-store');
        } catch (Throwable $e) { return $this->error($e); }
    }
    public function restore(Request $request, WaypointBackup $backup, WorldScanner $scanner, MapCacheService $cache)
    {
        $path=$this->upload($request);
        $input=$request->validate(['token'=>'required|string','confirm'=>'accepted','mapping'=>'sometimes|array|max:500','mapping.*'=>'required|string|regex:/^[a-f0-9]{24}$/D']);
        try {
            $preview=$request->session()->get('waypoint_backup_preview');
            if (!is_array($preview) || $preview['expires']<time() || !hash_equals($preview['token'],$input['token']) || !hash_equals($preview['hash'],hash_file('sha256',$path))) throw new RuntimeException('Vorschau abgelaufen oder andere ZIP-Datei ausgewählt. Bitte erneut prüfen.');
            $data=$backup->inspect($path);
            $result=$backup->restore($data,$input['mapping'] ?? [],$backup->worlds($scanner,$cache));
            $request->session()->forget('waypoint_backup_preview');
            return redirect()->route('worlds.storage')->with('backup_result',$result);
        } catch (Throwable $e) { return $this->error($e); }
    }
}
