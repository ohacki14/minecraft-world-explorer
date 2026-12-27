document.addEventListener('DOMContentLoaded', () => {

    const mapElement = document.getElementById('minecraft-map');
    const dataElement = document.getElementById('minecraft-map-data');
    const coordinates = document.getElementById('map-coordinates');

    if (!mapElement || !dataElement) {
        return;
    }

    const regions = JSON.parse(dataElement.textContent);

    // Leaflet initialisieren
    const map = L.map(mapElement, {
        crs: L.CRS.Simple,
        minZoom: -6,
        maxZoom: 5,
        zoomSnap: 0.5,
        preferCanvas: true,
        attributionControl: false
    });

    // Kartenebenen
    const chunkLayer = L.layerGroup();
    const heightmapLayer = L.layerGroup();
    const surfaceLayer = L.layerGroup();
    const reliefLayer = L.layerGroup();

    // Optionale Kartenebenen
    // const regionLayer = L.layerGroup().addTo(map);
    // const originLayer = L.layerGroup().addTo(map);

    const regionLayer = L.layerGroup();
    const originLayer = L.layerGroup();

    const bounds = L.latLngBounds([]);

    // Minecraft Z wächst nach Süden.
    // Leaflet Y wächst nach Norden.
    function toMapCoordinates(x, z) {
        return [-z, x];
    }

    // Kartenbilder aus den JSON-Daten laden
    function loadImageLayer(elementId, layer, className, options = {}) {

        const element = document.getElementById(elementId);

        if (!element) {
            console.warn(`Kartendaten fehlen: ${elementId}`);
            return;
        }

        const mapRegions = JSON.parse(element.textContent);

        mapRegions.forEach(region => {

            const imageBounds = L.latLngBounds(
                [-region.max_z, region.min_x],
                [-region.min_z, region.max_x]
            );

            L.imageOverlay(
                region.image_url,
                imageBounds,
                {
                    opacity: 1,
                    interactive: false,
                    className: className,
                    minecraftImageUrl: region.image_url,
                    ...options
                }
            ).addTo(layer);

        });

    }

    // Farbige Landschaftskarte laden
    loadImageLayer(
        'minecraft-surface-data',
        surfaceLayer,
        'minecraft-surface-image'
    );

    // Höhenkarte laden
    loadImageLayer(
        'minecraft-heightmap-data',
        heightmapLayer,
        'minecraft-heightmap-image'
    );

    // Eigene Bild-Panes: Relief über Landschaft, aber unter Regionslinien.
    map.createPane('minecraftReliefBase').style.zIndex = '210';
    map.createPane('minecraftReliefShade').style.zIndex = '220';
    map.getPane('minecraftReliefBase').style.pointerEvents = 'none';
    map.getPane('minecraftReliefShade').style.pointerEvents = 'none';

    // Reliefkarte laden
    loadImageLayer(
        'minecraft-relief-data',
        reliefLayer,
        'minecraft-relief-image',
        { pane: 'minecraftReliefShade' }
    );

    // Die vorhandenen Kartenbilder überblenden. 100 % = bisheriges Relief.
    const reliefImages = reliefLayer.getLayers().slice();
    const boundsKey = image => image.getBounds().toBBoxString();
    const surfaceByBounds = new Map(surfaceLayer.getLayers().map(image => [boundsKey(image), image]));
    const reliefPairs = [];
    let reliefIntensity = 100;
    for (const shaded of reliefImages) {
        const surface = surfaceByBounds.get(boundsKey(shaded));
        if (!surface) continue;
        // Separates Overlay: Die normale Landschaftskarte bleibt unverändert.
        const base = L.imageOverlay(surface.options.minecraftImageUrl, shaded.getBounds(), {
            pane: 'minecraftReliefBase', interactive: false,
            className: 'minecraft-surface-image', opacity: 1
        });
        const pair = { shaded, base, loaded: false };
        base.on('load', () => {
            pair.loaded = true;
            shaded.setOpacity(reliefIntensity / 100);
        });
        base.on('error', () => {
            pair.loaded = false;
            shaded.setOpacity(1);
        });
        reliefPairs.push(pair);
        base.addTo(reliefLayer);
    }

    // Standardansicht mit automatischer Ersatzansicht
    if (reliefLayer.getLayers().length > 0) {
        reliefLayer.addTo(map);
    } else if (surfaceLayer.getLayers().length > 0) {
        surfaceLayer.addTo(map);
    } else if (heightmapLayer.getLayers().length > 0) {
        heightmapLayer.addTo(map);
    } else {
        chunkLayer.addTo(map);
    }

    // Gespeicherte Chunks zeichnen
    regions.forEach(region => {

        region.chunks.forEach(chunk => {

            const x = chunk.block_x;
            const z = chunk.block_z;

            const chunkBounds = [
                toMapCoordinates(x, z),
                toMapCoordinates(x + 16, z + 16)
            ];

            const rectangle = L.rectangle(chunkBounds, {
                color: '#315b83',
                weight: 0.5,
                fillColor: '#478ac2',
                fillOpacity: 0.85
            });

            rectangle.bindTooltip(
                `Chunk: ${chunk.chunk_x}, ${chunk.chunk_z}<br>` +
                `Block: ${x}, ${z}<br>` +
                `Gespeichert: ${chunk.last_modified ?? 'Unbekannt'}`,
                {
                    sticky: true
                }
            );

            rectangle.addTo(chunkLayer);

            bounds.extend(chunkBounds);

        });

        // Regionsgrenzen zeichnen
        const regionX = region.region_x * 512;
        const regionZ = region.region_z * 512;

        L.rectangle([
            toMapCoordinates(regionX, regionZ),
            toMapCoordinates(regionX + 512, regionZ + 512)
        ], {
            color: '#e0e6ed',
            weight: 2,
            fill: false,
            dashArray: '6, 6',
            interactive: false
        }).addTo(regionLayer);

    });

    // Koordinatenursprung markieren
    L.circleMarker(toMapCoordinates(0, 0), {
        radius: 7,
        color: '#ffffff',
        weight: 2,
        fillColor: '#ffc107',
        fillOpacity: 1
    })
        .bindTooltip('Weltursprung: X 0 / Z 0')
        .addTo(originLayer);

    // Höhen- und Biomdaten: maximal 12 dekomprimierte Regionen im Browser.
    const regionDataElement = document.getElementById('minecraft-region-map-data');
    const regionData = new Map((regionDataElement ? JSON.parse(regionDataElement.textContent) : [])
        .map(region => [`${region.region_x},${region.region_z}`, region]));
    const dataCache = new Map();
    const inFlight = new Map();
    const retryAfter = new Map();
    let pointer = null;
    let loading = false;

    function showCoordinates(point, y = '–', biome = '–') {
        if (coordinates) coordinates.textContent = `X: ${point.x} | Y: ${y} | Z: ${point.z} | Biom: ${biome}`;
    }

    async function fetchRegionData(region) {
        const response = await fetch(region.data_url);
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        let buffer = await response.arrayBuffer();
        const header = new Uint8Array(buffer, 0, Math.min(2, buffer.byteLength));
        // Manche Webserver dekomprimieren Content-Encoding: gzip bereits selbst.
        if (header[0] === 0x1f && header[1] === 0x8b) {
            if (typeof DecompressionStream !== 'function') throw new Error('GZIP-Dekomprimierung nicht verfügbar');
            buffer = await new Response(new Blob([buffer]).stream()
                .pipeThrough(new DecompressionStream('gzip'))).arrayBuffer();
        }
        if (buffer.byteLength !== 512 * 512 * 4) throw new Error('Ungültige Kartendatengröße');
        return new DataView(buffer);
    }

    async function loadRegionData(region) {
        const key = `${region.region_x},${region.region_z}`;
        if (dataCache.has(key)) {
            const view = dataCache.get(key);
            dataCache.delete(key); dataCache.set(key, view);
            return view;
        }
        if (!inFlight.has(key)) {
            inFlight.set(key, fetchRegionData(region).then(view => {
                dataCache.set(key, view);
                while (dataCache.size > 12) dataCache.delete(dataCache.keys().next().value);
                return view;
            }).finally(() => inFlight.delete(key)));
        }
        return inFlight.get(key);
    }

    async function refreshCoordinates() {
        if (!pointer) return;
        if (map.hasLayer(undergroundLayer)) { underground.showPoint(pointer); return; }
        const point = pointer;
        const rx = Math.floor(point.x / 512);
        const rz = Math.floor(point.z / 512);
        const key = `${rx},${rz}`;
        const region = regionData.get(key);
        if (!region) { showCoordinates(point); return; }
        if (dataCache.has(key)) {
            const view = dataCache.get(key);
            dataCache.delete(key);
            dataCache.set(key, view);
            const offset = ((point.z - rz * 512) * 512 + point.x - rx * 512) * 4;
            const height = view.getInt16(offset, true);
            const index = view.getUint16(offset + 2, true);
            showCoordinates(point, height === -32768 ? '–' : height,
                height === -32768 || index === 65535 ? '–' : region.palette[index]?.name ?? 'Unbekannt');
            return;
        }
        showCoordinates(point);
        if (loading || (retryAfter.get(key) ?? 0) > Date.now()) return;
        loading = true;
        try {
            const view = await loadRegionData(region);
            dataCache.set(key, view);
            while (dataCache.size > 12) dataCache.delete(dataCache.keys().next().value);
            retryAfter.delete(key);
        } catch (error) {
            console.warn('Höhen-/Biomdaten konnten nicht geladen werden:', key, error);
            retryAfter.set(key, Date.now() + 15000);
        } finally {
            loading = false;
            // Niemals verspätete Ergebnisse für eine alte Mausposition anzeigen.
            if (pointer) void refreshCoordinates();
        }
    }

    map.on('mousemove', event => {
        pointer = { x: Math.floor(event.latlng.lng), z: Math.floor(-event.latlng.lat) };
        void refreshCoordinates();
    });
    map.on('mouseout', () => { pointer = null; });

    // Hauptkartenebenen
    const biomeLayer = L.layerGroup();
    const undergroundLayer = L.layerGroup();
    const underground = window.minecraftUnderground({map, layer: undergroundLayer, regions, coordinates, toMapCoordinates, openWaypoint: w => wpEditor(w)});
    const baseLayers = {
        'Landschaftskarte – Relief': reliefLayer,
        'Landschaftskarte': surfaceLayer,
        'Höhenkarte': heightmapLayer,
        'Biomkarte': biomeLayer,
        'Untergrundkarte': undergroundLayer,
        'Chunk-Karte': chunkLayer
    };

    // Optional zuschaltbare Ebenen
    const overlays = {
        'Regionsgrenzen': regionLayer,
        'Weltursprung': originLayer
    };

    // Letzte gespeicherte Spielerposition (unabhängig vom Karten-Cache).
    const playerData = document.getElementById('minecraft-player-data');
    const jumpButton = document.getElementById('map-player-jump');
    const player = playerData ? JSON.parse(playerData.textContent) : null;

    if (player?.available && player.is_overworld && player.position &&
        [player.position.x, player.position.y, player.position.z].every(Number.isFinite)) {
        const { x, y, z } = player.position;
        const playerPoint = toMapCoordinates(x, z);
        const playerLayer = L.layerGroup().addTo(map);
        const yaw = player.rotation?.yaw;
        // Minecraft: yaw 0 = Süden, +90 = Westen. CSS: 0 = Norden.
        const angle = Number.isFinite(yaw) ? yaw + 180 : 0;
        const arrow = Number.isFinite(yaw)
            ? `<span class="minecraft-player-arrow" style="transform: rotate(${angle}deg)" aria-hidden="true">▲</span>`
            : '';
        const icon = L.divIcon({
            className: 'minecraft-player-marker',
            html: `${arrow}<svg viewBox="0 0 32 40" width="32" height="40" aria-hidden="true"><path d="M8 36V4M9 5H28L22 12L28 19H9" fill="#ff9800" stroke="#fff" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/><circle cx="8" cy="36" r="3" fill="#ff9800" stroke="#fff" stroke-width="2"/></svg>`,
            iconSize: [32, 40],
            iconAnchor: [8, 36],
            popupAnchor: [8, -30]
        });
        const marker = L.marker(playerPoint, {
            icon, title: 'Letzte Spielerposition', alt: 'Letzte Spielerposition', zIndexOffset: 1000
        }).addTo(playerLayer);

        // Popup ausschließlich mit DOM-Text aufbauen (keine ungeprüften NBT-HTML-Daten).
        const popup = document.createElement('div');
        popup.className = 'minecraft-player-popup';
        const title = document.createElement('strong');
        title.textContent = 'Letzte Spielerposition';
        popup.append(title);
        const rows = [
            `X: ${x.toFixed(3)} | Y: ${y.toFixed(3)} | Z: ${z.toFixed(3)}`,
            `Block: ${Math.floor(x)}, ${Math.floor(y)}, ${Math.floor(z)}`,
            `Dimension: ${player.dimension}`,
            `Blickrichtung: ${player.direction ?? 'Unbekannt'}`,
            `Gespeichert: ${player.last_modified ?? 'Unbekannt'}`
        ];
        for (const text of rows) {
            const row = document.createElement('div');
            row.textContent = text;
            popup.append(row);
        }
        if (typeof player.teleport_command === 'string') {
            const label = document.createElement('label');
            label.className = 'd-block mt-2';
            label.textContent = 'Teleport-Befehl (Oberwelt):';
            const input = document.createElement('input');
            input.type = 'text';
            input.readOnly = true;
            input.className = 'form-control form-control-sm font-monospace';
            input.value = player.teleport_command;
            label.append(input);
            popup.append(label);
            const copy = document.createElement('button');
            copy.type = 'button';
            copy.className = 'btn btn-sm btn-outline-primary mt-2';
            copy.textContent = 'Befehl kopieren';
            const status = document.createElement('div');
            status.setAttribute('role', 'status');
            status.className = 'small mt-1';
            copy.addEventListener('click', async () => {
                try {
                    if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
                    await navigator.clipboard.writeText(input.value);
                    status.textContent = 'Kopiert!';
                } catch {
                    // Lokale HTTP-VHosts unterstützen die Clipboard-API nicht immer.
                    input.focus();
                    input.select();
                    let copied = false;
                    try { copied = document.execCommand('copy'); } catch { /* manuell kopieren */ }
                    status.textContent = copied ? 'Kopiert!' : 'Markiert – bitte Strg+C drücken.';
                }
            });
            popup.append(copy, status);
        }
        marker.bindPopup(popup, { minWidth: 280, maxWidth: 420 });
        overlays['Spielerposition'] = playerLayer;
        bounds.extend(playerPoint);

        if (jumpButton) {
            jumpButton.disabled = false;
            jumpButton.addEventListener('click', (event) => {
                event.preventDefault();
                // Erst den Marker wieder einblenden, falls er ausgeblendet wurde.
                if (!map.hasLayer(playerLayer)) {
                    playerLayer.addTo(map);
                }

                // Kein Popup-Autopan: Die Fahne soll exakt in der Mitte stehen.
                map.stop();
                map.closePopup();
                map.invalidateSize({ pan: false, animate: false });
                const targetZoom = Math.min(map.getMaxZoom(), Math.max(map.getZoom(), 2));
                map.flyTo(marker.getLatLng(), targetZoom, {
                    animate: true,
                    duration: 2.0,
                    easeLinearity: 0.25
                });
                mapElement.scrollIntoView({ block: 'nearest', behavior: 'instant' });
            });
        }
    }

    // Kartenpunkt: dieselben Binärdaten wie für Mauskoordinaten und Biomkarte.
    map.on('click', async event => {
        if (map.hasLayer(undergroundLayer)) { underground.openPoint(event); return; }
        const x = Math.floor(event.latlng.lng);
        const z = Math.floor(-event.latlng.lat);
        const rx = Math.floor(x / 512), rz = Math.floor(z / 512);
        const region = regionData.get(`${rx},${rz}`);
        const content = document.createElement('div');
        content.className = 'minecraft-point-popup';
        const title = document.createElement('strong');
        title.textContent = 'Kartenpunkt';
        content.append(title);
        const addRow = text => {
            const row = document.createElement('div');
            row.textContent = text;
            content.append(row);
            return row;
        };
        const coords = addRow(`X: ${x} | Y: – | Z: ${z}`);
        const biome = addRow('Biom: –');
        addRow(`Region: r.${rx}.${rz}.mca`);
        addRow(`Chunk: ${Math.floor(x / 16)} / ${Math.floor(z / 16)}`);
        if (player?.available && player.is_overworld &&
            Number.isFinite(player.position?.x) && Number.isFinite(player.position?.z)) {
            const distance = Math.hypot(x + 0.5 - player.position.x, z + 0.5 - player.position.z);
            addRow(`Entfernung zum letzten Spielerstand: ${Math.round(distance).toLocaleString('de-DE')} m (horizontal)`);
        }
        const info = addRow(region ? 'Kartendaten werden geladen …' : 'Keine gespeicherten Oberflächendaten.');
        info.className = 'small mt-2';
        content.append(window.MinecraftNavigation.link(x,z));
        const popup = L.popup({ minWidth: 240, maxWidth: 420 })
            .setLatLng(toMapCoordinates(x + 0.5, z + 0.5)).setContent(content).openOn(map);
        if (!region) return;
        try {
            const view = await loadRegionData(region);
            if (!map.hasLayer(popup)) return;
            const offset = ((z - rz * 512) * 512 + x - rx * 512) * 4;
            const y = view.getInt16(offset, true);
            const index = view.getUint16(offset + 2, true);
            if (y === -32768) {
                info.textContent = 'Keine gespeicherten Oberflächendaten für diesen Block.';
                popup.update();
                return;
            }
            coords.textContent = `X: ${x} | Y: ${y} | Z: ${z}`;
            biome.textContent = `Biom: ${index === 65535 ? 'Unbekannt' : region.palette[index]?.name ?? 'Unbekannt'}`;
            info.textContent = region.current === false ? 'Hinweis: Kartendaten sind nicht aktuell.' : '';
            if (!info.textContent) info.remove();
            const label = document.createElement('label');
            label.className = 'd-block mt-2';
            label.textContent = 'Teleport-Befehl (Oberwelt):';
            const input = document.createElement('input');
            input.type = 'text'; input.readOnly = true;
            input.className = 'form-control form-control-sm font-monospace';
            input.value = `/tp @s ${(x + 0.5).toFixed(1)} ${y + 1} ${(z + 0.5).toFixed(1)}`;
            label.append(input);
            const copy = document.createElement('button');
            copy.type = 'button'; copy.className = 'btn btn-sm btn-outline-primary mt-2';
            copy.textContent = 'Befehl kopieren';
            const status = document.createElement('div');
            status.className = 'small mt-1'; status.setAttribute('role', 'status');
            copy.addEventListener('click', async () => {
                try {
                    if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
                    await navigator.clipboard.writeText(input.value);
                    status.textContent = 'Kopiert!';
                } catch {
                    input.focus(); input.select();
                    let copied = false;
                    try { copied = document.execCommand('copy'); } catch { /* manuell kopieren */ }
                    status.textContent = copied ? 'Kopiert!' : 'Markiert – bitte Strg+C drücken.';
                }
                if (map.hasLayer(popup)) popup.update();
            });
            const note = document.createElement('div');
            note.className = 'small mt-2';
            note.textContent = 'Y + 1 über der gespeicherten Oberfläche; kein geprüfter sicherer Zielpunkt. Befehl nur in der Oberwelt verwenden.';
            content.append(label, copy, status, note, wpButton('Als Wegpunkt speichern', () => wpEditor({x, y:y+1, z}), 'btn btn-sm btn-outline-primary mt-2'));
            popup.update();
        } catch (error) {
            if (!map.hasLayer(popup)) return;
            info.textContent = 'Kartendaten konnten nicht geladen werden.';
            popup.update();
            console.warn('Kartenpunkt:', error);
        }
    });

    // Spawnpunkte aus den gespeicherten NBT-Daten, unabhängig vom Karten-Cache.
    const spawnElement = document.getElementById('minecraft-spawn-data');
    const spawns = spawnElement ? JSON.parse(spawnElement.textContent) : {};
    const spawnStyles = {
        world: {
            label: 'Weltspawnpunkt', color: '#237ac4',
            symbol: '<path d="M16 7L20 20L16 17L12 25L12 12Z" fill="white" stroke="white" stroke-linejoin="round"/>'
        },
        personal: {
            label: 'Persönlicher Spawnpunkt', color: '#8050b5',
            symbol: '<path d="M7 23V10M7 19H25V23M7 14H12V19M12 14H23Q25 14 25 17V19" fill="none" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>'
        }
    };
    for (const [key, style] of Object.entries(spawnStyles)) {
        const spawn = spawns[key];
        if (!spawn?.is_overworld || !spawn.position) continue;
        const { x, y, z } = spawn.position;
        if (![x, y, z].every(Number.isInteger)) continue;
        const point = toMapCoordinates(x + 0.5, z + 0.5);
        // const layer = L.layerGroup().addTo(map);
        const layer = L.layerGroup();
        const icon = L.divIcon({
            className: 'minecraft-spawn-marker',
            html: `<svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true"><circle cx="16" cy="16" r="14" fill="${style.color}" stroke="white" stroke-width="2"/>${style.symbol}</svg>`,
            iconSize: [28, 28], iconAnchor: [14, 14], popupAnchor: [0, -14]
        });
        const marker = L.marker(point, { icon, title: style.label, alt: style.label }).addTo(layer);
        const popup = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = style.label;
        popup.append(title);
        for (const text of [`X: ${x} | Y: ${y} | Z: ${z}`, `Dimension: ${spawn.dimension}`]) {
            const row = document.createElement('div');
            row.textContent = text;
            popup.append(row);
        }
        if (typeof spawn.teleport_command === 'string') {
            const label = document.createElement('label');
            label.className = 'd-block mt-2';
            label.textContent = 'Teleport-Befehl (Oberwelt):';
            const input = document.createElement('input');
            input.type = 'text'; input.readOnly = true;
            input.className = 'form-control form-control-sm font-monospace';
            input.value = spawn.teleport_command;
            label.append(input);
            const copy = document.createElement('button');
            copy.type = 'button'; copy.className = 'btn btn-sm btn-outline-primary mt-2';
            copy.textContent = 'Befehl kopieren';
            const status = document.createElement('div');
            status.className = 'small mt-1'; status.setAttribute('role', 'status');
            copy.addEventListener('click', async () => {
                try {
                    if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
                    await navigator.clipboard.writeText(input.value);
                    status.textContent = 'Kopiert!';
                } catch {
                    input.focus(); input.select();
                    let copied = false;
                    try { copied = document.execCommand('copy'); } catch { /* manuell kopieren */ }
                    status.textContent = copied ? 'Kopiert!' : 'Markiert – bitte Strg+C drücken.';
                }
            });
            const note = document.createElement('div');
            note.className = 'small mt-2';
            note.textContent = 'Gespeicherter Spawnblock, kein geprüfter sicherer Teleportpunkt.';
            popup.append(label, copy, status, note);
        }
        marker.bindPopup(popup, { minWidth: 280, maxWidth: 420 });
        overlays[style.label] = layer;
        bounds.extend(point);
        const button = document.getElementById(`map-spawn-${key}-jump`);
        if (button) {
            button.disabled = false;
            button.addEventListener('click', () => {
                if (!map.hasLayer(layer)) layer.addTo(map);
                map.stop(); map.closePopup();
                map.invalidateSize({ pan: false, animate: false });
                map.setView(point, map.getMaxZoom(), { animate: false });
                marker.openPopup();
                mapElement.scrollIntoView({ block: 'nearest', behavior: 'instant' });
            });
        }
    }

    // Biomkarte aus vorhandenen Binärdaten; nur sichtbare Regionen rendern.
    map.createPane('minecraftBiomeBase').style.zIndex = '205';
    map.createPane('minecraftBiomePixels').style.zIndex = '225';
    map.getPane('minecraftBiomePixels').style.pointerEvents = 'none';
    const biomeBackground = L.layerGroup();
    const biomePixels = L.layerGroup().addTo(biomeLayer);
    const biomeTotals = new Map();
    let missingBiomes = 0;
    for (const region of regionData.values()) {
        missingBiomes += region.missing_biomes ?? 0;
        for (const entry of region.palette) {
            const item = biomeTotals.get(entry.id) ?? { ...entry, count: 0 };
            item.count += region.biome_counts?.[entry.id] ?? 0;
            biomeTotals.set(entry.id, item);
        }
    }
    const biomeItems = [...biomeTotals.values()].sort((a,b) => b.count-a.count || a.name.localeCompare(b.name));
    const totalBiomePixels = biomeItems.reduce((sum, item) => sum + item.count, 0);
    let selectedBiome = '', biomeOpacity = 0.65, blendBiomes = false;
    let revision = 0, biomeRunning = false, biomeTimer;
    const drawnBiomes = new Map();
    const biomeControl = L.control({ position: 'bottomleft' });
    let biomePanel, biomeStatus;
    function regionBounds(region) {
        const x = region.region_x * 512, z = region.region_z * 512;
        return L.latLngBounds(toMapCoordinates(x,z), toMapCoordinates(x+512,z+512));
    }
    function removeBiome(key) {
        const item = drawnBiomes.get(key);
        if (!item) return;
        biomePixels.removeLayer(item.overlay); URL.revokeObjectURL(item.url); drawnBiomes.delete(key);
    }
    function scheduleBiomes(reset = false) {
        revision++;
        if (reset) for (const key of drawnBiomes.keys()) removeBiome(key);
        clearTimeout(biomeTimer);
        biomeTimer = setTimeout(renderVisibleBiomes, 100);
    }
    async function renderVisibleBiomes() {
        if (biomeRunning || !map.hasLayer(biomeLayer)) return;
        biomeRunning = true;
        const stamp = revision;
        const visible = [...regionData.entries()].filter(([,r]) => map.getBounds().intersects(regionBounds(r)));
        const keys = new Set(visible.map(([key]) => key));
        for (const key of drawnBiomes.keys()) if (!keys.has(key)) removeBiome(key);
        let errors = 0;
        try {
            for (const [key, region] of visible) {
                if (stamp !== revision || !map.hasLayer(biomeLayer)) break;
                if (drawnBiomes.has(key)) continue;
                biomeStatus.textContent = `Biomkarte: ${drawnBiomes.size}/${visible.length} Regionen`;
                try {
                    const view = await loadRegionData(region);
                    if (stamp !== revision) break;
                    const colors = region.palette.map(entry => {
                        if (selectedBiome && entry.id !== selectedBiome) return null;
                        const hex = /^#[0-9a-f]{6}$/i.test(entry.color) ? entry.color : '#AA8CB4';
                        return [parseInt(hex.slice(1,3),16), parseInt(hex.slice(3,5),16), parseInt(hex.slice(5,7),16)];
                    });
                    const canvas = document.createElement('canvas'); canvas.width = canvas.height = 512;
                    const ctx = canvas.getContext('2d'); const image = ctx.createImageData(512,512);
                    for (let i=0; i<512*512; i++) {
                        const offset=i*4;
                        if (view.getInt16(offset,true) === -32768) continue;
                        const color=colors[view.getUint16(offset+2,true)];
                        if (!color) continue;
                        image.data[offset]=color[0]; image.data[offset+1]=color[1]; image.data[offset+2]=color[2]; image.data[offset+3]=255;
                    }
                    ctx.putImageData(image,0,0);
                    const blob = await new Promise(resolve => canvas.toBlob(resolve,'image/png'));
                    if (stamp !== revision || !map.hasLayer(biomeLayer)) break;
                    if (!blob) throw new Error('Canvas PNG fehlt');
                    const url = URL.createObjectURL(blob);
                    const overlay = L.imageOverlay(url, regionBounds(region), {pane:'minecraftBiomePixels', interactive:false, className:'minecraft-surface-image', opacity:blendBiomes ? biomeOpacity : 1}).addTo(biomePixels);
                    drawnBiomes.set(key,{overlay,url});
                } catch (error) { errors++; console.warn('Biomkarte',key,error); }
            }
            if (stamp === revision) biomeStatus.textContent = visible.length ? `${drawnBiomes.size}/${visible.length} sichtbare Regionen${errors ? ` · ${errors} Fehler` : ''}` : 'Keine Kartendaten im Ausschnitt';
        } finally {
            biomeRunning = false;
            if (stamp !== revision && map.hasLayer(biomeLayer)) scheduleBiomes();
        }
    }
    function syncBiomeBackground() {
        if (blendBiomes) {
            if (!biomeLayer.hasLayer(biomeBackground)) biomeBackground.addTo(biomeLayer);
        } else biomeLayer.removeLayer(biomeBackground);
        for (const {overlay} of drawnBiomes.values()) overlay.setOpacity(blendBiomes ? biomeOpacity : 1);
    }
    // Landschaftsbilder nur bei aktiver Überblendung laden.
    loadImageLayer('minecraft-surface-data', biomeBackground, 'minecraft-surface-image', {pane:'minecraftBiomeBase'});
    biomeControl.onAdd = () => {
        biomePanel = L.DomUtil.create('div','minecraft-biome-control');
        const heading = document.createElement('strong'); heading.textContent = 'Biome der gespeicherten Welt';
        const summary = document.createElement('small'); summary.textContent = `${biomeItems.length} Biome · ${new Intl.NumberFormat('de-DE',{maximumFractionDigits:4}).format(totalBiomePixels/1e6)} km²${missingBiomes ? ` · ${missingBiomes} ohne Biom` : ''}`;
        const search = document.createElement('input'); search.type='search'; search.placeholder='Biom suchen …'; search.setAttribute('aria-label','Biom suchen');
        const all = document.createElement('button'); all.type='button'; all.textContent='Alle Biome anzeigen';
        const legend = document.createElement('div'); legend.className='minecraft-biome-legend';
        function legendRender() {
            legend.replaceChildren();
            for (const item of biomeItems) {
                if (!`${item.name} ${item.id}`.toLowerCase().includes(search.value.toLowerCase())) continue;
                const button=document.createElement('button'); button.type='button'; button.className='minecraft-biome-row';
                button.setAttribute('aria-pressed',String(selectedBiome===item.id));
                const swatch=document.createElement('span'); swatch.className='minecraft-biome-swatch'; swatch.style.backgroundColor=item.color;
                const text=document.createElement('span'); text.textContent=item.name;
                const count=document.createElement('small'); count.textContent=totalBiomePixels ? `${(100*item.count/totalBiomePixels).toLocaleString('de-DE',{maximumFractionDigits:2})} %` : '–';
                button.title=`${item.id} · ${item.count.toLocaleString('de-DE')} Blöcke²`;
                button.append(swatch,text,count); button.addEventListener('click',()=>{selectedBiome=selectedBiome===item.id?'':item.id; legendRender(); scheduleBiomes(true);}); legend.append(button);
            }
        }
        search.addEventListener('input',legendRender); all.addEventListener('click',()=>{selectedBiome='';search.value='';legendRender();scheduleBiomes(true);});
        const label=document.createElement('label'); const check=document.createElement('input'); check.type='checkbox'; label.append(check,document.createTextNode(' Landschaft unterlegen'));
        const opacity=document.createElement('input'); opacity.type='range'; opacity.min='0';opacity.max='100';opacity.value='65';opacity.disabled=true;opacity.setAttribute('aria-label','Biomdeckkraft');
        const opacityLabel=document.createElement('small'); opacityLabel.textContent='Biomdeckkraft: 65 %';
        check.addEventListener('change',()=>{blendBiomes=check.checked;opacity.disabled=!blendBiomes;syncBiomeBackground();});
        opacity.addEventListener('input',()=>{biomeOpacity=Number(opacity.value)/100;opacityLabel.textContent=`Biomdeckkraft: ${opacity.value} %`;syncBiomeBackground();});
        biomeStatus=document.createElement('small'); biomeStatus.setAttribute('role','status');
        biomePanel.append(heading,summary,search,all,legend,label,opacityLabel,opacity,biomeStatus);
        L.DomEvent.disableClickPropagation(biomePanel);L.DomEvent.disableScrollPropagation(biomePanel);
        biomePanel.addEventListener('keydown',event=>event.stopPropagation());legendRender();return biomePanel;
    };
    // CRS.Simple: Eine Karteneinheit entspricht einem Minecraft-Block (1 m).
    L.control.scale({ position: 'bottomleft', metric: true, imperial: false,
        maxWidth: 140 }).addTo(map);
    biomeControl.addTo(map);
    // Platz für Zoom und Maßstab lassen, auch bei kleinen Kartenfenstern.
    const resizeBiomePanel = () => {
        biomePanel.style.maxHeight = `${Math.max(60, mapElement.clientHeight - 125)}px`;
        biomePanel.style.maxWidth = `${Math.max(100, Math.min(250, mapElement.clientWidth * 0.46))}px`;
    };
    map.on('resize', resizeBiomePanel);
    resizeBiomePanel();
    function syncBiomeLayer() {
        biomePanel.hidden=!map.hasLayer(biomeLayer);
        if (biomePanel.hidden) { revision++; clearTimeout(biomeTimer); for (const key of drawnBiomes.keys()) removeBiome(key); }
        else scheduleBiomes();
    }
    map.on('baselayerchange',syncBiomeLayer);
    map.on('moveend zoomend resize',()=>{if(map.hasLayer(biomeLayer))scheduleBiomes();});
    syncBiomeLayer();

    // Persönliche Wegpunkte (serverseitige JSON-Datei je Welt).
    const waypointConfig = document.getElementById('minecraft-waypoint-config');
    const waypointLayer = L.layerGroup().addTo(map);
    overlays['Eigene Wegpunkte'] = waypointLayer;
    const wpCategories = {general:'Allgemein',home:'Gebäude',village:'Dorf',mine:'Mine',find:'Fundort',portal:'Portal'};
    const wpSymbols = {general:'◆',home:'⌂',village:'▦',mine:'⚒',find:'★',portal:'◎'};
    const wpColors = {blue:'#458bea',purple:'#9966dd',orange:'#e88a32',white:'#ffffff',yellow:'#f5d342',cyan:'#48c9d7'};
    let wpItems = [], wpMarkers = new Map(), wpReady = false, wpBusy = false;
    const wpControl = L.control({position:'topleft'});
    let wpPanel, wpSelect, wpStatus, wpToggle;
    function wpNode(tag, text, cls) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (cls) node.className = cls;
        return node;
    }
    function wpButton(text, fn, cls='btn btn-sm btn-outline-light') {
        const b = wpNode('button', text, cls); b.type='button'; b.addEventListener('click', fn); return b;
    }
    async function wpRequest(method='GET', data={}) {
        if (!waypointConfig) throw new Error('Wegpunkt-Konfiguration fehlt.');
        const cfg = JSON.parse(waypointConfig.textContent);
        const url = new URL(cfg.url, location.href);
        const options = {method, headers:{Accept:'application/json','X-CSRF-TOKEN':cfg.csrf}, cache:'no-store'};
        if(method==='GET') url.searchParams.set('world',cfg.world);
        else {options.headers['Content-Type']='application/json'; options.body=JSON.stringify({...data,world:cfg.world});}
        const response = await fetch(url,options);
        if(!response.ok) {
            let message = `HTTP ${response.status}`;
            if(response.status===422) {try {const body=await response.json(); message=Object.values(body.errors??{}).flat().join(' ')||body.message||message;} catch {}}
            throw new Error(message);
        }
        const result=await response.json();
        if(!Array.isArray(result.waypoints)) throw new Error('Ungültige Serverantwort.');
        return result.waypoints;
    }
    // Export aus dem aktuellen Serverstand; Import ergänzt nur neue UUIDs.
    async function wpExport() {
        if(wpBusy)return;
        wpBusy=true;
        try {
            const cfg=JSON.parse(waypointConfig.textContent);
            const items=await wpRequest();
            const documentData={version:1,world:cfg.world,waypoints:items};
            const blob=new Blob([JSON.stringify(documentData,null,2)],{type:'application/json'});
            const url=URL.createObjectURL(blob);
            const a=document.createElement('a');
            const safeName=String(cfg.world).replace(/[^a-zA-Z0-9_-]/g,'_')||'Welt';
            a.href=url;a.download=`Wegpunkte-${safeName}-${new Date().toISOString().slice(0,10)}.json`;
            document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
            wpItems=items;wpReady=true;wpRender();
            wpStatus.textContent=`${items.length} Wegpunkte exportiert.`;
        } catch(e) {wpStatus.textContent='Export fehlgeschlagen: '+e.message;}
        finally {wpBusy=false;}
    }
    async function wpImport(file) {
        if(!file||wpBusy)return;
        wpBusy=true;
        try {
            if(file.size>32*1024*1024)throw new Error('Datei ist größer als 32 MiB.');
            const doc=JSON.parse((await file.text()).replace(/^\uFEFF/,''));
            if(!doc||doc.version!==1||!Array.isArray(doc.waypoints)||doc.waypoints.length>5000)
                throw new Error('Ungültiges Wegpunktformat (Version 1, maximal 5000 Einträge).');
            const cfg=JSON.parse(waypointConfig.textContent);
            const source=typeof doc.world==='string'?`\nQuelldatei: ${doc.world}`:'';
            if(!confirm(`${doc.waypoints.length} Wegpunkte in „${cfg.world}“ importieren?${source}\nVorhandene IDs werden übersprungen; nichts wird überschrieben.`))return;
            const response=await fetch(cfg.import_url,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify({world:cfg.world,version:doc.version,waypoints:doc.waypoints}),cache:'no-store'});
            const result=await response.json().catch(()=>null);
            if(!response.ok)throw new Error(Object.values(result?.errors??{}).flat().join(' ')||result?.message||`HTTP ${response.status}`);
            if(!Array.isArray(result?.waypoints))throw new Error('Ungültige Serverantwort.');
            wpItems=result.waypoints;wpReady=true;wpRender();
            if(!map.hasLayer(waypointLayer))waypointLayer.addTo(map);
            wpStatus.textContent=`${result.added} importiert, ${result.skipped} vorhandene IDs übersprungen.`;
        } catch(e) {wpStatus.textContent='Import fehlgeschlagen: '+e.message;}
        finally {wpBusy=false;}
    }
    function wpTeleport(w, root) {
        const label=wpNode('label','Teleport-Befehl (Oberwelt):','d-block mt-2');
        const input=wpNode('input',null,'form-control form-control-sm font-monospace');
        input.readOnly=true; input.value=`/tp @s ${(w.x+0.5).toFixed(1)} ${w.y} ${(w.z+0.5).toFixed(1)}`;
        label.append(input); root.append(label);
        const status=wpNode('div','','small');
        root.append(wpButton('Befehl kopieren',async()=>{
            try {if(!navigator.clipboard?.writeText) throw new Error(); await navigator.clipboard.writeText(input.value); status.textContent='Kopiert!';}
            catch {input.focus();input.select();let ok=false;try{ok=document.execCommand('copy');}catch{} status.textContent=ok?'Kopiert!':'Markiert – bitte Strg+C drücken.';}
        },'btn btn-sm btn-outline-primary mt-2'),status,wpNode('div','Gespeicherte Zielhöhe; Sicherheit nicht geprüft. Nur in der Oberwelt verwenden.','small mt-1'));
    }
    function wpRender() {
        waypointLayer.clearLayers(); wpMarkers.clear();
        if(wpSelect) {wpSelect.replaceChildren(new Option('Wegpunkt auswählen …',''));}
        for(const w of [...wpItems].sort((a,b)=>a.name.localeCompare(b.name,'de'))) {
            if(!Number.isInteger(w.x)||!Number.isInteger(w.y)||!Number.isInteger(w.z)) continue;
            const color=wpColors[w.color]??wpColors.blue, symbol=wpSymbols[w.category]??wpSymbols.general;
            // Symbol und Farbe stammen ausschließlich aus der festen Palette.
            const icon=L.divIcon({className:'minecraft-waypoint-icon',html:`<span style="background:${color};color:#17202a;border:2px solid #fff;border-radius:50%;width:28px;height:28px;display:grid;place-items:center;font:bold 17px sans-serif;box-shadow:0 1px 4px #000">${symbol}</span>`,iconSize:[28,28],iconAnchor:[14,14]});
            const marker=L.marker(toMapCoordinates(w.x+0.5,w.z+0.5),{icon,title:w.name,bubblingMouseEvents:false}).addTo(waypointLayer);
            const root=wpNode('div'); root.append(wpNode('strong',w.name),wpNode('div',wpCategories[w.category]??'Allgemein'),wpNode('div',`X: ${w.x} | Y: ${w.y} | Z: ${w.z}`));
            if(w.description) {const desc=wpNode('div',w.description,'mt-1');desc.style.whiteSpace='pre-wrap';desc.style.overflowWrap='anywhere';root.append(desc);}
            wpTeleport(w,root);
            const buttons=wpNode('div','','d-flex gap-2 mt-2');
            buttons.append(wpButton('Bearbeiten',()=>wpEditor(w), 'btn btn-sm btn-outline-primary'),wpButton('Löschen',async()=>{
                if(wpBusy||!confirm(`Wegpunkt „${w.name}“ löschen?`))return;
                wpBusy=true;try{wpItems=await wpRequest('DELETE',{id:w.id});map.closePopup();wpRender();}catch(e){alert(e.message);}finally{wpBusy=false;}
            },'btn btn-sm btn-outline-danger'));root.append(buttons);
            marker.bindPopup(root,{minWidth:240,maxWidth:420}); wpMarkers.set(w.id,marker);
            if(wpSelect)wpSelect.add(new Option(w.name,w.id));
        }
        if(wpStatus)wpStatus.textContent=`${wpItems.length} Wegpunkte`;
    }
    function wpEditor(w) {
        if(!wpReady||wpBusy){alert('Wegpunkte sind noch nicht verfügbar.');return;}
        const root=wpNode('form');root.append(wpNode('strong',w.id?'Wegpunkt bearbeiten':'Wegpunkt speichern'));
        const field=(title,tag,value)=>{const label=wpNode('label',title,'d-block mt-2');const input=wpNode(tag,null,'form-control form-control-sm');if(tag!=='select')input.value=value??'';label.append(input);root.append(label);return input;};
        const name=field('Bezeichnung','input',w.name);name.required=true;name.maxLength=80;
        const category=field('Kategorie','select');for(const [id,title] of Object.entries(wpCategories))category.add(new Option(title,id));category.value=w.category??'general';
        const color=field('Farbe','select');for(const [id,title] of Object.entries({blue:'Blau',purple:'Violett',orange:'Orange',white:'Weiß',yellow:'Gelb',cyan:'Türkis'}))color.add(new Option(title,id));color.value=w.color??'blue';
        const desc=field('Notizen','textarea',w.description);desc.maxLength=1000;desc.rows=2;
        root.append(wpNode('div',`X: ${w.x} | Z: ${w.z}`,'mt-2'));
        const y=field('Zielhöhe Y (Standposition)','input',w.y);y.type='number';y.required=true;y.min=-64;y.max=320;y.step=1;
        const submit=wpNode('button','Speichern','btn btn-sm btn-primary mt-2');submit.type='submit';const status=wpNode('div','','small mt-1');status.setAttribute('role','status');root.append(submit,status);
        const popup=L.popup({minWidth:240,maxWidth:340}).setLatLng(toMapCoordinates(w.x+0.5,w.z+0.5)).setContent(root).openOn(map);
        root.addEventListener('submit',async e=>{e.preventDefault();if(wpBusy)return;wpBusy=true;submit.disabled=true;try{wpItems=await wpRequest('POST',{id:w.id??null,x:w.x,y:Number(y.value),z:w.z,name:name.value.trim(),category:category.value,color:color.value,description:desc.value});if(map.hasLayer(popup))map.closePopup();wpRender();if(!map.hasLayer(waypointLayer))waypointLayer.addTo(map);}catch(e){status.textContent=e.message;popup.update();}finally{wpBusy=false;submit.disabled=false;}});
    }
    wpControl.onAdd=()=>{
        const box=wpNode('div','','leaflet-bar');box.style.cssText='background:#22282e;color:#fff;padding:6px;border-radius:5px;max-width:230px';
        L.DomEvent.disableClickPropagation(box);L.DomEvent.disableScrollPropagation(box);
        wpPanel=wpNode('div');wpPanel.hidden=true;
        wpToggle=wpButton('Wegpunkte ▸',()=>{wpPanel.hidden=!wpPanel.hidden;wpToggle.textContent=wpPanel.hidden?'Wegpunkte ▸':'Wegpunkte ▾';wpToggle.setAttribute('aria-expanded',String(!wpPanel.hidden));});wpToggle.setAttribute('aria-expanded','false');
        wpSelect=wpNode('select',null,'form-select form-select-sm mt-2');wpSelect.setAttribute('aria-label','Wegpunkt auswählen');wpSelect.add(new Option('Wegpunkt auswählen …',''));
        wpStatus=wpNode('div','Wegpunkte werden geladen …','small mt-2');wpStatus.setAttribute('role','status');
        const jump=wpButton('Springen',()=>{const marker=wpMarkers.get(wpSelect.value);if(!marker)return;if(!map.hasLayer(waypointLayer))waypointLayer.addTo(map);map.setView(marker.getLatLng(),Math.max(map.getZoom(),2));marker.openPopup();});jump.classList.add('mt-2');
        const reload=wpButton('Neu laden',()=>wpLoad());reload.classList.add('mt-2','ms-1');
        const transfer=wpNode('div','','d-flex flex-wrap gap-1 mt-2');
        const fileInput=wpNode('input');fileInput.type='file';fileInput.accept='.json,application/json';fileInput.hidden=true;
        fileInput.addEventListener('change',()=>{const file=fileInput.files[0];fileInput.value='';wpImport(file);});
        transfer.append(wpButton('JSON exportieren',wpExport),wpButton('JSON importieren',()=>{if(!wpBusy)fileInput.click();}),fileInput);
        wpPanel.append(wpSelect,jump,reload,transfer,wpStatus);box.append(wpToggle,wpPanel);return box;
    };
    async function wpLoad(){if(wpBusy)return;wpBusy=true;try{wpItems=await wpRequest();wpReady=true;wpRender();}catch(e){wpReady=false;if(wpStatus)wpStatus.textContent='Laden fehlgeschlagen: '+e.message;}finally{wpBusy=false;}}
    wpControl.addTo(map);wpLoad();

    // Kartenumschalter
    L.control.layers(baseLayers, overlays, {
        collapsed: false,
        position: 'topright'
    }).addTo(map);


    // Der Regler erscheint ausschließlich in der Reliefansicht.
    if (reliefPairs.length > 0) {
        const shadeControl = L.control({ position: 'bottomright' });
        let panel;
        shadeControl.onAdd = () => {
            panel = L.DomUtil.create('div', 'minecraft-relief-control');
            const label = document.createElement('label');
            label.htmlFor = 'minecraft-relief-intensity';
            label.textContent = 'Geländeschattierung: ';
            const value = document.createElement('output');
            value.setAttribute('for', 'minecraft-relief-intensity');
            value.textContent = `${reliefIntensity} %`;
            label.append(value);
            const slider = document.createElement('input');
            slider.id = 'minecraft-relief-intensity';
            slider.type = 'range';
            slider.min = '0'; slider.max = '100'; slider.step = '5';
            slider.value = String(reliefIntensity);
            slider.title = '0 % = Landschaft ohne Relief, 100 % = bisherige Reliefkarte';
            const note = document.createElement('small');
            note.textContent = reliefPairs.length < reliefImages.length
                ? 'Einige Regionen ohne Landschaftsbild bleiben unverändert.'
                : '0 % = ohne Relief';
            panel.append(label, slider, note);
            L.DomEvent.disableClickPropagation(panel);
            L.DomEvent.disableScrollPropagation(panel);
            slider.addEventListener('keydown', event => event.stopPropagation());
            slider.addEventListener('input', () => {
                reliefIntensity = Number(slider.value);
                value.textContent = `${reliefIntensity} %`;
                for (const pair of reliefPairs) {
                    pair.shaded.setOpacity(pair.loaded ? reliefIntensity / 100 : 1);
                }
            });
            return panel;
        };
        shadeControl.addTo(map);
        const syncShadeControl = () => { panel.hidden = !map.hasLayer(reliefLayer); };
        map.on('baselayerchange', syncShadeControl);
        syncShadeControl();
    }

    // Vollbild umfasst auch die Koordinatenanzeige und Kartensteuerung.
    const mapCard = document.getElementById('minecraft-map-card');
    const fullscreenButton = document.getElementById('map-fullscreen');
    if (mapCard && fullscreenButton) {
        const nativeSupported = document.fullscreenEnabled &&
            typeof mapCard.requestFullscreen === 'function';
        let busy = false;
        let savedOverflow = '';
        const isFallback = () => mapCard.classList.contains('minecraft-map-expanded');
        const isExpanded = () => document.fullscreenElement === mapCard || isFallback();
        const syncFullscreen = () => {
            const expanded = isExpanded();
            fullscreenButton.setAttribute('aria-pressed', String(expanded));
            fullscreenButton.querySelector('span').textContent = expanded ? 'Vollbild verlassen' : 'Vollbild';
            fullscreenButton.querySelector('i').className = expanded
                ? 'bi bi-fullscreen-exit me-1' : 'bi bi-arrows-fullscreen me-1';
            requestAnimationFrame(() => map.invalidateSize({ animate: false, pan: true }));
        };
        const fallback = (expanded) => {
            if (expanded === isFallback()) return;
            if (expanded) {
                savedOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
            } else {
                document.body.style.overflow = savedOverflow;
            }
            mapCard.classList.toggle('minecraft-map-expanded', expanded);
            syncFullscreen();
        };
        fullscreenButton.disabled = false;
        fullscreenButton.addEventListener('click', async () => {
            if (busy) return;
            busy = true;
            try {
                if (isFallback()) fallback(false);
                else if (document.fullscreenElement === mapCard) await document.exitFullscreen();
                else if (nativeSupported && !document.fullscreenElement) {
                    try { await mapCard.requestFullscreen(); }
                    catch { fallback(true); }
                } else if (!document.fullscreenElement) fallback(true);
            } catch (error) {
                console.warn('Vollbild konnte nicht gewechselt werden.', error);
            } finally {
                busy = false;
                syncFullscreen();
            }
        });
        document.addEventListener('fullscreenchange', syncFullscreen);
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && isFallback()) {
                fallback(false);
                fullscreenButton.focus();
            }
        });
        // Auch beim Wechsel der Fenstergröße den Kartenmittelpunkt erhalten.
        if (typeof ResizeObserver === 'function') {
            const observer = new ResizeObserver(() => map.invalidateSize({ animate: false, pan: true }));
            observer.observe(mapElement);
        }
    }

    // Gesamte Welt beim Start anzeigen, sofern kein 3D-Rücksprung vorliegt.
    if (window.MinecraftNavigation.focus(map)) return;
    if (bounds.isValid()) {
        map.fitBounds(bounds, {
            padding: [30, 30]
        });
    } else {
        map.setView([0, 0], 0);
    }

});
