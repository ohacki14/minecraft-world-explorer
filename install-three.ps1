# Run from the Laravel project root. Packages are never executed.
$ErrorActionPreference = 'Stop'
if (!(Test-Path -LiteralPath 'artisan') -or !(Test-Path -LiteralPath 'public')) {
    throw 'Bitte im Laravel-Projektstamm ausfuehren.'
}
$project = (Get-Location).Path
$dest = Join-Path $project 'public\three'
if (Test-Path -LiteralPath $dest) {
    throw 'public/three existiert bereits. Bitte Version und Dateien manuell pruefen.'
}
$tmp = Join-Path ([System.IO.Path]::GetTempPath()) ('mwe-three-'+[guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $tmp | Out-Null
$archive = Join-Path $tmp 'three.tgz'
Invoke-WebRequest -Uri 'https://registry.npmjs.org/three/-/three-0.180.0.tgz' -OutFile $archive
# Extract only the expected files.
tar -xzf $archive -C $tmp package/build/three.module.js package/build/three.core.js package/LICENSE
if ($LASTEXITCODE -ne 0) { throw 'Three.js konnte nicht entpackt werden.' }
$files = @('package/build/three.module.js','package/build/three.core.js','package/LICENSE')
foreach ($file in $files) {
    if (!(Test-Path -LiteralPath (Join-Path $tmp $file) -PathType Leaf)) { throw "Datei fehlt: $file" }
}
New-Item -ItemType Directory -Path $dest | Out-Null
foreach ($file in $files) { Copy-Item -LiteralPath (Join-Path $tmp $file) -Destination $dest }
Write-Host 'Three.js 0.180.0 und MIT-Lizenz unter public/three installiert.'
Write-Host "Temporärer Download: $tmp (kann manuell entfernt werden)"
