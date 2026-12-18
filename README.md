# Minecraft World Explorer ⛏️

Ein kostenloser, lokal betriebener Karten- und Welt-Explorer für Minecraft Java Edition.
Er liest bereits gespeicherte Weltbereiche aus und stellt sie interaktiv im Browser dar –
von der Landschaft bis zu einzelnen Höhenebenen unter Tage.

**Version 0.5.0** · MIT-Lizenz · Laravel / PHP · Deutsch

## Was kann der Explorer?

- Gespeicherte Minecraft-Welten erkennen und mit Weltname, Symbol und Änderungszeitpunkt anzeigen.
- Landschafts-, Relief-, Höhen-, Biom-, Untergrund- und Chunk-Karten darstellen.
- Koordinaten, Oberflächenhöhe und Biom gespeicherter Blöcke abrufen.
- Unterirdische Strukturen wie Minenschächte oder Prüfungskammern auf einer gewählten Y-Ebene erkunden.
- Die zuletzt gespeicherte Spielerposition in der Overworld anzeigen, sofern verfügbar.
- Eigene Wegpunkte mit Kategorien, Farben und Beschreibungen verwalten.
- Wegpunkte als ZIP sichern und nach einer Vorschau wiederherstellen.
- Kartendaten effizient cachen und ausgewählte Cache-Bereiche über die Speicherverwaltung bereinigen.

Die Karten entstehen aus den lokalen Weltdateien; externe Kartenkacheldienste oder
CDNs sind für die Kartenanzeige nicht erforderlich. Der Explorer erzeugt keine neuen
Minecraft-Chunks und verändert keine Minecraft-Weltdateien.

## Screenshots – Entdeckungen unter Tage

Diese unveränderten Kartenausschnitte stammen aus einer tatsächlich mit dem
Minecraft World Explorer untersuchten Java-Welt. Die blauen Wegpunkt-Symbole
markieren die gefundenen Orte. Der Explorer macht gespeicherte Strukturen
sichtbar; die Zuordnung der Funde erfolgt durch den Spieler.

### Antike Stadt (Ancient City)

![Untergrundkarte mit der symmetrischen Struktur einer antiken Stadt und gesetztem Wegpunkt](docs/screenshots/ancient-city.webp)

### Prüfungskammer (Trial Chamber)

![Untergrundkarte einer Prüfungskammer mit mehreren verbundenen Räumen](docs/screenshots/trial-chamber.webp)

### Verlassener Minenschacht (Mineshaft)

![Untergrundkarte eines Minenschachts mit Gängen und Wegpunkt](docs/screenshots/mineshaft.webp)

## Installation

Voraussetzungen: PHP ab 8.2, Composer, die benötigten PHP-Erweiterungen und eine
Minecraft-Java-Edition-Welt. Die Entwicklung erfolgt unter Windows 11 mit XAMPP.
Andere Umgebungen und Minecraft-Datenversionen sind nicht umfassend getestet.

Die [Installationsanleitung](docs/INSTALLATION.md) erklärt die vollständige Einrichtung,
den Weltpfad und den lokalen Start. Eine Datenbank wird im Standardbetrieb nicht benötigt.

Der entscheidende Konfigurationswert in der lokalen `.env` lautet:

```dotenv
MINECRAFT_SAVES_PATH="C:/Users/<Windows-Benutzer>/AppData/Roaming/.minecraft/saves"
```

Die Anwendung kann ohne Node.js-Build gestartet werden; die verwendeten
Bootstrap-, Bootstrap-Icons- und Leaflet-Dateien sind bereits enthalten.

## Betrieb und Datenschutz

Der Explorer ist für die Nutzung auf dem eigenen Rechner vorgesehen.
Er ist kein Minecraft-Server und besitzt keine für einen öffentlichen Mehrbenutzerbetrieb
ausgelegte Zugriffskontrolle. Nicht direkt im Internet oder einem ungeschützten Netzwerk bereitstellen.

Minecraft-Spielstände, persönliche Pfade, Wegpunktdaten, Datenbanken, Sicherungen und
generierte Karten gehören nicht ins Git-Repository. Karten können persönliche
Spielinhalte enthalten; sie werden lokal unter `public/maps/cache/` erzeugt.
Eigene Wegpunkte werden separat unter `storage/app/minecraft/waypoints/` gespeichert.

## Technik

| Komponente | Version / Einsatz |
|---|---|
| PHP | ab 8.2 |
| Laravel | 12.77.0 zum Release-Stand |
| Bootstrap | 5.3.8 |
| Bootstrap Icons | 1.13.1 |
| Leaflet | 1.9.4 |
| Datenhaltung | Lokale Dateien; keine Datenbank erforderlich |

## Dokumentation

- [Installation](docs/INSTALLATION.md)
- [Architektur](docs/ARCHITEKTUR.md)
- [Kartenrendering](docs/KARTENRENDERING.md)
- [Cache-System](docs/CACHE-SYSTEM.md)
- [Entwicklung und Tests](docs/ENTWICKLUNG.md)
- [Änderungshistorie](CHANGELOG.md)
- [Drittanbieter-Lizenzen](THIRD-PARTY-NOTICES.md)

## Tests

```powershell
php artisan test
```

Der Stand 0.5.0 wurde in der Windows-/XAMPP-Entwicklungsumgebung mit
49 erfolgreichen Tests und 230 Assertions geprüft. Eine vollständige
Kompatibilitätsprüfung aller Minecraft-Versionen und Plattformen ist noch nicht erfolgt.

## Feedback und Mitwirkung

Fehlerberichte, Ideen und Erfahrungsberichte sind willkommen. Bitte gib bei
Fehlern die App-, PHP- und Minecraft-Version sowie reproduzierbare Schritte an.
Veröffentliche keine privaten Weltdateien, Pfade, Zugangsdaten oder unbereinigten Logs.

## Lizenz und Danksagung

Minecraft World Explorer wird unter der [MIT-Lizenz](LICENSE) veröffentlicht.
Die Lizenzen der eingebundenen Komponenten bleiben unverändert gültig
(siehe [Third-Party Notices](THIRD-PARTY-NOTICES.md)).

**Projektinhaber und Entwickler:** Oliver Hackbarth

**KI-gestützte Entwicklungsunterstützung:** ChatGPT (OpenAI) als Co-Entwicklungs-
und Dokumentationsassistent für Konzeption, Code, Fehlersuche, Tests und Dokumentation.
Die Prüfung, Integration und Freigabe der Änderungen liegen beim Projektinhaber.

Dieses Projekt ist ein unabhängiges, inoffizielles Werkzeug für Minecraft Java Edition.
Es ist nicht mit Mojang oder Microsoft verbunden, wird von diesen nicht unterstützt
und enthält keine Minecraft-Weltdateien.

*Dokumentationsstand: 18. Dezember 2026.*
