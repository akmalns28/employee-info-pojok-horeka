<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>
        if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.dataset.bsTheme = 'dark';
        }
    </script>
    <title>ID Card | {{ config('app.name') }}</title>
    @include('layouts.partials.branding-meta')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main class="container-xl py-4">
        <div class="card mb-3">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
                <div class="fw-semibold">{{ config('app.name') }}</div>
                <a href="{{ $loginUrl }}" class="btn btn-primary">
                    @auth
                        Lihat Detail ID Card
                    @else
                        Masuk dengan Keycloak
                    @endauth
                </a>
            </div>
        </div>

        @include('karyawan.id-card-content')
    </main>
</body>
</html>
