<?php

namespace Tests\Feature;

use App\Services\Minecraft\CacheCleanup;
use App\Services\Minecraft\StorageInventory;
use App\Services\Minecraft\WaypointBackup;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class MinecraftDataSafetyTest extends TestCase
{
    private const WORLD = 'aaaaaaaaaaaaaaaaaaaaaaaa';
    private const TARGET = 'bbbbbbbbbbbbbbbbbbbbbbbb';
    private string $sandbox;
    private string $waypoints;
    private string $cache;
    private string $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwe-test-'.bin2hex(random_bytes(16));
        if (!mkdir($this->sandbox, 0700)) {
            throw new RuntimeException('Testverzeichnis konnte nicht erstellt werden.');
        }
        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
        config(['minecraft.saves_path'=>$this->sandbox.'/saves', 'session.driver'=>'array', 'cache.default'=>'array']);
        $this->waypoints = storage_path('app/minecraft/waypoints');
        $this->cache = public_path('maps/cache/'.self::WORLD);
        $this->original = config('minecraft.saves_path').'/Testwelt/region/r.0.0.mca';
        foreach ([$this->waypoints, $this->cache, dirname($this->original)] as $dir) {
            File::ensureDirectoryExists($dir);
        }
        file_put_contents($this->original, 'Original-Testdaten');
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

    private function point(string $name = 'Diamant-Test'): array
    {
        return ['id'=>'4d629fce-8b6e-479f-a5f7-f738cc27a185', 'name'=>$name,
            'category'=>'find', 'description'=>'Test', 'color'=>'blue', 'x'=>623, 'y'=>-54, 'z'=>-407];
    }

    private function writePoints(string $id, array $items): string
    {
        $path = $this->waypoints.'/'.$id.'.json';
        file_put_contents($path, json_encode(['version'=>1,'waypoints'=>$items], JSON_THROW_ON_ERROR));
        return $path;
    }

    private function cleanup(): CacheCleanup
    {
        // Inventory is deliberately isolated: tests exercise the real deletion service.
        $inventory = $this->createMock(StorageInventory::class);
        $inventory->method('inspect')->willReturn(['worlds'=>[['id'=>self::WORLD,'name'=>'Testwelt']]]);
        return new CacheCleanup($inventory);
    }

    private function putCache(string $relative, string $contents): string
    {
        $path = $this->cache.'/'.$relative;
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $contents);
        return $path;
    }

    private function backup(): WaypointBackup
    {
        return new WaypointBackup();
    }

    private function zipRequired(): void
    {
        if (!class_exists(ZipArchive::class)) $this->markTestSkipped('PHP-ZIP-Erweiterung fehlt.');
    }

    public function test_backup_round_trip_and_duplicate_preservation(): void
    {
        $this->zipRequired();
        $source = $this->writePoints(self::WORLD, [$this->point()]);
        $zip = $this->sandbox.'/backup.zip';
        $backup = $this->backup();
        $backup->export($zip, [self::WORLD=>'Testwelt']);
        $data = $backup->inspect($zip);
        $this->assertSame(config('minecraft.version'), $data['app_version']);
        $this->assertSame([$this->point()], $data['worlds'][self::WORLD]['items']);
        $this->assertSame('Testwelt', $data['worlds'][self::WORLD]['name']);
        unlink($source); // Only the synthetic waypoint file is deleted.
        $this->assertSame(1, $backup->restore($data,[self::WORLD=>self::WORLD],[])['added']);
        $this->assertSame([$this->point()], json_decode(file_get_contents($source),true)['waypoints']);
        $this->writePoints(self::WORLD, [$this->point('Lokal bearbeitet')]);
        $before = file_get_contents($source);
        $result = $backup->restore($data,[self::WORLD=>self::WORLD],[]);
        $this->assertSame(0,$result['added']);
        $this->assertSame(1,$result['skipped']);
        $this->assertSame($before,file_get_contents($source));
        $this->assertSame('Original-Testdaten',file_get_contents($this->original));
    }

    public function test_restore_to_new_world_id(): void
    {
        $data = ['worlds'=>[self::WORLD=>['items'=>[$this->point()]]]];
        $result = $this->backup()->restore($data,[self::WORLD=>self::TARGET],[self::TARGET=>'Neue Testwelt']);
        $this->assertSame(1,$result['added']);
        $this->assertFileDoesNotExist($this->waypoints.'/'.self::WORLD.'.json');
        $this->assertSame([$this->point()],json_decode(file_get_contents($this->waypoints.'/'.self::TARGET.'.json'),true)['waypoints']);
    }

    public function test_restore_rejects_unknown_destination(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ungültige oder doppelte Zielwelt');
        $this->backup()->restore(['worlds'=>[self::WORLD=>['items'=>[$this->point()]]]], [self::WORLD=>self::TARGET], []);
    }

    public function test_corrupt_zip_is_rejected(): void
    {
        $this->zipRequired();
        $path = $this->sandbox.'/broken.zip';
        file_put_contents($path,'not a zip');
        $this->expectException(RuntimeException::class);
        $this->backup()->inspect($path);
    }

    public function test_zip_with_traversal_entry_is_rejected(): void
    {
        $this->zipRequired();
        $path = $this->sandbox.'/unsafe.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path,ZipArchive::CREATE));
        $this->assertTrue($zip->addFromString('../outside.json','{}'));
        $this->assertTrue($zip->close());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unzulässiger oder doppelter ZIP-Eintrag');
        $this->backup()->inspect($path);
    }

    public function test_modified_backup_payload_is_rejected(): void
    {
        $this->zipRequired();
        $this->writePoints(self::WORLD,[$this->point()]);
        $path = $this->sandbox.'/tampered.zip';
        $this->backup()->export($path,[]);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertTrue($zip->addFromString('waypoints/'.self::WORLD.'.json',json_encode(['version'=>1,'waypoints'=>[]])));
        $this->assertTrue($zip->close());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Prüfsumme');
        $this->backup()->inspect($path);
    }

    public function test_cleanup_only_deletes_selected_layer(): void
    {
        $png = $this->putCache('surface/r.0.0.png','image');
        $json = $this->putCache('surface/r.0.0.json','{}');
        $lock = $this->putCache('surface/r.0.0.json.lock','lock');
        $other = $this->putCache('relief/r.0.0.png','other');
        $unknown = $this->putCache('surface/notes.txt','keep');
        $wp = $this->writePoints(self::WORLD,[$this->point()]);
        $before = file_get_contents($wp);
        $cleanup = $this->cleanup();
        $this->assertCount(2,$cleanup->inspect(self::WORLD,'surface',null)['files']);
        $this->assertFileExists($png); // Preview is read-only.
        $result = $cleanup->delete(self::WORLD,'surface',null);
        $this->assertSame(['deleted'=>2,'bytes'=>7,'failed'=>0],$result);
        $this->assertFileDoesNotExist($png);
        $this->assertFileDoesNotExist($json);
        foreach ([$lock,$other,$unknown] as $path) $this->assertFileExists($path);
        $this->assertSame($before,file_get_contents($wp));
        $this->assertSame('Original-Testdaten',file_get_contents($this->original));
    }

    public function test_cleanup_only_deletes_selected_height(): void
    {
        $a = $this->putCache('underground/y_-54/r.1.-1.json','{}');
        $b = $this->putCache('underground/y_0/r.1.-1.json','{}');
        $this->assertSame(1,$this->cleanup()->delete(self::WORLD,'underground',-54)['deleted']);
        $this->assertFileDoesNotExist($a);
        $this->assertFileExists($b);
    }

    public function test_cleanup_rejects_path_traversal(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ungültiges Bereinigungsziel');
        $this->cleanup()->delete('../saves','all',null);
    }

    public function test_obsolete_cleanup_keeps_current_payload_and_unknown_files(): void
    {
        $current = 'current data';
        $name = 'r.0.0.'.hash('sha256',$current).'.bin.gz';
        $live = $this->putCache('map_data/'.$name,$current);
        $old = $this->putCache('map_data/r.0.0.'.hash('sha256','old').'.bin.gz','old');
        $orphan = $this->putCache('map_data/r.1.0.'.hash('sha256','orphan').'.bin.gz','orphan');
        $meta = $this->putCache('map_data/r.0.0.json',json_encode(['payload'=>$name,'signature'=>[],'result'=>['error_count'=>0]]));
        $result = $this->cleanup()->delete(self::WORLD,'obsolete',null);
        $this->assertSame(1,$result['deleted']);
        $this->assertFileDoesNotExist($old);
        foreach ([$live,$meta,$orphan] as $path) $this->assertFileExists($path);
    }
}
