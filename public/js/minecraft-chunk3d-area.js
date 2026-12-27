// Pure block-volume and mesh functions; no DOM or Three.js dependency.
export const FACES = [
    { d: [1,0,0], v: [[1,0,0],[1,1,0],[1,1,1],[1,0,1]], shade: .82 },
    { d: [-1,0,0], v: [[0,0,1],[0,1,1],[0,1,0],[0,0,0]], shade: .68 },
    { d: [0,1,0], v: [[0,1,1],[1,1,1],[1,1,0],[0,1,0]], shade: 1 },
    { d: [0,-1,0], v: [[0,0,0],[1,0,0],[1,0,1],[0,0,1]], shade: .52 },
    { d: [0,0,1], v: [[1,0,1],[1,1,1],[0,1,1],[0,0,1]], shade: .9 },
    { d: [0,0,-1], v: [[0,0,0],[0,1,0],[1,1,0],[1,0,0]], shade: .74 },
];

export function createChunkArea(chunks, centerX, centerZ, size, dimension='overworld') {
    if (![1,3,5,7].includes(size)) throw new Error('Ungültige Gebietsgröße.');
    if (!['overworld','nether'].includes(dimension)) throw new Error('Ungültige Dimension.');
    if (!Number.isInteger(centerX)||!Number.isInteger(centerZ)) throw new Error('Ungültige Chunk-Koordinaten.');
    const radius=(size-1)/2, originX=centerX-radius, originZ=centerZ-radius;
    const [minY,maxY]=dimension==='nether'?[0,255]:[-64,319];
    const width=size*16, stride=width*width;
    const tileLength=(maxY-minY+1)*256;
    const voxels=new Uint32Array(stride*(maxY-minY+1));
    const palette=[{name:'minecraft:air',color:'#000000',known:true}];
    const byState=new Map();
    const tiles=[], seen=new Set();
    let count=0, unknown=0, bottom=null, top=null;
    for (const chunk of chunks) {
        const ox=(chunk.chunk_x-originX)*16, oz=(chunk.chunk_z-originZ)*16;
        const key=chunk.chunk_x+','+chunk.chunk_z;
        if (!Number.isInteger(ox)||!Number.isInteger(oz)||ox<0||oz<0||ox>=width||oz>=width||ox%16||oz%16||seen.has(key)) {
            throw new Error('Ungültige oder doppelte Chunk-Koordinaten.');
        }
        seen.add(key);
        if ((chunk.dimension??'overworld')!==dimension||chunk.width!==16||chunk.min_y!==minY||chunk.max_y!==maxY||chunk.encoding!=='uint16le-base64') {
            throw new Error('Unbekanntes Chunk-Datenformat.');
        }
        const raw=atob(chunk.blocks);
        if(raw.length!==tileLength*2 || !Array.isArray(chunk.palette) || chunk.palette[0]?.name!=='minecraft:air') {
            throw new Error('Ungültige Blockdaten.');
        }
        const remap=chunk.palette.map((entry,i)=>{
            if (i===0) return 0;
            if (!entry || typeof entry.name!=='string' || typeof entry.color!=='string') throw new Error('Ungültige Blockpalette.');
            const properties=Object.fromEntries(Object.entries(entry.properties??{}).sort(([a],[b])=>a.localeCompare(b)));
            const stateKey=entry.name+'|'+JSON.stringify(properties);
            if(!byState.has(stateKey)){byState.set(stateKey,palette.length);palette.push({...entry,properties});}
            return byState.get(stateKey);
        });
        for(let ly=0;ly<=maxY-minY;ly++) for(let z=0;z<16;z++) for(let x=0;x<16;x++){
            const offset=2*(ly*256+z*16+x);
            const id=raw.charCodeAt(offset)|(raw.charCodeAt(offset+1)<<8);
            if(id>=remap.length) throw new Error('Ungültiger Palettenindex.');
            const globalId=remap[id];
            if(!globalId) continue;
            voxels[ly*stride+(oz+z)*width+ox+x]=globalId;
            count++;
            if(!palette[globalId].known) unknown++;
            const y=ly+minY;
            bottom=bottom===null?y:Math.min(bottom,y);
            top=top===null?y:Math.max(top,y);
        }
        tiles.push({x:ox,z:oz,chunkX:chunk.chunk_x,chunkZ:chunk.chunk_z});
    }
    const blockAt=(x,y,z,limit=maxY,lower=minY)=>
        x<0||z<0||x>=width||z>=width||y<minY||y>maxY||y>limit||y<lower ? 0
            : voxels[(y-minY)*stride+z*width+x];
    return {originX,originZ,width,minY,maxY,dimension,palette,tiles,blockAt,count,unknown,bottom,top,
        masks:Uint8Array.from(palette,blockShapeMask),
        positions:tileLength*tiles.length};
}

// Grid mask: bit x + 2*z + 4*y. Each occupied octant is half a block wide.
// Generic approximation of stairs/slabs from stored state, not game model assets.
const FULL=255;
const inDirection=(direction,x,z)=>direction==='north'?z===0:
    direction==='south'?z===1:direction==='east'?x===1:direction==='west'?x===0:false;
const leftOf={north:'west',east:'north',south:'east',west:'south'};
const rightOf={north:'east',east:'south',south:'west',west:'north'};
const bit=(x,y,z)=>1<<(x+2*z+4*y);

export function blockShapeMask(entry){
    const name=entry.name.replace(/^minecraft:/,''),p=entry.properties??{};
    if(name==='air'||name==='cave_air'||name==='void_air')return 0;
    if(name.endsWith('_slab')){
        if(p.type==='bottom')return 15;
        if(p.type==='top')return 240;
        return FULL;
    }
    if(!name.endsWith('_stairs')||!leftOf[p.facing]||!['top','bottom'].includes(p.half))return FULL;
    const base=p.half==='bottom'?0:1,detail=1-base;
    let mask=base===0?15:240;
    for(let z=0;z<2;z++)for(let x=0;x<2;x++){
        const forward=inDirection(p.facing,x,z);
        const left=inDirection(leftOf[p.facing],x,z);
        const right=inDirection(rightOf[p.facing],x,z);
        let occupied=forward;
        if(p.shape==='inner_left')occupied=forward||left;
        else if(p.shape==='inner_right')occupied=forward||right;
        else if(p.shape==='outer_left')occupied=forward&&left;
        else if(p.shape==='outer_right')occupied=forward&&right;
        if(occupied)mask|=bit(x,detail,z);
    }
    return mask;
}

// Neighbours are read from the entire area, never just from the current tile.
export function buildChunkMesh(area,tile,limit,colors,atlasLookup=null,useShapes=true,lower=area.minY,maxFaces=Infinity) {
    const vertices=[], vertexColors=[], indices=[], uvs=[];
    const lastY=Math.min(limit,area.top??area.minY,area.maxY);
    const masks=area.masks??Uint8Array.from(area.palette,blockShapeMask);
    const maskAt=(x,y,z)=>{const id=area.blockAt(x,y,z,limit,lower);return useShapes?masks[id]:id?FULL:0;};
    function emit(x,y,z,id,faceIndex,sx=0,sy=0,sz=0,scale=1){
        if(indices.length/6>=maxFaces) throw new Error('Zu viele sichtbare Blockflächen. Bitte Bereich oder Höhenfenster verkleinern.');
        const face=FACES[faceIndex],start=vertices.length/3,uv=atlasLookup?.[id]?.[faceIndex],c=colors[id];
        const a=face.v[0],u=face.v[3],v=face.v[1];
        for(const corner of face.v){
            const px=sx+corner[0]*scale,py=sy+corner[1]*scale,pz=sz+corner[2]*scale;
            vertices.push(x+px,y+py,z+pz);
            if(uv){
                vertexColors.push(face.shade,face.shade,face.shade);
                // Map sub-face onto its original block-local texture region (not stretched).
                const tu=(px-a[0])*(u[0]-a[0])+(py-a[1])*(u[1]-a[1])+(pz-a[2])*(u[2]-a[2]);
                const tv=(px-a[0])*(v[0]-a[0])+(py-a[1])*(v[1]-a[1])+(pz-a[2])*(v[2]-a[2]);
                uvs.push(uv.u0+tu*(uv.u1-uv.u0),uv.v0+tv*(uv.v1-uv.v0));
            }else vertexColors.push(c.r*face.shade,c.g*face.shade,c.b*face.shade);
        }
        indices.push(start,start+1,start+2,start,start+2,start+3);
    }
    for(let y=Math.max(lower,area.minY,area.bottom??area.minY);y<=lastY;y++)for(let z=tile.z;z<tile.z+16;z++)for(let x=tile.x;x<tile.x+16;x++){
        const id=area.blockAt(x,y,z,limit,lower);
        if(!id)continue;
        const mask=useShapes?masks[id]:FULL;
        if(!mask)continue;
        // Full blocks retain the fast whole-face path; only transitions to
        // partial neighbours require the four half-size quadrants.
        if(mask===FULL){
            for(let f=0;f<6;f++){
                const [dx,dy,dz]=FACES[f].d, neighbour=maskAt(x+dx,y+dy,z+dz);
                if(neighbour===FULL)continue;
                if(neighbour===0){emit(x,y,z,id,f);continue;}
                for(let sy=0;sy<2;sy++)for(let sz=0;sz<2;sz++)for(let sx=0;sx<2;sx++){
                    if((dx&&sx!==(dx>0?1:0))||(dy&&sy!==(dy>0?1:0))||(dz&&sz!==(dz>0?1:0)))continue;
                    const nx=dx?(dx>0?0:1):sx,ny=dy?(dy>0?0:1):sy,nz=dz?(dz>0?0:1):sz;
                    if(!(neighbour&bit(nx,ny,nz)))emit(x,y,z,id,f,sx*.5,sy*.5,sz*.5,.5);
                }
            }
            continue;
        }
        // Partial blocks: emit exposed octant faces, including the interior
        // step surface. Occlusion works across neighbouring chunks as well.
        for(let sy=0;sy<2;sy++)for(let sz=0;sz<2;sz++)for(let sx=0;sx<2;sx++){
            if(!(mask&bit(sx,sy,sz)))continue;
            for(let f=0;f<6;f++){
                const [dx,dy,dz]=FACES[f].d;
                let nx=sx+dx,ny=sy+dy,nz=sz+dz,bx=x,by=y,bz=z;
                if(nx<0){nx=1;bx--;}else if(nx>1){nx=0;bx++;}
                if(ny<0){ny=1;by--;}else if(ny>1){ny=0;by++;}
                if(nz<0){nz=1;bz--;}else if(nz>1){nz=0;bz++;}
                const neighbour=(bx===x&&by===y&&bz===z)?mask:maskAt(bx,by,bz);
                if(!(neighbour&bit(nx,ny,nz)))emit(x,y,z,id,f,sx*.5,sy*.5,sz*.5,.5);
            }
        }
    }
    return {vertices,colors:vertexColors,indices,uvs,faceCount:indices.length/6};
}
