<?php

namespace Tests\Feature;

use App\Services\Minecraft\DimensionResolver;
use App\Services\Minecraft\RegionScanner;
use App\Services\Minecraft\WorldScanner;
use App\Services\Minecraft\WorldMapRenderer;
use App\Services\Minecraft\WorldMapDataCache;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class MinecraftDimensionTest extends TestCase
{
    private string $world;

    protected function setUp(): void
    {
        parent::setUp();
        $saves = sys_get_temp_dir() . '/mwe-dim-' . bin2hex(random_bytes(12));
        $this->world = $saves . '/Testwelt';
        File::ensureDirectoryExists($this->world);
        file_put_contents($this->world . '/level.dat', 'test');
        config(['minecraft.saves_path' => $saves]);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->world)) {
                File::deleteDirectory(dirname($this->world));
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_discovers_legacy_dimensions_in_world_list(): void
    {
        foreach (['region', 'DIM-1/region', 'DIM1/region'] as $directory) {
            File::ensureDirectoryExists($this->world . '/' . $directory);
        }

        $dimensions = app(WorldScanner::class)->scan()[0]['dimensions'];
        $this->assertSame(['overworld', 'nether', 'end'], array_column($dimensions, 'id'));
        $this->assertSame([1, 8, 1], array_column($dimensions, 'coordinate_scale'));
        $this->get('/')->assertOk()->assertSee('Nether')->assertSee('Das Ende');
    }

    public function test_prefers_namespaced_directories_if_both_exist(): void
    {
        $resolver = app(DimensionResolver::class);

        foreach (['overworld' => 'overworld', 'nether' => 'the_nether', 'end' => 'the_end'] as $id => $folder) {
            $legacy = match ($id) {
                'overworld' => 'region',
                'nether' => 'DIM-1/region',
                'end' => 'DIM1/region',
            };
            File::ensureDirectoryExists($this->world . '/' . $legacy);
            $path = $this->world . '/dimensions/minecraft/' . $folder . '/region';
            File::ensureDirectoryExists($path);
            $this->assertSame(str_replace('\\', '/', $path), $resolver->regionPath($this->world, $id));
        }
    }

    public function test_region_scans_are_separate_and_default_is_overworld(): void
    {
        foreach (['region/r.0.0.mca', 'DIM-1/region/r.-1.2.mca', 'DIM1/region/r.3.-2.mca'] as $file) {
            $path = $this->world . '/' . $file;
            File::ensureDirectoryExists(dirname($path));
            file_put_contents($path, str_repeat("\0", 8192));
        }

        $scanner = app(RegionScanner::class);
        $this->assertSame(['r.0.0.mca'], array_column($scanner->scan($this->world)['regions'], 'filename'));
        $this->assertSame(['r.-1.2.mca'], array_column($scanner->scan($this->world, 'nether')['regions'], 'filename'));
        $this->assertSame(['r.3.-2.mca'], array_column($scanner->scan($this->world, 'end')['regions'], 'filename'));
    }

    public function test_missing_dimension_does_not_fall_back_to_overworld(): void
    {
        File::ensureDirectoryExists($this->world . '/region');
        $resolver = app(DimensionResolver::class);
        $this->assertSame(['overworld'], array_column($resolver->available($this->world), 'id'));
        $this->assertNull($resolver->resolve($this->world, 'nether'));
        $this->expectException(RuntimeException::class);
        $resolver->regionPath($this->world, 'nether');
    }

    public function test_unknown_dimension_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(DimensionResolver::class)->regionPath($this->world, '../region');
    }

    public function test_non_overworld_statistics_cannot_reach_the_existing_cache(): void
    {
        File::ensureDirectoryExists($this->world . '/DIM-1/region');
        $statistics = app(RegionScanner::class)->scan($this->world, 'nether');

        foreach ([
            fn () => app(WorldMapRenderer::class)->render($this->world, 'SURFACE', statistics: $statistics),
            fn () => app(WorldMapDataCache::class)->run($this->world, statistics: $statistics),
        ] as $render) {
            try {
                $render();
                $this->fail('Non-overworld statistics must not enter the existing cache.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Oberwelt', $exception->getMessage());
            }
        }
    }
}
