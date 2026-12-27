@extends('layouts.app')

@section('title', $world['name'] . ' – Nether')

@push('styles')
    <link rel="stylesheet" href="{{ asset('leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('css/minecraft-map-comfort.css') }}?v={{ config('minecraft.version') }}">
@endpush

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="mb-1"><i class="bi bi-fire me-2"></i>{{ $world['name'] }} – Nether</h2>
            <p class="text-secondary mb-0">Horizontaler Blockschnitt auf der ausgewählten Y-Ebene</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-light" href="{{ route('worlds.index') }}"><i class="bi bi-arrow-left me-1"></i>Weltenübersicht</a>
            <a class="btn btn-outline-info" href="{{ route('worlds.chunk3d', ['world'=>$world['name'], 'dimension'=>'nether']) }}"><i class="bi bi-box me-1"></i>Nether in 3D</a>
            @if(collect($world['dimensions'] ?? [])->contains('id', 'overworld'))
                <a class="btn btn-outline-primary" href="{{ route('worlds.map', ['world'=>$world['name']]) }}">Oberwelt</a>
            @endif
        </div>
    </div>

    <div class="row g-2 mb-3">
        @foreach(['Regionen'=>$statistics['region_count'],'Chunks'=>$statistics['chunk_count'],'Dateigröße'=>number_format($statistics['total_mb'],2,',','.').' MiB'] as $label=>$value)
            <div class="col-4"><div class="card h-100"><div class="card-body py-2"><div class="small text-secondary">{{ $label }}</div><div class="fs-5 fw-semibold">{{ $value }}</div></div></div></div>
        @endforeach
    </div>
    @if($statistics['error_count'])
        <div class="alert alert-warning">{{ $statistics['error_count'] }} Regionen konnten nicht gelesen werden.</div>
    @endif
    @if(!$mapRegions)
        <div class="alert alert-info">Noch keine lesbaren Nether-Regionen gespeichert. Besuche den Nether in Minecraft und speichere die Welt.</div>
    @else
        <div class="card mb-3">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <button class="btn btn-sm btn-outline-secondary" type="button" id="nether-fit"><i class="bi bi-arrows-fullscreen me-1"></i>Alle Regionen</button>
                <button class="btn btn-sm btn-outline-info" type="button" id="nether-player"
                        @disabled(!$player)
                        title="{{ !$player ? 'Keine Spielerposition für den Nether oder die Oberwelt gespeichert.' : (($player['projected'] ?? false) ? 'Oberwelt-Position im Verhältnis 8:1; kein tatsächlicher Nether-Standort.' : 'Zur letzten gespeicherten Spielerposition im Nether springen.') }}">
                    <i class="bi bi-person-circle me-1"></i>{{ ($player['projected'] ?? false) ? 'Zum Spieler (8:1)' : 'Zum Spieler' }}
                </button>
                <span class="font-monospace small ms-auto" id="map-coordinates">X: - | Y: {{ $initialY }} | Z: - | Block: -</span>
            </div>
            <div class="card-body p-0"><div id="minecraft-map" aria-label="Interaktive Nether-Karte"></div></div>
        </div>
        <p class="small text-secondary">Berechnet werden nur sichtbare Regionen; bereits berechnete Höhen werden aus dem Nether-Cache geladen. Dunkle Höhlenluft ist ein gespeicherter Blocktyp, nicht geladene oder fehlende Sektionen bleiben transparent. Der natürliche Nether endet etwa bei Y 127; bis Y 255 lassen sich auch gespeicherte Bauten über dem Dach erkunden. Wegpunkte sind für den Nether noch nicht freigeschaltet.</p>
    @endif

    <script type="application/json" id="minecraft-underground-config">{!! json_encode(['url'=>route('worlds.underground.show'),'world'=>$world['name'],'csrf'=>csrf_token(),'dimension'=>'nether','minY'=>$min,'maxY'=>$max,'initialY'=>$initialY], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    <script type="application/json" id="minecraft-nether-data">{!! json_encode(['regions'=>$mapRegions,'player'=>$player], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    <script type="application/json" id="minecraft-navigation-config">{!! json_encode(['url'=>route('worlds.chunk3d'),'world'=>$world['name'],'dimension'=>'nether'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
@endsection

@push('scripts')
    <script src="{{ asset('leaflet/leaflet.js') }}"></script>
    <script src="{{ asset('js/minecraft-navigation.js') }}?v=1"></script>
    <script src="{{ asset('js/minecraft-underground.js') }}?v={{ config('minecraft.version') }}-dimension5"></script>
    <script src="{{ asset('js/minecraft-nether.js') }}?v={{ config('minecraft.version') }}-dimension5-player2"></script>
@endpush
