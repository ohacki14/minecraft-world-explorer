# Karten- und Höhenrendering

Minecraft-Regionen umfassen 512 × 512 Blöcke bzw. 32 × 32 Chunks.
Der Explorer verarbeitet gespeicherte Chunks der Overworld und stellt
Informationen in mehreren Kartenlayern dar.

## Kartenarten

| Kartenlayer | Darstellung |
|---|---|
| Landschaftskarte | Farben aus den Oberflächenblöcken |
| Landschaftskarte – Relief | Oberfläche mit schattierter Geländedarstellung |
| Höhenkarte | Höheninformationen aus `WORLD_SURFACE` |
| Biomkarte | Biome mit Legende, Auswahl und Darstellungseinstellungen |
| Untergrundkarte | Blockinformationen auf einer wählbaren Y-Ebene |
| Chunk-Karte | Übersicht der gespeicherten Chunk-Bereiche |

Regionsgrenzen, Weltursprung und eigene Wegpunkte können zusätzlich eingeblendet
werden. Die gespeicherte Spielerposition ist verfügbar, sofern sie aus den
Weltdaten gelesen werden kann; eine Markierung auf der Overworld-Karte erfolgt
nur für diese Dimension.

## Abfragen und Exploration

Die Kartenansicht kann für gespeicherte Oberflächenblöcke Koordinaten, Höhe
und Biom anzeigen. Die Untergrundansicht erlaubt das Untersuchen bereits
gespeicherter Blöcke in einer horizontalen Schnittebene. Strukturen wie
Minenschächte oder Prüfungskammern können dadurch bei geeigneter Höhe sichtbar
werden. Eine automatische Strukturerkennung oder garantierte Fundsuche ist
damit nicht verbunden.

## Grenzen

- Nicht generierte oder fehlende Daten werden nicht als bekannte Blöcke ausgegeben.
- Unvollständige Chunks können bei der Kartenerzeugung übersprungen werden.
- Unbekannte Block- und Biomtypen besitzen Fallback-Darstellungen.
- Es erfolgt keine Erzeugung neuer Minecraft-Chunks.
- Die angezeigten Daten entsprechen dem gespeicherten Weltstand; Änderungen
  im laufenden Spiel können erst nach dem Speichern und Aktualisieren sichtbar werden.

## Renderer und Ausgabe

Renderer und Farbregister liegen unter `app/Services/Minecraft/`.
Kartenbilder und ergänzende Binär-/Metadaten werden lokal gecacht.
Regionen werden nach ihrer Region- und Chunk-Koordinate auf der Leaflet-Karte platziert.

Details zur Wiederverwendung und Invalidierung:
[Cache-System](CACHE-SYSTEM.md).

## Dokumentierter Leistungstest

Ein früherer Entwicklungsstand benötigte für neun Oberflächenregionen
10,459 Sekunden; der direkt folgende Cache-Lauf 0,012 Sekunden. Das sind
historische Einzelmessungen und keine allgemeine Leistungszusage.
Hardware, Weltgröße und Cache-Zustand beeinflussen die Laufzeit.
