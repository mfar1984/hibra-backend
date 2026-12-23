<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · HibraOS Portal</title>
    <link rel="icon" href="{{ asset('admin/favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
</head>
<body class="admin">
@php
    $me = auth()->user();
    $isPartner = $me->kind === 'partner';
    $company = $isPartner ? $me->partner?->name : $me->customer?->name;
    $menu = array_filter([
        ['portal.overview', 'Overview', 'home'],
        $isPartner ? ['portal.customers', 'Customers', 'building'] : null,
        ['portal.firewalls', 'Firewalls', 'shield'],
        ['portal.licences', 'Licences', 'key'],
        ['portal.plugins', 'Plugins', 'plug'],
        $isPartner ? ['portal.kit', 'Marketing Kit', 'book'] : null,
        ['portal.downloads', 'Downloads', 'disc'],
        ['portal.account', 'My account', 'user'],
    ]);
@endphp
<div class="shell">
    <nav class="side" id="side" aria-label="Portal">
        <a class="brand" href="{{ route('portal.overview') }}">@include('admin.partials.mark')<span>Hibra<b>OS</b></span><small>{{ $isPartner ? 'Partner' : 'Customer' }}</small></a>
        <div class="nav">
            @foreach ($menu as [$route, $title, $icon])
                <a class="it top {{ request()->routeIs($route.'*') ? 'on' : '' }}" href="{{ route($route) }}">@include('admin.partials.icon', ['name' => $icon]){{ $title }}</a>
            @endforeach
        </div>
        <div class="side-foot">
            <span>{{ $company }}</span>
            <span>Help: <a href="mailto:{{ \App\Models\Setting::get('site.support_email', 'support@hibra.org') }}">{{ \App\Models\Setting::get('site.support_email', 'support@hibra.org') }}</a></span>
        </div>
    </nav>
    <div class="main">
        <header class="bar">
            <button type="button" class="burger" id="burger" aria-label="Menu">@include('admin.partials.icon', ['name' => 'menu'])</button>
            <span class="hello">{{ \App\Admin\TopBar::greeting() }}, {{ $me->name }}<small>{{ $company }}</small></span>
            <span class="sp"></span>
            <form method="post" action="{{ route('portal.logout') }}">@csrf<button class="ghost">@include('admin.partials.icon', ['name' => 'out'])Sign out</button></form>
        </header>
        <div class="page">
            @foreach (['ok' => 'ok', 'err' => 'bad', 'warn' => 'warn'] as $k => $c)
                @if (session($k))<div class="flash {{ $c }}" role="status">{{ session($k) }}</div>@endif
            @endforeach
            <div class="pagecard">
                <div class="head">
                    <div><h1>@yield('title')</h1>@hasSection('intro')<p class="sub">@yield('intro')</p>@endif</div>
                    @yield('actions')
                </div>
                @yield('content')
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('admin/admin.js') }}?v={{ filemtime(public_path('admin/admin.js')) }}"></script>
</body>
</html>
