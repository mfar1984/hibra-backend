@extends('admin.layout')
@section('group', 'System')
@section('title', 'Logging')
@section('intro', 'Who did what, and every sign-in. Lines cannot be changed or deleted.')
@section('actions')<a class="btn" href="{{ route('admin.logs.export', request()->query()) }}">Export CSV</a>@endsection
@section('content')
@include('admin.partials.tabs', ['items' => ['audit' => ['title' => 'Audit Log', 'href' => route('admin.logs')], 'security' => ['title' => 'Security Log', 'href' => route('admin.logs', ['tab' => 'security'])]], 'on' => $tab])
<form class="tools" method="get">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $tab === 'audit' ? 'Search what, who or address' : 'Search e-mail or address' }}">
    @if ($tab === 'audit')
        <select name="who" data-submit><option value="">Who: anyone</option>@foreach ($people as $p)<option value="{{ $p->id }}" @selected(request('who') == $p->id)>{{ $p->name }}</option>@endforeach</select>
        <select name="area" data-submit><option value="">Area: all</option>@foreach ($areas as $a => $l)<option value="{{ $a }}" @selected(request('area') === $a)>{{ $l }}</option>@endforeach</select>
    @else
        <select name="event" data-submit><option value="">Event: all</option>@foreach ($events as $e => [$l])<option value="{{ $e }}" @selected(request('event') === $e)>{{ $l }}</option>@endforeach</select>
    @endif
    <select name="days" data-submit>@foreach ([1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 0 => 'All time'] as $d => $l)<option value="{{ $d }}" @selected((int) request('days', 7) === $d)>{{ $l }}</option>@endforeach</select>
    <button class="ghost">Search</button>
</form>
<table>
@if ($tab === 'audit')
    <thead><tr><th>Time</th><th>Who</th><th>Action</th><th>What</th><th>From</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td class="mono">{{ $r->created_at->format('j M, H:i:s') }}</td><td>{{ $r->user_name }}</td>
            <td><span class="pill {{ ['Deleted' => 'bad', 'Suspended' => 'bad', 'Revoked' => 'bad', 'Created' => 'ok', 'Activated' => 'ok', 'Exported' => 'nt', 'Tested' => 'nt'][$r->action] ?? 'blue' }}">{{ $r->action }}</span></td>
            <td class="wrap">{{ $r->subject }}</td><td class="mono">{{ $r->ip ?? '–' }}</td></tr>
    @empty
        <tr><td colspan="5" class="empty">No changes in this period.</td></tr>
    @endforelse
    </tbody>
@else
    <thead><tr><th>Time</th><th>E-mail</th><th>Event</th><th>From</th><th>Browser</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        @php [$label, $cls] = $events[$r->event] ?? [$r->event, 'nt']; @endphp
        <tr><td class="mono">{{ $r->created_at->format('j M, H:i:s') }}</td><td>{{ $r->email ?? '–' }}</td>
            <td><span class="pill {{ $cls }}">{{ $label }}</span></td><td class="mono">{{ $r->ip ?? '–' }}</td>
            <td class="wrap dim">{{ \Illuminate\Support\Str::limit($r->user_agent, 70) }}</td></tr>
    @empty
        <tr><td colspan="5" class="empty">No sign-in events in this period.</td></tr>
    @endforelse
    </tbody>
@endif
</table>
@if ($rows->hasPages())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif
@endsection
