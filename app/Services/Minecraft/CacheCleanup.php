<?php

namespace App\Services\Minecraft;

use RuntimeException;
use FilesystemIterator;

/** Delete only recognized published cache files, never directories or locks. */
class CacheCleanup
{
    public const TYPES = ['world_surface', 'ocean_floor', 'motion_blocking', 'motion_blocking_no_leaves', 'surface', 'relief', 'map_data', 'underground'];

    public function __construct(private readonly StorageInventory $inventory) {}

    private function normalize(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }

    private function directory(string $path): bool
    {
        clearstatcache(true, $path);
        if (is_link($path)) throw new RuntimeException('Verknüpfungen werden nicht bearbeitet.');
        if (!file_exists($path)) return false;
        $real = realpath($path);
        if (!is_dir($path) || $real === false || $this->normalize($real) !== $this->normalize($path)) {
            throw new RuntimeException('Unsicherer Cache-Verzeichnispfad.');
        }
        return true;
    }

    public function inspect(string $id, string $type, ?int $y, string $dimension = DimensionResolver::OVERWORLD): array
    {
        if (!preg_match('/^[a-f0-9]{24}$/D', $id) || !in_array($type, [...self::TYPES, 'all', 'obsolete'], true)
            || !in_array($dimension, DimensionResolver::IDS, true)
            || ($y !== null && ($type !== 'underground' || $y < -64 || $y > 319))) {
            throw new RuntimeException('Ungültiges Bereinigungsziel.');
        }
        $world = collect($this->inventory->inspect()['worlds'])->firstWhere('id', $id);
        if (!$world) throw new RuntimeException('Welt-Datenbestand nicht gefunden.');
        $public = realpath(public_path());
        if ($public === false) throw new RuntimeException('Public-Verzeichnis nicht gefunden.');
        $root = $public . '/maps';
        $files = [];
        if ($this->directory($root) && $this->directory($root .= '/cache') && $this->directory($root .= '/' . $id)
            && ($dimension === DimensionResolver::OVERWORLD || $this->directory($root .= '/' . $dimension))) {
            foreach ($type === 'obsolete' ? ['map_data', 'underground'] : ($type === 'all' ? self::TYPES : [$type]) as $layer) {
                $dir = $root . '/' . $layer;
                if (!$this->directory($dir)) continue;
                if ($layer === 'underground') {
                    if ($y !== null) $this->scan($dir . '/y_' . $y, $layer, $files);
                    else foreach (new FilesystemIterator($dir) as $entry) {
                        if (preg_match('/^y_(-?\d+)$/D', $entry->getFilename(), $m) && (int)$m[1] >= -64 && (int)$m[1] <= 319 && $entry->getFilename() === 'y_' . (int)$m[1]) {
                            $type === 'obsolete' ? $this->scanObsolete($entry->getPathname(), $layer, $files) : $this->scan($entry->getPathname(), $layer, $files);
                        }
                    }
                } else if ($type === 'obsolete') $this->scanObsolete($dir, $layer, $files);
                else $this->scan($dir, $layer, $files);
            }
        }
        // Metadata first, so an interrupted cleanup does not advertise deleted data.
        uksort($files, static fn ($a, $b) => (int)!str_ends_with($a, '.json') <=> (int)!str_ends_with($b, '.json') ?: strcmp($a, $b));
        return ['name'=>$world['name'], 'id'=>$id, 'type'=>$type, 'y'=>$y, 'dimension'=>$dimension, 'files'=>$files, 'bytes'=>array_sum($files)];
    }

    private function scan(string $dir, string $layer, array &$files): void
    {
        if (!$this->directory($dir)) return;
        $suffix = in_array($layer, ['underground','map_data'], true) ? '(?:json|[a-f0-9]{64}\.bin\.gz)' : '(?:json|png)';
        foreach (new FilesystemIterator($dir) as $entry) {
            if (!preg_match('/^r\.-?\d+\.-?\d+\.' . $suffix . '$/D', $entry->getFilename())) continue;
            $path = $entry->getPathname();
            if ($entry->isLink() || !$entry->isFile() || $this->normalize(realpath($path) ?: '') !== $this->normalize($path)) throw new RuntimeException('Unsichere Cache-Datei.');
            $files[$path] = $entry->getSize();
        }
    }

    /** Only superseded immutable payloads with a valid current manifest. */
    private function scanObsolete(string $dir, string $layer, array &$files): void
    {
        if (!$this->directory($dir)) return;
        $current = [];
        foreach (new FilesystemIterator($dir) as $entry) {
            if (!preg_match('/^(r\.-?\d+\.-?\d+)\.json$/D', $entry->getFilename(), $m)) continue;
            $path = $entry->getPathname();
            if ($entry->isLink() || !$entry->isFile() || $this->normalize(realpath($path) ?: '') !== $this->normalize($path)) continue;
            $raw = @file_get_contents($path, false, null, 0, 4 * 1024 * 1024 + 1);
            $data = $raw !== false && strlen($raw) <= 4 * 1024 * 1024 ? json_decode($raw, true) : null;
            $payload = $data['payload'] ?? null;
            if (!is_string($payload) || !preg_match('/^'.preg_quote($m[1], '/').'\.([a-f0-9]{64})\.bin\.gz$/D', $payload, $hash)
                || !is_array($data['signature'] ?? null) || ($data['result']['error_count'] ?? null) !== 0) continue;
            $file = $dir . '/' . $payload;
            if (is_link($file) || !is_file($file) || $this->normalize(realpath($file) ?: '') !== $this->normalize($file)) continue;
            if (@hash_file('sha256', $file) !== $hash[1]) continue;
            $current[$m[1]] = $payload;
        }
        foreach (new FilesystemIterator($dir) as $entry) {
            if (!preg_match('/^(r\.-?\d+\.-?\d+)\.[a-f0-9]{64}\.bin\.gz$/D', $entry->getFilename(), $m)) continue;
            if (!isset($current[$m[1]]) || $current[$m[1]] === $entry->getFilename()) continue;
            $path = $entry->getPathname();
            if ($entry->isLink() || !$entry->isFile() || $this->normalize(realpath($path) ?: '') !== $this->normalize($path)) continue;
            $files[$path] = $entry->getSize();
        }
    }

    public function delete(string $id, string $type, ?int $y, string $dimension = DimensionResolver::OVERWORLD): array
    {
        $plan = $this->inspect($id, $type, $y, $dimension);
        $deleted = $bytes = 0;
        $failed = 0;
        foreach ($plan['files'] as $path => $size) {
            clearstatcache(true, $path);
            if (is_link($path) || !is_file($path) || $this->normalize(realpath($path) ?: '') !== $this->normalize($path)) { $failed++; continue; }
            $actual = @filesize($path);
            if ($actual === false || !@unlink($path)) { $failed++; continue; }
            $deleted++; $bytes += $actual;
        }
        return compact('deleted', 'bytes', 'failed');
    }
}
