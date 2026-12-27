@extends('layouts.app')
@section('title', 'Cache-Bereinigung bestätigen')
@section('content')
<div class="card"><div class="card-body">
<h2 class="h4">Cache-Bereinigung bestätigen</h2>
<p>Welt: <strong>{{ $plan['name'] }}</strong> (<code>{{ $plan['id'] }}</code>)</p>
<p>Dimension: <strong>{{ ['overworld'=>'Oberwelt', 'nether'=>'Nether', 'end'=>'Das Ende'][$plan['dimension']] }}</strong></p>
<p>Ziel: <strong>{{ $plan['type'] === 'all' ? 'Alle Kartentypen dieser Dimension' : ($plan['type'] === 'obsolete' ? 'Ältere Cache-Versionen' : $plan['type']) }}{{ $plan['y'] !== null ? ' - Y = '.$plan['y'] : '' }}</strong></p>
<p>{{ number_format(count($plan['files']),0,',','.') }} Dateien · {{ number_format($plan['bytes']/1048576,2,',','.') }} MiB</p>
@if($plan['type'] === 'obsolete')<p>Aktuell referenzierte Nutzdateien und Metadaten bleiben erhalten. Dateien ohne eindeutig intakte aktuelle Version werden nicht gelöscht.</p>@endif
<div class="alert alert-warning">Bitte alle Kartenfenster schließen und laufende Kartenberechnungen abschließen. Gelöschte Karten müssen neu berechnet werden. Originalwelten und Wegpunkte bleiben erhalten. Sperrdateien, Arbeitsverzeichnisse und unbekannte Dateien bleiben bestehen.</div>
<form method="POST" action="{{ route('worlds.storage.cleanup.destroy') }}">
@csrf
<input type="hidden" name="world_id" value="{{ $plan['id'] }}">
<input type="hidden" name="type" value="{{ $plan['type'] }}">
<input type="hidden" name="dimension" value="{{ $plan['dimension'] }}">
@if($plan['y'] !== null)<input type="hidden" name="y" value="{{ $plan['y'] }}">@endif
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm-cleanup" required><label class="form-check-label" for="confirm-cleanup">Ich habe die Kartenfenster geschlossen und möchte diese Cache-Daten löschen.</label></div>
<a class="btn btn-secondary" href="{{ route('worlds.storage') }}">Abbrechen</a>
<button class="btn btn-outline-danger" type="submit" @disabled(!$plan['files'])>Cache-Dateien löschen</button>
</form></div></div>
@endsection
