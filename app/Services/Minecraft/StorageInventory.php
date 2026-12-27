<?php

namespace App\Services\Minecraft;

use FilesystemIterator;
use RuntimeException;

/** Read-only inventory. Never follows symbolic links or modifies world/cache files. */
class StorageInventory
{
    private array $warnings = [];

    public function __construct(private readonly WorldScanner $scanner, private readonly MapCacheService $cache, private readonly RegionScanner $regionScanner, private readonly CacheFreshness $freshness, private readonly DimensionResolver $dimensions) {}

    public function inspect(): array
    {
        $this->warnings = [];
        $cacheRoot = public_path('maps/cache');
        $waypointRoot = storage_path('app/minecraft/waypoints');
        $worlds = [];
        $known = [];
        foreach ($this->scanner->scan() as $world) {
            try {
                $id = $this->cache->worldId($world['path']);
                $known[$id] = true;
                $worlds[] = $this->world($id, $world['name'], $world['path'], $cacheRoot, $waypointRoot);
            } catch (RuntimeException $e) {
                $this->warnings[] = $world['name'] . ': ' . $e->getMessage();
            }
        }
        // Also show data from moved/deleted worlds; never silently discard it.
        $orphans = [];
        foreach ($this->entries($cacheRoot) as $entry) {
            if ($entry->isDir() && preg_match('/^[a-f0-9]{24}$/D', $entry->getFilename())) $orphans[$entry->getFilename()] = true;
        }
        foreach ($this->entries($waypointRoot) as $entry) {
            if ($entry->isFile() && preg_match('/^([a-f0-9]{24})\.json(?:\.lock)?$/D', $entry->getFilename(), $m)) $orphans[$m[1]] = true;
        }
        foreach (array_diff_key($orphans, $known) as $id => $_) {
            $worlds[] = $this->world($id, 'Nicht zugeordnete Welt', null, $cacheRoot, $waypointRoot);
        }
        $totals = ['world_bytes'=>0, 'cache_bytes'=>0, 'cache_files'=>0, 'waypoint_bytes'=>0, 'waypoint_count'=>0, 'unknown_waypoint_counts'=>0] + $this->emptyTiming();
        foreach ($worlds as $world) {
            foreach ($this->emptyTiming() as $key => $_) $totals[$key] += $world['cache'][$key];
            $totals['world_bytes'] += $world['source']['bytes'];
            $totals['cache_bytes'] += $world['cache']['bytes'];
            $totals['cache_files'] += $world['cache']['files'];
            $totals['waypoint_bytes'] += $world['waypoints']['bytes'];
            $totals['waypoint_count'] += $world['waypoints']['count'] ?? 0;
            $totals['unknown_waypoint_counts'] += (int) ($world['waypoints']['count'] === null);
        }
        return ['worlds'=>$worlds, 'totals'=>$totals, 'paths'=>['saves'=>config('minecraft.saves_path'), 'cache'=>$cacheRoot, 'waypoints'=>$waypointRoot], 'warnings'=>$this->warnings];
    }

    private function world(string $id, string $name, ?string $path, string $cacheRoot, string $waypointRoot): array
    {
        $directory = $cacheRoot . '/' . $id;
        $cache = ['bytes'=>0,'files'=>0] + $this->emptyTiming();
        $dimensions = [];
        foreach (DimensionResolver::IDS as $dimension) {
            if ($dimension !== DimensionResolver::OVERWORLD && is_link($directory)) continue;
            $dir = $directory . ($dimension === DimensionResolver::OVERWORLD ? '' : '/' . $dimension);
            $available = $path !== null && $this->dimensions->resolve($path, $dimension) !== null;
            if ($dimension !== DimensionResolver::OVERWORLD && !$available && !is_dir($dir) && !is_link($dir)) continue;
            $source = null;
            if ($available) {
                try { $source = $this->regionScanner->scan($path, $dimension); }
                catch (RuntimeException $e) { $this->warnings[] = $name . ' / ' . $dimension . ': ' . $e->getMessage(); }
            }
            $data = $this->dimensionInventory($dir, $source, $dimension === DimensionResolver::OVERWORLD);
            $dimensions[$dimension] = $data;
            foreach ($cache as $field => $_) $cache[$field] += $data['cache'][$field];
        }
        $overworld = $dimensions[DimensionResolver::OVERWORLD];
        return ['id'=>$id,'name'=>$name,'path'=>$path,'source'=>$path === null ? ['bytes'=>0,'files'=>0] : $this->size($path), 'cache'=>$cache,'layers'=>$overworld['layers'],'levels'=>$overworld['levels'],'dimensions'=>$dimensions,'waypoints'=>$this->waypoints($waypointRoot . '/' . $id . '.json')];
    }

    private function dimensionInventory(string $directory, ?array $source, bool $overworld): array
    {
        $cache = ['bytes'=>0,'files'=>0];
        $layers = [];
        if (is_link($directory)) {
            $this->warnings[] = 'Cache-Verknüpfung übersprungen: ' . $directory;
            return ['cache'=>$cache + $this->emptyTiming(),'layers'=>[],'levels'=>[]];
        }
        foreach ($this->entries($directory) as $entry) {
            if ($overworld && $entry->isDir() && in_array($entry->getFilename(), [DimensionResolver::NETHER, DimensionResolver::END], true)) continue;
            $stat = $entry->isDir() ? $this->size($entry->getPathname()) : $this->file($entry->getPathname());
            $key = $entry->isDir() ? $entry->getFilename() : '(Dateien im Hauptordner)';
            $layers[$key] ??= ['bytes'=>0,'files'=>0];
            foreach (['bytes','files'] as $field) { $layers[$key][$field] += $stat[$field]; $cache[$field] += $stat[$field]; }
        }
        $levels = [];
        foreach (["world_surface","surface","relief","map_data"] as $type) $layers[$type] ??= ["bytes"=>0,"files"=>0];
        $timing = $this->emptyTiming();
        foreach ($layers as $type => &$stat) {
            $stat += $this->emptyTiming();
            if (in_array($type, ['world_surface','surface','relief','map_data'], true)) {
                $stat = array_replace($stat, $this->renderTiming($directory . '/' . $type, $type));
                $stat['freshness'] = $this->freshness->inspect($directory . '/' . $type, $type, null, $source);
            }
        }
        unset($stat);
        foreach ($this->entries($directory . '/underground') as $entry) {
            if (!$entry->isDir() || !preg_match('/^y_(-?\d+)$/D', $entry->getFilename(), $m)) continue;
            $y = (int) $m[1];
            if ($y < -64 || $y > 319 || $entry->getFilename() !== 'y_' . $y) continue;
            $stat = $this->size($entry->getPathname());
            if ($stat['files'] > 0) {
                $levels[$y] = $stat + $this->renderTiming($entry->getPathname(), 'underground', $y);
                $levels[$y]['freshness'] = $this->freshness->inspect($entry->getPathname(), 'underground', $y, $source);
                $layers['underground']['freshness'] ??= ['counts'=>$this->freshness->emptyCounts(),'complete'=>true];
                foreach ($levels[$y]['freshness']['counts'] as $key => $count) $layers['underground']['freshness']['counts'][$key] += $count;
                $layers['underground']['freshness']['complete'] = $layers['underground']['freshness']['complete'] && $levels[$y]['freshness']['complete'];
                foreach ($this->emptyTiming() as $key => $_) $layers['underground'][$key] += $levels[$y][$key];
            }
        }
        foreach ($layers as $stat) {
            foreach ($timing as $key => $_) $timing[$key] += $stat[$key];
        }
        $cache += $timing;
        ksort($levels, SORT_NUMERIC); ksort($layers);
        return ['cache'=>$cache,'layers'=>$layers,'levels'=>$levels];
    }

    private function emptyTiming(): array
    {
        return ['render_seconds'=>0.0, 'timed_regions'=>0, 'untimed_regions'=>0];
    }

    /** Sum published region manifests only; not a historical benchmark or source freshness check. */
    private function renderTiming(string $directory, string $type, ?int $y = null): array
    {
        $timing = $this->emptyTiming();
        foreach ($this->entries($directory) as $entry) {
            if (!$entry->isFile() || !preg_match('/^(r\.-?\d+\.-?\d+)\.json$/D', $entry->getFilename(), $m)) continue;
            $raw = @file_get_contents($entry->getPathname(), false, null, 0, 4 * 1024 * 1024 + 1);
            $manifest = $raw !== false && strlen($raw) <= 4 * 1024 * 1024 ? json_decode($raw, true) : null;
            $result = $manifest['result'] ?? null;
            if (!is_array($result) || !is_array($manifest['signature'] ?? null) || ($result['error_count'] ?? null) !== 0) {
                $timing['untimed_regions']++;
                continue;
            }
            $base = $m[1];
            if ($type === 'map_data' || $type === 'underground') {
                $payload = $manifest['payload'] ?? null;
                if (!is_string($payload) || !preg_match('/^' . preg_quote($base, '/') . '\.[a-f0-9]{64}\.bin\.gz$/D', $payload)) {
                    $timing['untimed_regions']++;
                    continue;
                }
                $expected = $type === 'map_data' ? ($manifest['compressed_size'] ?? null) : ($result['compressed_bytes'] ?? null);
                if ($type === 'underground' && ($result['y'] ?? null) !== $y) {
                    $timing['untimed_regions']++;
                    continue;
                }
            } else {
                $payload = $base . '.png';
                $expected = null;
            }
            $file = $directory . '/' . $payload;
            clearstatcache(true, $file);
            $bytes = !is_link($file) && is_file($file) ? @filesize($file) : false;
            $seconds = $result['render_time'] ?? null;
            if ($bytes === false || $bytes <= 0 || (in_array($type, ['map_data','underground'], true) && $bytes !== $expected)
                || (!is_int($seconds) && !is_float($seconds)) || !is_finite((float) $seconds) || $seconds < 0) {
                $timing['untimed_regions']++;
                continue;
            }
            $timing['render_seconds'] += $seconds;
            $timing['timed_regions']++;
        }
        return $timing;
    }

    private function entries(string $path): iterable
    {
        if (is_link($path)) { $this->warnings[] = 'Verknüpfung übersprungen: ' . $path; return; }
        if (!is_dir($path)) return;
        try {
            foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
                if ($entry->isLink()) { $this->warnings[] = 'Verknüpfung übersprungen: ' . $entry->getPathname(); continue; }
                yield $entry;
            }
        } catch (\UnexpectedValueException $e) { $this->warnings[] = 'Verzeichnis nicht vollständig lesbar: ' . $path; }
    }

    private function size(string $path): array
    {
        $result = ['bytes'=>0,'files'=>0];
        foreach ($this->entries($path) as $entry) {
            $stat = $entry->isDir() ? $this->size($entry->getPathname()) : $this->file($entry->getPathname());
            $result['bytes'] += $stat['bytes']; $result['files'] += $stat['files'];
        }
        return $result;
    }

    private function file(string $path): array
    {
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path)) return ['bytes'=>0,'files'=>0];
        $bytes = @filesize($path);
        if ($bytes === false) { $this->warnings[] = 'Dateigröße nicht lesbar: ' . $path; return ['bytes'=>0,'files'=>0]; }
        return ['bytes'=>$bytes,'files'=>1];
    }

    private function waypoints(string $path): array
    {
        if (is_link(dirname($path)) || is_link($path)) { $this->warnings[] = 'Wegpunkt-Verknüpfung übersprungen: ' . $path; return ['bytes'=>0,'count'=>null]; }
        if (!is_file($path)) return ['bytes'=>0,'count'=>0];
        $bytes = $this->file($path)['bytes'];
        // The existing writer publishes by atomic rename; read the published snapshot only.
        $raw = $bytes <= 32 * 1024 * 1024 ? @file_get_contents($path, false, null, 0, 32 * 1024 * 1024 + 1) : false;
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data) || ($data['version'] ?? null) !== 1 || !is_array($data['waypoints'] ?? null) || !array_is_list($data['waypoints'])) {
            $this->warnings[] = 'Wegpunktdatei nicht auswertbar: ' . $path;
            return ['bytes'=>$bytes,'count'=>null];
        }
        return ['bytes'=>strlen($raw),'count'=>count($data['waypoints'])];
    }
}
