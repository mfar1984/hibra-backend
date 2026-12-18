@php
    [$key, $label] = $c; $as = $c[2] ?? null;
    $v = \App\Admin\Resources::value($row, $key);
@endphp
@switch($as)
    @case('strong')
        <div class="who"><span><b>{{ $v ?: '–' }}</b>
        @foreach (['sub', 'sub2'] as $k)
            @isset($c[$k])<small>{{ \App\Admin\Resources::value($row, $c[$k]) }}</small>@endisset
        @endforeach
        </span></div>
        @break
    @case('pill')
        @php $m = $c['map'][is_bool($v) ? (int) $v : (string) $v] ?? [$v, 'nt']; @endphp
        @if ($v !== null && $v !== '')<span class="pill {{ $m[1] }}">{{ $m[0] }}</span>@else – @endif
        @break
    @case('date'){{ $v ? \Illuminate\Support\Carbon::parse($v)->format('j M Y') : '–' }}@break
    @case('datetime')<span class="mono">{{ $v ? \Illuminate\Support\Carbon::parse($v)->format('j M, H:i') : '–' }}</span>@break
    @case('ago'){{ $v ? \Illuminate\Support\Carbon::parse($v)->diffForHumans() : 'Never' }}@break
    @case('bytes'){{ $v ? \Illuminate\Support\Number::fileSize((int) $v, 1) : '–' }}@break
    @case('count'){{ number_format((int) $v) }}@break
    @case('mono')<span class="mono">{{ $v ?? '–' }}</span>@break
    @case('hash')<span class="mono" title="{{ $v }}">{{ $v ? substr($v, 0, 12).'…' : '–' }}</span>@break
    @case('wrap')<span class="clip" title="{{ $v }}">{{ \Illuminate\Support\Str::limit((string) $v, 90) ?: '–' }}</span>@break
    @default{{ ($v === null || $v === '') ? '–' : $v }}
@endswitch
