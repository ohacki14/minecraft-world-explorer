@extends('layouts.app')

@section('title', $world['name'].' - Chunk 3D')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/minecraft-chunk3d.css') }}">
@endpush

@section('content')
@php($radius = intdiv($areaSize - 1, 2))
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="mb-1"><i class="bi bi-box me-2"></i>3D-Chunk-Explorer</h2>
        <div class="text-secondary">{{ $resolved['name'] }} · Zusammenhängender Chunk-Bereich · Experimentelle Ansicht</div>
    </div>
    <a id="chunk-back-map" class="btn btn-outline-light" href="{{ route($dimension === 'nether' ? 'worlds.nether' : 'worlds.map', ['world' => $world['name'], 'cx'=>$cx, 'cz'=>$cz, 'size'=>$areaSize] + ($dimension === 'nether' ? ['y'=>$initialTop] : [])) }}"><i class="bi bi-arrow-left me-1"></i>Zur Position auf der Weltkarte</a>
</div>
<form method="get" action="{{ route('worlds.chunk3d') }}" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label for="world" class="form-label">Welt</label>
            <select id="world" name="world" class="form-select">
                @foreach($worlds as $item)
                    <option value="{{ $item['name'] }}" data-dimensions="{{ implode(',',array_column($item['dimensions'] ?? [],'id')) }}" @selected($item['name'] === $world['name'])>{{ $item['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><label for="dimension" class="form-label">Dimension</label><select id="dimension" name="dimension" class="form-select">
            <option value="overworld" @selected($dimension === 'overworld')>Oberwelt</option>
            <option value="nether" @selected($dimension === 'nether')>Nether</option>
        </select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="cx">Mitte: Chunk X</label><input class="form-control" id="cx" name="cx" type="number" min="-1875000" max="1875000" value="{{ $cx }}" placeholder="Automatisch"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="cz">Mitte: Chunk Z</label><input class="form-control" id="cz" name="cz" type="number" min="-1875000" max="1875000" value="{{ $cz }}" placeholder="Automatisch"></div>
        <div class="col-md-2">
            <label for="area-size" class="form-label">Bereich</label>
            <select id="area-size" name="size" class="form-select">
                <option value="1" @selected($areaSize === 1)>1 × 1 Chunk</option>
                <option value="3" @selected($areaSize === 3)>3 × 3 Chunks</option>
                <option value="5" @selected($areaSize === 5)>5 × 5 Chunks</option>
                <option value="7" @selected($areaSize === 7)>7 × 7 Chunks</option>
            </select>
        </div>
        <div class="col-md-auto"><button class="btn btn-primary" type="submit">Bereich laden</button></div>
        <div class="col-md-auto"><button class="btn btn-outline-secondary" type="submit" form="player-form">Spieler-Chunk</button></div>
        <div class="col-md-auto"><button id="chunk-last-position" class="btn btn-outline-secondary" type="button" disabled>Letzte Position</button></div>
        <div class="col-12">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" id="chunk-convert" checked>
                <label class="form-check-label" for="chunk-convert">Beim Dimensionswechsel Koordinaten umrechnen (8:1, ungefähr)</label>
            </div>
            <small id="chunk-nav-status" class="text-secondary" role="status">Ohne Umrechnung wird die letzte Position der gewählten Dimension verwendet.</small>
        </div>
    </div>
    <small class="text-secondary mt-2">Blockbereich X {{ ($cx-$radius)*16 }} bis {{ ($cx+$radius)*16+15 }}, Z {{ ($cz-$radius)*16 }} bis {{ ($cz+$radius)*16+15 }} @if($fromPlayer) · gespeicherte Spielerposition @elseif($fallback) · erster gespeicherter Chunk @endif</small>
    <small class="text-secondary">Größere Bereiche können länger laden; 7 × 7 ist experimentell.</small>
</form>
<form id="player-form" action="{{ route('worlds.chunk3d') }}" method="get"><input type="hidden" name="fresh" value="1"><input type="hidden" name="world" value="{{ $world['name'] }}"><input type="hidden" name="size" value="{{ $areaSize }}"><input type="hidden" name="dimension" value="{{ $dimension }}"></form>
<div id="chunk-viewer" data-size="{{ $areaSize }}" data-dimension="{{ $dimension }}" data-url="{{ route('worlds.chunk3d.data', ['world' => $world['name'], 'cx' => $cx, 'cz' => $cz, 'dimension' => $dimension]) }}" data-three="{{ asset('three/three.module.js') }}">
    <div class="row g-3">
        <div class="col-xl-9">
            <div class="card overflow-hidden">
                <div id="chunk-canvas" tabindex="0" aria-label="Interaktive 3D-Ansicht"></div>
                <div class="card-footer d-flex flex-wrap justify-content-between gap-2">
                    <span id="chunk-status" role="status">Bereich wird geladen …</span>
                    <span id="chunk-position" class="text-secondary"></span>
                </div>
            </div>
        </div>
        <div class="col-xl-3">
            <div class="card card-body mb-3">
                <h5>Ansicht</h5>
                <div class="d-grid gap-2">
                    <button id="chunk-overview" type="button" class="btn btn-outline-light" disabled>Übersicht</button>
                    <button id="chunk-flight" type="button" class="btn btn-outline-info" disabled>Freiflug</button>
                </div>
                <label for="chunk-lower" class="form-label mt-3">Untere Schnitthöhe: <output id="chunk-lower-value">{{ $minY }}</output></label>
                <input id="chunk-lower" class="form-range" type="range" min="{{ $minY }}" max="{{ $maxY }}" value="{{ $minY }}" disabled>
                <label for="chunk-cut" class="form-label">Obere Schnitthöhe: <output id="chunk-cut-value">{{ $initialTop }}</output></label>
                <input id="chunk-cut" class="form-range" type="range" min="{{ $minY }}" max="{{ $maxY }}" value="{{ $initialTop }}" disabled>
                <small class="text-secondary">Nur Blöcke innerhalb des Höhenfensters werden angezeigt.</small>
                @if($dimension === 'nether')
                    <label class="form-label mt-2" for="chunk-height-profile">Nether-Höhenprofil</label>
                    <select id="chunk-height-profile" class="form-select form-select-sm" disabled>
                        <option value="">Individuell</option>
                        <option value="0,40">Lavaseen (0–40)</option>
                        <option value="32,96">Höhlen (32–96)</option>
                        <option value="96,127">Dachbereich (96–127)</option>
                        <option value="128,255">Über dem Dach (128–255)</option>
                        <option value="0,255">Gesamte Höhe (0–255)</option>
                    </select>
                @endif
                <hr>
                <div class="form-check form-switch mb-3">
                    <input type="checkbox" class="form-check-input" id="chunk-shapes" checked disabled>
                    <label class="form-check-label" for="chunk-shapes">Treppen und Halbblöcke</label>
                    <div class="small text-secondary">Aus = vereinfachte Würfelansicht</div>
                </div>
                <label for="chunk-render-mode" class="form-label">Darstellung</label>
                <select id="chunk-render-mode" class="form-select" disabled>
                    <option value="color">Blockfarben</option>
                    <option value="sample">Eigene Mustertexturen</option>
                    <option value="pack">Lokales Ressourcenpaket</option>
                </select>
                <div id="chunk-pack-controls" class="mt-2" hidden>
                    <label class="form-label small" for="chunk-pack-files">Ordner mit erlaubten PNG-Texturen</label>
                    <input type="file" id="chunk-pack-files" class="form-control form-control-sm" webkitdirectory multiple accept="image/png,.png" disabled>
                    <small class="text-secondary">Entpacktes Paket oder Blocktextur-Ordner auswählen. Nur lokal im Browser.</small>
                </div>
                <div id="chunk-texture-status" class="small text-secondary mt-2" role="status">Einfarbige Blöcke</div>
                <hr>
                <div class="small"><strong>Übersicht:</strong> Ziehen zum Drehen, Mausrad zum Zoomen, Rechtsziehen zum Verschieben.</div>
                <div class="small mt-2"><strong>Freiflug:</strong> Ziehen zum Umsehen. W/A/S/D, Leertaste hoch, Umschalt runter. Esc zurück zur Übersicht.</div>
                <div class="small text-secondary mt-2">Treppen und Halbblöcke geformt; übrige Blöcke als Würfel. Keine Kollisionsprüfung.</div>
            </div>
            <div class="card card-body"><h5>Bereichsdaten</h5><dl class="small mb-0" id="chunk-stats"></dl></div>
        </div>
    </div>
</div>
<script type="application/json" id="chunk-player-data">{!! json_encode($playerPosition, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
@endsection

@push('scripts')
<script src="{{ asset('js/minecraft-navigation.js') }}?v=1"></script>
<script type="module" src="{{ asset('js/minecraft-chunk3d.js') }}?v=6"></script>
@endpush
