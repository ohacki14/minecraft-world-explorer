# Changelog

## 0.6.0 – Nether Update

### Neu

- Automatische Erkennung von Oberwelt, Nether und Ende, einschließlich klassischer und neuer Dimensionspfade.
- Nether-Karte mit Höhenwahl Y 0–255, Blocklegende, Blockfiltern und bedarfsgerechtem Nachladen sichtbarer Regionen.
- Experimenteller gemeinsamer 3D-Chunk-Explorer für Oberwelt und Nether: 1 × 1, 3 × 3, 5 × 5 oder 7 × 7 Chunks; frei wählbare untere und obere Schnitthöhen, Übersicht und Freiflug.
- Vereinfachte Treppen und Halbblöcke, Blockfarben, eigene Mustertexturen und optional eingelesene lokale Ressourcenpaket-Texturen.
- Kartenpunkt als 3D-Bereich öffnen und zur markierten Position auf der jeweiligen 2D-Karte zurückkehren.
- Standardmäßig aktivierte, optional abschaltbare 8:1-Koordinatenumrechnung für Oberwelt und Nether.
- Pro Welt und Dimension getrenntes Positionsgedächtnis im Browser.
- Nether-Höhenprofile für Lavaseen, Höhlen, Dachbereich und Bereiche oberhalb des Dachs.
- Spieler-Sprung im Nether, auch zur eindeutig gekennzeichneten 8:1-Projektion aus der Oberwelt.

### Datenverarbeitung und Sicherheit

- Dimensionsgetrennte Regionensuche, Cache-Pfade und Cache-Bereinigung; bisherige Oberwelt-Cache-Pfade bleiben erhalten.
- Gespeicherte vollständige Chunk-Volumen mit Blockzustandsvarianten und negativen Koordinaten; keine Erzeugung neuer Chunks.
- Fehlende oder unvollständige Chunks werden nicht als vorhandene Daten ausgegeben.
- Wegpunkte und Sicherungen bleiben auf dem bisherigen Stand; keine Nether-Wegpunkte oder Kartendarstellung des Endes.
- Lokal mitgeliefertes Three.js r180 mit MIT-Lizenz; kein Node.js-Build notwendig.
- 77 erfolgreiche PHP-Tests (429 Assertions), sechs optionale JavaScript-Testdateien.

## 0.5.0

Erster zur öffentlichen Veröffentlichung vorgesehener Stand des Minecraft World Explorer.

### Funktionen

- Lokale Welterkennung und Kartenansicht für gespeicherte Overworld-Regionen.
- Landschafts-, Relief-, Höhen-, Biom-, Untergrund- und Chunk-Karte.
- Koordinatenabfragen und Anzeige der zuletzt gespeicherten Spielerposition.
- Eigene Wegpunkte mit Bearbeitung, ZIP-Sicherung und Wiederherstellung nach Vorschau.
- Cache-Wiederverwendung, Aktualisierung und gezielte Speicherbereinigung.

### Veröffentlichungsvorbereitung

- MIT-Projektlizenz und dokumentierte Drittanbieter-Lizenzen.
- Bereinigte, projektbezogene Frontend-Dateien.
- Aktualisierte Composer-Metadaten und gepatchte PHP-Abhängigkeiten.
- Zentrale Anwendungsversionsnummer in `config/minecraft.php`.
- Aktualisierte Installations- und Entwicklungsdokumentation.
- 49 erfolgreiche automatisierte Tests mit 230 Assertions im lokalen Entwicklungsstand.

Die Veröffentlichung ist für den lokalen Einzelbenutzerbetrieb vorgesehen.
