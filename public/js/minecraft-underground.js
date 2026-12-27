window.minecraftUnderground = function ({map, layer, regions, coordinates, toMapCoordinates, openWaypoint}) {
    const cfg = JSON.parse(document.getElementById('minecraft-underground-config').textContent);
    const drawn = new Map();
    const dimension = cfg.dimension ?? 'overworld';
    const nether = dimension === 'nether';
    const minY = cfg.minY ?? -64, maxY = cfg.maxY ?? 319;
    const quickLevels = nether ? [15,32,64,96,120,128] : [-59,-54,-32,0,32,64];
    let y = cfg.initialY ?? -54, revision = 0, running = false, timer, pointer = null;
    let panel, status, spinner, slider, input, pending, busyOverlay, busyText;
    let legendPanel, legendList, legendSummary, legendSearch, filterSelect;
    let filter = 'all';
    const matches = b => filter === 'all' || (filter === 'ore' && b.category === 'ore') ||
        (filter === 'diamond' && isDiamond(b)) || (filter === 'air' && b.category === 'air') ||
        (filter === 'ancient' && b.id === 'minecraft:ancient_debris') || (filter === 'lava' && b.id === 'minecraft:lava') ||
        (filter === 'block:' + b.id);
    const diamonds = L.layerGroup().addTo(layer);
    const isDiamond = b => b?.id === 'minecraft:diamond_ore' || b?.id === 'minecraft:deepslate_diamond_ore';
    const blockLabel = b => b ? `${isDiamond(b) ? '💎 ' : ''}${b.name}` : '–';
    function refreshDiamonds() {
        diamonds.clearLayers();
        if (!active() || map.getZoom() < 3 || !matches({id:'minecraft:diamond_ore',category:'ore'}) && !matches({id:'minecraft:deepslate_diamond_ore',category:'ore'})) return;
        const size = map.getZoom() >= 4 ? 14 : 8;
        const icon = L.divIcon({className:'minecraft-diamond-symbol',iconSize:[size,size],iconAnchor:[size/2,size/2],html:`<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 16 16" aria-hidden="true"><path d="M1 5 5 1h6l4 4-7 10z" fill="#35f5ed" stroke="#102e38" stroke-width="1.3"/><path d="M1 5h14M5 1l3 14 3-14" fill="none" stroke="#eaffff" stroke-width="0.8"/></svg>`});
        const bounds = map.getBounds();
        for (const item of drawn.values()) {
            for (const i of item.diamondPositions) {
                if (!matches(item.meta.palette[item.view.getUint16(i*2,true)])) continue;
                const pos = toMapCoordinates(item.meta.region_x*512 + i%512 + 0.5,item.meta.region_z*512 + Math.floor(i/512) + 0.5);
                if (bounds.contains(pos)) L.marker(pos,{icon,interactive:false,keyboard:false,pane:'overlayPane'}).addTo(diamonds);
            }
        }
    }
    function setLoading(value) {
        spinner.classList.toggle('d-none', !value);
        busyOverlay.style.display = value ? 'flex' : 'none';
        busyOverlay.setAttribute('aria-hidden', String(!value));
        panel.setAttribute('aria-busy', String(value));
    }
    function loadingMessage(text) {
        status.textContent = text;
        busyText.textContent = text;
    }
    const active = () => map.hasLayer(layer);
    const keyOf = r => `${r.region_x},${r.region_z}`;
    const boundsOf = r => L.latLngBounds(toMapCoordinates(r.region_x*512,r.region_z*512),toMapCoordinates((r.region_x+1)*512,(r.region_z+1)*512));
    function remove(key) {
        const item = drawn.get(key);
        if (!item) return;
        layer.removeLayer(item.overlay); URL.revokeObjectURL(item.url); drawn.delete(key);
    }
    function schedule(reset = false) {
        revision++;
        if (reset) { for (const key of drawn.keys()) remove(key); diamonds.clearLayers(); map.closePopup(); refreshLegend(); }
        clearTimeout(timer);
        if (active()) {
            const needsData = running || regions.some(r => map.getBounds().intersects(boundsOf(r)) && !drawn.has(keyOf(r)));
            setLoading(needsData);
            if (needsData) loadingMessage(`Y ${y}: Untergrund wird geladen …`);
            timer = setTimeout(render, 120);
        } else { setLoading(false); }
    }
    function commit(value) {
        if (!Number.isInteger(value) || value < minY || value > maxY) {input.value = y; slider.value = y; pending.textContent = ''; return;}
        slider.value = input.value = value; pending.textContent = '';
        if (y === value) return;
        y = value; schedule(true); if (pointer) showPoint(pointer);
    }
    function node(tag, text, cls) { const el = document.createElement(tag); if (text) el.textContent = text; if (cls) el.className = cls; return el; }
    function button(text, fn) { const b = node('button',text,'btn btn-sm btn-outline-secondary'); b.type='button'; b.addEventListener('click',fn); return b; }
    const control = L.control({position:'bottomright'});
    control.onAdd = () => {
        panel = node('div',null,'minecraft-relief-control');
        panel.style.width = 'min(260px, 65vw)'; panel.style.background = '#fff'; panel.style.color='#212529'; panel.style.padding='10px';
        L.DomEvent.disableClickPropagation(panel); L.DomEvent.disableScrollPropagation(panel);
        panel.append(node('strong',nether ? 'Nether - Höhe Y' : 'Untergrund - Höhe Y'));
        const row = node('div',null,'d-flex align-items-center gap-1 mt-1');
        input = node('input',null,'form-control form-control-sm'); input.type='number'; input.min=minY; input.max=maxY; input.step=1; input.value=y; input.setAttribute('aria-label','Höhe Y');
        input.addEventListener('change',()=>commit(input.valueAsNumber));
        input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();commit(input.valueAsNumber);}});
        row.append(button('−',()=>commit(Math.max(minY,y-1))),input,button('+',()=>commit(Math.min(maxY,y+1))));
        slider = node('input',null,'form-range mt-2'); slider.type='range'; slider.min=minY; slider.max=maxY; slider.step=1; slider.value=y; slider.setAttribute('aria-label','Untergrundhöhe');
        pending = node('div',null,'small'); slider.addEventListener('input',()=>{pending.textContent=`Gewählte Höhe: ${slider.value}`;}); slider.addEventListener('change',()=>commit(Number(slider.value)));
        const quick = node('div',null,'d-flex flex-wrap gap-1'); for(const v of quickLevels)quick.append(button(String(v),()=>commit(v)));
        const loadingRow = node('div',null,'d-flex align-items-center gap-2 mt-2');
        spinner = node('span',null,'spinner-border spinner-border-sm text-primary flex-shrink-0 d-none'); spinner.setAttribute('aria-hidden','true');
        status = node('div','Bereit','small'); status.setAttribute('role','status');
        loadingRow.append(spinner,status);
        panel.append(row,slider,pending,quick,button('Neu laden',()=>schedule(true)),loadingRow); panel.hidden=true; return panel;
    };
    control.addTo(map);
    // Prominent map-level loading indicator, independent of the small control spinner.
    busyOverlay = node('div');
    busyOverlay.style.cssText = 'position:absolute;top:14px;left:50%;transform:translateX(-50%);z-index:1000;display:none;align-items:center;gap:12px;max-width:70%;padding:12px 18px;border:2px solid #495057;border-radius:8px;background:#fff;color:#17212b;box-shadow:0 2px 8px #0005;pointer-events:none;font-size:14px;';
    busyOverlay.setAttribute('aria-hidden','true');
    const busyIcon = node('span',null,'spinner-border text-primary flex-shrink-0');
    busyIcon.setAttribute('aria-hidden','true');
    const busyCopy = node('div');
    busyCopy.append(node('strong','Untergrundkarte wird geladen / gerendert …'));
    busyText = node('div','Bitte warten …');
    busyCopy.append(busyText); busyOverlay.append(busyIcon,busyCopy);
    map.getContainer().append(busyOverlay);
    // Filter operate on the already decoded region data, without network requests.
    function applyFilter(item) {
        if (filter === 'all') { item.overlay.setUrl(item.url); return; }
        const canvas = document.createElement('canvas'); canvas.width = canvas.height = 512;
        const ctx = canvas.getContext('2d'), img = ctx.createImageData(512,512);
        const palette = item.meta.palette.map(b => {
            const c = parseInt((/^#[0-9a-f]{6}$/i.test(b.color)?b.color:'#AA8CB4').slice(1),16);
            return matches(b) ? [c>>16,(c>>8)&255,c&255] : [30,32,38];
        });
        for (let i=0;i<262144;i++) {
            const rgb=palette[item.view.getUint16(i*2,true)]; if (!rgb) continue;
            const j=i*4; img.data[j]=rgb[0]; img.data[j+1]=rgb[1]; img.data[j+2]=rgb[2]; img.data[j+3]=255;
        }
        ctx.putImageData(img,0,0);
        item.overlay.setUrl(canvas.toDataURL('image/png'));
    }
    function selectFilter(value) {
        filter=value;
        for (const item of drawn.values()) applyFilter(item);
        refreshLegend(); refreshDiamonds();
    }
    const num = n => n.toLocaleString('de-DE');
    function refreshLegend() {
        if (!legendList) return;
        const blocks=new Map(); let total=0, selected=0;
        for (const item of drawn.values()) {
            for (const b of item.meta.palette) {
                const count=Number(item.meta.block_counts?.[b.id] ?? 0);
                if (!Number.isFinite(count) || count<=0) continue;
                total+=count; if(matches(b)) selected+=count;
                if (!blocks.has(b.id)) blocks.set(b.id,{...b,count:0});
                blocks.get(b.id).count+=count;
            }
        }
        const items=[...blocks.values()].sort((a,b)=>b.count-a.count || a.name.localeCompare(b.name,'de'));
        legendSummary.textContent=`${drawn.size} geladene Regionen · ${items.length} Blocktypen · ${num(selected)} von ${num(total)} Blöcken hervorgehoben`;
        const presets=nether ? [['all','Alle Blöcke'],['ore','Alle Erze'],['ancient','Antiker Schrott'],['lava','Lava'],['air','Höhlen / Luft']] : [['all','Alle Blöcke'],['ore','Alle Erze'],['diamond','💎 Diamanterz'],['air','Höhlen / Luft']];
        filterSelect.replaceChildren();
        if (filter.startsWith('block:')) { const id=filter.slice(6); presets.push([filter,blocks.get(id)?.name ?? id]); }
        for (const [value,label] of presets) { const opt=node('option',label); opt.value=value; filterSelect.append(opt); }
        filterSelect.value=filter;
        const q=legendSearch.value.trim().toLocaleLowerCase('de');
        legendList.replaceChildren();
        for (const b of items) {
            if (!`${b.name} ${b.id}`.toLocaleLowerCase('de').includes(q)) continue;
            const row=button('',()=>selectFilter(filter==='block:'+b.id?'all':'block:'+b.id));
            row.className='btn btn-sm d-flex align-items-center gap-2 text-start w-100 border mb-1';
            row.style.color='#17212b'; row.style.background=filter==='block:'+b.id?'#dbeafe':'#fff';
            row.style.setProperty('border-color',filter==='block:'+b.id?'#174b85':'#68717b','important');
            row.style.boxShadow=filter==='block:'+b.id?'inset 0 0 0 2px #174b85':'none';
            row.style.minHeight='36px'; row.style.fontSize='14px';
            row.addEventListener('focus',()=>{row.style.outline='3px solid #174b85';row.style.outlineOffset='-3px';});
            row.addEventListener('blur',()=>{row.style.outline='';row.style.outlineOffset='';});
            row.setAttribute('aria-pressed',String(filter==='block:'+b.id)); row.title=b.id;
            const swatch=node('span'); swatch.style.cssText='width:14px;height:14px;border:1px solid #777;flex-shrink:0;'; swatch.style.backgroundColor=b.color;
            const name=node('span',blockLabel(b),'flex-grow-1'); name.style.overflowWrap='anywhere';
            const count=node('span',num(b.count),'text-nowrap');
            count.style.cssText='color:#17212b;font-size:1em;font-weight:700;font-variant-numeric:tabular-nums;flex-shrink:0;';
            row.append(swatch,name,count); legendList.append(row);
        }
        if (!legendList.children.length) legendList.append(node('div',items.length?'Keine passenden Blocktypen.':'Noch keine Blockdaten geladen.'));
    }
    const legendControl=L.control({position:'bottomleft'});
    legendControl.onAdd=()=>{
        legendPanel=node('div',null,'minecraft-relief-control');
        legendPanel.style.cssText='width:min(340px,42vw);padding:10px;background:#fff;color:#17212b;font-size:14px;line-height:1.45;';
        const details=node('details'); details.open=true;
        const title=node('summary','Blocklegende & Erzfilter'); title.style.fontWeight='bold';
        legendSummary=node('div',null,'my-1'); legendSummary.style.fontWeight='500';
        filterSelect=node('select',null,'form-select form-select-sm my-1'); filterSelect.setAttribute('aria-label','Blockfilter');
        filterSelect.addEventListener('change',()=>selectFilter(filterSelect.value));
        legendSearch=node('input',null,'form-control form-control-sm my-1'); legendSearch.type='search'; legendSearch.placeholder='Block suchen …'; legendSearch.setAttribute('aria-label','Block suchen');
        legendSearch.addEventListener('input',refreshLegend);
        legendList=node('div'); legendList.style.cssText='overflow-y:auto;max-height:min(230px,30vh);';
        const reset=button('Filter zurücksetzen',()=>{legendSearch.value='';selectFilter('all');});
        reset.style.cssText='color:#17212b;background:#fff;border-color:#68717b;font-weight:600;';
        for (const field of [filterSelect,legendSearch]) { field.style.fontSize='14px'; }
        details.append(title,legendSummary,filterSelect,legendSearch,legendList,reset);
        legendPanel.append(details); legendPanel.hidden=true;
        L.DomEvent.disableClickPropagation(legendPanel); L.DomEvent.disableScrollPropagation(legendPanel);
        legendPanel.addEventListener('keydown',e=>e.stopPropagation());
        refreshLegend(); return legendPanel;
    };
    legendControl.addTo(map);
    function sync() { panel.hidden=!active(); legendPanel.hidden=!active(); pointer=null; if(active()) { coordinates.textContent=`Untergrund Y: ${y}`; schedule(); } else { schedule(true); coordinates.textContent='X: – | Y: – | Z: – | Biom: –'; } }
    map.on('baselayerchange',sync);
    map.on('moveend zoomend resize',()=>{if(active()){refreshDiamonds();schedule();}});
    map.on('mouseout',()=>{pointer=null;});
    async function render() {
        if(running || !active())return;
        running=true; const stamp=revision, level=y; let errors=0, hits=0, fresh=0;
        try {
            const visible=regions.filter(r=>map.getBounds().intersects(boundsOf(r)));
            const keys=new Set(visible.map(keyOf)); for(const key of drawn.keys())if(!keys.has(key))remove(key);
            refreshLegend(); refreshDiamonds();
            for(const r of visible){
                if(stamp!==revision || !active())break;
                const key=keyOf(r); if(drawn.has(key))continue;
                loadingMessage(`Y ${level}: ${drawn.size}/${visible.length} Regionen · Region ${r.region_x}, ${r.region_z} wird geladen / geprüft …`);
                try {
                    const response=await fetch(cfg.url,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify({world:cfg.world,region:`r.${r.region_x}.${r.region_z}.mca`,y:level,dimension}),cache:'no-store'});
                    if(!response.ok)throw new Error(`HTTP ${response.status}`);
                    const meta=await response.json();
                    if(stamp!==revision || !active())break;
                    if(meta.format_version!==1 || (meta.dimension ?? 'overworld')!==dimension || meta.y!==level || meta.region_x!==r.region_x || meta.region_z!==r.region_z || meta.raw_bytes!==524288 || !Array.isArray(meta.palette))throw new Error('Ungültige Metadaten');
                    loadingMessage(`Y ${level}: ${drawn.size}/${visible.length} Regionen · Kartendaten werden ${meta.from_cache ? 'aus dem Cache geladen' : 'dargestellt'} …`);
                    const data=await fetch(meta.data_url,{cache:'force-cache'}); if(!data.ok)throw new Error(`Binärdaten: HTTP ${data.status}`);
                    const buf=await new Response(data.body.pipeThrough(new DecompressionStream('gzip'))).arrayBuffer();
                    if(buf.byteLength!==524288)throw new Error('Ungültige Dateigröße');
                    if(stamp!==revision || !active())break;
                    const view=new DataView(buf), canvas=document.createElement('canvas');canvas.width=canvas.height=512;
                    const ctx=canvas.getContext('2d'), img=ctx.createImageData(512,512);
                    const diamondIndices = new Set(meta.palette.map((b,i)=>isDiamond(b)?i:-1).filter(i=>i>=0));
                    const diamondPositions = [];
                    const colors=meta.palette.map(p=>parseInt((/^#[0-9a-f]{6}$/i.test(p.color)?p.color:'#AA8CB4').slice(1),16));
                    for(let i=0;i<262144;i++){const idx=view.getUint16(i*2,true); if(idx===65535)continue; if(idx>=colors.length)throw new Error('Ungültiger Palettenindex');if(diamondIndices.has(idx))diamondPositions.push(i);const c=colors[idx],j=i*4;img.data[j]=c>>16;img.data[j+1]=(c>>8)&255;img.data[j+2]=c&255;img.data[j+3]=255;}
                    ctx.putImageData(img,0,0);
                    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
                    if(stamp!==revision || !active())break; if(!blob)throw new Error('Canvas nicht verfügbar');
                    const url=URL.createObjectURL(blob),overlay=L.imageOverlay(url,boundsOf(r),{interactive:false,className:'minecraft-surface-image'}).addTo(layer);
                    const item={meta,view,url,overlay,diamondPositions}; drawn.set(key,item); applyFilter(item); refreshLegend(); refreshDiamonds(); if(meta.from_cache)hits++;else fresh++;
                    if(pointer)showPoint(pointer);
                }catch(e){errors++;console.warn('Untergrund',key,e);}
            }
            if(stamp===revision)status.textContent=`Y ${level}: ${drawn.size}/${visible.length} Regionen · ${fresh} neu / ${hits} Cache${errors?` · ${errors} Fehler – Neu laden`:''}`;
        }catch(e){if(stamp===revision && active())status.textContent='Untergrund konnte nicht geladen werden – Neu laden'; console.warn('Untergrund',e);}
        finally{running=false;if(stamp!==revision && active())schedule();else setLoading(false);}
    }
    function lookup(p){const rx=Math.floor(p.x/512),rz=Math.floor(p.z/512),item=drawn.get(`${rx},${rz}`);if(!item)return null;const idx=item.view.getUint16(((p.z-rz*512)*512+p.x-rx*512)*2,true);return item.meta.palette[idx]??null;}
    function showPoint(p){pointer=p;const b=lookup(p);coordinates.title='Y = ausgewählte Untergrundebene';coordinates.textContent=`X: ${p.x} | Y: ${y} | Z: ${p.z} | Block: ${blockLabel(b)}`;}
    function openPoint(event){const x=Math.floor(event.latlng.lng),z=Math.floor(-event.latlng.lat),b=lookup({x,z}),level=y;const content=node('div');content.append(node('strong',b?blockLabel(b):'Keine Blockdaten'),node('div',`X: ${x} | Y: ${level} | Z: ${z}`));if(b){content.append(node('div',b.id,'small'),node('div','Fundort, keine geprüfte sichere Standposition.','small mt-2'));if(typeof openWaypoint==='function')content.append(button('Als Wegpunkt speichern',()=>openWaypoint({x,y:level,z})));}content.append(window.MinecraftNavigation.link(x,z,level));L.popup().setLatLng(toMapCoordinates(x+0.5,z+0.5)).setContent(content).openOn(map);}
    if(active()) sync();
    return {showPoint,openPoint,setY:commit};
};
