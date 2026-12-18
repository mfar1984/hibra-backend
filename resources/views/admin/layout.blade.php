<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · HibraOS Admin</title>
    <link rel="icon" href="{{ asset('admin/favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
</head>
<body class="admin">
@php
    $me = auth()->user();
    $menu = collect(config('admin.menu'))->map(function ($g) use ($me) {
        if (isset($g['items'])) {
            $g['items'] = array_values(array_filter($g['items'], fn ($i) => $me->allows($i['area'], 'V')));
        }
        return $g;
    })->filter(fn ($g) => ! isset($g['items']) || $g['items']);
@endphp
<div class="shell">
    <nav class="side" id="side" aria-label="Admin">
        <a class="brand" href="{{ route('admin.overview') }}">@include('admin.partials.mark')<span>Hibra<b>OS</b></span><small>Admin</small></a>
        <div class="nav">
        @foreach ($menu as $g)
            @if (isset($g['route']))
                <a class="it top {{ request()->routeIs($g['route']) ? 'on' : '' }}" href="{{ route($g['route']) }}">@include('admin.partials.icon', ['name' => $g['icon']]){{ $g['title'] }}</a>
            @else
                @php
                    $slugNow = request()->route('slug');
                    $isOn = fn ($i) => isset($i['slug']) ? ($slugNow === $i['slug'] || in_array($slugNow, \App\Admin\Resources::all()[$i['slug']]['tabs'] ?? [], true)) : request()->routeIs($i['route'].'*');
                    $open = collect($g['items'])->contains($isOn);
                @endphp
                <button type="button" class="grp {{ $open ? 'open' : '' }}" aria-expanded="{{ $open ? 'true' : 'false' }}">@include('admin.partials.icon', ['name' => $g['icon']])<span>{{ $g['title'] }}</span></button>
                <div class="sub" @unless ($open) hidden @endunless>
                    @foreach ($g['items'] as $i)
                        <a class="it {{ $isOn($i) ? 'on' : '' }}" href="{{ isset($i['slug']) ? route('admin.r.index', $i['slug']) : route($i['route']) }}">{{ $i['title'] }}</a>
                    @endforeach
                </div>
            @endif
        @endforeach
        </div>
        <div class="side-foot">
            <a class="me" href="{{ route('admin.profile') }}"><span class="av">{{ $me->initials() }}</span><span>{{ $me->name }}<small>{{ $me->role?->name }}</small></span></a>
            <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="out" title="Sign out" aria-label="Sign out">@include('admin.partials.icon', ['name' => 'out'])</button></form>
        </div>
    </nav>
    <div class="main">
        <header class="bar">
            <button type="button" class="burger" id="burger" aria-label="Menu">@include('admin.partials.icon', ['name' => 'menu'])</button>
            <span class="crumb">@hasSection('group')@yield('group') / @endif<b>@yield('title')</b></span>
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
