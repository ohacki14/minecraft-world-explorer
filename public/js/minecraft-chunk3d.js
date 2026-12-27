import {indexPackFiles,makeTextureAtlas} from './minecraft-chunk3d-textures.js?v=3';
import { createChunkArea, buildChunkMesh } from './minecraft-chunk3d-area.js?v=5';
const root = document.querySelector('#chunk-viewer');
const host = document.querySelector('#chunk-canvas');
const status = document.querySelector('#chunk-status');
const position = document.querySelector('#chunk-position');
const cut = document.querySelector('#chunk-cut');
const cutValue = document.querySelector('#chunk-cut-value');
const lower = document.querySelector('#chunk-lower');
const lowerValue = document.querySelector('#chunk-lower-value');
const overview = document.querySelector('#chunk-overview');
const flight = document.querySelector('#chunk-flight');
const stats = document.querySelector('#chunk-stats');
const renderMode = document.querySelector('#chunk-render-mode');
const packControls = document.querySelector('#chunk-pack-controls');
const packInput = document.querySelector('#chunk-pack-files');
const textureStatus = document.querySelector('#chunk-texture-status');
const shapes = document.querySelector('#chunk-shapes');

const playerForm=document.querySelector('#player-form');
const worldSelect=document.querySelector('#world');
const dimensionSelect=document.querySelector('#dimension');
const cxInput=document.querySelector('#cx'),czInput=document.querySelector('#cz'),sizeInput=document.querySelector('#area-size');
const convert=document.querySelector('#chunk-convert'),navStatus=document.querySelector('#chunk-nav-status');
const lastButton=document.querySelector('#chunk-last-position'),backMap=document.querySelector('#chunk-back-map');
const profile=document.querySelector('#chunk-height-profile');
const navigation=window.MinecraftNavigation;
const loadedURL=new URL(root.dataset.url,location.href);
const loadedWorld=loadedURL.searchParams.get('world'),loadedDimension=root.dataset.dimension;
const loadedCx=Number(loadedURL.searchParams.get('cx')),loadedCz=Number(loadedURL.searchParams.get('cz')),loadedSize=Number(root.dataset.size);
let previousWorld=worldSelect.value,previousDimension=dimensionSelect.value;
function syncDimensions(){
    const available=(worldSelect.selectedOptions[0]?.dataset.dimensions??'').split(',');
    for (const option of dimensionSelect.options) option.disabled=!available.includes(option.value);
    if(dimensionSelect.selectedOptions[0]?.disabled)dimensionSelect.value=[...dimensionSelect.options].find(o=>!o.disabled)?.value??'';
}
function syncLast(){lastButton.disabled=!navigation.read(worldSelect.value,dimensionSelect.value);}
function applySaved(item){cxInput.value=item.cx;czInput.value=item.cz;sizeInput.value=item.size;}
function switchSelection(){
    syncDimensions();
    const world=worldSelect.value,dim=dimensionSelect.value;
    if(world===previousWorld&&dim===previousDimension)return;
    const x=navigation.parseChunk(cxInput.value),z=navigation.parseChunk(czInput.value);
    const saved=navigation.read(world,dim);
    const newX=world===previousWorld&&convert.checked&&x!==null?navigation.convertChunk(x,previousDimension,dim):null;
    const newZ=world===previousWorld&&convert.checked&&z!==null?navigation.convertChunk(z,previousDimension,dim):null;
    if(newX!==null&&newZ!==null){
        cxInput.value=newX;czInput.value=newZ;
        navStatus.textContent='Umgerechnete Chunk-Mitte – tatsächliche Portale können abweichen.';
    }else if(saved){
        applySaved(saved);
        navStatus.textContent='Letzte Position dieser Welt und Dimension übernommen.';
    }else{
        cxInput.value='';czInput.value='';
        navStatus.textContent='Noch keine Position gemerkt. Bereich laden wählt Spieler- oder ersten gespeicherten Chunk.';
    }
    previousWorld=world;previousDimension=dim;syncLast();
}
worldSelect.addEventListener('change',switchSelection);
dimensionSelect.addEventListener('change',switchSelection);
lastButton.addEventListener('click',()=>{
    const saved=navigation.read(worldSelect.value,dimensionSelect.value);
    if(saved){applySaved(saved);navStatus.textContent='Letzte Position übernommen. Jetzt Bereich laden.';}
});
syncDimensions();syncLast();
playerForm.addEventListener('submit',()=>{
    playerForm.elements.world.value=worldSelect.value;
    playerForm.elements.size.value=sizeInput.value;
    playerForm.elements.dimension.value=dimensionSelect.value;
});
function restoreOnEntry(){
    const url=new URL(location.href);
    if(url.searchParams.has('cx')||url.searchParams.has('cz')||url.searchParams.has('fresh'))return false;
    const saved=navigation.read(loadedWorld,loadedDimension);
    if(!saved)return false;
    location.replace(navigation.urlFor(url.href,{world:loadedWorld,dimension:loadedDimension,cx:saved.cx,cz:saved.cz,size:url.searchParams.has('size')?loadedSize:saved.size}).href);
    return true;
}
function updateBackMap(){
    if(loadedDimension==='nether')backMap.href=navigation.urlFor(backMap.href,{y:Number(cut.value)}).href;
}
async function start() {
    // Dynamic import allows a readable failure if local Three.js is missing.
    let THREE;
    try { THREE = await import(root.dataset.three); }
    catch { throw new Error('Three.js fehlt oder konnte nicht geladen werden. Bitte die lokale Installation prüfen.'); }
    const centerURL=new URL(root.dataset.url,window.location.href);
    const centerX=Number(centerURL.searchParams.get('cx')), centerZ=Number(centerURL.searchParams.get('cz'));
    const dimension=root.dataset.dimension??'overworld';
    const size=Number(root.dataset.size), neighborhoodRadius=(size-1)/2;
    if(![1,3,5,7].includes(size))throw new Error('Ungültiger Chunk-Bereich.');
    const player=JSON.parse(document.querySelector('#chunk-player-data').textContent);
    const expected=size*size;
    const chunks=[], missing=[];
    let finished=0;
    async function load(cx,cz){
        const url=new URL(centerURL);
        url.searchParams.set('cx',cx); url.searchParams.set('cz',cz);
        try {
            const response=await fetch(url,{headers:{Accept:'application/json'},cache:'no-store'});
            const chunk=await response.json();
            if(!response.ok) throw new Error(chunk.message||'Chunk nicht lesbar.');
            if(chunk.chunk_x!==cx||chunk.chunk_z!==cz||(chunk.dimension??'overworld')!==dimension) throw new Error('Chunk-Koordinaten oder Dimension stimmen nicht überein.');
            chunks.push(chunk);
        } catch(error) {
            missing.push({cx,cz,message:error.message});
        } finally {
            finished++;
            status.textContent=finished+' von '+expected+' Chunks geprüft …';
        }
    }
    await load(centerX,centerZ);
    const queue=[];
    for(let dz=-neighborhoodRadius;dz<=neighborhoodRadius;dz++) for(let dx=-neighborhoodRadius;dx<=neighborhoodRadius;dx++){
        if(dx||dz) queue.push([centerX+dx,centerZ+dz]);
    }
    // At most three simultaneous reads; keep PHP and disk load bounded.
    for(let i=0;i<queue.length;i+=3) await Promise.all(queue.slice(i,i+3).map(([x,z])=>load(x,z)));
    if(!chunks.length)throw new Error('Keine gespeicherten vollständigen Chunks in diesem Bereich. Bitte andere Koordinaten wählen.');
    status.textContent='Blockflächen werden berechnet …';
    const area=createChunkArea(chunks,centerX,centerZ,size,dimension);
    const {minY,maxY,width,blockAt}=area;
    if(!area.count) throw new Error('Der Bereich enthält keine sichtbaren Blöcke.');
    const palette=area.palette.map(entry=>new THREE.Color(entry.color));
    const center=width/2;

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(dimension==='nether'?'#27232d':'#7694ad');
    const camera = new THREE.PerspectiveCamera(60,1,.05,1200);
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    host.append(renderer.domElement);
    const material = new THREE.MeshBasicMaterial({ vertexColors: true });
    const meshes = new Map();
    let atlas=null,activeMode="color",packFiles=new Map();

    const fmt = n => new Intl.NumberFormat('de-DE').format(n);
    const items = [
        ['Geladene Chunks',area.tiles.length+' / '+expected],
        ['Angewählter Bereich',width+' × '+width+' Blöcke'],
        ['Blockpositionen',fmt(area.positions)],['Nicht-Luft-Blöcke',fmt(area.count)],
        ['Blocktypen',fmt(new Set(area.palette.slice(1).map(block=>block.name)).size)],
        ['Blockzustände',fmt(area.palette.length-1)],['Belegte Höhen',area.bottom+' bis '+area.top],
        ['Blöcke mit Ersatzfarbe',fmt(area.unknown)]
    ];
    if(missing.length) items.push(['Nicht verfügbare Chunks',missing.map(m=>'('+m.cx+', '+m.cz+'): '+m.message).join(' | ')]);
    for (const [label,value] of items) {
        const dt = document.createElement('dt'); dt.textContent = label;
        const dd = document.createElement('dd'); dd.textContent = value;
        stats.append(dt,dd);
    }
    const MAX_FACES=750000;
    function rebuild(limit) {
        let visible=0;
        const nextGeometries=new Map();
        const lowerLimit=Number(lower.value);
        try {
        for(const tile of area.tiles){
            const built=buildChunkMesh(area,tile,limit,palette,atlas?.lookup??null,shapes.checked,lowerLimit,MAX_FACES-visible);
            visible+=built.faceCount;
            const geometry=new THREE.BufferGeometry();
            geometry.setAttribute('position',new THREE.Float32BufferAttribute(built.vertices,3));
            geometry.setAttribute('color',new THREE.Float32BufferAttribute(built.colors,3));
            geometry.setIndex(built.indices);
            if(atlas) geometry.setAttribute('uv',new THREE.Float32BufferAttribute(built.uvs,2));
            const key=tile.x+','+tile.z;
            nextGeometries.set(key,geometry);
        }
        }catch(error){for(const geometry of nextGeometries.values())geometry.dispose();throw error;}
        for(const [key,geometry] of nextGeometries){
            if(meshes.has(key)){
                const mesh=meshes.get(key);
                mesh.geometry.dispose();mesh.geometry=geometry;
            }else{
                const mesh=new THREE.Mesh(geometry,material);
                meshes.set(key,mesh);scene.add(mesh);
            }
        }
        status.textContent=fmt(visible)+' sichtbare Blockflächen · '+area.tiles.length+'/'+expected+' Chunks · Y '+lowerLimit+' bis '+limit
            +(missing.length?' · '+missing.length+' nicht verfügbar':'');
        status.classList.toggle('text-warning',missing.length>0);
    }

    function showPackControls(){
        packControls.hidden=renderMode.value!=='pack';
        packInput.disabled=renderMode.disabled||renderMode.value!=='pack';
    }
    async function applyRenderMode(mode){
        if(mode==='pack'&&!packFiles.size){
            textureStatus.textContent='Bitte einen entpackten Ressourcenpaket- oder PNG-Ordner auswählen. Die bisherige Ansicht bleibt aktiv.';
            showPackControls();
            return;
        }
        renderMode.disabled=true;packInput.disabled=true;
        textureStatus.classList.remove('text-warning');
        textureStatus.textContent=mode==='color'?'Blockfarben werden aktiviert …':'Texture Atlas wird erstellt …';
        let next=null;
        const previous=atlas;
        try{
            if(mode!=='color')next=await makeTextureAtlas(THREE,area.palette,renderer.capabilities.maxTextureSize,mode,packFiles);
            atlas=next;
            material.map=atlas?.texture??null;
            material.needsUpdate=true;
            rebuild(Number(cut.value));
            previous?.texture.dispose();
            activeMode=mode;
            textureStatus.textContent=mode==='color'?'Einfarbige Blöcke':mode==='sample'?
                atlas.total+' eigene Muster-Kacheln im Atlas':
                atlas.imported+' PNG-Texturen genutzt · '+atlas.fallback+' Atlas-Kacheln mit eigenem Ersatzmuster';
            if(mode==='pack'&&atlas.imported===0)textureStatus.classList.add('text-warning');
        }catch(error){
            next?.texture.dispose();
            atlas=previous;
            material.map=atlas?.texture??null;material.needsUpdate=true;
            renderMode.value=activeMode;
            textureStatus.textContent='Texturwechsel fehlgeschlagen: '+error.message;
            textureStatus.classList.add('text-warning');
            console.error(error);
        }finally{
            renderMode.disabled=false;showPackControls();
        }
    }
    renderMode.addEventListener('change',()=>{showPackControls();applyRenderMode(renderMode.value);});
    packInput.addEventListener('change',()=>{
        packFiles=indexPackFiles(packInput.files);
        if(!packFiles.size){
            textureStatus.textContent='Keine passenden PNG-Dateien gefunden. Bitte den Paketstamm oder einen flachen PNG-Ordner auswählen.';
            textureStatus.classList.add('text-warning');return;
        }
        renderMode.value='pack';applyRenderMode('pack');
    });

    const target=new THREE.Vector3();
    const keys=new Set();
    let mode='orbit', azimuth=.8, elevation=.46, radius=52, yaw=0, pitch=0;
    let drag=null;
    const clamp=(v,min,max)=>Math.min(max,Math.max(min,v));
    function orbitCamera() {
        camera.position.set(target.x+Math.sin(azimuth)*Math.cos(elevation)*radius,
            target.y+Math.sin(elevation)*radius,target.z+Math.cos(azimuth)*Math.cos(elevation)*radius);
        camera.lookAt(target);
    }
    function resetOverview() {
        mode='orbit'; keys.clear();
        azimuth=.8; elevation=.46;
        const lo=Math.max(Number(lower.value),area.bottom??minY),hi=Math.min(Number(cut.value),area.top??maxY);
        radius=Math.max(52,width*2,lo<=hi?(hi-lo+1)*1.25:0);
        target.set(center,lo<=hi?(lo+hi)/2:(Number(lower.value)+Number(cut.value))/2,center);
        orbitCamera(); flight.classList.remove('active'); overview.classList.add('active');
    }
    function flyCamera() {
        camera.rotation.set(pitch,yaw,0,'YXZ');
    }
    function resetFlight() {
        mode='fly'; keys.clear();
        const lo=Number(lower.value),hi=Number(cut.value);
        const px=player?player.x-area.originX*16:NaN,pz=player?player.z-area.originZ*16:NaN;
        const playerTile=area.tiles.some(t=>px>=t.x&&px<t.x+16&&pz>=t.z&&pz<t.z+16);
        if(playerTile&&player.y>=lo&&player.y<=hi){camera.position.set(px,player.y+1.6,pz);}
        else {
            let top=lo-1;
            for(let y=Math.min(hi,area.top);y>=lo;y--){if(blockAt(center,y,center,hi,lo)){top=y;break;}}
            let startY=top+2.7;
            if(dimension==='nether'){
                for(let y=Math.min(hi-1,Math.floor((lo+hi)/2));y>=lo;y--){
                    if(!blockAt(center,y,center,hi,lo)&&!blockAt(center,y+1,center,hi,lo)){startY=y+1.5;break;}
                }
            }
            camera.position.set(center+.5,startY,center+.5);
        }
        yaw=0; pitch=-.12; flyCamera(); host.focus();
        flight.classList.add('active'); overview.classList.remove('active');
    }

    host.addEventListener('contextmenu',e=>e.preventDefault());
    host.addEventListener('pointerdown',e=>{
        if(e.button!==0 && e.button!==2) return;
        host.focus(); host.setPointerCapture(e.pointerId);
        drag={id:e.pointerId,x:e.clientX,y:e.clientY,button:e.button};
    });
    host.addEventListener('pointermove',e=>{
        if(!drag||drag.id!==e.pointerId) return;
        const dx=e.clientX-drag.x,dy=e.clientY-drag.y; drag.x=e.clientX;drag.y=e.clientY;
        if(mode==='fly') {
            yaw-=dx*.006; pitch=clamp(pitch-dy*.006,-1.55,1.55);flyCamera();
        } else if(drag.button===2) {
            const right=new THREE.Vector3(1,0,0).applyQuaternion(camera.quaternion);
            const up=new THREE.Vector3(0,1,0).applyQuaternion(camera.quaternion);
            target.addScaledVector(right,-dx*radius*.0018).addScaledVector(up,dy*radius*.0018);
            orbitCamera();
        } else {
            azimuth-=dx*.008;elevation=clamp(elevation+dy*.008,-1.45,1.45);orbitCamera();
        }
    });
    const endDrag=e=>{if(drag?.id===e.pointerId)drag=null;};
    host.addEventListener('pointerup',endDrag);
    host.addEventListener('pointercancel',endDrag);
    host.addEventListener('lostpointercapture',endDrag);
    host.addEventListener('wheel',e=>{
        if(mode!=='orbit')return;
        e.preventDefault();radius=clamp(radius*Math.exp(e.deltaY*.001),3,650);orbitCamera();
    },{passive:false});
    const movementKeys=['KeyW','KeyA','KeyS','KeyD','Space','ShiftLeft','ShiftRight'];
    host.addEventListener('keydown',e=>{
        if(e.code==='Escape'){resetOverview();return;}
        if(mode==='fly' && movementKeys.includes(e.code)){e.preventDefault();keys.add(e.code);}
    });
    window.addEventListener('keyup',e=>keys.delete(e.code));
    window.addEventListener('blur',()=>keys.clear());
    host.addEventListener('blur',()=>keys.clear());
    overview.addEventListener('click',resetOverview);
    flight.addEventListener('click',resetFlight);
    function syncCuts(changed){
        if(Number(lower.value)>Number(cut.value)){if(changed===lower)cut.value=lower.value;else lower.value=cut.value;}
        lowerValue.textContent=lower.value;cutValue.textContent=cut.value;
        if(profile)profile.value=[...profile.options].some(o=>o.value===lower.value+","+cut.value)?lower.value+","+cut.value:"";
        updateBackMap();
    }
    let lastDraw=null;
    function drawCuts(reset=true){
        try{rebuild(Number(cut.value));lastDraw={lo:lower.value,hi:cut.value,shapes:shapes.checked};if(reset)resetOverview();}
        catch(error){
            if(lastDraw){lower.value=lastDraw.lo;cut.value=lastDraw.hi;shapes.checked=lastDraw.shapes;syncCuts(cut);}
            status.textContent=error.message;status.classList.add('text-warning');
        }
    }
    for(const input of [lower,cut]){input.addEventListener('input',()=>syncCuts(input));input.addEventListener('change',()=>{syncCuts(input);drawCuts();});}
    shapes.addEventListener('change',()=>drawCuts(false));
    if(profile)profile.addEventListener('change',()=>{
        if(!profile.value)return;
        const [lo,hi]=profile.value.split(',').map(Number);
        lower.value=lo;cut.value=hi;syncCuts(cut);drawCuts();
    });

    function resize(){
        const w=Math.max(host.clientWidth,1),h=Math.max(host.clientHeight,1);
        renderer.setSize(w,h,false);camera.aspect=w/h;camera.updateProjectionMatrix();
    }
    new ResizeObserver(resize).observe(host);
    resize(); resetOverview();
    for(const input of [lower,cut,overview,flight,renderMode,shapes])input.disabled=false;
    syncCuts(cut);drawCuts();
    if(profile)profile.disabled=false;
    if(lastDraw){navigation.write(loadedWorld,loadedDimension,{cx:loadedCx,cz:loadedCz,size:loadedSize});syncLast();}
    showPackControls();
    let previous=performance.now();
    function frame(now){
        const dt=Math.min((now-previous)/1000,.05);previous=now;
        if(mode==='fly'){
            const direction=new THREE.Vector3(
                Number(keys.has('KeyD'))-Number(keys.has('KeyA')),0,
                Number(keys.has('KeyS'))-Number(keys.has('KeyW'))
            ).applyAxisAngle(new THREE.Vector3(0,1,0),yaw);
            direction.y=Number(keys.has('Space'))-Number(keys.has('ShiftLeft')||keys.has('ShiftRight'));
            if(direction.lengthSq())camera.position.addScaledVector(direction.normalize(),dt*7);
        }
        position.textContent='Kamera X '+(area.originX*16+camera.position.x).toFixed(1)+' · Y '+camera.position.y.toFixed(1)+' · Z '+(area.originZ*16+camera.position.z).toFixed(1);
        renderer.render(scene,camera);requestAnimationFrame(frame);
    }
    requestAnimationFrame(frame);
}
if(!restoreOnEntry())start().catch(error=>{status.textContent=error.message;status.classList.add('text-warning');console.error(error);});
