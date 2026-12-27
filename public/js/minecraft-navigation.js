/* Shared navigation only; no renderer or game files involved. */
(() => {
    const limit = 1875000;
    const validChunk = n => Number.isInteger(n) && Math.abs(n) <= limit;
    const validSize = n => [1,3,5,7].includes(n);
    const validDimension = d => ['overworld','nether'].includes(d);
    const parseChunk = value => typeof value === 'string' && /^-?\d+$/.test(value) && validChunk(Number(value)) ? Number(value) : null;
    const blockToChunk = n => Math.floor(n / 16);
    function convertChunk(n, from, to) {
        if (!validChunk(n) || !validDimension(from) || !validDimension(to)) return null;
        if (from === to) return n;
        // The middle block of the selected chunk is the reference, not a portal search.
        const block = n * 16 + 8;
        const result = blockToChunk(from === 'overworld' ? block / 8 : block * 8);
        return validChunk(result) ? result : null;
    }
    const key = (world, dimension) => 'mwe.navigation.v1:' + JSON.stringify([world,dimension]);
    function read(world, dimension) {
        try {
            const item = JSON.parse(localStorage.getItem(key(world,dimension)));
            return item && validChunk(item.cx) && validChunk(item.cz) && validSize(item.size) ? item : null;
        } catch { return null; }
    }
    function write(world, dimension, item) {
        if (!validDimension(dimension) || !validChunk(item.cx) || !validChunk(item.cz) || !validSize(item.size)) return;
        try { localStorage.setItem(key(world,dimension),JSON.stringify({cx:item.cx,cz:item.cz,size:item.size})); } catch {}
    }
    function urlFor(base, fields) {
        const url = new URL(base, location.href);
        for (const [k,v] of Object.entries(fields)) {
            if (v !== undefined && v !== null) url.searchParams.set(k,String(v)); else url.searchParams.delete(k);
        }
        return url;
    }
    function config() {
        const el = document.getElementById('minecraft-navigation-config');
        return el ? JSON.parse(el.textContent) : null;
    }
    function link(x,z,y=null) {
        const cfg = config();
        const cx = blockToChunk(x), cz = blockToChunk(z);
        if (!cfg || !validChunk(cx) || !validChunk(cz)) return document.createDocumentFragment();
        const a = document.createElement('a');
        a.className = 'btn btn-sm btn-outline-primary mt-2 d-block';
        a.textContent = 'Diesen Chunk in 3D öffnen';
        a.href = urlFor(cfg.url,{world:cfg.world,dimension:cfg.dimension,cx,cz,size:3,y}).href;
        return a;
    }
    function focus(map) {
        const params = new URL(location.href).searchParams;
        const cx = parseChunk(params.get('cx')), cz = parseChunk(params.get('cz'));
        if (cx === null || cz === null) return false;
        const s = Number(params.get('size')), size = validSize(s) ? s : 1;
        const r = (size-1)/2;
        const bounds = L.latLngBounds([-(cz-r)*16,(cx-r)*16],[-(cz+r+1)*16,(cx+r+1)*16]);
        L.rectangle(bounds,{color:'#38bdf8',weight:2,fill:false,interactive:false,dashArray:'6 4'}).addTo(map);
        map.fitBounds(bounds,{padding:[40,40],maxZoom:3,animate:false});
        return true;
    }
    window.MinecraftNavigation = {validChunk,validSize,parseChunk,blockToChunk,convertChunk,read,write,urlFor,link,focus};
})();
