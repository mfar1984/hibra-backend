@extends('admin.layout')
@section('group', 'System')
@section('title', 'Logging')
@section('intro', 'Who did what, and every sign-in. Lines cannot be changed or deleted.')
@section('actions')<a class="btn" href="{{ route('admin.logs.export', request()->query()) }}">Export CSV</a>@endsection
@section('content')
@include('admin.partials.tabs', ['items' => [
    'audit' => ['title' => 'Audit Log', 'count' => number_format($totals['audit']), 'href' => route('admin.logs')],
    'security' => ['title' => 'Security Log', 'count' => number_format($totals['security']), 'href' => route('admin.logs', ['tab' => 'security'])],
], 'on' => $tab])
<form class="tools" method="get">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $tab === 'audit' ? 'Search what, who or address' : 'Search e-mail or address' }}" aria-label="Search">
    <span class="grow"></span>
    @if ($tab === 'audit')
        @include('admin.partials.sel', ['label' => 'Who', 'name' => 'who', 'value' => request('who', ''), 'options' => ['' => 'Anyone'] + $people->pluck('name', 'id')->all()])
        @include('admin.partials.sel', ['label' => 'Area', 'name' => 'area', 'value' => request('area', ''), 'options' => ['' => 'All'] + $areas->all()])
    @else
        @include('admin.partials.sel', ['label' => 'Event', 'name' => 'event', 'value' => request('event', ''), 'options' => ['' => 'All'] + collect($events)->map(fn ($e) => $e[0])->all()])
    @endif
    @include('admin.partials.sel', ['label' => 'Period', 'name' => 'days', 'value' => (int) request('days', 7), 'options' => [1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 0 => 'All time']])
    @include('admin.partials.sel', ['label' => 'Sort', 'name' => 'order', 'value' => $sort['key'].'.'.$sort['dir'], 'options' => \App\Admin\Sorter::options($sort['keys'])])
    <button class="hide" tabindex="-1">Search</button>
</form>
<div class="scroll">
<table>
@if ($tab === 'audit')
    <thead><tr>
        @include('admin.partials.th', ['key' => 'created_at', 'label' => 'Time'])
        @include('admin.partials.th', ['key' => 'user_name', 'label' => 'Who'])
        @include('admin.partials.th', ['key' => 'action', 'label' => 'Action'])
        @include('admin.partials.th', ['key' => 'area', 'label' => 'Area'])
        @include('admin.partials.th', ['key' => 'subject', 'label' => 'What'])
        @include('admin.partials.th', ['key' => 'ip', 'label' => 'From'])
    </tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td class="mono">{{ $r->created_at->format('j M Y, H:i:s') }}</td><td>{{ $r->user_name }}</td>
            <td><span class="pill {{ ['Deleted' => 'bad', 'Suspended' => 'bad', 'Revoked' => 'bad', 'Created' => 'ok', 'Activated' => 'ok', 'Exported' => 'nt', 'Tested' => 'nt'][$r->action] ?? 'blue' }}">{{ $r->action }}</span></td>
            <td class="dim">{{ $areas[$r->area] ?? $r->area }}</td>
            <td class="wrap">{{ $r->subject }}</td><td class="mono">{{ $r->ip ?? '–' }}</td></tr>
    @empty
        <tr><td colspan="6" class="empty">No changes in this period.</td></tr>
    @endforelse
    </tbody>
@else
    <thead><tr>
        @include('admin.partials.th', ['key' => 'created_at', 'label' => 'Time'])
        @include('admin.partials.th', ['key' => 'email', 'label' => 'E-mail'])
        @include('admin.partials.th', ['key' => 'event', 'label' => 'Event'])
        @include('admin.partials.th', ['key' => 'ip', 'label' => 'From'])
        <th>Device</th>
    </tr></thead>
    <tbody>
    @forelse ($rows as $r)
        @php [$label, $cls] = $events[$r->event] ?? [$r->event, 'nt']; @endphp
        <tr><td class="mono">{{ $r->created_at->format('j M Y, H:i:s') }}</td><td>{{ $r->email ?? '–' }}</td>
            <td><span class="pill {{ $cls }}">{{ $label }}</span></td><td class="mono">{{ $r->ip ?? '–' }}</td>
            <td class="dim" title="{{ $r->user_agent }}">{{ \App\Http\Controllers\Admin\ProfileController::browser((string) $r->user_agent) }}</td></tr>
    @empty
        <tr><td colspan="5" class="empty">No sign-in events in this period.</td></tr>
    @endforelse
    </tbody>
@endif
</table>
</div>
@if ($rows->total())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif
@endsection
