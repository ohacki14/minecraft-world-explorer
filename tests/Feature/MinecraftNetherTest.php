<?php

namespace Tests\Feature;

use App\Services\Minecraft\MapCacheService;
use App\Services\Minecraft\StorageInventory;
use App\Services\Minecraft\UndergroundMapCache;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class MinecraftNetherTest extends TestCase
{
    private string $sandbox;
    private string $world;
    private string $nether;
    private string $overworld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir() . '/mwe-nether-' . bin2hex(random_bytes(12));
        $this->world = $this->sandbox . '/saves/Testwelt';
        $this->nether = $this->world . '/DIM-1/region/r.-1.0.mca';
        $this->overworld = $this->world . '/region/r.-1.0.mca';
        $this->app->usePublicPath($this->sandbox . '/public');
        $this->app->useStoragePath($this->sandbox . '/storage');
        config(['minecraft.saves_path'=>$this->sandbox . '/saves', 'session.driver'=>'array', 'cache.default'=>'array']);
        File::ensureDirectoryExists(public_path());
        File::ensureDirectoryExists(dirname($this->nether));
        File::ensureDirectoryExists(dirname($this->overworld));
        $this->region($this->nether, 'minecraft:netherrack', 'minecraft:lava');
        $this->region($this->overworld, 'minecraft:stone', 'minecraft:water');
        $player = $this->tag(9,'Pos',chr(6).pack('N',3).pack('E',-5.0).pack('E',80.0).pack('E',2.0))
            .$this->tag(8,'Dimension',$this->str('minecraft:the_nether'))."\0";
        file_put_contents($this->world.'/level.dat',gzencode("\x0a\x00\x00".$this->tag(10,'Data',$this->tag(10,'Player',$player)."\0")."\0"));
    }

    protected function tearDown(): void
    {
        try { if (isset($this->sandbox)) File::deleteDirectory($this->sandbox); }
        finally { parent::tearDown(); }
    }

    private function str(string $s): string { return pack('n',strlen($s)).$s; }
    private function tag(int $type,string $name,string $payload): string { return chr($type).$this->str($name).$payload; }

    private function section(int $y,string $block): string
    {
        $palette = chr(10).pack('N',1).$this->tag(8,'Name',$this->str($block))."\0";
        return $this->tag(1,'Y',pack('c',$y)).$this->tag(10,'block_states',$this->tag(9,'palette',$palette)."\0")."\0";
    }

    private function region(string $path,string $top,string $bottom): void
    {
        $nbt = "\x0a\x00\x00".$this->tag(3,'DataVersion',pack('N',5136))
            .$this->tag(3,'xPos',pack('N',-1)).$this->tag(3,'zPos',pack('N',0))
            .$this->tag(8,'Status',$this->str('minecraft:full'))
            .$this->tag(9,'sections',chr(10).pack('N',2).$this->section(4,$top).$this->section(2,$bottom))."\0";
        $compressed = gzcompress($nbt);
        $payload = pack('N',strlen($compressed)+1).chr(2).$compressed;
        $sectors = (int) ceil(strlen($payload)/4096);
        $header = substr_replace(str_repeat("\0",8192),pack('N',(2<<8)|$sectors),31*4,4);
        file_put_contents($path,$header.str_pad($payload,$sectors*4096,"\0"));
    }

    private function query(array $overrides=[]): array
    {
        return array_replace(['world'=>'Testwelt','region'=>'r.-1.0.mca','y'=>64,'dimension'=>'nether'],$overrides);
    }

    public function test_nether_slices_decode_real_nbt_and_are_cached_independently(): void
    {
        $cache = app(UndergroundMapCache::class);
        $a = $cache->get($this->world,$this->overworld,64);
        $b = $cache->get($this->world,$this->nether,64,dimension:'nether');
        $this->assertSame(['minecraft:stone'=>256],$a['block_counts']);
        $this->assertSame(['minecraft:netherrack'=>256],$b['block_counts']);
        $this->assertFalse($b['from_cache']);
        $this->assertStringContainsString('/nether/underground/y_64/',$b['data_url']);
        $this->assertNotSame($a['data_url'],$b['data_url']);
        $this->assertSame('nether',$b['dimension']);
        $this->assertTrue($cache->get($this->world,$this->nether,64,dimension:'nether')['from_cache']);
        $low = $cache->get($this->world,$this->nether,32,dimension:'nether');
        $this->assertSame(['minecraft:lava'=>256],$low['block_counts']);
        $this->assertNotSame($low['data_url'],$b['data_url']);
        $dir=app(MapCacheService::class)->directory($this->world,'UNDERGROUND','nether').'/y_64';
        $manifest=json_decode(file_get_contents($dir.'/r.-1.0.json'),true,512,JSON_THROW_ON_ERROR);
        $raw=gzdecode(file_get_contents($dir.'/'.$manifest['payload']));
        $this->assertSame(524288,strlen($raw));
        $this->assertSame(0,unpack('v',substr($raw,496*2,2))[1]);
        $this->assertSame(65535,unpack('v',substr($raw,495*2,2))[1]);
        $inventory=app(StorageInventory::class)->inspect()['worlds'][0];
        $this->assertSame(1,$inventory['dimensions']['nether']['levels'][64]['freshness']['counts']['current']);
    }

    public function test_nether_page_and_saved_position(): void
    {
        $this->get('/')->assertOk()->assertSee('Nether erkunden');
        $this->get('/world-nether?world=Testwelt')->assertOk()->assertSee('Zum Spieler')->assertSee('"initialY":80',false)->assertSee('"dimension":"nether"',false);
        $this->get('/world-nether?world=Testwelt&y=32')->assertOk()->assertSee('"initialY":32',false);
        $this->get('/world-nether?world=Nope')->assertNotFound();
    }

    public function test_nether_request_validation_and_public_response(): void
    {
        $this->postJson('/world-underground',$this->query())->assertOk()->assertJsonPath('dimension','nether')->assertJsonPath('y',64)->assertJsonMissingPath('output_path')->assertJsonMissingPath('errors');
        $this->postJson('/world-underground',$this->query(['y'=>-1]))->assertUnprocessable()->assertJsonValidationErrors('y');
        $this->postJson('/world-underground',$this->query(['y'=>256]))->assertUnprocessable()->assertJsonValidationErrors('y');
        $this->postJson('/world-underground',$this->query(['dimension'=>'../outside']))->assertUnprocessable()->assertJsonValidationErrors('dimension');
        $this->postJson('/world-underground',$this->query(['dimension'=>'end']))->assertUnprocessable()->assertJsonValidationErrors('dimension');
        $this->postJson('/world-underground',$this->query(['region'=>'../r.-1.0.mca']))->assertUnprocessable();
        $this->postJson('/world-underground',$this->query(['y'=>255]))->assertOk()->assertJsonPath('rendered_pixels',0);
        unlink($this->nether);
        $this->postJson('/world-underground',$this->query())->assertNotFound();
    }

    public function test_invalid_height_direct_cache_access_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(UndergroundMapCache::class)->get($this->world,$this->nether,-1,dimension:'nether');
    }

    public function test_direct_cache_access_cannot_mix_dimensions(): void
    {
        $this->expectException(RuntimeException::class);
        app(UndergroundMapCache::class)->get($this->world,$this->overworld,64,dimension:'nether');
    }

    public function test_shared_3d_viewer_selects_dimension_and_player_chunk(): void
    {
        $this->get('/world-nether?world=Testwelt')->assertOk()->assertSee('Nether in 3D');
        $this->get('/world-3d?world=Testwelt&dimension=nether&size=7')->assertOk()
            ->assertViewHas('dimension','nether')->assertViewHas('areaSize',7)->assertViewHas('minY',0)->assertViewHas('maxY',255)
            ->assertViewHas('cx',-1)->assertViewHas('cz',0)->assertViewHas('fromPlayer',true)->assertSee('id="chunk-lower"',false);
        $this->get('/world-3d?world=Testwelt&dimension=overworld&size=5')->assertOk()
            ->assertViewHas('dimension','overworld')->assertViewHas('areaSize',5)->assertViewHas('minY',-64)->assertViewHas('maxY',319)
            ->assertViewHas('fromPlayer',false)->assertViewHas('fallback',true);
    }

    public function test_3d_data_returns_actual_dimension_volume_and_negative_chunk_coordinates(): void
    {
        $url='/world-3d/data?world=Testwelt&cx=-1&cz=0';
        $nether=$this->getJson($url.'&dimension=nether')->assertOk()->assertJsonPath('dimension','nether')
            ->assertJsonPath('min_y',0)->assertJsonPath('max_y',255)->assertJsonPath('chunk_x',-1)->json();
        $overworld=$this->getJson($url)->assertOk()->assertJsonPath('dimension','overworld')
            ->assertJsonPath('min_y',-64)->assertJsonPath('max_y',319)->json();
        $n=base64_decode($nether['blocks'],true);$o=base64_decode($overworld['blocks'],true);
        $this->assertSame(131072,strlen($n));$this->assertSame(196608,strlen($o));
        $ni=unpack('v',substr($n,64*512,2))[1];$oi=unpack('v',substr($o,(64+64)*512,2))[1];
        $this->assertSame('minecraft:netherrack',$nether['palette'][$ni]['name']);
        $this->assertSame('minecraft:stone',$overworld['palette'][$oi]['name']);
        unlink($this->nether);
        $this->getJson($url.'&dimension=nether')->assertNotFound();
        $this->getJson($url)->assertOk();
    }

    public function test_3d_api_rejects_invalid_dimension_and_area_size(): void
    {
        $this->getJson('/world-3d/data?world=Testwelt&cx=-1&cz=0&dimension=..%2Foutside')->assertUnprocessable()->assertJsonValidationErrors('dimension');
        $this->getJson('/world-3d/data?world=Testwelt&cx=-1&cz=0&dimension=end')->assertUnprocessable();
        $this->getJson('/world-3d?world=Testwelt&dimension=nether&size=9')->assertUnprocessable()->assertJsonValidationErrors('size');
    }
    public function test_navigation_cross_links_preserve_dimension_area_and_height(): void
    {
        $this->get('/world-nether?world=Testwelt&cx=-1&cz=0&size=7&y=32')->assertOk()
            ->assertSee('minecraft-navigation-config',false)->assertSee('"dimension":"nether"',false)
            ->assertViewHas('initialY',32);
        $this->get('/world-3d?world=Testwelt&dimension=nether&cx=-1&cz=0&size=7&y=32')->assertOk()
            ->assertViewHas('initialTop',44)->assertSee('chunk-height-profile',false)
            ->assertSee('world-nether?world=Testwelt&amp;cx=-1&amp;cz=0&amp;size=7&amp;y=44',false);
        $this->get('/world-3d?world=Testwelt&dimension=overworld&cx=-1&cz=0&size=5&y=-54')->assertOk()
            ->assertViewHas('initialTop',-42)->assertSee('world-map?world=Testwelt&amp;cx=-1&amp;cz=0&amp;size=5',false)
            ->assertDontSee('id="chunk-height-profile"',false);
        $this->get('/world-3d?world=Testwelt&dimension=nether&y=255')->assertOk()->assertViewHas('initialTop',255);
        $this->getJson('/world-3d?world=Testwelt&dimension=nether&y=-1')->assertUnprocessable()->assertJsonValidationErrors('y');
        $this->getJson('/world-3d?world=Testwelt&dimension=nether&y=256')->assertUnprocessable()->assertJsonValidationErrors('y');
    }
    public function test_nether_player_jump_projects_only_overworld_x_and_z(): void
    {
        $this->get('/world-nether?world=Testwelt')->assertOk()
            ->assertViewHas('player', ['x'=>-5,'y'=>80,'z'=>2,'projected'=>false]);
        $writePlayer = function (string $dimension): void {
            $player = $this->tag(9,'Pos',chr(6).pack('N',3).pack('E',-9.5).pack('E',245.0).pack('E',16.9))
                .$this->tag(8,'Dimension',$this->str($dimension))."\0";
            file_put_contents($this->world.'/level.dat',gzencode("\x0a\x00\x00".$this->tag(10,'Data',$this->tag(10,'Player',$player)."\0")."\0"));
        };
        $writePlayer('minecraft:overworld');
        $this->get('/world-nether?world=Testwelt')->assertOk()
            ->assertViewHas('player', ['x'=>-2,'y'=>null,'z'=>2,'projected'=>true])
            ->assertViewHas('initialY',64)->assertSee('Zum Spieler (8:1)');
        $this->get('/world-nether?world=Testwelt&y=32')->assertOk()->assertViewHas('initialY',32);
        $writePlayer('minecraft:the_end');
        $this->get('/world-nether?world=Testwelt')->assertOk()->assertViewHas('player',null);
    }
}
