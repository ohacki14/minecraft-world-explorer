# Karten- und Höhenrendering

Minecraft-Regionen umfassen 512 × 512 Blöcke bzw. 32 × 32 Chunks.
Der Explorer verarbeitet gespeicherte Chunks der Oberwelt und des Nethers und stellt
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

## Nether und 3D (experimentell)

- Nether-Karte: horizontale Schnitte Y 0–255; bei fehlenden Sektionen bleiben Daten unbekannt. Das natürliche Netherdach liegt ungefähr bei Y 127. Blocklegende, Erzfilter und sichtbare Regionen werden bedarfsgerecht geladen.
- 3D-Höhenbereich: Oberwelt −64 bis 319, Nether 0 bis 255. Untere und obere Schnitthöhe sind unabhängig einstellbar. Nether-Höhenprofile sind Anhaltspunkte, keine garantierten Fundschichten.
- Bereichsauswahl 1 × 1 bis 7 × 7 Chunks (16 × 16 bis 112 × 112 Blöcke). 7 × 7 ist experimentell; bei zu vielen Flächen Bereich oder Höhe verkleinern.
- Blockzustände werden berücksichtigt, Treppen und Halbblöcke vereinfacht modelliert. Andere Blöcke können als Würfel erscheinen; es gibt keine Kollisionsprüfung, keine Spiellogik und keine originalgetreue Modellreproduktion.
- Die Karte und der 3D-Viewer können direkt auf die zugehörigen Chunk-Koordinaten wechseln.
- Oberwelt ↔ Nether: X/Z werden relativ zur Chunk-Mitte um Faktor 8 umgerechnet, mit Abrundung auch für negative Werte. Y wird nicht umgerechnet. Das ist keine Suche nach realen Portalen.
- Der Spieler-Sprung nutzt die zuletzt gespeicherte Position. Bei einer Oberwelt-Projektion wird nur X/Z in den Nether übertragen und die Kartenhöhe beibehalten.
- Das Ende und Nether-Wegpunkte sind noch nicht Teil der grafischen Explorer-Funktionen.
