import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const load=async file=>import('data:text/javascript;base64,'+Buffer.from(await readFile(new URL('../../public/js/'+file,import.meta.url))).toString('base64'));
const {textureCandidates,indexPackFiles,atlasPlan,atlasLayout,makeTextureAtlas}=await load('minecraft-chunk3d-textures.js');
const {createChunkArea,buildChunkMesh}=await load('minecraft-chunk3d-area.js');
const palette=[
    {name:'minecraft:air',color:'#000000',known:true},
    {name:'minecraft:grass_block',color:'#719B56',known:true},
    {name:'minecraft:oak_log',color:'#795A3A',known:true},
    {name:'minecraft:stone',color:'#888888',known:true},
];
assert.deepEqual(textureCandidates('minecraft:grass_block',2),['grass_block_top']);
assert.deepEqual(textureCandidates('minecraft:grass_block',3),['dirt']);
assert.equal(textureCandidates('minecraft:grass_block',0)[0],'grass_block_side');
assert.equal(textureCandidates('minecraft:oak_log',3)[0],'oak_log_top');
assert.equal(textureCandidates('minecraft:cherry_stairs',0)[0],'cherry_planks');
assert.equal(textureCandidates('minecraft:stone',4)[0],'stone');
const files=indexPackFiles([
    {name:'grass_block_top.png',webkitRelativePath:'pack/assets/minecraft/textures/block/grass_block_top.png',size:1024},
    {name:'stone.png',webkitRelativePath:'block/stone.png',size:1024},
    {name:'stone.png',webkitRelativePath:'pack/assets/other/textures/block/stone.png',size:1024},
    {name:'big.png',webkitRelativePath:'block/big.png',size:10*1024*1024},
    {name:'model.json',webkitRelativePath:'block/model.json',size:1024}
]);
assert.deepEqual([...files.keys()],['grass_block_top','stone']);
const plan=atlasPlan(palette,files,'pack');
assert.equal(plan.entries[plan.faceSlots[1][2]].source,'grass_block_top');
assert.equal(plan.entries[plan.faceSlots[1][3]].source,null);
assert.equal(plan.faceSlots[2][2],plan.faceSlots[2][3]);
assert.notEqual(plan.faceSlots[1][2],plan.faceSlots[1][0]);
const layout=atlasLayout(plan.entries.length,2048);
const lookup=plan.faceSlots.map(slots=>slots.map(i=>layout.rects[i]));
for(const r of layout.rects){assert.ok(r.u0>0&&r.u1<1&&r.v0>0&&r.v1<1&&r.u0<r.u1&&r.v0<r.v1);}
assert.throws(()=>atlasLayout(1000,64),/Grafikkarte/);
const raw=Buffer.alloc(196608);raw.writeUInt16LE(1,0);raw.writeUInt16LE(2,2);
const area=createChunkArea([{chunk_x:0,chunk_z:0,width:16,min_y:-64,max_y:319,encoding:'uint16le-base64',blocks:raw.toString('base64'),palette}],0,0,1);
const colors=palette.map(()=>({r:1,g:.5,b:.25}));
const before=buildChunkMesh(area,area.tiles[0],319,colors);
const after=buildChunkMesh(area,area.tiles[0],319,colors,lookup);
assert.equal(after.faceCount,10);assert.equal(before.faceCount,after.faceCount);
assert.deepEqual(before.vertices,after.vertices);assert.deepEqual(before.indices,after.indices);
assert.equal(after.uvs.length,after.vertices.length/3*2);
assert.equal(before.uvs.length,0);
for(let i=0;i<after.colors.length;i+=3){assert.equal(after.colors[i],after.colors[i+1]);assert.equal(after.colors[i],after.colors[i+2]);}
console.log('PASS texture assignments, pack path filtering, atlas layout, UVs and unchanged face culling.');

// Exercise the asynchronous atlas pipeline against a minimal browser-canvas mock.
// This checks draw calls, fallback handling and disposal; it is not a pixel or GPU test.
const draws=[];
class Context {
    fillRect(...args){draws.push(['fillRect',...args]);}
    strokeRect(...args){draws.push(['strokeRect',...args]);}
    clearRect(){}
    drawImage(...args){draws.push(['drawImage',...args.slice(1)]);}
    getImageData(){return {data:new Uint8ClampedArray(32*32*4).fill(128)};}
    putImageData(){}
}
globalThis.document={createElement(){return {width:0,height:0,getContext(){return new Context();}};}};
globalThis.createImageBitmap=async file=>{if(file.name==='stone.png')throw Error('Broken PNG');return {width:16,height:16,close(){}};};
class CanvasTexture{constructor(canvas){this.canvas=canvas;}}
const THREE={CanvasTexture,SRGBColorSpace:'srgb',NearestFilter:'nearest'};
const packed=await makeTextureAtlas(THREE,palette,2048,'pack',files);
assert.equal(packed.imported,1);
assert.ok(packed.fallback>0);
assert.equal(packed.lookup.length,palette.length);
assert.equal(packed.texture.generateMipmaps,false);
assert.ok(draws.length>0);
const sample=await makeTextureAtlas(THREE,palette,2048,'sample');
assert.equal(sample.imported,0);assert.equal(sample.fallback,sample.total);
console.log('PASS asynchronous atlas build and corrupt-image fallback (mock canvas).');
