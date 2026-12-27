import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const source=await readFile(new URL('../../public/js/minecraft-chunk3d-area.js',import.meta.url),'utf8');
const {createChunkArea,buildChunkMesh}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
const air={name:'minecraft:air',color:'#000000',known:true};
const rock={name:'minecraft:netherrack',color:'#914849',known:true};
const colors=[{r:0,g:0,b:0},{r:1,g:1,b:1}];
function chunk(cx,cz,points,dimension='nether'){
    const [min_y,max_y]=dimension==='nether'?[0,255]:[-64,319];
    const raw=Buffer.alloc((max_y-min_y+1)*512);
    for(const [x,y,z] of points)raw.writeUInt16LE(1,2*((y-min_y)*256+z*16+x));
    return {dimension,chunk_x:cx,chunk_z:cz,min_y,max_y,width:16,encoding:'uint16le-base64',palette:[air,rock],blocks:raw.toString('base64')};
}
const center=chunk(-1,-33,[[15,64,8],[0,63,0],[0,64,0],[0,65,0],[1,255,1]]);
const east=chunk(0,-33,[[0,64,8]]);
const faces=(area,lo=0,hi=255)=>area.tiles.reduce((n,t)=>n+buildChunkMesh(area,t,hi,colors,null,true,lo).faceCount,0);
for(const size of [1,3,5,7]){
    const area=createChunkArea(size===1?[center]:[center,east],-1,-33,size,'nether');
    assert.equal(area.width,size*16);
    assert.equal(area.minY,0);assert.equal(area.maxY,255);
    assert.equal(area.positions,(size===1?1:2)*65536);
    const offset=(size-1)/2*16;
    assert.equal(area.blockAt(offset,64,offset),1);
    assert.equal(area.blockAt(offset,63,offset,65,64),0);
    if(size>1){
        assert.equal(area.blockAt(offset+16,64,offset+8),1);
        assert.equal(faces(area,64,64),16); // two touching across seam plus one separate
    }
    assert.equal(faces(area,255,255),6);
    assert.equal(faces(area,1,3),0);
}
const a=createChunkArea([center],-1,-33,1,'nether');
assert.equal(faces(a,64,65),16); // two vertically adjacent, one independent
assert.throws(()=>createChunkArea([chunk(-1,-33,[],'overworld')],-1,-33,1,'nether'),/Datenformat/);
assert.throws(()=>createChunkArea([center],-1,-33,9,'nether'),/Gebiets/);
assert.throws(()=>buildChunkMesh(a,a.tiles[0],255,colors,null,true,0,1),/Zu viele/);
console.log('PASS: Nether height, 1/3/5/7 chunk sizes, upper and lower cuts, seams, dimension validation and mesh budget.');
