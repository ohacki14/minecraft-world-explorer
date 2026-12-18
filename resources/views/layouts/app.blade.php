<!DOCTYPE html>
<html lang="de" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'Minecraft World Explorer')</title>

    <link rel="stylesheet"
          href="{{ asset('css/bootstrap.min.css') }}">

    <link rel="stylesheet"
          href="{{ asset('bootstrap-icons/bootstrap-icons.min.css') }}">

    <link rel="stylesheet"
          href="{{ asset('css/app.css') }}?v={{ config('minecraft.version') }}">

    @stack('styles')
</head>
<body>

<nav class="navbar navbar-expand-lg explorer-navbar">
    <div class="container-fluid">

        <a class="navbar-brand fw-bold"
           href="{{ route('worlds.index') }}">
            ⛏️ Minecraft World Explorer
        </a>

        <span class="badge text-bg-secondary">
            Version {{ config('minecraft.version') }}
        </span>

        <a href="{{ route('worlds.storage') }}"
           class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-hdd me-1"></i>
            Speicherverwaltung
        </a>

    </div>
</nav>

<main class="container-fluid px-4 py-4">
    @yield('content')
</main>

<footer class="container-fluid px-4 py-3 explorer-footer">
    <small>
        Minecraft World Explorer &middot;
        Java Edition &middot;
        Schreibgeschützter Zugriff
    </small>
</footer>

<script src="{{ asset('js/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')

</body>
</html>
