<!DOCTYPE html>
{{-- UI-REDESIGN START: shared guest layout with theme support --}}
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DMS Pro — @yield('title', 'Welcome')</title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('dms_theme') === 'dark' ? 'dark' : 'light';</script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="guest-page">
    <main class="guest-shell">
        <button type="button" class="theme-toggle guest-theme-toggle" data-theme-toggle aria-label="Toggle color theme" aria-pressed="false">
            <i class="bi bi-moon-stars"></i>
        </button>
        @yield('content')
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
{{-- UI-REDESIGN END --}}
