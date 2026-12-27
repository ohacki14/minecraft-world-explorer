@extends('layouts.app')

@section('title', $world['name'] . ' – Weltkarte')

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('css/minecraft-map-comfort.css') }}?v={{ config('minecraft.version') }}">
@endpush

@section('content')

    <div class="d-flex justify-content-between
                align-items-center mb-4">

        <div>
            <h2 class="mb-1">
                <i class="bi bi-map me-2"></i>
                {{ $world['name'] }}
            </h2>

            <div class="text-secondary">
                Oberwelt – Interaktive Weltkarte
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
        @if(collect($world['dimensions'] ?? [])->contains('id', 'nether'))
            <a href="{{ route('worlds.nether', ['world'=>$world['name']]) }}" class="btn btn-outline-warning"><i class="bi bi-fire me-1"></i>Nether</a>
        @endif
        <a href="{{ route('worlds.index') }}"
           class="btn btn-outline-light">

            <i class="bi bi-arrow-left"></i>
            Weltenübersicht

        </a>
        </div>
    </div>

    <div class="row g-3 mb-4">

        @foreach([
            'Regionen' => number_format(
                $statistics['region_count'], 0, ',', '.'
            ),
            'Chunks' => number_format(
                $statistics['chunk_count'], 0, ',', '.'
            ),
            'Fläche' => number_format(
                $statistics['area_km2'], 4, ',', '.'
            ) . ' km²',
            'Region-Dateien' => number_format(
                $statistics['total_mb'], 2, ',', '.'
            ) . ' MiB',
        ] as $label => $value)

            <div class="col-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-secondary">
                            {{ $label }}
                        </div>

                        <div class="fs-3 fw-bold">
                            {{ $value }}
                        </div>
                    </div>
                </div>
            </div>

        @endforeach

    </div>

{{--    <div class="card bg-dark border-secondary mb-3">--}}
{{--        <div class="card-body">--}}

{{--            <h6 class="card-title mb-3">--}}
{{--                <i class="bi bi-image-alt me-2"></i>--}}
{{--                Höhenkarte--}}
{{--            </h6>--}}

{{--            <div class="row text-center g-3">--}}

{{--                <div class="col-6 col-lg-2">--}}
{{--                    <div class="text-secondary small">--}}
{{--                        Regionen--}}
{{--                    </div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($heightmap['total_regions'], 0, ',', '.') }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-lg-2">--}}
{{--                    <div class="text-secondary small">--}}
{{--                        Neu gerendert--}}
{{--                    </div>--}}
{{--                    <div class="fs-4 fw-semibold text-info">--}}
{{--                        {{ $heightmap['rendered_regions'] }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-lg-2">--}}
{{--                    <div class="text-secondary small">--}}
{{--                        Aus Cache--}}
{{--                    </div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ $heightmap['cached_regions'] }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-lg-2">--}}
{{--                    <div class="text-secondary small">--}}
{{--                        Landschaftspixel--}}
{{--                    </div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($heightmap['rendered_pixels'], 0, ',', '.') }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-lg-2">--}}
{{--                    <div class="text-secondary small">--}}
{{--                        Fehler--}}
{{--                    </div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ $heightmap['error_count'] }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-lg-2">--}}
{{--                    <div class="text-secondary small">--}}
{{--                        Verarbeitungszeit--}}
{{--                    </div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($heightmap['render_time'], 3, ',', '.') }} s--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--            </div>--}}

{{--        </div>--}}
{{--    </div>--}}



{{--    <div class="card mb-3">--}}
{{--        <div class="card-header">--}}
{{--            <i class="bi bi-map me-2"></i>--}}
{{--            Landschaftskarte--}}
{{--        </div>--}}

{{--        <div class="card-body">--}}
{{--            <div class="row text-center g-3">--}}

{{--                <div class="col-6 col-md-2">--}}
{{--                    <div class="text-secondary small">Regionen</div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($surface['total_regions'], 0, ',', '.') }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-md-2">--}}
{{--                    <div class="text-secondary small">Neu gerendert</div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($surface['rendered_regions'], 0, ',', '.') }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-md-2">--}}
{{--                    <div class="text-secondary small">Aus Cache</div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($surface['cached_regions'], 0, ',', '.') }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-md-2">--}}
{{--                    <div class="text-secondary small">Landschaftspixel</div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($surface['rendered_pixels'], 0, ',', '.') }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-md-2">--}}
{{--                    <div class="text-secondary small">Fehler</div>--}}
{{--                    <div class="fs-4 fw-semibold--}}
{{--                    {{ $surface['error_count'] > 0--}}
{{--                        ? 'text-danger'--}}
{{--                        : 'text-success' }}">--}}
{{--                        {{ $surface['error_count'] }}--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--                <div class="col-6 col-md-2">--}}
{{--                    <div class="text-secondary small">Verarbeitungszeit</div>--}}
{{--                    <div class="fs-4 fw-semibold">--}}
{{--                        {{ number_format($surface['render_time'], 3, ',', '.') }} s--}}
{{--                    </div>--}}
{{--                </div>--}}

{{--            </div>--}}
{{--        </div>--}}
{{--    </div>--}}

    @if($statistics['error_count'] > 0
        || $statistics['invalid_entries'] > 0)

        <div class="alert alert-warning">
            Einige Region-Daten konnten nicht vollständig
            ausgewertet werden.
        </div>

    @endif

    @if(session('map_update'))
        @php($update = session('map_update'))
        <div class="alert {{ $update['errors'] ? 'alert-warning' : 'alert-success' }} py-2" role="status">
            {{ $update['rendered'] }} Kartenbilder neu erstellt,
            {{ $update['cached'] }} aus Cache, {{ $update['errors'] }} Fehler.
            <br>Höhen-/Biomdaten: {{ $update['dataRendered'] ?? 0 }} neu, {{ $update['dataCached'] ?? 0 }} aus Cache.
            @if($update['details'])
                <details><summary>Fehlerdetails</summary>
                    @foreach($update['details'] as $detail)
                        <div>{{ $detail }}</div>
                    @endforeach
                </details>
            @endif
        </div>
    @endif

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <form id="map-update-form" method="POST" action="{{ route('worlds.map.update') }}"
              class="d-flex flex-wrap gap-2 align-items-center">
            @csrf
            <input type="hidden" name="world" value="{{ $world['name'] }}">
            <input type="hidden" name="mode" id="map-update-mode" value="update">
            <button type="submit" name="action" value="update" class="btn btn-primary">
                <i class="bi bi-arrow-clockwise me-1"></i> Karte aktualisieren
            </button>
            <button type="submit" name="action" value="force" class="btn btn-outline-secondary">
                <i class="bi bi-hammer me-1"></i> Karte komplett neu erstellen
            </button>
            <span id="map-update-spinner" class="d-none small" role="status">
                <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                Karten werden berechnet …
            </span>
        </form>
        <div class="small text-secondary">
            Letztes Kartenbild: {{ $mapStatus['last_rendered_at'] ?? 'Noch keines' }}<br>
            {{ $mapStatus['cached'] }} / {{ $statistics['region_count'] }} Regionen mit Kartenbildern ·
            {{ $mapStatus['pending'] }} zu aktualisieren
        </div>
    </div>
    @if($mapStatus['cached'] === 0)
        <div class="alert alert-info py-2">Noch keine Kartenbilder vorhanden. Bitte „Karte aktualisieren“ wählen. Die Chunk-Karte ist bereits verfügbar.</div>
    @elseif($mapStatus['pending'] > 0)
        <div class="alert alert-warning py-2">Kartenstand nicht vollständig aktuell. Vorhandene Kartenbilder bleiben sichtbar.</div>
    @endif
    @if($mapStatus['errors'] > 0)
        <div class="alert alert-warning py-2">Einige Cache-Einträge konnten nicht geprüft oder gelesen werden.</div>
    @endif

    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        @if($player['available'] ?? false)
            <span class="small">
                <i class="bi bi-flag-fill text-warning me-1"></i>
                Letzte Spielerposition:
                <span class="font-monospace">X: {{ $player['block_position']['x'] }} |
                    Y: {{ $player['block_position']['y'] }} |
                    Z: {{ $player['block_position']['z'] }}</span>
            </span>
            @if($player['is_overworld'] ?? false)
                <button type="button" id="map-player-jump" class="btn btn-outline-info btn-sm" disabled>
                    <i class="bi bi-crosshair me-1"></i> Zum Spieler springen
                </button>
            @else
                <span class="small text-secondary">Andere Dimension: {{ $player['dimension'] }} – keine Markierung auf der Oberweltkarte.</span>
            @endif
        @else
            <span class="small text-secondary">{{ $player['message'] ?? 'Keine Spielerposition verfügbar.' }}</span>
        @endif
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        @foreach(['world' => ['Weltspawnpunkt', 'compass'], 'personal' => ['Persönlicher Spawnpunkt', 'house-door']] as $key => [$label, $icon])
            @php($spawn = $spawns[$key] ?? null)
            @if($spawn && $spawn['is_overworld'])
                <button type="button" id="map-spawn-{{ $key }}-jump" class="btn btn-outline-info btn-sm" disabled>
                    <i class="bi bi-{{ $icon }} me-1"></i> {{ $label }}
                </button>
            @else
                <span class="small text-secondary">{{ $label }}: {{ $spawn ? $spawn['dimension'] : 'Nicht verfügbar' }}</span>
            @endif
        @endforeach
    </div>

    <div class="card" id="minecraft-map-card">

        <div class="card-header d-flex flex-wrap gap-2
                    justify-content-between align-items-center">

            <span>
                <i class="bi bi-globe-americas me-2"></i>
                Gespeicherte Weltbereiche
            </span>

            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 ms-auto">
            <span id="map-coordinates"
                  class="font-monospace small text-end" title="Y = oberster gespeicherter Block (WORLD_SURFACE)">
                X: – | Y: – | Z: – | Biom: –
            </span>
            <button type="button" id="map-fullscreen" class="btn btn-outline-info btn-sm" aria-pressed="false" disabled>
                <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i><span>Vollbild</span>
            </button>
            </div>

        </div>

        <div class="card-body p-0">

            <div id="minecraft-map"></div>

        </div>

        <div class="card-footer small text-secondary">
            Blaue Flächen: gespeicherte Chunks |
            Helle Linien: Regionsgrenzen |
            Mausrad: Zoom |
            Maus ziehen: Karte verschieben
        </div>

    </div>

    <script type="application/json" id="minecraft-map-data">
        {!! json_encode(
            $statistics['regions'],
            JSON_HEX_TAG | JSON_HEX_AMP |
            JSON_HEX_APOS | JSON_HEX_QUOT |
            JSON_THROW_ON_ERROR
        ) !!}
    </script>

    <script type="application/json" id="minecraft-heightmap-data">
        {!! json_encode(
            $heightmap['regions'],
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_THROW_ON_ERROR
        ) !!}
    </script>

    <script type="application/json" id="minecraft-surface-data">
        {!! json_encode(
            $surface['regions'],
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_THROW_ON_ERROR
        ) !!}
    </script>

    <script type="application/json" id="minecraft-relief-data">
        {!! json_encode(
            $relief['regions'],
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_THROW_ON_ERROR
        ) !!}
    </script>
    <script type="application/json" id="minecraft-region-map-data">
        {!! json_encode($mapData['regions'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}
    </script>
    <script type="application/json" id="minecraft-spawn-data">
        {!! json_encode($spawns, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}
    </script>
    <script type="application/json" id="minecraft-player-data">
        {!! json_encode($player, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}
    </script>
    <script type="application/json" id="minecraft-underground-config">
        {!! json_encode(['url' => route('worlds.underground.show'), 'world' => $world['name'], 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}
    </script>
    <script type="application/json" id="minecraft-waypoint-config">
        {!! json_encode(['url' => route('worlds.waypoints.index'), 'import_url' => route('worlds.waypoints.import'), 'world' => $world['name'], 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}
    </script>
    <script type="application/json" id="minecraft-navigation-config">{!! json_encode(['url'=>route('worlds.chunk3d'),'world'=>$world['name'],'dimension'=>'overworld'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
@endsection

@push('scripts')

    <script src="{{ asset('leaflet/leaflet.js') }}"></script>
    <script src="{{ asset('js/minecraft-navigation.js') }}?v=1"></script>
    <script src="{{ asset('js/minecraft-underground.js') }}?v={{ config('minecraft.version') }}-dimension5"></script>
    <script src="{{ asset('js/minecraft-map.js') }}?v={{ config('minecraft.version') }}-dimension5"></script>
    <script src="{{ asset('js/minecraft-map-update.js') }}?v={{ config('minecraft.version') }}"></script>

@endpush
