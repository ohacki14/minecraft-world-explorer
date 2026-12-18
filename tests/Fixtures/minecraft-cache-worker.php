<?php

use App\Services\Minecraft\MapCacheService;
use App\Services\Minecraft\UndergroundMapCache;
use App\Services\Minecraft\UndergroundMapRenderer;
use Illuminate\Contracts\Console\Kernel;

// Standalone child process, never invoked via an HTTP route.
if (PHP_SAPI !== 'cli' || $argc !== 3) exit(2);
$root = dirname(__DIR__, 2);
$sandbox = realpath($argv[1]);
$role = $argv[2];
if ($sandbox === false || !preg_match('/^mwe-parallel-[a-f0-9]{32}$/D', basename($sandbox))
    || !in_array($role, ['a', 'b'], true)) exit(2);
try {
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->useStoragePath($sandbox.'/storage');
    $app->usePublicPath($sandbox.'/public');
    $app->make(Kernel::class)->bootstrap();
    config(['minecraft.saves_path'=>$sandbox.'/saves', 'cache.default'=>'array', 'session.driver'=>'array']);
    $world = $sandbox.'/saves/Testwelt';
    $region = $world.'/region/r.-1.-2.mca';
    $delegate = $app->make(UndergroundMapRenderer::class);
    $renderer = new class($delegate, $sandbox, $role) extends UndergroundMapRenderer {
        public function __construct(private UndergroundMapRenderer $delegate, private string $sandbox, private string $role) {}
        public function render(string $regionPath, string $outputPath, int $y): array
        {
            file_put_contents($this->sandbox.'/render-'.$this->role, '1');
            if ($this->role === 'a') {
                $deadline = microtime(true)+20;
                while (!is_file($this->sandbox.'/release-a')) {
                    if (microtime(true)>$deadline) throw new RuntimeException('Timeout: release-a');
                    usleep(20000);
                    clearstatcache();
                }
            }
            return $this->delegate->render($regionPath, $outputPath, $y);
        }
    };
    $mapCache = $app->make(MapCacheService::class);
    $directory = $mapCache->directory($world, 'UNDERGROUND').'/y_-54';
    if ($role === 'b') {
        // Observe the actual lock held by process A before requesting the same cache entry.
        $handle = fopen($directory.'/r.-1.-2.json.lock', 'c');
        if ($handle === false) throw new RuntimeException('Cannot open cache lock');
        $wouldBlock = 0;
        $acquired = flock($handle, LOCK_EX | LOCK_NB, $wouldBlock);
        if ($acquired) flock($handle, LOCK_UN);
        fclose($handle);
        if ($acquired || !$wouldBlock) throw new RuntimeException('Expected contention on cache lock');
        file_put_contents($sandbox.'/b-contended', '1');
    }
    $result = (new UndergroundMapCache($mapCache, $renderer))->get($world, $region, -54);
    $manifest = json_decode(file_get_contents($directory.'/r.-1.-2.json'), true, 512, JSON_THROW_ON_ERROR);
    $payload = $directory.'/'.$manifest['payload'];
    $gzip = file_get_contents($payload);
    $raw = gzdecode($gzip);
    if ($raw === false) throw new RuntimeException('Invalid gzip');
    $result = ['from_cache'=>$result['from_cache'], 'url'=>$result['data_url'],
        'error_count'=>$result['error_count'], 'block_counts'=>$result['block_counts'],
        'created_at'=>$result['created_at'], 'hash'=>hash('sha256', $gzip), 'raw_bytes'=>strlen($raw)];
    file_put_contents($sandbox.'/result-'.$role.'.json', json_encode($result, JSON_THROW_ON_ERROR));
} catch (Throwable $e) {
    fwrite(STDERR, (string)$e.PHP_EOL);
    exit(1);
}
