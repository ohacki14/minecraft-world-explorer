<?php

namespace Tests\Unit;

use App\Services\Minecraft\{BlockStateReader, BlockColorRegistry, ChunkVolumeReader};
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ChunkVolumeReaderTest extends TestCase
{
    private function fixture(): array
    {
        $palette = [['Name'=>'minecraft:air'], ['Name'=>'minecraft:stone'], ['Name'=>'minecraft:cave_air']];
        // 4 bit entries, X fastest, followed by Z and Y.
        $data = array_fill(0, 256, 0);
        $index = 10*256+5*16+3;
        $data[intdiv($index,16)] |= 1 << (($index%16)*4);
        $data[intdiv($index+1,16)] |= 2 << ((($index+1)%16)*4);
        return ['chunk_x'=>-1,'chunk_z'=>-33,'nbt'=>['data'=>[
            'xPos'=>-1,'zPos'=>-33,'Status'=>'minecraft:full',
            'sections'=>[
                ['Y'=>-4,'block_states'=>['palette'=>$palette,'data'=>$data]],
                ['Y'=>19,'block_states'=>['palette'=>[['Name'=>'minecraft:grass_block']]]],
            ],
        ]]];
    }

    private function reader(): ChunkVolumeReader
    {
        return new ChunkVolumeReader(new BlockStateReader(),new BlockColorRegistry());
    }

    public function test_complete_volume_and_negative_coordinates(): void
    {
        $r=$this->reader()->decode($this->fixture());
        $raw=base64_decode($r['blocks'],true);
        self::assertSame(196608,strlen($raw));
        self::assertSame(-1,$r['chunk_x']);
        self::assertSame(-33,$r['chunk_z']);
        self::assertSame(-54,$r['min_block_y']);
        self::assertSame(319,$r['max_block_y']);
        self::assertSame(4097,$r['block_count']);
        $at=fn($x,$y,$z)=>unpack('v',substr($raw,2*(($y+64)*256+$z*16+$x),2))[1];
        self::assertSame('minecraft:stone',$r['palette'][$at(3,-54,5)]['name']);
        self::assertSame(0,$at(4,-54,5));
        self::assertSame(0,$at(0,0,0));
        self::assertSame('minecraft:grass_block',$r['palette'][$at(15,319,15)]['name']);
    }

    public function test_lowercase_status_from_recent_minecraft(): void
    {
        $chunk = $this->fixture();
        unset($chunk['nbt']['data']['Status']);
        $chunk['nbt']['data']['status'] = 'minecraft:full';
        self::assertSame(4097, $this->reader()->decode($chunk)['block_count']);
        $chunk['nbt']['data']['status'] = 'minecraft:noise';
        $this->expectException(RuntimeException::class);
        $this->reader()->decode($chunk);
    }

    public function test_partial_chunk_rejected(): void
    {
        $chunk=$this->fixture();
        $chunk['nbt']['data']['Status']='minecraft:noise';
        $this->expectException(RuntimeException::class);
        $this->reader()->decode($chunk);
    }

    public function test_mismatched_coordinates_rejected(): void
    {
        $chunk=$this->fixture();
        $chunk['nbt']['data']['xPos']=0;
        $this->expectException(RuntimeException::class);
        $this->reader()->decode($chunk);
    }

    public function test_state_variants_remain_distinct_and_legacy_get_block_is_unchanged(): void
    {
        $chunk = $this->fixture();
        $palette = [
            ['id'=>'minecraft:oak_stairs','properties'=>['half'=>'bottom','facing'=>'east','shape'=>'straight']],
            ['Name'=>'minecraft:oak_stairs','Properties'=>['facing'=>'west','shape'=>'straight','half'=>'bottom']],
            ['id'=>'minecraft:oak_stairs','properties'=>['shape'=>'straight','facing'=>'east','half'=>'bottom']],
        ];
        $words = array_fill(0, 256, 0);
        $words[0] = (1 << 4) | (2 << 8);
        $chunk['nbt']['data']['sections'] = [
            ['Y'=>-4,'block_states'=>['palette'=>$palette,'data'=>$words]],
        ];
        $blocks = new BlockStateReader();
        $sections = $blocks->getSections($chunk);
        self::assertSame('minecraft:oak_stairs',$blocks->getBlock($sections,0,-64,0));
        self::assertSame('east',$blocks->getBlockState($sections,0,-64,0)['properties']['facing']);
        self::assertSame('west',$blocks->getBlockState($sections,1,-64,0)['properties']['facing']);
        $volume = $this->reader()->decode($chunk);
        $values = unpack('v3',base64_decode($volume['blocks'],true));
        self::assertNotSame($values[1],$values[2]);
        self::assertSame($values[1],$values[3]);
        self::assertCount(3,$volume['palette']);
        self::assertSame('west',$volume['palette'][$values[2]]['properties']['facing']);
    }
}
