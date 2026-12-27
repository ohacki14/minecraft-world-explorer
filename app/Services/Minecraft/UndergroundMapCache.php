<?php

namespace App\Services\Minecraft;

use RuntimeException;
use InvalidArgumentException;

/** On-demand cache for one region and one Y level. No world files are changed. */
class UndergroundMapCache
{
    private const RAW_BYTES = 524288;

    public function __construct(
        private readonly MapCacheService $cache,
        private readonly UndergroundMapRenderer $renderer,
    ) {}

    public function get(string $worldPath, string $regionPath, int $y, bool $force = false, string $dimension = DimensionResolver::OVERWORLD): array
    {
        $start = microtime(true);
        [$min, $max] = DimensionResolver::sliceRange($dimension);
        if ($y < $min || $y > $max) {
            throw new InvalidArgumentException("Y muss zwischen $min und $max liegen.");
        }
        $world = realpath($worldPath);
        $path = realpath($regionPath);
        if ($world === false || $path === false || !is_file($path)
            || !preg_match('/^r\.(-?\d+)\.(-?\d+)\.mca$/D', basename($path))) {
            throw new RuntimeException('Welt oder Regionsdatei ungültig.');
        }
        $this->cache->assertRegionDimension($world, $regionPath, $dimension);
        $base = pathinfo($path, PATHINFO_FILENAME);
        $directory = $this->cache->directory($world, 'UNDERGROUND', $dimension) . '/y_' . $y;
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Cache-Verzeichnis konnte nicht erstellt werden.');
        }
        $manifest = $directory . '/' . $base . '.json';
        $lock = fopen($manifest . '.lock', 'c');
        if ($lock === false) throw new RuntimeException('Cache-Sperre konnte nicht geöffnet werden.');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Cache-Sperre fehlgeschlagen.');
            $signature = $this->signature($path, $y);
            $entry = $force ? null : $this->inspect($manifest, $base, $signature);
            $hit = $entry !== null;
            if (!$hit) $entry = $this->generate($path, $manifest, $base, $signature, $y);
            $result = $entry['result'];
            $result['from_cache'] = $hit;
            $result['created_at'] = $entry['created_at'];
            $result['data_url'] = asset($this->cache->relativeDirectory($world, 'UNDERGROUND', $dimension) . '/y_' . $y . '/' . $entry['payload']);
            $result['dimension'] = $dimension;
            $result['cache_time'] = round(microtime(true) - $start, 4);
            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function signature(string $path, int $y): array
    {
        clearstatcache(true, $path);
        $size = @filesize($path);
        $mtime = @filemtime($path);
        if ($size === false || $mtime === false) throw new RuntimeException('Region nicht lesbar.');
        return [
            'format_version' => 1, 'y' => $y,
            'cache_version' => (int) config('minecraft.map.cache.version', 1),
            'renderer_version' => (int) config('minecraft.map.renderers.underground.version', 1),
            'palette_version' => (int) config('minecraft.map.palette.version', 1),
            'underground_palette_version' => (int) config('minecraft.map.renderers.underground.palette_version', 1),
            'size' => $size, 'modified' => $mtime,
        ];
    }

    private function inspect(string $manifest, string $base, array $signature): ?array
    {
        $json = @file_get_contents($manifest);
        $entry = $json === false ? null : json_decode($json, true);
        if (!is_array($entry) || ($entry['signature'] ?? null) !== $signature
            || !is_string($entry['created_at'] ?? null)
            || !is_string($entry['payload'] ?? null)
            || !preg_match('/^' . preg_quote($base, '/') . '\.([a-f0-9]{64})\.bin\.gz$/D', $entry['payload'], $m)
            || !is_array($entry['result']['palette'] ?? null)
            || !is_array($entry['result']['block_counts'] ?? null)
            || ($entry['result']['y'] ?? null) !== $signature['y']
            || ($entry['result']['format_version'] ?? null) !== 1
            || ($entry['result']['raw_bytes'] ?? null) !== self::RAW_BYTES
            || ($entry['result']['error_count'] ?? null) !== 0) return null;
        $file = dirname($manifest) . '/' . $entry['payload'];
        clearstatcache(true, $file);
        if (!is_file($file) || filesize($file) !== ($entry['result']['compressed_bytes'] ?? null)
            || @hash_file('sha256', $file) !== $m[1]) return null;
        return $entry;
    }

    private function generate(string $path, string $manifest, string $base, array $signature, int $y): array
    {
        $dir = dirname($manifest);
        $work = $dir . '/.work-' . bin2hex(random_bytes(12));
        if (!mkdir($work, 0755)) throw new RuntimeException('Arbeitsverzeichnis konnte nicht erstellt werden.');
        try {
            $result = $this->renderer->render($path, $work . '/data.bin.gz', $y);
            if (($result['error_count'] ?? -1) !== 0) {
                throw new RuntimeException('Untergrundrenderer: ' . ($result['errors'][0]['message'] ?? 'Fehler beim Rendern.'));
            }
            $gzip = file_get_contents($work . '/data.bin.gz');
            $raw = $gzip === false ? false : gzdecode($gzip, self::RAW_BYTES);
            if ($raw === false || strlen($raw) !== self::RAW_BYTES
                || ($result['format_version'] ?? null) !== 1 || ($result['y'] ?? null) !== $y
                || strlen($gzip) !== ($result['compressed_bytes'] ?? null)) {
                throw new RuntimeException('Ungültige Untergrund-Binärdaten.');
            }
            unset($result['output_path']);
            $hash = hash('sha256', $gzip);
            $payload = $base . '.' . $hash . '.bin.gz';
            $entry = ['signature' => $signature, 'created_at' => date(DATE_ATOM), 'payload' => $payload, 'result' => $result];
            $json = json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            if (file_put_contents($work . '/manifest', $json) !== strlen($json)) throw new RuntimeException('Metadaten unvollständig.');
            if ($signature !== $this->signature($path, $y)) throw new RuntimeException('Region wurde während der Berechnung verändert.');
            $target = $dir . '/' . $payload;
            if (!is_file($target) || @hash_file('sha256', $target) !== $hash) {
                if (!rename($work . '/data.bin.gz', $target)) throw new RuntimeException('Binärdatei konnte nicht veröffentlicht werden.');
            }
            // Publish manifest last; retain old payloads for existing browser tabs.
            if (!rename($work . '/manifest', $manifest)) throw new RuntimeException('Metadaten konnten nicht veröffentlicht werden.');
            return $entry;
        } finally {
            foreach (glob($work . '/*') ?: [] as $file) @unlink($file);
            @rmdir($work);
        }
    }
}
