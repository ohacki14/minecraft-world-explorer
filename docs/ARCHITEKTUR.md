# Architektur und Datenfluss

Der Explorer besteht aus einer Laravel-Anwendung, lokalen Minecraft-Daten
und einer interaktiven Leaflet-Oberfläche. Browser und PHP arbeiten lokal.

```text
Minecraft-Spielstand (lesend)
        |
   WorldScanner / RegionScanner
        |
   NbtReader / RegionReader / ChunkReader
        |
   Höhen-, Block- und Biom-Auswertung
        |
   Oberflächen-, Relief-, Höhen- und Untergrundrenderer
        |
   Karten-Cache (public/maps/cache/)
        |
   Laravel-Controller / Leaflet im Browser

Eigene Wegpunkte --> storage/app/minecraft/waypoints/
                        |
                   ZIP-Sicherung / Wiederherstellung
```

## Komponenten

- `config/minecraft.php`: Weltpfad, Anwendungs- und Renderer-Konfiguration.
- `WorldScanner`: erkennt Weltordner anhand der Datei `level.dat`.
- `DimensionResolver`: erkennt Oberwelt, Nether und Ende, bevorzugt
  neue namespaced Pfade gegenüber klassischen Ordnern; prüft Regionspfade.
- `RegionScanner`: scannt die jeweils ausgewählte Dimension getrennt.
- `ChunkVolumeReader`: dekodiert vollständige Chunk-Volumen mit Blockzuständen für die 3D-Ansicht.
- `NbtReader`, `RegionReader`, `ChunkReader`: verarbeiten gespeicherte Welt- und Chunk-Daten.
- `HeightmapReader`, `BlockStateReader`, `BiomeReader`: gewinnen Darstellungsinformationen.
- `SurfaceMapRenderer`, `HeightmapRenderer`, `ReliefMapRenderer`,
  `UndergroundMapRenderer`: erzeugen Kartenprodukte.
- `MapCacheService`, `CacheFreshness`, `WorldMapDataCache` und
  `UndergroundMapCache`: verwalten und prüfen zwischengespeicherte Ergebnisse.
- `MinecraftWaypointController` und `WaypointBackup`: verwalten eigene Wegpunkte und Sicherungen.
- `StorageInventory` und `CacheCleanup`: Speicherübersicht und gezielte Cache-Bereinigung.

Die PHP-Komponenten befinden sich überwiegend unter `app/Services/Minecraft/`;
Controller unter `app/Http/Controllers/`. Die Routen stehen in `routes/`.

## Darstellung

Blade rendert die Seiten; Leaflet und die lokalen JavaScript-Dateien unter
`public/js/` stellen die Karten dar. Kartenlayer werden im Browser gewählt;
die erzeugten PNG- und Datendateien werden lokal ausgeliefert.

## Datentrennung

- Minecraft-Welten: außerhalb des Projekts, lesender Zugriff.
- Generierte Karten: `public/maps/cache/`, wiederherstellbar.
- Eigene Wegpunkte: `storage/app/minecraft/waypoints/`, separat sichern.
- Laravel-Infrastruktur: dateibasierte Sessions und Cache; synchrone Queue.
  Eine Datenbank wird im Standardbetrieb nicht benötigt.

Die App-Version ist von Cache-, Renderer- und Wegpunktformatversionen getrennt.
Der Explorer ist für lokalen Einzelbenutzerbetrieb vorgesehen; generierte Karten
im öffentlichen Webverzeichnis sind keine privat authentifizierten Ressourcen.

## Dimensionen und 3D-Ansicht

| Dimension | Moderner Pfad (relativ zur Welt) | Klassischer Pfad |
|---|---|---|
| Oberwelt | dimensions/minecraft/overworld/region | region |
| Nether | dimensions/minecraft/the_nether/region | DIM-1/region |
| Ende | dimensions/minecraft/the_end/region | DIM1/region |

Der Nether nutzt den bestehenden Untergrundrenderer und einen eigenen
Cache-Namensraum. Das Ende wird erkannt, aber noch nicht gerendert.
`MinecraftChunk3DController` liefert einzelne gespeicherte Chunk-Volumen
mit Palette und Base64-kodierten Blockindizes an `minecraft-chunk3d.js`.
Der Browser setzt diese zu einem Bereich zusammen und erzeugt sichtbare
Blockflächen mit lokalem Three.js. Die 3D-Ausgabe verwendet keinen
persistenten 3D-Mesh-Cache. Aufeinanderfolgende Requests sind begrenzt
parallelisiert. `minecraft-navigation.js` verbindet beide Ansichten
und verwaltet das Positionsgedächtnis im lokalen Browser-Speicher.
