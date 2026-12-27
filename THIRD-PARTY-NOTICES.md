# Third-Party Notices

Dieses Projekt verwendet die folgenden Open-Source-Bibliotheken. Die
jeweiligen Urheberrechte und Lizenzbedingungen bleiben bei den
jeweiligen Rechteinhabern. Die Lizenz des Minecraft World Explorer
ändert die Lizenzen dieser Bibliotheken nicht.

Stand: 27. Dezember 2026

## 1. Bootstrap

- **Bibliothek:** Bootstrap
- **Version:** 5.3.8
- **Verwendung:** CSS- und JavaScript-Framework
- **Lizenz:** MIT License (MIT)
- **Copyright:** Copyright (c) 2011-2025 The Bootstrap Authors
- **Projektseite:** https://getbootstrap.com/
- **Lizenzdatei der verwendeten Version:** https://github.com/twbs/bootstrap/blob/v5.3.8/LICENSE

### MIT License

Copyright (c) 2011-2025 The Bootstrap Authors

Permission is hereby granted, free of charge, to any person obtaining a
copy of this software and associated documentation files (the
"Software"), to deal in the Software without restriction, including
without limitation the rights to use, copy, modify, merge, publish,
distribute, sublicense, and/or sell copies of the Software, and to
permit persons to whom the Software is furnished to do so, subject to
the following conditions:

The above copyright notice and this permission notice shall be included
in all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS
OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT.
IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY
CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT,
TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE
SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.

## 2. Bootstrap Icons

- **Bibliothek:** Bootstrap Icons
- **Version:** 1.13.1
- **Verwendung:** Icon-Schriftart und zugehörige CSS-Dateien
- **Lizenz:** MIT License (MIT)
- **Copyright:** Copyright (c) 2019-2024 The Bootstrap Authors
- **Projektseite:** https://icons.getbootstrap.com/
- **Lizenzdatei der verwendeten Version:** https://github.com/twbs/icons/blob/v1.13.1/LICENSE

### MIT License

Copyright (c) 2019-2024 The Bootstrap Authors

Permission is hereby granted, free of charge, to any person obtaining a
copy of this software and associated documentation files (the
"Software"), to deal in the Software without restriction, including
without limitation the rights to use, copy, modify, merge, publish,
distribute, sublicense, and/or sell copies of the Software, and to
permit persons to whom the Software is furnished to do so, subject to
the following conditions:

The above copyright notice and this permission notice shall be included
in all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS
OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT.
IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY
CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT,
TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE
SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.

## 3. Popper.js

- **Bibliothek:** Popper.js (@popperjs/core)
- **Version:** 2.11.8
- **Verwendung:** Positionierung von Tooltips und Dropdown-Menüs
- **Lizenz:** MIT License (MIT)
- **Copyright:** Copyright (c) 2019 Federico Zivolo
- **Projektseite:** https://popper.js.org/
- **Lizenztext:** [Popper MIT License](licenses/popper-LICENSE.md)

Popper.js ist Bestandteil des Bootstrap-JavaScript-Bundles.

## 4. Leaflet

- **Bibliothek:** Leaflet
- **Version:** 1.9.4
- **Verwendung:** Interaktive Kartenanzeige
- **Lizenz:** BSD 2-Clause License (BSD-2-Clause)
- **Copyright:**
  - Copyright (c) 2010-2023, Volodymyr Agafonkin
  - Copyright (c) 2010-2011, CloudMade
- **Projektseite:** https://leafletjs.com/
- **Lizenzdatei der verwendeten Version:** https://github.com/Leaflet/Leaflet/blob/v1.9.4/LICENSE

### BSD 2-Clause License

Copyright (c) 2010-2023, Volodymyr Agafonkin
Copyright (c) 2010-2011, CloudMade
All rights reserved.

Redistribution and use in source and binary forms, with or without
modification, are permitted provided that the following conditions are
met:

1.  Redistributions of source code must retain the above copyright
    notice, this list of conditions and the following disclaimer.

2.  Redistributions in binary form must reproduce the above copyright
    notice, this list of conditions and the following disclaimer in the
    documentation and/or other materials provided with the distribution.

THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS
IS" AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED
TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A
PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT
HOLDER OR CONTRIBUTORS BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL,
SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED
TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR
PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF
LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING
NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

## 5. Laravel

- **Bibliothek:** Laravel Framework
- **Version:** 12.77.0
- **Verwendung:** PHP-Anwendungsframework
- **Lizenz:** MIT License (MIT)
- **Copyright:** Copyright (c) Taylor Otwell
- **Projektseite:** https://laravel.com/
- **Quellcode:** https://github.com/laravel/framework
- **Lizenztext:** [Laravel MIT License](licenses/laravel-LICENSE.md)

Minecraft World Explorer basiert auf der offiziellen
[Laravel-Projektvorlage](https://github.com/laravel/laravel)
(laravel/laravel), die ebenfalls unter der MIT-Lizenz veröffentlicht wird.

## 6. Three.js

- **Bibliothek:** Three.js
- **Version:** 0.180.0 (Revision r180)
- **Verwendung:** Experimenteller WebGL-3D-Chunk-Explorer
- **Lizenz:** MIT License (MIT)
- **Copyright:** Copyright © 2010-2025 three.js authors
- **Projektseite:** https://threejs.org/
- **Quellcode:** https://github.com/mrdoob/three.js/tree/r180
- **Vollständiger Lizenztext:** [MIT License für Three.js](public/three/LICENSE)

Die beiden Module `public/three/three.module.js` und `public/three/three.core.js`
werden lokal mitgeliefert. Das optionale Skript `install-three.ps1` lädt exakt
die angegebene Version aus dem npm-Paket und kopiert auch deren Lizenz.
Für die normale Verwendung ist weder ein Download noch ein npm-Build erforderlich.

Lokale Ressourcenpakete werden nicht mitgeliefert. Die Anwendung liest
vom Benutzer ausgewählte PNG-Dateien im Browser ein; deren jeweilige
Nutzungsbedingungen sind unabhängig von der MIT-Projektlizenz.

## 7. Weitere Composer-Abhängigkeiten

Weitere PHP-Bibliotheken werden über Composer installiert.
Die jeweiligen Lizenz- und Urheberrechtshinweise bleiben unverändert gültig.

Das Verzeichnis `vendor/` ist nicht Bestandteil des GitHub-Repositories.
Die installierten Pakete und deren Lizenzdateien werden bei der
Installation der Abhängigkeiten über Composer bereitgestellt.

Eine Übersicht der Lizenzen aller produktiv benötigten
Composer-Abhängigkeiten kann mit folgendem Befehl erzeugt werden:

```bash
composer licenses --no-dev
```

Eine Übersicht einschließlich der Entwicklungsabhängigkeiten
kann mit folgendem Befehl erzeugt werden:

```bash
composer licenses
```

---

## Hinweise zur Weitergabe

- Diese Datei dokumentiert die oben aufgeführten Drittanbieter-Bibliotheken
  und ihre Lizenzbedingungen.
- Die Copyright- und Lizenzhinweise in den mitgelieferten
  Bibliotheksdateien (insbesondere CSS- und JavaScript-Dateien)
  dürfen nicht entfernt werden.
- Werden die Bibliotheken oder Teile davon weitergegeben, sind die
  jeweiligen Lizenzbedingungen einzuhalten.
- Werden künftig weitere Drittanbieter-Bibliotheken direkt mitgeliefert,
  sind sie mit Version, Copyright-Inhaber, Lizenz und vollständigem
  Lizenztext oder einem Verweis auf eine mitgelieferte Lizenzdatei hier
  zu ergänzen.
- Die Lizenz von Leaflet betrifft die Kartenbibliothek selbst. Falls
  später externe Kartenkacheln, Kartenbilder oder andere Kartendaten
  eingebunden werden, müssen deren jeweilige Nutzungs- und
  Lizenzbedingungen separat geprüft und dokumentiert werden.
