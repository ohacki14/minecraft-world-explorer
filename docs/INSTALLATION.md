# Installation und lokale Konfiguration

## 1. Voraussetzungen

- PHP ab 8.2 mit Composer; getestet unter Windows 11 / XAMPP.
- Die von Laravel und den Composer-Paketen benötigten PHP-Erweiterungen.
- GD mit PNG-Unterstützung für die Kartenbilder, zlib für komprimierte
  Weltdaten und ZIP für Wegpunkt-Sicherungen.
- Lokaler Minecraft-Java-Edition-Spielstand.
- Git (bei Verwendung eines Git-Klons).

Hinweise zu den Laravel-Anforderungen:
[Laravel 12 – Deployment](https://laravel.com/docs/12.x/deployment).

In PowerShell prüfen:

```powershell
php -v
php --ini
php -m
composer --version
```

In XAMPP gegebenenfalls die erforderlichen PHP-Erweiterungen in der tatsächlich
verwendeten `php.ini` aktivieren. Bei Apache anschließend Apache neu starten.
Die PHP-Konfiguration des Webservers kann von der CLI-Konfiguration abweichen.

## 2. Projekt vorbereiten

Den Projektquellcode herunterladen oder klonen und in dessen Wurzel wechseln.
Beispiel für einen XAMPP-Projektordner:

```powershell
cd C:\xampp\minecraft_world_explorer
```

Bei einer neuen Installation, wenn noch keine `.env` existiert:

```powershell
Copy-Item .env.example .env
```

Eine vorhandene `.env` nicht überschreiben.

## 3. Minecraft-Speicherverzeichnis konfigurieren

Minecraft Java Edition speichert Welten unter Windows üblicherweise in
`%APPDATA%\.minecraft\saves`. PowerShell zeigt den Pfad so an:

```powershell
Join-Path $env:APPDATA '.minecraft\saves'
```

In der lokalen `.env` den absoluten Pfad zum Ordner mit den Welten eintragen:

```dotenv
MINECRAFT_SAVES_PATH="C:/Users/<Windows-Benutzer>/AppData/Roaming/.minecraft/saves"
```

Den Platzhalter durch den eigenen Benutzernamen ersetzen. Bei abweichendem
Launcher- oder Spielstandverzeichnis den tatsächlich verwendeten Pfad wählen.
Im Speicherordner müssen Welt-Unterordner mit einer `level.dat` liegen.

## 4. Abhängigkeiten installieren

Der Explorer benötigt keine Datenbank. Die Standardkonfiguration verwendet
dateibasierte Sessions und Cache sowie eine synchrone Queue. Minecraft-Welten
werden direkt gelesen und eigene Wegpunkte separat als JSON gespeichert.

```powershell
composer install
composer check-platform-reqs
php artisan key:generate
```

Den App-Key nur bei einer Neuinstallation generieren, nicht bei einer
bereits eingerichteten Anwendung.

Die `.env.example` enthält bereits folgende Einstellungen:

```dotenv
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
```

`DB_CONNECTION=sqlite` ist weiterhin als Laravel-Standardwert vorhanden,
wird im Explorer aber nicht benötigt. Eine SQLite-Datei, ein Datenbankserver
und Datenbankmigrationen sind für den Standardbetrieb nicht erforderlich.
Die mit Laravel gelieferten Migrationen können ungenutzt im Projekt verbleiben.

```powershell
php artisan config:clear
```

Die lokalen Verzeichnisse `storage/` und `bootstrap/cache/`
müssen für die Anwendung beschreibbar sein. Für die Kartenerzeugung
benötigt PHP Schreibrechte unterhalb von `public/maps/` bzw. in `public/`,
wenn dieser Pfad noch nicht existiert.

Ein npm-/Vite-Build ist für die Explorer-Oberfläche nicht nötig. Three.js r180
liegt zusammen mit seinem MIT-Lizenztext unter `public/three/`.
Die 3D-Ansicht benötigt einen WebGL-fähigen Browser (WebGL 2).
Bei fehlenden Three.js-Dateien den vollständigen Release-Quellcode verwenden
oder in der Projektwurzel optional `install-three.ps1` ausführen.

## 5. Lokal starten

Am einfachsten über den lokalen Laravel-Entwicklungsserver:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Im Browser: http://127.0.0.1:8000. Bei diesem Startverfahren
`APP_URL=http://127.0.0.1:8000` in der `.env` verwenden.

### Alternative: XAMPP / Apache

Bei Verwendung eines VirtualHosts muss der DocumentRoot auf
`C:/xampp/minecraft_world_explorer/public` zeigen, nicht auf die Projektwurzel.
Beispiel für einen ausschließlich lokal zugänglichen VirtualHost:

```apache
<VirtualHost *:80>
    ServerName minecraft.localhost
    DocumentRoot "C:/xampp/minecraft_world_explorer/public"
    <Directory "C:/xampp/minecraft_world_explorer/public">
        AllowOverride All
        Require local
    </Directory>
</VirtualHost>
```

Apache muss die VirtualHost-Konfiguration laden; `mod_rewrite` muss aktiv sein.
Falls notwendig, in der Windows-Hosts-Datei `127.0.0.1 minecraft.localhost`
ergänzen. Apache neu starten und `APP_URL=http://minecraft.localhost` setzen.

Die Anwendung ist kein öffentlich abgesicherter Webdienst. Sie soll nicht
für andere Netzwerkgeräte oder das Internet freigegeben werden. Auch andere
Apache-VirtualHosts dürfen die Projektwurzel nicht ausliefern.

## 6. Erste Karte und Sicherungen

- Welt in der Übersicht auswählen.
- Bei Bedarf „Karte aktualisieren“ ausführen und einen Kartenlayer wählen.
- Untergrundkarte auf die gewünschte Y-Ebene einstellen.
- Wenn ein Nether-Verzeichnis existiert, in der Weltenübersicht „Nether erkunden“ wählen.
- Für die 3D-Ansicht auf einen Kartenpunkt klicken und den 3D-Link wählen; mit 3 × 3 Chunks beginnen.
- Vorhandene Installationen können ohne Migration aktualisiert werden: `php artisan optimize:clear`, Browser neu laden. Bestehende Oberwelt-Caches bleiben erhalten.
- Eigene Wegpunkte können separat über die Speicherverwaltung gesichert werden.

Die Weltdateien werden lesend ausgewertet. Für Minecraft-Welten selbst
weiterhin separate Sicherungen anlegen; der Wegpunkt-ZIP-Export enthält
keine vollständige Minecraft-Weltsicherung.

## 7. Fehlerbehebung

- Keine Welten: `MINECRAFT_SAVES_PATH`, Leserechte und `level.dat` prüfen.
- Unerwartete Datenbankfehler: prüfen, ob `SESSION_DRIVER=file`,
  `CACHE_STORE=file` und `QUEUE_CONNECTION=sync` gesetzt sind.
  Anschließend den Konfigurationscache leeren.
- Keine Kartenbilder: GD-/PNG-Unterstützung, Schreibrechte und gespeicherte Regionsdaten prüfen.
- ZIP-Fehler: PHP-ZIP-Erweiterung prüfen.
- Geänderte Konfiguration: `php artisan config:clear`.
- Tests: `php artisan test`.

Fehlerdetails stehen ggf. in `storage/logs/`. Lokale Debug-Informationen
nicht unbereinigt weitergeben. Bei Bedarf `APP_DEBUG` ausschließlich zur
lokalen Fehlersuche vorübergehend aktivieren.
