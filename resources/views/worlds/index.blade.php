@extends('layouts.app')

@section('title', 'Minecraft-Welten')

@section('content')

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1">
                <i class="bi bi-globe-americas"></i>
                Meine Minecraft-Welten
            </h2>

            <div class="text-secondary">
                Entdecke deine bereits erkundeten Welten.
            </div>
        </div>

        <a href="{{ route('worlds.index') }}"
           class="btn btn-outline-light">

            <i class="bi bi-arrow-clockwise"></i>
            Aktualisieren
        </a>
    </div>

    <div class="alert alert-secondary">
        <i class="bi bi-folder2-open me-2"></i>
        {{ count($worlds) }} Minecraft-Welt(en) gefunden
    </div>

    <div class="row g-4">

        @forelse($worlds as $world)

            <div class="col-12 col-md-6 col-xl-4">

                <div class="card world-card h-100">

                    <div class="card-body">

                        <div class="d-flex gap-3">

                            @if($world['has_icon'])

                                <img
                                    src="{{ route('worlds.icon', ['world' => $world['name']]) }}"
                                    alt="Vorschaubild"
                                    class="world-icon">

                            @else

                                <div class="world-icon world-icon-placeholder">
                                    <i class="bi bi-globe-americas"></i>
                                </div>

                            @endif

                            <div class="overflow-hidden">

                                <h4 class="mb-2">
                                    {{ $world['name'] }}
                                </h4>

                                <span class="badge text-bg-primary">
                                    Java Edition
                                </span>

                                <div class="text-secondary small mt-2">
                                    Zuletzt gespeichert:
                                    <br>
                                    {{ $world['last_modified'] }}
                                </div>

                            </div>

                        </div>

                        <hr>

                        <div class="small text-secondary mb-2">
                            Erkannte Dimensionsverzeichnisse
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            @forelse($world['dimensions'] ?? [] as $dimension)
                                <span class="badge text-bg-secondary">{{ $dimension['name'] }}</span>
                            @empty
                                <span class="small text-secondary">Keine Region-Verzeichnisse gefunden.</span>
                            @endforelse
                        </div>
                        @if(collect($world['dimensions'] ?? [])->contains(fn ($dimension) => $dimension['id'] !== 'overworld'))
                            <div class="small text-secondary mb-3">Oberwelt und Nether sind auch in 3D verfügbar. Das Ende folgt.</div>
                        @endif

                        <div class="small text-secondary mb-1">
                            <i class="bi bi-folder"></i>
                            Speicherort
                        </div>

                        <div class="world-path small">
                            {{ $world['path'] }}
                        </div>

                    </div>

                    <div class="card-footer">

                        <a href="{{ route('worlds.map', ['world' => $world['name']]) }}"
                           class="btn btn-primary w-100">

                            <i class="bi bi-map me-1"></i>
                            Welt erkunden

                        </a>
                        @if(collect($world['dimensions'] ?? [])->contains('id', 'nether'))
                            <a href="{{ route('worlds.nether', ['world'=>$world['name']]) }}" class="btn btn-outline-warning w-100 mt-2">
                                <i class="bi bi-fire me-1"></i>Nether erkunden
                            </a>
                        @endif
                        <a href="{{ route('worlds.chunk3d', ['world' => $world['name']]) }}"
                           class="btn btn-outline-info w-100 mt-2">
                            <i class="bi bi-box me-1"></i>
                            Welt in 3D erkunden
                        </a>
                    </div>

                </div>

            </div>

        @empty

            <div class="col-12">
                <div class="alert alert-warning">
                    Es wurden keine Minecraft-Welten gefunden.
                </div>
            </div>

        @endforelse

    </div>

@endsection
