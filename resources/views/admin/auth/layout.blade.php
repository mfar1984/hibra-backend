<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · HibraOS {{ ($area ?? 'admin') === 'admin' ? 'Admin' : 'Portal' }}</title>
    <link rel="icon" href="{{ asset('admin/favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
</head>
<body class="auth">
<main class="auth-card">
    <div class="brand dark">@include('admin.partials.mark')<span>Hibra<b>OS</b></span><small>{{ ($area ?? 'admin') === 'admin' ? 'Admin' : 'Portal' }}</small></div>
    <h1>@yield('title')</h1>
    @hasSection('intro')<p class="sub">@yield('intro')</p>@endif
    @yield('content')
</main>
<script src="{{ asset('admin/admin.js') }}?v={{ filemtime(public_path('admin/admin.js')) }}"></script>
</body>
</html>
