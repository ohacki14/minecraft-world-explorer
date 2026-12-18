<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use RuntimeException;

class MinecraftCacheConcurrencyTest extends TestCase
{
    private string $sandbox;
    private string $region;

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

    private function waitForMarker(string $marker, Process $process): void
    {
        $deadline = microtime(true)+15;
        do {
            clearstatcache();
            if (is_file($this->sandbox.'/'.$marker)) return;
            if (!$process->isRunning()) {
                $this->fail('Worker exited before '.$marker.': '.$process->getErrorOutput().' '.$process->getOutput());
            }
            usleep(20000);
        } while (microtime(true)<$deadline);
        $this->fail('Timeout waiting for '.$marker);
    }

    public function test_parallel_requests_render_only_once(): void
    {
        if (!function_exists('proc_open')) $this->markTestSkipped('proc_open is unavailable.');
        $this->sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwe-parallel-'.bin2hex(random_bytes(16));
        if (!mkdir($this->sandbox, 0700)) throw new RuntimeException('Cannot create sandbox');
        $a = $b = null;
        try {
            mkdir($this->sandbox.'/saves/Testwelt/region', 0700, true);
            mkdir($this->sandbox.'/storage', 0700, true);
            mkdir($this->sandbox.'/public', 0700, true);
            $this->region = $this->sandbox.'/saves/Testwelt/region/r.-1.-2.mca';
            $this->fixture();
            $worker = base_path('tests/Fixtures/minecraft-cache-worker.php');
            $env = ['APP_ENV'=>'testing', 'APP_DEBUG'=>'false', 'LOG_CHANNEL'=>'stderr',
                'APP_CONFIG_CACHE'=>$this->sandbox.'/no-config-cache.php'];
            $a = new Process([PHP_BINARY, $worker, $this->sandbox, 'a'], base_path(), $env, null, 45);
            $b = new Process([PHP_BINARY, $worker, $this->sandbox, 'b'], base_path(), $env, null, 45);
            $a->start();
            $this->waitForMarker('render-a', $a);
            $b->start();
            $this->waitForMarker('b-contended', $b);
            usleep(250000);
            clearstatcache();
            $this->assertTrue($b->isRunning(), 'B should wait while A renders.');
            $this->assertFileDoesNotExist($this->sandbox.'/render-b');
            $this->assertFileDoesNotExist($this->sandbox.'/result-b.json');
            file_put_contents($this->sandbox.'/release-a', '1');
            $this->assertSame(0, $a->wait(), $a->getErrorOutput());
            $this->assertSame(0, $b->wait(), $b->getErrorOutput());
            $first = json_decode(file_get_contents($this->sandbox.'/result-a.json'), true, 512, JSON_THROW_ON_ERROR);
            $second = json_decode(file_get_contents($this->sandbox.'/result-b.json'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertFalse($first['from_cache']);
            $this->assertTrue($second['from_cache']);
            $this->assertSame(0, $first['error_count']);
            $this->assertSame(0, $second['error_count']);
            $this->assertSame(524288, $first['raw_bytes']);
            $this->assertSame(1, $first['block_counts']['minecraft:deepslate_diamond_ore']);
            unset($first['from_cache'], $second['from_cache']);
            $this->assertSame($first, $second);
            $this->assertFileDoesNotExist($this->sandbox.'/render-b');
        } finally {
            // Stop children before deleting any test files, including on failure.
            if ($a !== null && $a->isRunning()) $a->stop(1);
            if ($b !== null && $b->isRunning()) $b->stop(1);
            File::deleteDirectory($this->sandbox);
        }
    }
}
