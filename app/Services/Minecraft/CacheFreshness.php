<?php
namespace App\Services\Minecraft;

/** Read-only comparison with the same signatures used by the renderers. */
class CacheFreshness
{
    public function __construct(private readonly MapCacheService $cache, private readonly UndergroundMapCache $underground) {}

    public function emptyCounts(): array
    {
        return ['current'=>0,'stale'=>0,'missing'=>0,'unknown'=>0];
    }

    public function inspect(string $dir, string $type, ?int $y, ?array $source): array
    {
        $counts = $this->emptyCounts();
        $regions = [];
        if ($source !== null) {
            foreach ($source['regions'] as $region) {
                $name = $region['filename'];
                if (preg_match('/^(r\.-?\d+\.-?\d+)\.mca$/D', $name, $m)) $regions[$m[1]] = $source['region_path'].'/'.$name;
            }
        }
        $files = [];
        if (is_dir($dir) && !is_link($dir)) {
            try {
                foreach (new \FilesystemIterator($dir) as $entry) {
                    if (preg_match('/^(r\.-?\d+\.-?\d+)\.(?:json|png|[a-f0-9]{64}\.bin\.gz)$/D', $entry->getFilename(), $m)) $files[$m[1]] = true;
                }
            } catch (\UnexpectedValueException) { return ['counts'=> $counts,'complete'=>false]; }
        } elseif (is_link($dir)) { return ['counts'=>$counts,'complete'=>false]; }
        foreach ($regions + $files as $base => $_) {
            $path = $regions[$base] ?? null;
            $state = !isset($files[$base]) ? 'missing' : $this->state($dir, $base, $type, $y, $path);
            $counts[$state]++;
        }
        return ['counts'=>$counts,'complete'=>$source !== null && ($source['error_count'] ?? 0) === 0 && ($source['invalid_entries'] ?? 0) === 0];
    }

    private function state(string $dir, string $base, string $type, ?int $y, ?string $path): string
    {
        $meta = $dir.'/'.$base.'.json';
        if ($path === null || is_link($path) || !is_file($path) || is_link($meta) || !is_file($meta)) return 'unknown';
        $raw = @file_get_contents($meta, false, null, 0, 4*1024*1024+1);
        $m = $raw !== false && strlen($raw) <= 4*1024*1024 ? json_decode($raw,true) : null;
        if (!is_array($m) || !is_array($m['signature'] ?? null) || !is_array($m['result'] ?? null) || ($m['result']['error_count'] ?? null) !== 0) return 'unknown';
        $binary = in_array($type,['map_data','underground'],true);
        $payload = $binary ? ($m['payload'] ?? null) : $base.'.png';
        if (!is_string($payload) || ($binary && !preg_match('/^'.preg_quote($base,'/').'\.([a-f0-9]{64})\.bin\.gz$/D',$payload,$hash))) return 'unknown';
        $file = $dir.'/'.$payload;
        clearstatcache(true,$file);
        $size = !is_link($file) && is_file($file) ? @filesize($file) : false;
        if ($size === false || $size <= 0) return 'unknown';
        if ($binary) {
            $expected = $type === 'map_data' ? ($m['compressed_size'] ?? null) : ($m['result']['compressed_bytes'] ?? null);
            if ($size !== $expected || @hash_file('sha256',$file) !== $hash[1] || ($m['result']['format_version'] ?? null) !== 1 || !is_array($m['result']['palette'] ?? null)) return 'unknown';
            if ($type === 'underground' && (($m['result']['y'] ?? null) !== $y || ($m['result']['raw_bytes'] ?? null) !== 524288)) return 'unknown';
            if ($type === 'map_data' && ($m['result']['file_size'] ?? null) !== 1048576) return 'unknown';
        }
        try {
            $signature = $type === 'underground' ? $this->underground->signature($path,$y) : $this->cache->signature($path,strtoupper($type));
            // Missing fields indicate an unsupported/incomplete manifest, not a proven stale entry.
            if (array_diff_key($signature,$m['signature'])) return 'unknown';
            return $signature === $m['signature'] ? 'current' : 'stale';
        } catch (\RuntimeException) { return 'unknown'; }
    }
}
