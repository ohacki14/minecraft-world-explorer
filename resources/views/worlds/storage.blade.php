@extends('layouts.app')
@section('title', 'Datensicherung & Speicherverwaltung')
@section('content')
@php
    $size = static function (int $bytes): string {
        foreach (['B', 'KiB', 'MiB', 'GiB', 'TiB'] as $i => $unit) {
            $value = $bytes / (1024 ** $i);
            if ($value < 1024 || $unit === 'TiB') return number_format($value, $i === 0 ? 0 : 2, ',', '.') . ' ' . $unit;
        }
    };
    $num = static fn ($n) => number_format($n, 0, ',', '.');
    $labels = ['world_surface'=>'Höhenkarte','surface'=>'Landschaftskarte','relief'=>'Reliefkarte','map_data'=>'Biom- und Höhendaten','underground'=>'Untergrundkarte'];
    $duration = static function (float $seconds): string {
        if ($seconds >= 60) {
            $minutes = (int) floor($seconds / 60);
            return $minutes . ' min ' . number_format($seconds - $minutes * 60, 2, ',', '.') . ' s';
        }
        return number_format($seconds, 3, ',', '.') . ' s';
    };
    $renderTotal = static fn ($stat) => $stat['timed_regions'] ? $duration($stat['render_seconds']) : 'Nicht verfügbar';
    $renderAvg = static fn ($stat) => $stat['timed_regions'] ? $duration($stat['render_seconds'] / $stat['timed_regions']) : '–';
    $t = $inventory['totals'];
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h2 class="mb-1"><i class="bi bi-hdd me-2"></i>Datensicherung &amp; Speicherverwaltung</h2><p class="text-body-secondary mb-0">Version {{ config('minecraft.version') }} – Speicherübersicht und Cache-Bereinigung</p></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('worlds.index') }}">Zur Weltübersicht</a><a class="btn btn-primary" href="{{ route('worlds.storage') }}"><i class="bi bi-arrow-clockwise me-1"></i>Aktualisieren</a></div>
</div>
<div class="alert alert-info">Die Übersicht liest Daten nur aus. Cache-Bereinigung ist separat zu bestätigen. Minecraft-Welten und Wegpunkte werden nicht verändert. Karten-Caches sind grundsätzlich wiederherstellbar; eigene Wegpunkte müssen gesichert werden.</div>
@if(session('cleanup_error'))<div class="alert alert-danger">{{ session('cleanup_error') }}</div>@endif
@if(session('cleanup_result'))
@php($r = session('cleanup_result'))
<div class="alert {{ $r['failed'] ? 'alert-warning' : 'alert-success' }}">{{ $num($r['deleted']) }} Cache-Dateien gelöscht · {{ $size($r['bytes']) }} logische Dateigröße freigegeben. @if($r['failed']){{ $num($r['failed']) }} Dateien konnten nicht gelöscht werden.@endif</div>
@endif
@if(session('backup_error'))<div class="alert alert-danger">{{ session('backup_error') }}</div>@endif
@if(session('backup_result'))
    @php($b = session('backup_result'))
    <div class="alert alert-success">{{ $num($b['added']) }} Wegpunkte ergänzt · {{ $num($b['skipped']) }} vorhandene IDs übersprungen · {{ $num($b['done']) }} Welt-Datenbestände verarbeitet.</div>
@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card mb-4">
    <div class="card-header"><h3 class="h5 mb-0"><i class="bi bi-shield-check me-2"></i>Datensicherung &amp; Wiederherstellung</h3></div>
    <div class="card-body">
        <p>Alle gespeicherten Wegpunkte, auch nicht zugeordnete Welt-Datenbestände, als ZIP sichern. Originalwelten und Karten-Caches sind nicht enthalten.</p>
        <a class="btn btn-primary mb-3" href="{{ route('worlds.storage.backup.download') }}"><i class="bi bi-download me-1"></i>Wegpunkte aller Welten sichern (ZIP)</a>
        <form method="post" enctype="multipart/form-data" action="{{ route('worlds.storage.backup.preview') }}">
            @csrf
            <label class="form-label" for="backup-file">Sicherung wiederherstellen</label>
            <div class="d-flex flex-wrap gap-2"><input class="form-control" style="max-width: 32rem" id="backup-file" type="file" name="backup" accept=".zip,application/zip" required><button class="btn btn-outline-primary" type="submit">ZIP prüfen</button></div>
            <div class="form-text">Zunächst nur Vorschau. Vorhandene Wegpunkte bleiben erhalten. Maximal 32 MiB (zusätzlich gelten die PHP-Uploadgrenzen).</div>
        </form>
    </div>
</section>
@if($inventory['warnings'])
<div class="alert alert-warning"><strong>Bestandsaufnahme möglicherweise unvollständig.</strong><details><summary>Hinweise ({{ count($inventory['warnings']) }})</summary><ul class="mb-0 mt-2">@foreach($inventory['warnings'] as $warning)<li class="text-break">{{ $warning }}</li>@endforeach</ul></details></div>
@endif
<div class="row g-3 mb-4">
    @foreach([['Originalwelten',$size($t['world_bytes']),'Nur bekannte Welten'],['Karten-Cache',$size($t['cache_bytes']),$num($t['cache_files']).' Dateien · Renderzeit: '.$renderTotal($t).($t['untimed_regions'] ? ' (teilweise)' : '')],['Wegpunktdaten',$size($t['waypoint_bytes']),$num($t['waypoint_count']).' lesbare Wegpunkte'.($t['unknown_waypoint_counts'] ? ' (teilweise unbekannt)' : '')],['Welten / Datenbestände',$num(count($inventory['worlds'])),'Inklusive nicht zugeordneter Daten']] as [$title,$value,$hint])
    <div class="col-12 col-sm-6 col-xl-3"><div class="card h-100"><div class="card-body"><div class="text-body-secondary">{{ $title }}</div><div class="fs-3 fw-bold">{{ $value }}</div><div class="small">{{ $hint }}</div></div></div></div>
    @endforeach
</div>
@forelse($inventory['worlds'] as $world)
<details class="card mb-2">
    <summary class="card-header py-3" style="cursor: pointer;">
        <span class="fw-semibold fs-5 me-2">{{ $world['name'] }}</span>
        <span class="badge text-bg-secondary">{{ $world['path'] === null ? 'Nicht zugeordnet' : 'Minecraft-Welt' }}</span>
        <span class="d-block small mt-1 ms-3">
            Originalwelt: <strong>{{ $world['path'] === null ? '–' : $size($world['source']['bytes']) }}</strong>
            <span class="mx-1" aria-hidden="true">·</span>
            Cache: <strong>{{ $size($world['cache']['bytes']) }}</strong>
            <span class="mx-1" aria-hidden="true">·</span>
            Renderzeit: <strong>{{ $renderTotal($world['cache']) }}</strong>@if($world['cache']['untimed_regions']) (teilweise)@endif
            <span class="mx-1" aria-hidden="true">·</span>
            Wegpunkte: <strong>{{ $world['waypoints']['count'] === null ? 'unbekannt' : $num($world['waypoints']['count']) }}</strong>
        </span>
    </summary>
    <div class="card-body">
        <p class="small text-break mb-1">Welt-ID: <code>{{ $world['id'] }}</code></p>
        <p class="small text-break">{{ $world['path'] ?? 'Kein aktueller Weltpfad bekannt – Daten erhalten!' }}</p>
        <div class="row g-3 mb-3">
            <div class="col-sm-4"><strong>Originalwelt</strong><div>{{ $world['path'] === null ? '–' : $size($world['source']['bytes']) }}</div></div>
            <div class="col-sm-4"><strong>Karten-Cache</strong><div>{{ $size($world['cache']['bytes']) }} · {{ $num($world['cache']['files']) }} Dateien</div></div>
            <div class="col-sm-4"><strong>Eigene Wegpunkte</strong><div>{{ $world['waypoints']['count'] === null ? 'Anzahl unbekannt' : $num($world['waypoints']['count']).' Wegpunkte' }} · {{ $size($world['waypoints']['bytes']) }}</div></div>
        </div>
        @foreach($world['dimensions'] as $dimension => $dimensionData)
        <section class="border rounded p-3 mb-3">
            <h4 class="h5">{{ ['overworld'=>'Oberwelt', 'nether'=>'Nether', 'end'=>'Das Ende'][$dimension] }}</h4>
            @if($dimension === 'nether')<p class="small text-body-secondary">Nether-Höhenschnitte werden bei Bedarf berechnet.</p>@elseif($dimension === 'end')<p class="small text-body-secondary">Cache-Verwaltung vorbereitet; Kartenrendering folgt.</p>@endif
            <p class="small">Cache: {{ $size($dimensionData['cache']['bytes']) }} · {{ $num($dimensionData['cache']['files']) }} Dateien</p>
        @if($dimensionData['cache']['files'])<div class="mb-3"><a class="btn btn-sm btn-outline-danger" href="{{ route('worlds.storage.cleanup.preview', ['world_id'=>$world['id'],'dimension'=>$dimension,'type'=>'all']) }}">Cache dieser Dimension bereinigen</a></div>@endif
        @if($dimensionData['cache']['files'])<div class="mb-3"><a class="btn btn-sm btn-outline-secondary" href="{{ route('worlds.storage.cleanup.preview', ['world_id'=>$world['id'],'dimension'=>$dimension,'type'=>'obsolete']) }}">Ältere Cache-Versionen prüfen</a><div class="small mt-1">Nur nicht mehr referenzierte Binärversionen bei intakten aktuellen Metadaten.</div></div>@endif
        <div class="table-responsive"><table class="table table-sm table-striped align-middle mb-2"><thead><tr><th scope="col">Kartentyp</th><th scope="col" class="text-end">Dateien</th><th scope="col" class="text-end">Größe</th><th scope="col" class="text-end">Renderzeit gesamt</th><th scope="col" class="text-end">Ø pro Region</th><th scope="col">Aktualität</th><th scope="col">Aktion</th></tr></thead><tbody>
        @forelse($dimensionData['layers'] as $type => $stat)<tr><td>{{ $labels[$type] ?? $type }}</td><td class="text-end">{{ $num($stat['files']) }}</td><td class="text-end fw-semibold">{{ $size($stat['bytes']) }}</td><td class="text-end fw-semibold">{{ $renderTotal($stat) }}<div class="small fw-normal">{{ $num($stat['timed_regions']) }} Regionsberechnungen @if($stat['untimed_regions']) · {{ $num($stat['untimed_regions']) }} ohne Zeitwert @endif</div></td><td class="text-end">{{ $renderAvg($stat) }}</td><td class="small">
        @if(isset($stat['freshness']))
            @foreach(['current'=>'Aktuell','stale'=>'Veraltet','missing'=>'Nicht berechnet','unknown'=>'Nicht prüfbar'] as $key=>$label)
                @if($stat['freshness']['counts'][$key])<div><strong>{{ $num($stat['freshness']['counts'][$key]) }}</strong> {{ $label }}</div>@endif
            @endforeach
            @if(!$stat['freshness']['complete'])<div>Prüfung unvollständig</div>@elseif(!array_sum($stat['freshness']['counts']))<div>Keine Regionen</div>@endif
        @else – @endif
        </td><td>@if(in_array($type, \App\Services\Minecraft\CacheCleanup::TYPES, true) && $stat['files'])<a class="btn btn-sm btn-outline-danger" href="{{ route('worlds.storage.cleanup.preview',['world_id'=>$world['id'],'dimension'=>$dimension,'type'=>$type]) }}" aria-label="{{ $labels[$type] ?? $type }} bereinigen">Bereinigen</a>@endif</td></tr>@empty<tr><td colspan="7">Noch keine Cache-Dateien vorhanden.</td></tr>@endforelse
        </tbody></table></div>
        <details><summary class="fw-semibold">Untergrund: {{ count($dimensionData['levels']) }} belegte Höhenverzeichnisse</summary>
        <div class="table-responsive mt-2"><table class="table table-sm table-striped"><thead><tr><th scope="col">Y-Ebene</th><th scope="col" class="text-end">Dateien</th><th scope="col" class="text-end">Größe</th><th scope="col" class="text-end">Renderzeit gesamt</th><th scope="col" class="text-end">Ø pro Region</th><th scope="col">Aktualität</th><th scope="col">Aktion</th></tr></thead><tbody>@forelse($dimensionData['levels'] as $y => $stat)<tr><td>{{ $y }}</td><td class="text-end">{{ $num($stat['files']) }}</td><td class="text-end">{{ $size($stat['bytes']) }}</td><td class="text-end fw-semibold">{{ $renderTotal($stat) }}<div class="small fw-normal">{{ $num($stat['timed_regions']) }} Regionsberechnungen @if($stat['untimed_regions']) · {{ $num($stat['untimed_regions']) }} ohne Zeitwert @endif</div></td><td class="text-end">{{ $renderAvg($stat) }}</td><td class="small">
        @if(isset($stat['freshness']))
            @foreach(['current'=>'Aktuell','stale'=>'Veraltet','missing'=>'Nicht berechnet','unknown'=>'Nicht prüfbar'] as $key=>$label)
                @if($stat['freshness']['counts'][$key])<div><strong>{{ $num($stat['freshness']['counts'][$key]) }}</strong> {{ $label }}</div>@endif
            @endforeach
            @if(!$stat['freshness']['complete'])<div>Prüfung unvollständig</div>@elseif(!array_sum($stat['freshness']['counts']))<div>Keine Regionen</div>@endif
        @else – @endif
        </td><td><a class="btn btn-sm btn-outline-danger" href="{{ route('worlds.storage.cleanup.preview',['world_id'=>$world['id'],'dimension'=>$dimension,'type'=>'underground','y'=>$y]) }}" aria-label="Y {{ $y }} bereinigen">Bereinigen</a></td></tr>@empty<tr><td colspan="7">Keine gespeicherten Höhenverzeichnisse.</td></tr>@endforelse</tbody></table></div></details>
        </section>
        @endforeach
    </div>
</details>
@empty<p>Keine Welten oder zuordenbaren Datenbestände gefunden.</p>@endforelse
<section class="card mb-3"><div class="card-header"><h3 class="h5 mb-0">Speicherpfade</h3></div><div class="card-body"><dl class="mb-0"><dt>Originale Minecraft-Welten</dt><dd class="text-break"><code>{{ $inventory['paths']['saves'] }}</code></dd><dt>Wiederherstellbare Karten-Caches</dt><dd class="text-break"><code>{{ $inventory['paths']['cache'] }}</code></dd><dt>Eigene Wegpunkte (sicherungsrelevant)</dt><dd class="text-break mb-0"><code>{{ $inventory['paths']['waypoints'] }}</code></dd></dl></div></section>
<p class="small text-body-secondary">Aktualität: Vergleich der gespeicherten Cache-Signaturen mit Dateigröße, Änderungszeit und Renderer-Einstellungen; bei Relief auch Nachbarregionen. Untergrund zählt nur belegte Höhenverzeichnisse, jeweils pro Region und Höhe. Nicht prüfbar umfasst auch nicht mehr zugeordnete Regionen und fehlende oder ungültige Metadaten/Nutzdateien. Keine automatische Neuberechnung oder Löschung.</p>
<p class="small text-body-secondary mb-2">Renderzeiten: Summe der gespeicherten <code>render_time</code>-Werte der jeweils veröffentlichten Regions-Metadaten mit vorhandener Nutzdatei. Pro Untergrundhöhe zählt jede Region separat. Ältere Binärversionen werden nicht erneut gezählt. Auch gegenüber der Minecraft-Welt veraltete Cache-Einträge können enthalten sein. Keine historische Gesamtlaufzeit, keine Prognose und keine Cache-Abrufzeit. Der Durchschnitt berücksichtigt nur auswertbare Zeitwerte.</p>
<p class="small text-body-secondary">Dateigrößen sind logische Größen, keine belegten NTFS-Cluster. Cache-Zahlen enthalten Metadaten, Sperrdateien und ältere Binärversionen. Höhenverzeichnisse mit Dateien sind nicht automatisch vollständig gerendert. Die Erhebung ist eine Momentaufnahme; während Minecraft oder ein Renderer schreibt, können Werte abweichen. Testdateien außerhalb der genannten Cache- und Wegpunktpfade sind nicht enthalten.</p>
@endsection
