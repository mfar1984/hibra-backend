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
                @endphp
                {{-- Every section starts open; one closed by hand stays closed on this browser. --}}
                <button type="button" class="grp open" data-grp="{{ \Illuminate\Support\Str::slug($g['title']) }}" aria-expanded="true">@include('admin.partials.icon', ['name' => $g['icon']])<span>{{ $g['title'] }}</span></button>
                <div class="sub">
                    @foreach ($g['items'] as $i)
                        <a class="it {{ $isOn($i) ? 'on' : '' }}" href="{{ isset($i['slug']) ? route('admin.r.index', $i['slug']) : route($i['route']) }}">{{ $i['title'] }}</a>
                    @endforeach
                </div>
            @endif
        @endforeach
        </div>
        <div class="side-foot">
            <span class="up"><i></i>{{ request()->getHost() }}</span>
            <span>HibraOS Portal {{ config('admin.version') }} · Laravel {{ \Illuminate\Foundation\Application::VERSION }}</span>
        </div>
    </nav>
    <div class="main">
        @php
            $counts = \App\Admin\TopBar::counts($me);
            $notices = \App\Admin\TopBar::notices($me);
            $unread = $notices->where('unread', true)->count();
        @endphp
        <header class="bar">
            <button type="button" class="burger" id="burger" aria-label="Menu">@include('admin.partials.icon', ['name' => 'menu'])</button>
            <span class="hello">{{ \App\Admin\TopBar::greeting() }}, {{ $me->name }}<small>{{ now()->format('l, j F Y') }}</small></span>
            <span class="sp"></span>
            <div class="search" id="search" data-url="{{ route('admin.search') }}">
                @include('admin.partials.icon', ['name' => 'search'])
                <input type="search" id="search-q" placeholder="Search firewalls, customers, partners, keys" autocomplete="off" aria-label="Search" aria-controls="search-out">
                <kbd>Ctrl K</kbd>
                <div class="drop results" id="search-out" hidden></div>
            </div>
            <div class="pop">
                <button type="button" class="ib" data-pop="bell" aria-label="Notifications" aria-expanded="false">@include('admin.partials.icon', ['name' => 'bell'])@if ($unread)<span class="n" id="bell-n">{{ $unread }}</span>@endif</button>
                <div class="drop notices" id="bell" hidden>
                    <h4>Notifications @if ($unread)<form method="post" action="{{ route('admin.notifications.seen') }}" id="seen-form">@csrf<button class="link">Mark all read</button></form>@endif</h4>
                    @forelse ($notices as $x)
                        <a class="nt {{ $x['unread'] ? 'unread' : '' }}" href="{{ $x['href'] }}"><i class="i-{{ $x['kind'] }}">@include('admin.partials.icon', ['name' => $x['icon']])</i><span>{{ $x['text'] }}<small>{{ $x['at']->isFuture() ? 'Today' : $x['at']->diffForHumans() }} · {{ $x['where'] }}</small></span></a>
                    @empty
                        <p class="none">Nothing needs you right now.</p>
                    @endforelse
                </div>
            </div>
            <div class="pop">
                <button type="button" class="ib" data-pop="help" aria-label="Help" aria-expanded="false">@include('admin.partials.icon', ['name' => 'help'])</button>
                <div class="drop menu" id="help" hidden>
                    <p class="hint"><kbd>Ctrl K</kbd> search from any page · <kbd>Esc</kbd> closes</p>
                    <a href="{{ \App\Models\Setting::get('site.url', 'https://www.hibra.org') }}" target="_blank" rel="noopener">@include('admin.partials.icon', ['name' => 'globe'])Public website</a>
                    @if ($me->allows('content.notes', 'V'))<a href="{{ route('admin.r.index', 'notes') }}">@include('admin.partials.icon', ['name' => 'book'])Release notes</a>@endif
                    @if ($mail = \App\Models\Setting::get('site.support_email', 'support@hibra.org'))<a href="mailto:{{ $mail }}">@include('admin.partials.icon', ['name' => 'mail'])Support: {{ $mail }}</a>@endif
                </div>
            </div>
            <span class="vr"></span>
            <div class="pop">
                <button type="button" class="user" data-pop="me" aria-label="Your account" aria-expanded="false"><span class="av">{{ $me->initials() }}</span><span class="nm">{{ $me->name }}<small>{{ $me->role?->name }}</small></span></button>
                <div class="drop menu" id="me" hidden>
                    <div class="who"><span class="av">{{ $me->initials() }}</span><span><b>{{ $me->name }}</b><small>{{ $me->email }} · {{ $me->role?->name }}</small></span></div>
                    <a href="{{ route('admin.profile') }}">@include('admin.partials.icon', ['name' => 'user'])My account</a>
                    @if ($me->allows('system.logging', 'V'))<a href="{{ route('admin.logs', ['tab' => 'security', 'who' => $me->id]) }}">@include('admin.partials.icon', ['name' => 'clock'])My sign-ins</a>@endif
                    <div class="sep"></div>
                    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="out-btn">@include('admin.partials.icon', ['name' => 'out'])Sign out</button></form>
                </div>
            </div>
        </header>
        <div class="bar2">
            <span class="crumb">@hasSection('group')@yield('group') / @endif<b>@yield('title')</b></span>
            <span class="sp"></span>
            @foreach ($counts as $c)
                <a class="cnt" href="{{ $c['href'] }}"><i class="{{ $c['dot'] }}"></i><b>{{ $c['n'] }}</b> {{ $c['text'] }}</a>
            @endforeach
        </div>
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
