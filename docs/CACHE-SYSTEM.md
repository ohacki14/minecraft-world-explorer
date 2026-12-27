# Cache-System und parallele Anfragen

## Aufbau

Die Karten-Caches liegen unter:

```text
public/maps/cache/<welt-id>/
```

Die Welt-ID wird in `MapCacheService::worldId()` aus dem normalisierten
absoluten Weltpfad erzeugt (erste 24 Zeichen eines SHA-256-Hashes).
Die Cache-Daten werden nach Kartenart, Region und bei Untergrundkarten
zusätzlich nach Höhe und Dimension organisiert.

```text
public/maps/cache/<welt-id>/
  surface/                         bisheriger Oberwelt-Cache
  underground/y_64/                bisheriger Oberwelt-Höhenschnitt
  nether/underground/y_64/         eigenständiger Nether-Höhenschnitt
```

Der Oberweltpfad bleibt aus Kompatibilitätsgründen unverändert. Signaturen
und Bereinigung sind dimensionsspezifisch, sodass gleichnamige Regiondateien
keine Ergebnisse der jeweils anderen Dimension überschreiben. Ein fehlender
Nether darf nicht ersatzweise aus der Oberwelt gelesen werden.

Zu den Ausgaben gehören Kartenbilder, Binärdaten und Metadaten.
Die Daten sind lokal wiederherstellbar und gehören nicht in Git.

## Wiederverwendung und Invalidierung

Der Cache berücksichtigt die zugrunde liegenden Regionsdateien sowie
relevante Cache- und Renderer-Versionen aus `config/minecraft.php`.
Die Reliefdarstellung bezieht auch Abhängigkeiten zu benachbarten Regionen ein.
Die Gültigkeit von Cache-Daten wird anhand ihrer Metadaten und, je nach
Cache-Typ, Größe und Prüfsumme geprüft.

Die Anwendungsversionsnummer `minecraft.version` ist nicht die
Cache-Format- oder Renderer-Version. Eine neue App-Version allein muss nicht
alle Renderergebnisse ungültig machen.

## Parallele Zugriffe

Sperren verhindern konkurrierende Regenerierung für denselben Cache-Schlüssel.
Binär-Payloads und zugehörige Metadaten werden in den dafür vorgesehenen
Cache-Komponenten kontrolliert veröffentlicht. Die automatisierten Tests
überprüfen insbesondere parallele Anfragen, beschädigte Payloads und
Metadaten, fehlende Dateien und Änderungen an Regionsdaten.

## Speicherverwaltung

Die Seite „Datensicherung & Speicherverwaltung“ zeigt Cache-Bereiche an
und ermöglicht eine gezielte Bereinigung nach Bestätigung.
Nur die ausgewählten Cache-Daten sollen entfernt werden. Minecraft-Welten
und eigene Wegpunkte sind keine Cache-Daten.

Wegpunkte liegen unter `storage/app/minecraft/waypoints/`.
Sie können nicht aus Kartenbildern wiederhergestellt werden und müssen
separat gesichert werden.

## Git

Der gesamte Ordner `public/maps/` ist in `.gitignore` ausgeschlossen.
Vor Veröffentlichung kontrollieren:

```powershell
git ls-files public/maps
```

Die Ausgabe sollte leer sein. Bereits versionierte Dateien werden durch
einen Ignore-Eintrag nicht automatisch aus Git entfernt.
