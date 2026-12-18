@extends('layouts.app')
@section('title','Datensicherung wiederherstellen')
@section('content')
<h2 class="mb-3">Datensicherung wiederherstellen</h2>
<div class="card mb-3"><div class="card-body">
    <div>Erstellt: {{ $data['created_at'] }}</div>
    <div>Anwendungsversion: {{ $data['app_version'] }}</div>
    <div>{{ count($data['worlds']) }} Welt-Datenbestände · {{ array_sum(array_map(fn($w)=>count($w['items']),$data['worlds'])) }} Wegpunkte</div>
</div></div>
<div class="alert alert-info">Bestehende Wegpunkte werden nicht überschrieben. Gleiche Wegpunkt-IDs werden übersprungen. Bei einem Rechnerwechsel bitte die Zielwelt ausdrücklich auswählen. Nicht zugeordnete Daten können unter der bisherigen Welt-ID erhalten werden.</div>
<form method="post" enctype="multipart/form-data" action="{{ route('worlds.storage.backup.restore') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Gesicherte Welt</th><th>Wegpunkte</th><th>Zielwelt</th></tr></thead><tbody>
    @foreach($data['worlds'] as $id=>$entry)
        <tr><td>{{ $entry['name'] ?? 'Nicht zugeordnet' }}<div class="small"><code>{{ $id }}</code></div></td><td>{{ count($entry['items']) }}</td><td>
            <select class="form-select" name="mapping[{{ $id }}]" aria-label="Zielwelt für {{ $entry['name'] ?? $id }}" required>
                @if(!isset($worlds[$id]))<option value="" selected>Bitte Ziel auswählen</option><option value="{{ $id }}">Alte Welt-ID erhalten (nicht zugeordnet)</option>@endif
                @foreach($worlds as $target=>$name)<option value="{{ $target }}" @selected($target===$id)>{{ $name }} ({{ $target }})</option>@endforeach
            </select>
        </td></tr>
    @endforeach
    </tbody></table></div>
    <div class="mb-3"><label class="form-label" for="backup-confirm-file">Dieselbe ZIP-Datei erneut auswählen</label><input id="backup-confirm-file" name="backup" type="file" accept=".zip,application/zip" class="form-control" required><div class="form-text">Die Vorschau ist 30 Minuten gültig. Die Datei wird vor dem Import erneut vollständig geprüft; es wird keine hochgeladene Kopie zwischengespeichert.</div></div>
    <div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="confirm" value="1" id="backup-confirm" required><label class="form-check-label" for="backup-confirm">Ich habe die Zielwelten geprüft und möchte fehlende Wegpunkte ergänzen.</label></div>
    <a class="btn btn-secondary" href="{{ route('worlds.storage') }}">Abbrechen</a>
    <button class="btn btn-primary" type="submit" @disabled(!$data['worlds'])>Wegpunkte wiederherstellen</button>
</form>
@endsection
