<?php

namespace Tests\Feature;

use App\Services\Minecraft\{NbtReader, RegionReader, ChunkReader, BlockStateReader, HeightmapReader, UndergroundMapRenderer, UndergroundBlockRegistry, BiomeRegistry};
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use RuntimeException;
use InvalidArgumentException;

class MinecraftDataProcessingTest extends TestCase
{
    private string $sandbox;
    private string $region;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwe-processing-'.bin2hex(random_bytes(16));
        if (!mkdir($this->sandbox, 0700)) {
            throw new RuntimeException('Testverzeichnis konnte nicht erstellt werden.');
        }
        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
        config(['minecraft.saves_path'=>$this->sandbox.'/saves', 'session.driver'=>'array', 'cache.default'=>'array']);
        $this->region = $this->sandbox.'/r.-1.-2.mca';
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

    private function chunk(): array
    {
        $this->fixture();
        $region = app(RegionReader::class)->read($this->region);
        return app(ChunkReader::class)->read($this->region, $region['chunks'][0]);
    }

    public function test_nbt_reads_signed_coordinates_and_nested_sections(): void
    {
        $path = $this->sandbox.'/test.dat';
        file_put_contents($path, gzencode($this->chunkNbt()));
        $data = app(NbtReader::class)->readFile($path)['data'];
        $this->assertSame(-1, $data['xPos']);
        $this->assertSame(-64, $data['zPos']);
        $this->assertSame(-4, $data['sections'][0]['Y']);
        $this->assertCount(256, $data['sections'][0]['block_states']['data']);
    }

    public function test_region_and_chunk_coordinates_are_negative(): void
    {
        $this->fixture();
        $region = app(RegionReader::class)->read($this->region);
        $this->assertCount(1, $region['chunks']);
        $chunk = app(ChunkReader::class)->read($this->region, $region['chunks'][0]);
        $this->assertSame(-1, $chunk['chunk_x']);
        $this->assertSame(-64, $chunk['chunk_z']);
    }

    public function test_block_palette_and_negative_section_height(): void
    {
        $reader = app(BlockStateReader::class);
        $sections = $reader->getSections($this->chunk());
        $this->assertArrayHasKey(-4, $sections);
        $this->assertSame('minecraft:deepslate_diamond_ore', $reader->getBlock($sections, 3, -54, 5));
        $this->assertSame('minecraft:deepslate', $reader->getBlock($sections, 4, -54, 5));
        $this->assertSame('minecraft:deepslate', $reader->getBlock($sections, 3, -53, 5));
    }

    public function test_heightmap_decodes_world_height(): void
    {
        $result = app(HeightmapReader::class)->read($this->chunk(), 'WORLD_SURFACE');
        $this->assertCount(256, $result['heights']);
        $this->assertSame(62, $result['min_height']);
        $this->assertSame(62, $result['max_height']);
    }

    public function test_underground_gzip_and_exact_pixel_position(): void
    {
        $this->fixture();
        $path = $this->sandbox.'/slice.bin.gz';
        $r = app(UndergroundMapRenderer::class)->render($this->region, $path, -54);
        $this->assertSame(0, $r['error_count']);
        $this->assertSame(-1, $r['region_x']);
        $this->assertSame(-2, $r['region_z']);
        $this->assertSame(256, $r['rendered_pixels']);
        $this->assertSame(261888, $r['missing_pixels']);
        $this->assertSame(1, $r['block_counts']['minecraft:deepslate_diamond_ore']);
        $this->assertSame(255, $r['block_counts']['minecraft:deepslate']);
        $raw = gzdecode(file_get_contents($path));
        $this->assertIsString($raw);
        $this->assertSame(524288, strlen($raw));
        $pixel = static fn(int $x, int $z) => unpack('v', substr($raw, 2*($z*512+$x), 2))[1];
        $this->assertSame(65535, $pixel(0, 0));
        $this->assertSame('minecraft:deepslate_diamond_ore', $r['palette'][$pixel(499, 5)]['id']);
        $this->assertSame('minecraft:deepslate', $r['palette'][$pixel(500, 5)]['id']);
    }

    public function test_incomplete_chunk_is_not_rendered(): void
    {
        $this->fixture('minecraft:noise');
        $r = app(UndergroundMapRenderer::class)->render($this->region, $this->sandbox.'/skip.gz', -54);
        $this->assertSame(0, $r['error_count']);
        $this->assertSame(1, $r['skipped_chunks']);
        $this->assertSame(0, $r['rendered_pixels']);
        $this->assertSame(262144, $r['missing_pixels']);
    }

    public function test_missing_section_is_unknown_not_air(): void
    {
        $this->fixture();
        $r = app(UndergroundMapRenderer::class)->render($this->region, $this->sandbox.'/missing.gz', 64);
        $this->assertSame(1, $r['skipped_chunks']);
        $this->assertSame(262144, $r['missing_pixels']);
        $this->assertSame(0, $r['error_count']);
    }

    public function test_out_of_range_height_is_rejected(): void
    {
        $this->fixture();
        $this->expectException(InvalidArgumentException::class);
        app(UndergroundMapRenderer::class)->render($this->region, $this->sandbox.'/invalid.gz', -65);
    }

    public function test_unknown_block_and_biome_have_fallbacks(): void
    {
        $id = 'minecraft:mwe_unknown_test';
        $block = app(UndergroundBlockRegistry::class)->get($id);
        $this->assertSame($id, $block['id']);
        $this->assertSame('other', $block['category']);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $block['color']);
        $biomes = app(BiomeRegistry::class);
        $this->assertSame($id, $biomes->getName($id));
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $biomes->getHexColor($id));
    }
}
