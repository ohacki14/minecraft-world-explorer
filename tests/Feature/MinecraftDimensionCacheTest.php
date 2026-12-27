<?php

namespace Tests\Feature;

use App\Services\Minecraft\CacheCleanup;
use App\Services\Minecraft\MapCacheService;
use App\Services\Minecraft\StorageInventory;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class MinecraftDimensionCacheTest extends TestCase
{
    private string $sandbox;
    private string $world;
    private array $regions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir() . '/mwe-dim-cache-' . bin2hex(random_bytes(12));
        $this->world = $this->sandbox . '/saves/Testwelt';
        $this->app->usePublicPath($this->sandbox . '/public');
        $this->app->useStoragePath($this->sandbox . '/storage');
        config(['minecraft.saves_path'=>$this->sandbox . '/saves', 'session.driver'=>'array', 'cache.default'=>'array']);
        File::ensureDirectoryExists(public_path());
        foreach (['overworld'=>'region','nether'=>'DIM-1/region','end'=>'dimensions/minecraft/the_end/region'] as $dimension => $dir) {
            $path = $this->world . '/' . $dir . '/r.0.0.mca';
            File::ensureDirectoryExists(dirname($path));
            file_put_contents($path, str_repeat("\0", 8192));
            touch($path, 1700000000);
            $this->regions[$dimension] = $path;
        }
        file_put_contents($this->world . '/level.dat', 'test');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->sandbox)) File::deleteDirectory($this->sandbox);
        } finally {
            parent::tearDown();
        }
    }

    private function cache(): MapCacheService
    {
        return app(MapCacheService::class);
    }

    private function publish(string $dimension, int $pixels): string
    {
        $cache = $this->cache();
        $region = $this->regions[$dimension];
        $path = $cache->imagePath($this->world, $region, 'SURFACE', $dimension);
        File::ensureDirectoryExists(dirname($path));
        // Cache service stores metadata; these distinct synthetic bytes stand in for images.
        file_put_contents($path, str_repeat('x', $pixels));
        $cache->put($this->world, $region, 'SURFACE', ['rendered_pixels'=>$pixels, 'rendered_chunks'=>1, 'skipped_chunks'=>0, 'error_count'=>0], $cache->signature($region,'SURFACE'), $dimension);
        return $path;
    }

    public function test_legacy_path_and_new_dimension_directories(): void
    {
        $cache = $this->cache();
        $base = 'maps/cache/' . $cache->worldId($this->world);
        $this->assertSame($base . '/surface', $cache->relativeDirectory($this->world, 'SURFACE'));
        $this->assertSame($base . '/nether/surface', $cache->relativeDirectory($this->world, 'SURFACE','nether'));
        $this->assertSame($base . '/end/map_data', $cache->relativeDirectory($this->world, 'MAP_DATA','end'));
        $this->assertSame($base . '/nether/underground', $cache->relativeDirectory($this->world, 'UNDERGROUND','nether'));
    }

    public function test_same_region_names_are_independent_even_with_equal_source_signatures(): void
    {
        $cache = $this->cache();
        $this->assertSame($cache->signature($this->regions['overworld'],'SURFACE'), $cache->signature($this->regions['nether'],'SURFACE'));
        $this->assertSame($cache->signature($this->regions['overworld'],'SURFACE'), $cache->signature($this->regions['end'],'SURFACE'));
        $a = $this->publish('overworld', 10);
        $b = $this->publish('nether', 20);
        $c = $this->publish('end', 30);
        $this->assertCount(3, array_unique([$a,$b,$c]));
        foreach (['overworld'=>10,'nether'=>20,'end'=>30] as $dim => $pixels) {
            $this->assertSame($pixels, $cache->get($this->world, $this->regions[$dim], 'SURFACE',$dim)['rendered_pixels']);
        }
        $cache->forgetMetadata($this->world,$this->regions['nether'],'SURFACE','nether');
        $this->assertNull($cache->get($this->world,$this->regions['nether'],'SURFACE','nether'));
        $this->assertNotNull($cache->get($this->world,$this->regions['overworld'],'SURFACE'));
        $this->assertNotNull($cache->get($this->world,$this->regions['end'],'SURFACE','end'));
    }

    public function test_wrong_dimension_and_traversal_are_rejected(): void
    {
        $cache = $this->cache();
        foreach ([fn () => $cache->imagePath($this->world,$this->regions['nether'],'SURFACE'),
            fn () => $cache->directory($this->world,'SURFACE','../outside'),
            fn () => $cache->directory($this->world,'../outside','nether')] as $call) {
            try { $call(); $this->fail('Invalid cache target accepted'); }
            catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        }
    }

    public function test_inventory_counts_only_once_and_cleanup_targets_one_dimension(): void
    {
        $overworld = $this->publish('overworld',10);
        $nether = $this->publish('nether',20);
        $end = $this->publish('end',30);
        $world = app(StorageInventory::class)->inspect()['worlds'][0];
        $this->assertSame(['overworld','nether','end'], array_keys($world['dimensions']));
        $this->assertSame(6, $world['cache']['files']);
        $this->assertSame(2, $world['dimensions']['nether']['cache']['files']);
        $this->assertSame($world['cache']['bytes'], array_sum(array_map(fn ($d) => $d['cache']['bytes'], $world['dimensions'])));
        $cleanup = app(CacheCleanup::class);
        $this->assertCount(2, $cleanup->inspect($world['id'],'all',null,'nether')['files']);
        $this->assertSame(2, $cleanup->delete($world['id'],'all',null,'nether')['deleted']);
        $this->assertFileDoesNotExist($nether);
        $this->assertFileExists($overworld);
        $this->assertFileExists($end);
        $this->assertCount(2, $cleanup->inspect($world['id'],'all',null)['files']);
    }

    public function test_cleanup_http_preview_keeps_dimension_and_rejects_unknown_value(): void
    {
        $this->publish('nether',20);
        $id = $this->cache()->worldId($this->world);
        $this->get(route('worlds.storage'))->assertOk()->assertSee('Nether')->assertSee('Das Ende');
        $query = ['world_id'=>$id,'type'=>'all','dimension'=>'nether'];
        $this->get(route('worlds.storage.cleanup.preview',$query))->assertOk()->assertSee('name="dimension" value="nether"', false);
        $this->postJson(route('worlds.storage.cleanup.destroy'),array_replace($query,['dimension'=>'../outside','confirm'=>'1']))->assertUnprocessable()->assertJsonValidationErrors('dimension');
        $this->assertFileExists($this->cache()->imagePath($this->world,$this->regions['nether'],'SURFACE','nether'));
    }

    public function test_height_and_obsolete_binary_cleanup_are_dimension_specific(): void
    {
        $cache = $this->cache();
        $id = $cache->worldId($this->world);
        $overworld = $cache->directory($this->world, 'UNDERGROUND') . '/y_64';
        $nether = $cache->directory($this->world, 'UNDERGROUND', 'nether') . '/y_64';
        $otherHeight = $cache->directory($this->world, 'UNDERGROUND', 'nether') . '/y_65';
        $data = 'current';
        $live = 'r.0.0.' . hash('sha256', $data) . '.bin.gz';
        $old = 'r.0.0.' . hash('sha256', 'old') . '.bin.gz';
        foreach ([$overworld,$nether,$otherHeight] as $dir) {
            File::ensureDirectoryExists($dir);
            file_put_contents($dir . '/' . $live, $data);
            file_put_contents($dir . '/' . $old, 'old');
            file_put_contents($dir . '/r.0.0.json', json_encode(['payload'=>$live,'signature'=>[],'result'=>['error_count'=>0]]));
        }
        $cleanup = app(CacheCleanup::class);
        $this->assertSame(2,$cleanup->delete($id,'obsolete',null,'nether')['deleted']);
        $this->assertFileExists($overworld . '/' . $old);
        $this->assertFileExists($nether . '/' . $live);
        $this->assertFileDoesNotExist($nether . '/' . $old);
        $this->assertSame(2,$cleanup->delete($id,'underground',64,'nether')['deleted']);
        $this->assertFileExists($otherHeight . '/' . $live);
        $this->assertFileExists($overworld . '/' . $live);
    }

    public function test_orphan_dimension_cache_is_listed_without_a_world_source(): void
    {
        $orphan = str_repeat('a',24);
        $dir = public_path('maps/cache/' . $orphan . '/end/surface');
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/r.0.0.png', 'test');
        $world = collect(app(StorageInventory::class)->inspect()['worlds'])->firstWhere('id',$orphan);
        $this->assertNull($world['path']);
        $this->assertSame(1,$world['dimensions']['end']['cache']['files']);
        $this->assertSame(1,$world['cache']['files']);
        $this->assertSame(4,app(CacheCleanup::class)->inspect($orphan,'surface',null,'end')['bytes']);
    }
}
