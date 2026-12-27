document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('minecraft-map');
    if (!container) return;
    const {regions, player} = JSON.parse(document.getElementById('minecraft-nether-data').textContent);
    if (!Array.isArray(regions) || !regions.length) return;

    const toMapCoordinates = (x, z) => [-z, x];
    const map = L.map(container, {crs: L.CRS.Simple, minZoom: -8, maxZoom: 5, zoomSnap: 0.5, preferCanvas: true});
    const layer = L.layerGroup().addTo(map);
    const boundaries = L.layerGroup();
    map.createPane('nether-boundaries').style.zIndex = '450';
    const allBounds = L.latLngBounds([]);
    for (const r of regions) {
        const bounds = L.latLngBounds(toMapCoordinates(r.region_x*512,r.region_z*512),toMapCoordinates((r.region_x+1)*512,(r.region_z+1)*512));
        allBounds.extend(bounds);
        L.rectangle(bounds,{pane:'nether-boundaries',color:'#cbd5e1',weight:1,dashArray:'6 5',fill:false,interactive:false}).addTo(boundaries);
    }
    const fit = () => map.fitBounds(allBounds, {padding:[30,30],maxZoom:0,animate:false});
    if (!window.MinecraftNavigation.focus(map)) fit();
    L.control.layers({}, {'Regionsgrenzen':boundaries}, {position:'topright'}).addTo(map);
    const coordinates = document.getElementById('map-coordinates');
    const slices = window.minecraftUnderground({map,layer,regions,coordinates,toMapCoordinates});
    map.on('mousemove',e=>slices.showPoint({x:Math.floor(e.latlng.lng),z:Math.floor(-e.latlng.lat)}));
    map.on('click',slices.openPoint);
    document.getElementById('nether-fit').addEventListener('click',fit);

    if (player && [player.x,player.z].every(Number.isFinite) &&
        (player.projected === true || Number.isFinite(player.y))) {
        const projected = player.projected === true;
        const pos = toMapCoordinates(player.x+0.5,player.z+0.5);
        const marker=L.circleMarker(pos,{
            pane:'markerPane',radius:projected?9:7,color:projected?'#fbbf24':'#fff',
            weight:2,fillColor:projected?'#fbbf24':'#3b82f6',fillOpacity:projected?0.12:1,
            dashArray:projected?'4 3':null
        }).addTo(map);
        marker.bindTooltip(projected
            ? `Oberwelt-Position (8:1): X ${player.x} / Z ${player.z} – kein tatsächlicher Nether-Standort`
            : `Spieler: ${player.x} / ${player.y} / ${player.z}`);
        document.getElementById('nether-player')?.addEventListener('click',()=>{
            // A projected Nether position has no corresponding Y coordinate.
            if(!projected) slices.setY(Math.max(0,Math.min(255,Math.floor(player.y))));
            map.flyTo(pos,Math.max(map.getZoom(),1),{duration:0.65});
        });
    }
});
