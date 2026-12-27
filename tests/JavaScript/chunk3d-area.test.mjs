import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
// Load the browser ES module without requiring a project-wide Node package.json change.
const source=await readFile(new URL('../../public/js/minecraft-chunk3d-area.js',import.meta.url),'utf8');
const {createChunkArea,buildChunkMesh}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
const colors=[{r:0,g:0,b:0},{r:1,g:1,b:1},{r:.5,g:.5,b:.5}];
function chunk(cx,cz,points,reverse=false){
    const raw=Buffer.alloc(196608);
    for(const [x,y,z] of points) raw.writeUInt16LE(reverse?2:1,((y+64)*256+z*16+x)*2);
    const air={name:'minecraft:air',color:'#000000',known:true};
    const stone={name:'minecraft:stone',color:'#888888',known:true};
    const other={name:'minecraft:dirt',color:'#886633',known:true};
    return {chunk_x:cx,chunk_z:cz,width:16,min_y:-64,max_y:319,encoding:'uint16le-base64',
        blocks:raw.toString('base64'),palette:reverse?[air,other,stone]:[air,stone]};
}
const faces=(area,limit=319)=>area.tiles.reduce((n,t)=>n+buildChunkMesh(area,t,limit,colors).faceCount,0);
const center=chunk(-1,-33,[[15,-54,8],[8,60,15],[0,62,0],[0,63,0]]);
const east=chunk(0,-33,[[0,-54,8]],true);
const south=chunk(-1,-32,[[8,60,0]]);
let area=createChunkArea([center,east,south],-1,-33,3);
assert.equal(area.width,48);
assert.equal(area.originX,-2);assert.equal(area.originZ,-34);
assert.equal(area.positions,294912);assert.equal(area.count,6);
assert.equal(area.blockAt(31,-54,24),area.blockAt(32,-54,24));
assert.equal(area.blockAt(24,60,31),area.blockAt(24,60,32));
assert.equal(faces(area),30); // 6 voxels × 6, minus 3 shared pairs × 2
assert.equal(faces(area,62),26); // cut removes top voxel but exposes face below
assert.equal(faces(area,-54),10); // two touching across chunk boundary
assert.equal(area.blockAt(0,-54,0),0); // absent tile
area=createChunkArea([center],-1,-33,1);
assert.equal(area.width,16);assert.equal(area.positions,98304);
assert.equal(faces(area),22); // 4 voxels, 1 shared pair
assert.throws(()=>createChunkArea([center,center],-1,-33,3),/doppelte/);
assert.throws(()=>createChunkArea([chunk(4,4,[])],-1,-33,3),/Koordinaten/);
const broken={...center,blocks:'AAAA'};
assert.throws(()=>createChunkArea([broken],-1,-33,1),/Blockdaten/);
console.log('PASS: X/Z chunk seams, negative coordinates, slice, missing chunks, palette remapping, single chunk and input validation.');
