<?php

namespace Tests\Feature;

use App\Services\Minecraft\CacheCleanup;
use App\Services\Minecraft\MapCacheService;
use App\Services\Minecraft\UndergroundMapCache;
use App\Services\Minecraft\WaypointBackup;
use App\Services\Minecraft\WorldScanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class MinecraftControllerTest extends TestCase
{
    private string $sandbox;
    private string $worldPath;
    private string $regionPath;
    private string $waypointPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwe-http-'.bin2hex(random_bytes(16));
        if (!mkdir($this->sandbox, 0700)) {
            throw new RuntimeException('Testverzeichnis konnte nicht erstellt werden.');
        }
        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
        config(['minecraft.saves_path'=>$this->sandbox.'/saves', 'session.driver'=>'array', 'cache.default'=>'array']);
        $this->worldPath = $this->sandbox.'/saves/Testwelt';
        $this->regionPath = $this->worldPath.'/region/r.-1.-2.mca';
        File::ensureDirectoryExists(dirname($this->regionPath));
        File::ensureDirectoryExists(storage_path('app/minecraft/waypoints'));
        File::ensureDirectoryExists(public_path());
        file_put_contents($this->regionPath, 'Unveraenderte Testregion');
        $scanner = $this->createMock(WorldScanner::class);
        $scanner->method('scan')->willReturn([['name'=>'Testwelt','path'=>$this->worldPath]]);
        $this->app->instance(WorldScanner::class, $scanner);
        $this->waypointPath = storage_path('app/minecraft/waypoints/'.app(MapCacheService::class)->worldId($this->worldPath).'.json');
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

    private function undergroundInput(array $overrides = []): array
    {
        return array_replace(['world'=>'Testwelt','region'=>'r.-1.-2.mca','y'=>-54], $overrides);
    }

    private function waypointInput(array $overrides = []): array
    {
        return array_replace(['world'=>'Testwelt','name'=>'Testdiamant','category'=>'find','description'=>'Test','color'=>'blue','x'=>-13,'y'=>-54,'z'=>-1019], $overrides);
    }

    private function preventRendering(): void
    {
        $cache = $this->createMock(UndergroundMapCache::class);
        $cache->expects($this->never())->method('get');
        $this->app->instance(UndergroundMapCache::class, $cache);
    }

    private function preventCleanup(): void
    {
        $cleanup = $this->createMock(CacheCleanup::class);
        $cleanup->expects($this->never())->method('delete');
        $this->app->instance(CacheCleanup::class, $cleanup);
    }

    public function test_unknown_world_is_not_found(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', $this->undergroundInput(['world'=>'NichtVorhanden']))->assertNotFound();
    }

    public function test_world_path_traversal_is_rejected(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', $this->undergroundInput(['world'=>'../Testwelt']))->assertNotFound();
        $this->getJson('/world-waypoints?world=../Testwelt')->assertNotFound();
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_region_path_traversal_is_rejected(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', $this->undergroundInput(['region'=>'../r.-1.-2.mca']))->assertUnprocessable()->assertJsonValidationErrors('region');
    }

    public function test_missing_region_is_not_found(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', $this->undergroundInput(['region'=>'r.99.99.mca']))->assertNotFound();
    }

    public function test_height_below_world_is_rejected(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', $this->undergroundInput(['y'=>-65]))->assertUnprocessable()->assertJsonValidationErrors('y');
    }

    public function test_height_above_world_is_rejected(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', $this->undergroundInput(['y'=>320]))->assertUnprocessable()->assertJsonValidationErrors('y');
    }

    public function test_missing_required_fields_are_rejected(): void
    {
        $this->preventRendering();
        $this->postJson('/world-underground', [])->assertUnprocessable()->assertJsonValidationErrors(['world','region','y']);
        $this->postJson('/world-waypoints', ['world'=>'Testwelt'])->assertUnprocessable()->assertJsonValidationErrors(['name','category','color','x','y','z']);
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_valid_underground_request_returns_public_data_only(): void
    {
        $cache = $this->createMock(UndergroundMapCache::class);
        $cache->expects($this->once())->method('get')->with($this->worldPath, str_replace('\\','/',$this->regionPath), -54)
            ->willReturn(['y'=>-54,'from_cache'=>true,'output_path'=>'private-test-path','errors'=>['private-test-error']]);
        $this->app->instance(UndergroundMapCache::class, $cache);
        $response = $this->postJson('/world-underground', $this->undergroundInput())->assertOk()->assertJsonPath('y', -54)->assertJsonPath('from_cache', true);
        $this->assertArrayNotHasKey('output_path', $response->json());
        $this->assertArrayNotHasKey('errors', $response->json());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_renderer_failure_returns_service_unavailable(): void
    {
        $cache = $this->createMock(UndergroundMapCache::class);
        $cache->expects($this->once())->method('get')->willThrowException(new RuntimeException('private-test-error'));
        $this->app->instance(UndergroundMapCache::class, $cache);
        $response = $this->postJson('/world-underground', $this->undergroundInput())->assertStatus(503);
        $this->assertStringNotContainsString('private-test-error', $response->getContent());
    }

    public function test_invalid_waypoint_coordinates_are_rejected(): void
    {
        $this->postJson('/world-waypoints', $this->waypointInput(['x'=>30000001,'y'=>-65,'z'=>-30000001]))->assertUnprocessable()->assertJsonValidationErrors(['x','y','z']);
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_invalid_waypoint_color_is_rejected(): void
    {
        $this->postJson('/world-waypoints', $this->waypointInput(['color'=>'invalid']))->assertUnprocessable()->assertJsonValidationErrors('color');
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_invalid_waypoint_category_is_rejected(): void
    {
        $this->postJson('/world-waypoints', $this->waypointInput(['category'=>'invalid']))->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_waypoint_can_be_created_read_updated_and_deleted(): void
    {
        $response = $this->postJson('/world-waypoints', $this->waypointInput())->assertOk()->assertJsonCount(1,'waypoints')->assertJsonPath('waypoints.0.x', -13)->assertJsonPath('waypoints.0.y', -54);
        $id = $response->json('waypoints.0.id');
        $this->assertFileExists($this->waypointPath);
        $this->getJson('/world-waypoints?world=Testwelt')->assertOk()->assertJsonPath('waypoints.0.id', $id);
        $this->postJson('/world-waypoints', $this->waypointInput(['id'=>$id,'name'=>'Bearbeitet']))->assertOk()->assertJsonCount(1,'waypoints')->assertJsonPath('waypoints.0.name','Bearbeitet');
        $this->deleteJson('/world-waypoints', ['world'=>'Testwelt','id'=>$id])->assertOk()->assertJsonCount(0,'waypoints');
        $this->assertSame([],json_decode(file_get_contents($this->waypointPath),true,512,JSON_THROW_ON_ERROR)['waypoints']);
        $this->assertSame('Unveraenderte Testregion',file_get_contents($this->regionPath));
    }

    public function test_unknown_waypoint_cannot_be_updated(): void
    {
        $this->postJson('/world-waypoints', $this->waypointInput(['id'=>'4d629fce-8b6e-479f-a5f7-f738cc27a185']))->assertNotFound();
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_duplicate_waypoint_ids_in_import_are_rejected(): void
    {
        $point = $this->waypointInput(['id'=>'4d629fce-8b6e-479f-a5f7-f738cc27a185']);
        unset($point['world']);
        $duplicate = array_replace($point,['id'=>strtoupper($point['id'])]);
        $this->postJson('/world-waypoints/import',['world'=>'Testwelt','version'=>1,'waypoints'=>[$point,$duplicate]])->assertUnprocessable()->assertJsonValidationErrors(['waypoints.0.id','waypoints.1.id']);
        $this->assertFileDoesNotExist($this->waypointPath);
    }

    public function test_cleanup_without_confirmation_is_rejected(): void
    {
        $this->preventCleanup();
        $this->postJson('/world-storage/cleanup',['world_id'=>str_repeat('a',24),'type'=>'surface'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
    }

    public function test_invalid_cleanup_target_is_rejected(): void
    {
        $this->preventCleanup();
        $this->postJson('/world-storage/cleanup',['world_id'=>'../outside','type'=>'../waypoints','confirm'=>true])->assertUnprocessable()->assertJsonValidationErrors(['world_id','type']);
    }

    public function test_restore_without_preview_is_rejected(): void
    {
        $backup = $this->createMock(WaypointBackup::class);
        $backup->expects($this->never())->method('inspect');
        $backup->expects($this->never())->method('restore');
        $this->app->instance(WaypointBackup::class,$backup);
        $path = $this->sandbox.'/upload.zip';
        file_put_contents($path,'Test upload');
        $upload = new UploadedFile($path,'backup.zip','application/zip',UPLOAD_ERR_OK,true);
        $this->post('/world-storage/backup/restore',['backup'=>$upload,'token'=>'invalid-token','confirm'=>'1'])
            ->assertRedirect(route('worlds.storage'))->assertSessionHas('backup_error');
        $this->assertFileDoesNotExist($this->waypointPath);
    }
}
