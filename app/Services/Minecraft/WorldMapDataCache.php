<?php

namespace App\Services\Minecraft;

use RuntimeException;

/** Stores immutable compressed payloads; the manifest is the commit point. */
class WorldMapDataCache
{
    private const SIZE = 1048576;

    public function __construct(
        private readonly RegionScanner $regionScanner,
        private readonly MapCacheService $cache,
        private readonly RegionMapDataRenderer $renderer
    ) {}

    public function run(string $worldPath, bool $force = false, bool $cacheOnly = false, ?array $statistics = null): array
    {
        $start = microtime(true);
        $statistics ??= $this->regionScanner->scan($worldPath);
        if (($statistics['dimension'] ?? DimensionResolver::OVERWORLD) !== DimensionResolver::OVERWORLD) {
            throw new RuntimeException('Kartencache unterstützt derzeit nur die Oberwelt.');
        }
        $directory = $this->cache->directory($worldPath, 'MAP_DATA');
        $regions = $errors = $pending = [];
        $rendered = $cached = $missing = $stale = 0;
        $lastRenderedAt = null;

        foreach ($statistics['regions'] as $region) {
            $filename = $region['filename'];
            $path = $statistics['region_path'] . '/' . $filename;
            $base = pathinfo($filename, PATHINFO_FILENAME);
            $manifestPath = $directory . '/' . $base . '.json';
            try {
                $this->cache->assertRegionDimension($worldPath, $path);
                $signature = $this->cache->signature($path, 'MAP_DATA');
                $entry = $this->inspect($manifestPath, $base);
                $current = $entry !== null && ($entry['signature'] ?? null) === $signature;
                if ($cacheOnly || (!$force && $current)) {
                    if ($entry === null) {
                        $missing++;
                        $pending[] = $filename;
                        continue;
                    }
                    $cached++;
                    if (!$current) {
                        $stale++;
                        $pending[] = $filename;
                    }
                } else {
                    $entry = $this->generate($path, $directory, $base, $signature);
                    $rendered++;
                    $current = true;
                }
                $date = $entry['created_at'];
                if ($lastRenderedAt === null || $date > $lastRenderedAt) $lastRenderedAt = $date;
                $result = $entry['result'];
                $regions[] = [
                    'filename' => $filename,
                    'region_x' => $region['region_x'],
                    'region_z' => $region['region_z'],
                    'data_url' => asset($this->cache->relativeDirectory($worldPath, 'MAP_DATA') . '/' . $entry['payload']),
                    'palette' => $result['palette'],
                    'biome_counts' => $result['biome_counts'] ?? [],
                    'missing_biomes' => $result['missing_biomes'] ?? 0,
                    'current' => $current,
                ];
            } catch (RuntimeException $exception) {
                $pending[] = $filename;
                $errors[] = ['region' => $filename, 'message' => $exception->getMessage()];
            }
        }
        return [
            'heightmap' => 'MAP_DATA',
            'total_regions' => count($statistics['regions']),
            'rendered_regions' => $rendered,
            'cached_regions' => $cached,
            'missing_regions' => $missing,
            'stale_regions' => $stale,
            'pending_files' => $pending,
            'last_rendered_at' => $lastRenderedAt,
            'error_count' => count($errors),
            'render_time' => round(microtime(true) - $start, 3),
            'regions' => $regions,
            'errors' => $errors,
        ];
    }

    private function inspect(string $manifestPath, string $base): ?array
    {
        clearstatcache(true, $manifestPath);
        if (!is_file($manifestPath)) return null;
        $json = @file_get_contents($manifestPath);
        $entry = $json === false ? null : json_decode($json, true);
        if (!is_array($entry) || !is_string($entry['payload'] ?? null)
            || !is_string($entry['created_at'] ?? null)
            || !is_array($entry['result']['palette'] ?? null)
            || ($entry['result']['format_version'] ?? null) !== 1
            || ($entry['result']['file_size'] ?? null) !== self::SIZE
            || !preg_match('/^' . preg_quote($base, '/') . '\.[a-f0-9]{64}\.bin\.gz$/D', $entry['payload'])) {
            return null;
        }
        $file = dirname($manifestPath) . '/' . $entry['payload'];
        clearstatcache(true, $file);
        if (!is_file($file) || filesize($file) !== ($entry['compressed_size'] ?? null)) return null;
        return $entry;
    }

    private function generate(string $path, string $directory, string $base, array $signature): array
    {
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Kartendaten-Verzeichnis konnte nicht erstellt werden.');
        }
        // Separate work directory: the existing renderer writes both .bin and .json.
        $work = $directory . '/.work-' . bin2hex(random_bytes(12));
        if (!mkdir($work, 0755)) throw new RuntimeException('Temporäres Verzeichnis konnte nicht erstellt werden.');
        try {
            $result = $this->renderer->render($path, $work . '/data.bin');
            if ($result['error_count'] !== 0) {
                $first = $result['errors'][0]['message'] ?? 'Unbekannt';
                throw new RuntimeException('Kartendaten: ' . $result['error_count'] . ' Fehler. ' . $first);
            }
            $raw = file_get_contents($work . '/data.bin');
            if ($raw === false || strlen($raw) !== self::SIZE || ($result['format_version'] ?? null) !== 1) {
                throw new RuntimeException('Ungültiges Binärformat.');
            }
            $compressed = gzencode($raw, 6);
            if ($compressed === false) throw new RuntimeException('GZIP-Komprimierung fehlgeschlagen.');
            $payload = $base . '.' . hash('sha256', $compressed) . '.bin.gz';
            $entry = [
                'signature' => $signature,
                'created_at' => now()->toDateTimeString(),
                'payload' => $payload,
                'compressed_size' => strlen($compressed),
                'result' => $result,
            ];
            $json = json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            if (file_put_contents($work . '/payload', $compressed) !== strlen($compressed)
                || file_put_contents($work . '/manifest', $json) !== strlen($json)) {
                throw new RuntimeException('Kartendaten konnten nicht vollständig geschrieben werden.');
            }
            if ($signature !== $this->cache->signature($path, 'MAP_DATA')) {
                throw new RuntimeException('Region oder Einstellungen wurden während der Berechnung verändert.');
            }
            $target = $directory . '/' . $payload;
            if (!is_file($target) || hash_file('sha256', $target) !== hash('sha256', $compressed)) {
                if (!rename($work . '/payload', $target)) throw new RuntimeException('Binärdatei konnte nicht veröffentlicht werden.');
            }
            // Old payloads remain readable for open browser tabs. Publish the new manifest last.
            if (!rename($work . '/manifest', $directory . '/' . $base . '.json')) {
                throw new RuntimeException('Kartendaten-Metadaten konnten nicht veröffentlicht werden.');
            }
            return $entry;
        } finally {
            foreach (glob($work . '/*') ?: [] as $file) @unlink($file);
            @rmdir($work);
        }
    }
}
