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
- `RegionScanner`: sucht Overworld-Regionen im neueren Pfad
  `dimensions/minecraft/overworld/region` oder im klassischen `region`.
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
