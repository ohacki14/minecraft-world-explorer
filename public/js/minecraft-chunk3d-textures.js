// Texture selection and atlas layout are independent of Three.js and the voxel mesh.
export function textureCandidates(name,faceIndex) {
    const n=name.replace(/^minecraft:/,'');
    const top=faceIndex===2, bottom=faceIndex===3;
    if(n==='grass_block') return top?['grass_block_top']:bottom?['dirt']:['grass_block_side','dirt'];
    if(n==='podzol'||n==='mycelium') return top?[n+'_top',n]:bottom?['dirt']:[n+'_side','dirt'];
    if(n==='cactus') return top?['cactus_top']:bottom?['cactus_bottom']:['cactus_side'];
    if(n==='snow') return ['snow','snow_block'];
    if(n==='water'||n==='lava') return [n+'_still',n];
    if(n==='farmland') return top?['farmland','dirt']:['dirt'];
    if(/_log$|_stem$|_hyphae$/.test(n)&&!['mushroom_stem','pumpkin_stem','melon_stem'].includes(n))
        return (top||bottom)?[n+'_top',n]:[n];
    if(/_wood$/.test(n)) return [n,n.replace(/_wood$/,'_log')];
    if(/_(stairs|slab|fence|fence_gate)$/.test(n)){
        const base=n.replace(/_(stairs|slab|fence|fence_gate)$/,'');
        const wood=/^(?:oak|dark_oak|birch|spruce|jungle|acacia|mangrove|cherry|pale_oak|bamboo|crimson|warped)$/.test(base);
        return wood?[base+'_planks',n,base]:[base,n,base+'s'];
    }
    return [n];
}

// Accept a conventional assets/minecraft/textures/block folder or a flat
// folder of manually supplied PNGs. Nothing is uploaded or read outside it.
export function indexPackFiles(files) {
    const map=new Map();
    for(const file of files) {
        const path=(file.webkitRelativePath||file.name).replaceAll('\\','/');
        const match=path.match(/(?:^|\/)assets\/minecraft\/textures\/block\/([a-z0-9_]+)\.png$/i)
            ||path.match(/^[^/]+\/([a-z0-9_]+)\.png$/i)
            ||path.match(/^([a-z0-9_]+)\.png$/i);
        if(match && file.size<=8*1024*1024 && !map.has(match[1].toLowerCase())) map.set(match[1].toLowerCase(),file);
    }
    return map;
}

export function atlasPlan(palette,files=new Map(),mode='sample') {
    const entries=[], byKey=new Map(), faceSlots=[];
    for(const block of palette) {
        const slots=[];
        for(let face=0;face<6;face++) {
            const candidates=textureCandidates(block.name,face);
            const source=mode==='pack'?candidates.find(n=>files.has(n)):undefined;
            const key=source?'file:'+source+':'+block.color:'fallback:'+candidates[0]+':'+block.color;
            if(!byKey.has(key)) {
                byKey.set(key,entries.length);
                entries.push({name:candidates[0],source:source||null,color:block.color});
            }
            slots.push(byKey.get(key));
        }
        faceSlots.push(slots);
    }
    return {entries,faceSlots};
}

export function atlasLayout(count,maxTextureSize,tileSize=32,padding=2) {
    const cell=tileSize+padding*2, maxColumns=Math.floor(maxTextureSize/cell);
    const cols=Math.min(Math.ceil(Math.sqrt(count)),maxColumns);
    if(cols<1||Math.ceil(count/cols)>maxColumns)throw new Error('Das Texturpaket ist für die Grafikkarte zu groß.');
    const rows=Math.ceil(count/cols),width=cols*cell,height=rows*cell;
    const rects=Array.from({length:count},(_,i)=>{
        const x=(i%cols)*cell+padding,y=Math.floor(i/cols)*cell+padding;
        return {x,y,u0:(x+.5)/width,u1:(x+tileSize-.5)/width,
            v0:1-(y+tileSize-.5)/height,v1:1-(y+.5)/height};
    });
    return {width,height,tileSize,padding,rects};
}

function colorParts(hex){
    const safe=/^#[0-9a-f]{6}$/i.test(hex)?hex:'#AA8CB4';
    return [1,3,5].map(i=>parseInt(safe.slice(i,i+2),16));
}
function hash(text){let n=2166136261;for(const c of text)n=Math.imul(n^c.charCodeAt(0),16777619);return n>>>0;}
function rgb(c,delta){return 'rgb('+c.map(v=>Math.max(0,Math.min(255,v+delta))).join(',')+')';}
function sampleColor(name,color){
    if(name==='grass_block_side')return '#866443';
    if(name==='dirt')return '#866443';
        if(name==='grass_block_top')return '#719B56';
    if(color.toUpperCase()==='#AA8CB4'){
        if(/cherry.*(?:planks|log|wood)/.test(name))return '#C89283';
        if(/(?:dark_oak|spruce).*(?:planks|log|wood)/.test(name))return '#72523D';
        if(/birch.*(?:planks|log|wood)/.test(name))return '#D3BC86';
        if(/(?:planks|log|wood)/.test(name))return '#A57B4D';
        if(/stone|ore|andesite|diorite|granite/.test(name))return '#89878A';
    }
    return color;
}

// Deliberately original, stylized swatches: coarse geometric stippling and
// stripes, not copied from the game. Also used for missing resource-pack files.
function drawSample(ctx,name,color,n){
    const base=colorParts(sampleColor(name,color));
    ctx.fillStyle=rgb(base,0);ctx.fillRect(0,0,n,n);
    let seed=hash(name);
    const rand=()=>{seed=(Math.imul(seed,1664525)+1013904223)>>>0;return seed/4294967296;};
    if(/_log$|_stem$|_wood$/.test(name)){
        for(let x=0;x<n;x+=4){
            ctx.fillStyle=rgb(base,Math.round((rand()-.5)*36));
            ctx.fillRect(x,0,2,n);
        }
    }else if(/_top$/.test(name)&&/log|stem/.test(name)){
        for(let i=2;i<n/2;i+=3){ctx.strokeStyle=rgb(base,i%2?25:-25);ctx.strokeRect(i,i,n-2*i,n-2*i);}
    }else if(/planks/.test(name)){
        for(let y=0;y<n;y+=8){ctx.fillStyle=rgb(base,-27);ctx.fillRect(0,y,n,1);
            ctx.fillRect((y%16?14:7),y,1,8);}
    }else{
        for(let i=0;i<42;i++){
            const x=Math.floor(rand()*n), y=Math.floor(rand()*n);
            ctx.fillStyle=rgb(base,Math.round((rand()-.5)*34));
            ctx.fillRect(x,y,2+Math.floor(rand()*3),1+Math.floor(rand()*3));
        }
    }
    if(name==='grass_block_side'){
        const grass=colorParts('#719B56');
        ctx.fillStyle=rgb(grass,0);ctx.fillRect(0,0,n,6);
        for(let x=0;x<n;x+=4){ctx.fillStyle=rgb(grass,Math.round((rand()-.5)*28));ctx.fillRect(x,4,4,2+Math.floor(rand()*4));}
    }
}
function tintIfNeutral(ctx,name,color,n){
    if(name!=='grass_block_top'&&!/_leaves$/.test(name))return;
    const data=ctx.getImageData(0,0,n,n),a=data.data,tint=colorParts(color);
    let neutral=0,total=0;
    for(let i=0;i<a.length;i+=4){if(a[i+3]<32)continue;total++;if(Math.max(a[i],a[i+1],a[i+2])-Math.min(a[i],a[i+1],a[i+2])<=14)neutral++;}
    if(!total||neutral/total<.9)return;
    for(let i=0;i<a.length;i+=4)for(let k=0;k<3;k++)a[i+k]=Math.round(a[i+k]*tint[k]/255);
    ctx.putImageData(data,0,0);
}

export async function makeTextureAtlas(THREE,palette,maxTextureSize,mode,files=new Map()){
    const plan=atlasPlan(palette,files,mode),layout=atlasLayout(plan.entries.length,maxTextureSize);
    const canvas=document.createElement('canvas');canvas.width=layout.width;canvas.height=layout.height;
    const ctx=canvas.getContext('2d',{alpha:false});
    const tile=document.createElement('canvas');tile.width=tile.height=layout.tileSize;
    const t=tile.getContext('2d',{willReadFrequently:true});t.imageSmoothingEnabled=false;
    const n=layout.tileSize,p=layout.padding;
    const sourceSuccess=new Set();
    let fallback=0;
    // One tile at a time: bound memory, discard decoded images immediately.
    for(let i=0;i<plan.entries.length;i++){
        const entry=plan.entries[i],r=layout.rects[i];
        t.clearRect(0,0,n,n);
        let loaded=false;
        if(entry.source){
            try{
                const bmp=await createImageBitmap(files.get(entry.source));
                try{
                    if(bmp.width<1||bmp.height<1||bmp.width>4096||bmp.height>4096)throw new Error('Ungültige Bildgröße');
                    const frame=Math.min(bmp.width,bmp.height);
                    t.drawImage(bmp,0,0,frame,frame,0,0,n,n);
                    tintIfNeutral(t,entry.source,entry.color,n);
                    // Alpha is intentionally flattened for this opaque-cube prototype.
                    t.globalCompositeOperation='destination-over';
                    t.fillStyle=entry.color;t.fillRect(0,0,n,n);
                    t.globalCompositeOperation='source-over';
                    loaded=true;sourceSuccess.add(entry.source);
                } finally {bmp.close();}
            } catch { /* Invalid images get original procedural fallback. */ }
        }
        if(!loaded){
            fallback++;
            t.globalCompositeOperation='source-over';
            drawSample(t,entry.name,entry.color,n);
        }
        const {x,y}=r;
        ctx.drawImage(tile,x,y);
        // Extrude edge texels into padding, including all four corners.
        ctx.drawImage(tile,0,0,1,n,x-p,y,p,n);
        ctx.drawImage(tile,n-1,0,1,n,x+n,y,p,n);
        ctx.drawImage(tile,0,0,n,1,x,y-p,n,p);
        ctx.drawImage(tile,0,n-1,n,1,x,y+n,n,p);
        ctx.drawImage(tile,0,0,1,1,x-p,y-p,p,p);
        ctx.drawImage(tile,n-1,0,1,1,x+n,y-p,p,p);
        ctx.drawImage(tile,0,n-1,1,1,x-p,y+n,p,p);
        ctx.drawImage(tile,n-1,n-1,1,1,x+n,y+n,p,p);
    }
    const texture=new THREE.CanvasTexture(canvas);
    texture.colorSpace=THREE.SRGBColorSpace;
    texture.magFilter=THREE.NearestFilter;texture.minFilter=THREE.NearestFilter;
    texture.generateMipmaps=false;
    const lookup=plan.faceSlots.map(slots=>slots.map(i=>layout.rects[i]));
    return {texture,lookup,imported:sourceSuccess.size,fallback,total:plan.entries.length};
}
