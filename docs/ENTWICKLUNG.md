# Entwicklung, Tests und Versionsverwaltung

## Umgebung

Die Entwicklung erfolgt mit Windows 11, XAMPP, PHP 8.2, Composer, Git und
PhpStorm. Die Oberfläche verwendet Blade, Bootstrap und Leaflet mit lokal
eingebundenen Bibliotheken. Für die Explorer-Oberfläche ist kein Build
mit npm erforderlich.

## Git-Workflow

Der stabile Stand liegt auf `main`. Für größere Änderungen eignet sich ein
separater Branch, der nach Prüfung in `main` integriert wird.

```powershell
git switch -c feature/meine-aenderung
git status
git diff
git add <Datei>
git diff --cached --check
git --no-pager diff --cached --stat
git commit -m "Describe the change"
```

Ein Commit ist zunächst lokal. Änderungen werden erst durch einen
Push an das konfigurierte Remote übertragen.

## Tests

```powershell
php artisan test
composer validate
composer audit
```

Version 0.6.0 wurde mit 77 erfolgreichen Tests und 429 Assertions in einer Windows-
Arbeitskopie geprüft. Die Tests umfassen:

- Region- und NBT-Datenverarbeitung einschließlich negativer Koordinaten;
- Cache-Wiederverwendung, Invalidierung und parallele Anfragen;
- Validierung von Weltpfaden, Koordinaten und Wegpunkten;
- Backup-Vorschau, Wiederherstellung und Ablehnung beschädigter ZIP-Dateien;
- gezielte Cache-Bereinigung und Schutz vor unzulässigen Pfaden;
- getrennte Dimensionspfade, Nether-Cache und Höhenvalidierung;
- vollständige 3D-Chunk-Volumen und Navigation einschließlich Spielerprojektion.

Optional für die JavaScript-Entwicklung, wenn Node.js installiert ist:

```powershell
Get-ChildItem tests/JavaScript/*.mjs | ForEach-Object { node $_.FullName; if ($LASTEXITCODE -ne 0) { throw 'JavaScript-Test fehlgeschlagen' } }
```

Die sechs JavaScript-Testdateien prüfen unter anderem Mesh-Grenzen, Formen,
Texturen, Dimensionshöhen und Karten-/Koordinatennavigation ohne Browser.
Für die Installation und den Normalbetrieb ist Node.js nicht erforderlich.

Tests mit Wegpunkten und Cache-Dateien verwenden synthetische Testdaten;
für manuelle Tests eine separate Weltkopie verwenden.

## Versionierung

Die sichtbare App-Version wird in `config/minecraft.php` zentral gesetzt:

```php
'version' => '0.6.0',
```

Blade-Ansichten, eigene Frontend-Asset-Versionen und Wegpunkt-Backup-Metadaten
verwenden diesen Wert. Cache-/Renderer- und Datenformatversionen sind
davon unabhängig und dürfen nicht pauschal angepasst werden.

Bei einem Release App-Version, README und CHANGELOG abgleichen und
nach erfolgreichen Tests einen entsprechenden Git-Tag setzen.

## Vor einer Veröffentlichung

- Änderungen und Testresultate überprüfen.
- Nur benötigte Dateien explizit vormerken und Git-Diffs kontrollieren.
- Keine lokalen Env-Dateien, Schlüssel, Datenbanken, Weltdateien, Wegpunkte,
  Backups, Logs oder generierten Karten veröffentlichen.
- Auch die erreichbare Git-Historie und neue Assets prüfen.
- Drittanbieter-Hinweise und Lizenzdateien aktuell halten.
- Neuinstallation mit einer frischen Konfiguration testen.

Die Dateinamenprüfung und einfache Suchmuster ersetzen keinen vollständigen
Sicherheits- oder Lizenz-Audit.

## Danksagung

Oliver Hackbarth verantwortet das Projekt. ChatGPT (OpenAI) unterstützt
als KI-gestützter Co-Entwicklungs- und Dokumentationsassistent.
