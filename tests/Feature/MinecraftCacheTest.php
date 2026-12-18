<?php

namespace Tests\Feature;

use App\Services\Minecraft\{UndergroundMapCache, MapCacheService};
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use RuntimeException;
use InvalidArgumentException;

class MinecraftCacheTest extends TestCase
{
    private string $sandbox;
    private string $region;
    private string $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwe-cache-'.bin2hex(random_bytes(16));
        if (!mkdir($this->sandbox, 0700)) {
            throw new RuntimeException('Testverzeichnis konnte nicht erstellt werden.');
        }
        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
        config(['minecraft.saves_path'=>$this->sandbox.'/saves', 'session.driver'=>'array', 'cache.default'=>'array']);
        $this->world = $this->sandbox.'/saves/Testwelt';
        mkdir($this->world.'/region', 0700, true);
        $this->region = $this->world.'/region/r.-1.-2.mca';
        $this->fixture();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->sandbox) && is_dir($this->sandbox)) {
                File::deleteDirectory($this->sandbox);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function str(string $s): string
    {
        return pack('n', strlen($s)).$s;
    }

    private function tag(int $type, string $name, string $payload): string
    {
        return chr($type).$this->str($name).$payload;
    }

    // Independently constructed NBT: one full chunk at local (31, 0),
    // two palette entries, diamond at local block (3, -54, 5).
    private function chunkNbt(string $status = 'minecraft:full'): string
    {
        $words = array_fill(0, 256, str_repeat("\0", 8));
        $index = 10*256 + 5*16 + 3;
        $word = intdiv($index, 16);
        $words[$word] = pack('J', 1 << (($index % 16)*4));
        $palette = chr(10).pack('N', 2)
            .$this->tag(8, 'Name', $this->str('minecraft:deepslate'))."\0"
            .$this->tag(8, 'Name', $this->str('minecraft:deepslate_diamond_ore'))."\0";
        $section = $this->tag(1, 'Y', pack('c', -4))
            .$this->tag(10, 'block_states', $this->tag(9, 'palette', $palette)
                .$this->tag(12, 'data', pack('N', 256).implode('', $words))."\0")."\0";
        // Heightmap: stored value 127 => world surface Y=62; 7 entries per long.
        $heightWord = 0;
        for ($i=0; $i<7; $i++) {
            $heightWord |= 127 << ($i*9);
        }
        $heights = str_repeat(pack('J', $heightWord), 36).pack('J', $heightWord & ((1 << 36)-1));
        return "\x0a\x00\x00"
            .$this->tag(3, 'DataVersion', pack('N', 5136))
            .$this->tag(3, 'xPos', pack('N', -1))
            .$this->tag(3, 'zPos', pack('N', -64))
            .$this->tag(8, 'Status', $this->str($status))
            .$this->tag(9, 'sections', chr(10).pack('N', 1).$section)
            .$this->tag(10, 'Heightmaps', $this->tag(12, 'WORLD_SURFACE', pack('N', 37).$heights)."\0")
            ."\0";
    }

    private function fixture(string $status = 'minecraft:full'): void
    {
        $compressed = gzcompress($this->chunkNbt($status));
        $payload = pack('N', strlen($compressed)+1).chr(2).$compressed;
        $sectors = (int) ceil(strlen($payload)/4096);
        $header = str_repeat("\0", 8192);
        $header = substr_replace($header, pack('N', (2 << 8)|$sectors), 31*4, 4);
        file_put_contents($this->region, $header.str_pad($payload, $sectors*4096, "\0"));
    }

    private function cache(): UndergroundMapCache
    {
        return app(UndergroundMapCache::class);
    }

    private function getCachedRegion(bool $force = false, int $y = -54): array
    {
        return $this->cache()->get($this->world, $this->region, $y, $force);
    }

    private function manifest(int $y = -54): string
    {
        return app(MapCacheService::class)->directory($this->world, 'UNDERGROUND')
            .'/y_'.$y.'/r.-1.-2.json';
    }

    private function payload(): string
    {
        $entry = json_decode(file_get_contents($this->manifest()), true, 512, JSON_THROW_ON_ERROR);
        return dirname($this->manifest()).'/'.$entry['payload'];
    }

    public function test_cache_reuses_existing_payload(): void
    {
        $first = $this->getCachedRegion();
        $second = $this->getCachedRegion();
        $this->assertFalse($first['from_cache']);
        $this->assertTrue($second['from_cache']);
        $this->assertSame($first['data_url'], $second['data_url']);
        $this->assertSame($first['created_at'], $second['created_at']);
        $this->assertSame($first['block_counts'], $second['block_counts']);
        $this->assertSame(0, $second['error_count']);
    }

    public function test_changed_region_invalidates_cache(): void
    {
        $first = $this->getCachedRegion();
        $this->fixture('minecraft:noise');
        $this->assertTrue(touch($this->region, time()+10));
        clearstatcache(true, $this->region);
        $second = $this->getCachedRegion();
        $this->assertFalse($second['from_cache']);
        $this->assertSame(0, $second['rendered_pixels']);
        $this->assertNotSame($first['data_url'], $second['data_url']);
        $this->assertTrue($this->getCachedRegion()['from_cache']);
    }

    public function test_force_regenerates_cache(): void
    {
        $first = $this->getCachedRegion();
        $second = $this->getCachedRegion(true);
        $this->assertFalse($first['from_cache']);
        $this->assertFalse($second['from_cache']);
        $this->assertSame($first['block_counts'], $second['block_counts']);
        $this->assertTrue($this->getCachedRegion()['from_cache']);
    }

    public function test_corrupt_payload_is_rebuilt_even_with_same_size(): void
    {
        $this->getCachedRegion();
        $path = $this->payload();
        $original = file_get_contents($path);
        $bad = $original;
        $bad[10] = chr(ord($bad[10]) ^ 1);
        $this->assertSame(strlen($original), file_put_contents($path, $bad));
        $this->assertFalse($this->getCachedRegion()['from_cache']);
        $this->assertSame($original, file_get_contents($this->payload()));
        $this->assertTrue($this->getCachedRegion()['from_cache']);
    }

    public function test_corrupt_manifest_is_rebuilt(): void
    {
        $this->getCachedRegion();
        file_put_contents($this->manifest(), '{broken');
        $this->assertFalse($this->getCachedRegion()['from_cache']);
        $this->assertTrue($this->getCachedRegion()['from_cache']);
    }

    public function test_missing_payload_is_rebuilt(): void
    {
        $this->getCachedRegion();
        $this->assertTrue(unlink($this->payload()));
        $this->assertFalse($this->getCachedRegion()['from_cache']);
        $this->assertFileExists($this->payload());
    }

    public function test_height_levels_are_independent(): void
    {
        $first = $this->getCachedRegion();
        $other = $this->getCachedRegion(false, 64);
        $this->assertFalse($other['from_cache']);
        $this->assertNotSame($first['data_url'], $other['data_url']);
        $this->assertTrue($this->getCachedRegion()['from_cache']);
        $this->assertTrue($this->getCachedRegion(false, 64)['from_cache']);
    }

    public function test_renderer_version_invalidates_cache(): void
    {
        $this->getCachedRegion();
        config(['minecraft.map.renderers.underground.version' => (int) config('minecraft.map.renderers.underground.version', 1)+1]);
        $this->assertFalse($this->getCachedRegion()['from_cache']);
        $this->assertTrue($this->getCachedRegion()['from_cache']);
    }

    public function test_relief_signature_tracks_neighbours_but_surface_does_not(): void
    {
        $cache = app(MapCacheService::class);
        $surface = $cache->signature($this->region, 'SURFACE');
        $relief = $cache->signature($this->region, 'RELIEF');
        $neighbor = dirname($this->region).'/r.0.-2.mca';
        file_put_contents($neighbor, str_repeat("\0", 8192));
        $this->assertSame($surface, $cache->signature($this->region, 'SURFACE'));
        $withNeighbor = $cache->signature($this->region, 'RELIEF');
        $this->assertNotSame($relief, $withNeighbor);
        $this->assertTrue(touch($neighbor, time()+20));
        $this->assertNotSame($withNeighbor, $cache->signature($this->region, 'RELIEF'));
    }
}
