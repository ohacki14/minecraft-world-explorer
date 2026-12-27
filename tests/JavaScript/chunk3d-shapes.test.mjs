import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const source=await readFile(new URL('../../public/js/minecraft-chunk3d-area.js',import.meta.url),'utf8');
const {blockShapeMask,createChunkArea,buildChunkMesh}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
const block=(name,properties={})=>({name:'minecraft:'+name,properties,color:'#888888',known:true});
const stair=(facing,half='bottom',shape='straight')=>block('oak_stairs',{facing,half,shape});
const pop=n=>n.toString(2).replaceAll('0','').length;
assert.equal(blockShapeMask(block('stone')),255);
assert.equal(blockShapeMask(block('air')),0);
assert.equal(blockShapeMask(block('oak_slab',{type:'bottom'})),15);
assert.equal(blockShapeMask(block('oak_slab',{type:'top'})),240);
assert.equal(blockShapeMask(block('oak_slab',{type:'double'})),255);
assert.equal(blockShapeMask(stair('east')),0b10101111);
assert.equal(blockShapeMask(stair('west')),0b01011111);
assert.equal(blockShapeMask(stair('north')),0b00111111);
assert.equal(blockShapeMask(stair('south')),0b11001111);
assert.equal(blockShapeMask(stair('east','top')),0b11111010);
assert.equal(pop(blockShapeMask(stair('north','bottom','outer_left'))),5);
assert.equal(pop(blockShapeMask(stair('north','bottom','inner_left'))),7);
assert.equal(blockShapeMask(stair('north','bottom','outer_left')),0b00011111);
assert.equal(blockShapeMask(stair('north','bottom','outer_right')),0b00101111);
assert.equal(blockShapeMask(stair('north','bottom','inner_left')),0b01111111);
const palette=[block('air'),block('stone'),block('oak_slab',{type:'bottom'}),stair('east'),stair('west')];
function chunk(cx,cz,points){
    const raw=Buffer.alloc(196608);
    for(const [x,y,z,id] of points)raw.writeUInt16LE(id,2*((y+64)*256+z*16+x));
    return {chunk_x:cx,chunk_z:cz,width:16,min_y:-64,max_y:319,encoding:'uint16le-base64',blocks:raw.toString('base64'),palette};
}
const colors=palette.map(()=>({r:1,g:1,b:1}));
const rect={u0:0,v0:0,u1:1,v1:1};
function mesh(area,shape=true){
    return area.tiles.map(tile=>buildChunkMesh(area,tile,319,area.palette.map(()=>colors[0]),area.palette.map(()=>Array(6).fill(rect)),shape));
}
const count=(area,shape=true)=>mesh(area,shape).reduce((sum,m)=>sum+m.faceCount,0);
let area=createChunkArea([chunk(0,0,[[15,0,8,1]]),chunk(1,0,[[0,0,8,2]])],0,0,3);
assert.equal(count(area,false),10);
assert.equal(count(area,true),21); // full cube 5 faces + 2 uncovered half-faces; slab 16 - 2 hidden.
const cutMesh=mesh(area);
for(const m of cutMesh){
    assert.equal(m.uvs.length,m.faceCount*8);
    assert.ok(m.uvs.every(u=>u>=0&&u<=1));
}
// Two adjacent complementary half-slabs have no shared area at their seam.
const topPalette=[...palette,block('oak_slab',{type:'top'})];
const other={...chunk(1,0,[[0,0,8,5]]),palette:topPalette};
area=createChunkArea([chunk(0,0,[[15,0,8,2]]),other],0,0,3);
assert.equal(count(area,true),32); // 16 half-faces each; no overlap.
area=createChunkArea([chunk(0,0,[[0,0,0,3],[2,0,0,4]])],0,0,1);
assert.notEqual(area.blockAt(0,0,0),area.blockAt(2,0,0));
assert.equal(count(area,false),12);
assert.equal(count(area,true),44);
const m=mesh(area)[0];
assert.ok(m.vertices.some(v=>v%1===.5));
assert.ok(m.uvs.some(v=>v===.5));
console.log('PASS: state variants, straight/inner/outer stairs, slabs, sub-block UVs, partial occlusion across chunk boundaries, cube comparison.');
