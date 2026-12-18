<nav class="tabs" aria-label="Tabs">
    @foreach ($items as $key => $t)
        <a href="{{ $t['href'] }}" class="{{ $key === $on ? 'on' : '' }}" @if ($key === $on) aria-current="page" @endif>{{ $t['title'] }}@isset($t['count'])<em>{{ $t['count'] }}</em>@endisset</a>
    @endforeach
</nav>
