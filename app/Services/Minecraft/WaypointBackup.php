<?php
namespace App\Services\Minecraft;

use Illuminate\Support\Facades\Validator;
use RuntimeException;
use ZipArchive;

class WaypointBackup
{
    private const LIMIT = 33554432;
    private const MAX_WORLDS = 500;
    private function root(): string { return storage_path('app/minecraft/waypoints'); }
    private function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
    public function worlds(WorldScanner $scanner, MapCacheService $cache): array
    {
        $out = [];
        foreach ($scanner->scan() as $world) $out[$cache->worldId($world['path'])] = $world['name'];
        return $out;
    }
    private function id(string $id): bool { return preg_match('/^[a-f0-9]{24}$/D', $id) === 1; }
    private function json(string $raw): array
    {
        $doc = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        $this->check(is_array($doc), 'Ungültiges JSON-Dokument.');
        return $doc;
    }
    private function encode(array $doc): string { return json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); }
    private function items(array $doc): array
    {
        $this->check(($doc['version'] ?? null) === 1 && is_array($doc['waypoints'] ?? null) && array_is_list($doc['waypoints']), 'Ungültige Wegpunktdatei.');
        $v = Validator::make($doc, [
            'waypoints'=>'present|array|max:5000', 'waypoints.*'=>'required|array:id,name,category,description,color,x,y,z',
            'waypoints.*.id'=>'required|uuid|distinct:ignore_case', 'waypoints.*.name'=>'required|string|max:80',
            'waypoints.*.category'=>'required|in:general,home,village,mine,find,portal', 'waypoints.*.description'=>'nullable|string|max:1000',
            'waypoints.*.color'=>'required|in:blue,purple,orange,white,yellow,cyan', 'waypoints.*.x'=>'required|integer|between:-30000000,30000000',
            'waypoints.*.z'=>'required|integer|between:-30000000,30000000', 'waypoints.*.y'=>'required|integer|between:-64,320',
        ]);
        $this->check(!$v->fails(), 'Ungültige Wegpunkte: '.$v->errors()->first());
        return $doc['waypoints'];
    }
    private function openZip(string $path, int $flags): ZipArchive
    {
        $this->check(class_exists(ZipArchive::class), 'PHP-ZIP-Erweiterung fehlt. Bitte extension=zip aktivieren.');
        $zip = new ZipArchive();
        $this->check($zip->open($path, $flags) === true, 'ZIP-Datei konnte nicht geöffnet werden.');
        return $zip;
    }
    private function lock(string $id, int $mode)
    {
        $this->check($this->id($id), 'Ungültige Welt-ID.');
        $root = $this->root();
        $this->check(!is_link($root), 'Wegpunktverzeichnis ist ein symbolischer Link.');
        if (!is_dir($root)) $this->check(@mkdir($root, 0755, true) || is_dir($root), 'Wegpunktverzeichnis fehlt.');
        $path = $root.'/'.$id.'.json';
        $this->check(!is_link($path) && !is_link($path.'.lock'), 'Symbolische Links werden nicht unterstützt.');
        $h = fopen($path.'.lock', 'c');
        $this->check($h !== false, 'Sperrdatei konnte nicht geöffnet werden.');
        if (!flock($h, $mode)) { fclose($h); throw new RuntimeException('Wegpunktsperre fehlgeschlagen.'); }
        return $h;
    }
    private function read(string $id): array
    {
        $path = $this->root().'/'.$id.'.json';
        if (!file_exists($path)) return [];
        $this->check(is_file($path) && !is_link($path) && filesize($path) <= self::LIMIT, 'Wegpunktdatei nicht lesbar oder zu groß.');
        $raw = file_get_contents($path);
        $this->check($raw !== false, 'Wegpunktdatei nicht lesbar.');
        return $this->items($this->json($raw));
    }
    public function export(string $path, array $worlds): void
    {
        $files = glob($this->root().'/*.json');
        $this->check($files !== false && count($files) <= self::MAX_WORLDS, 'Zu viele Wegpunktdateien oder Lesefehler.');
        $zip = $this->openZip($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $manifest = ['format'=>'minecraft-world-explorer-waypoints','version'=>1,'app_version'=>config('minecraft.version'),'created_at'=>date(DATE_ATOM),'worlds'=>[]];
        $total = 0;
        try {
            foreach ($files as $file) {
                $id = basename($file, '.json');
                $this->check($this->id($id), 'Unbekannte Wegpunktdatei: '.$id);
                $h = $this->lock($id, LOCK_SH);
                try { $items = $this->read($id); } finally { fclose($h); }
                $raw = $this->encode(['version'=>1,'waypoints'=>$items]);
                $total += strlen($raw);
                $this->check($total <= self::LIMIT - 1048576, 'Sicherung überschreitet das Größenlimit.');
                $this->check($zip->addFromString('waypoints/'.$id.'.json', $raw), 'ZIP-Schreibfehler.');
                $manifest['worlds'][] = ['id'=>$id,'name'=>$worlds[$id] ?? null,'count'=>count($items),'sha256'=>hash('sha256',$raw)];
            }
            $this->check($zip->addFromString('manifest.json', $this->encode($manifest)), 'Manifest konnte nicht geschrieben werden.');
        } finally { $closed = $zip->close(); }
        $this->check($closed, 'ZIP konnte nicht abgeschlossen werden.');
    }
    public function inspect(string $path): array
    {
        $zip = $this->openZip($path, ZipArchive::RDONLY);
        try {
            $this->check($zip->numFiles <= self::MAX_WORLDS + 1, 'Zu viele ZIP-Einträge.');
            $entries = []; $total = 0;
            for ($i=0; $i<$zip->numFiles; $i++) {
                $s = $zip->statIndex($i); $name = $s['name'] ?? '';
                $this->check(($name === 'manifest.json' || preg_match('~^waypoints/[a-f0-9]{24}\\.json$~D',$name)) && !isset($entries[$name]), 'Unzulässiger oder doppelter ZIP-Eintrag.');
                $total += $s['size']; $this->check($total <= self::LIMIT, 'Entpackte Sicherung ist zu groß.');
                $entries[$name] = $s['size'];
            }
            $this->check(isset($entries['manifest.json']) && $entries['manifest.json'] <= 1048576, 'Manifest fehlt oder ist zu groß.');
            $m = $this->json($zip->getFromName('manifest.json', 1048577));
            $this->check(($m['format'] ?? null)==='minecraft-world-explorer-waypoints' && ($m['version'] ?? null)===1 && is_array($m['worlds'] ?? null) && array_is_list($m['worlds']), 'Unbekanntes Sicherungsformat.');
            $data = [];
            foreach ($m['worlds'] as $w) {
                $id = $w['id'] ?? '';
                $this->check(is_string($id) && $this->id($id) && !isset($data[$id]), 'Ungültige oder doppelte Welt-ID.');
                $name = 'waypoints/'.$id.'.json';
                $this->check(isset($entries[$name]), 'Wegpunktdatei fehlt.');
                $raw = $zip->getFromName($name, $entries[$name]+1);
                $this->check(is_string($raw) && strlen($raw)===$entries[$name] && hash('sha256',$raw)===($w['sha256'] ?? null), 'Prüfsumme der Wegpunktdatei stimmt nicht.');
                $items = $this->items($this->json($raw));
                $this->check(count($items)===($w['count'] ?? null), 'Wegpunktanzahl stimmt nicht.');
                $data[$id] = ['name'=>is_string($w['name'] ?? null) ? $w['name'] : null,'items'=>$items];
            }
            $this->check(count($entries)===count($data)+1, 'Nicht referenzierte ZIP-Einträge.');
            return ['created_at'=>is_string($m['created_at'] ?? null)?$m['created_at']:'Unbekannt','app_version'=>is_string($m['app_version'] ?? null)?$m['app_version']:'Unbekannt','worlds'=>$data];
        } finally { $zip->close(); }
    }
    public function restore(array $data, array $mapping, array $worlds): array
    {
        $targets = [];
        foreach ($data['worlds'] as $id=>$entry) {
            $target = $mapping[$id] ?? null;
            $this->check(is_string($target) && ($target === $id || isset($worlds[$target])) && !isset($targets[$target]), 'Ungültige oder doppelte Zielwelt.');
            $targets[$target] = $entry['items'];
        }
        ksort($targets); $locks=[]; $plans=[]; $temps=[]; $added=0; $skipped=0; $done=0;
        try {
            foreach ($targets as $id=>$incoming) {
                $locks[]=$this->lock($id, LOCK_EX);
                $items=$this->read($id); $known=[]; $a=0; $s=0;
                foreach ($items as $item) $known[strtolower($item['id'])]=true;
                foreach ($incoming as $item) {
                    $key=strtolower($item['id']);
                    if (isset($known[$key])) { $s++; continue; }
                    $known[$key]=true; $items[]=$item; $a++;
                }
                $this->check(count($items)<=5000, 'Maximal 5000 Wegpunkte pro Zielwelt.');
                $plans[$id]=[$a,$s];
                if ($a) {
                    $raw=$this->encode(['version'=>1,'waypoints'=>$items]);
                    $tmp=tempnam($this->root(),'wp_');
                    $this->check($tmp!==false,'Temporäre Datei konnte nicht erstellt werden.');
                    $temps[$id]=$tmp;
                    $this->check(file_put_contents($tmp,$raw)===strlen($raw),'Wegpunkte konnten nicht vorbereitet werden.');
                }
            }
            foreach ($plans as $id=>[$a,$s]) {
                if ($a && !@rename($temps[$id],$this->root().'/'.$id.'.json')) throw new RuntimeException('Speicherfehler nach '.$done.' abgeschlossenen Welten; Import kann gefahrlos erneut ausgeführt werden.');
                $added+=$a; $skipped+=$s; $done++;
            }
            return compact('added','skipped','done');
        } finally {
            foreach ($temps as $tmp) if (is_file($tmp)) @unlink($tmp);
            foreach ($locks as $h) fclose($h);
        }
    }
}
