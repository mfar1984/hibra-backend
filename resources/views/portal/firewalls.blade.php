@extends('portal.layout')
@section('title', 'Firewalls')
@section('intro', $partner ? 'Firewalls at your customers, and any running a licence you sold.' : 'Your firewalls and when each last reported.')
@section('content')
<div class="scroll">
<table>
    <thead><tr><th>Firewall</th>@if ($partner)<th>Customer</th>@endif<th>Model</th><th>Version</th><th>Licence</th><th>Last seen</th><th>State</th></tr></thead>
    <tbody>
    @forelse ($rows as $f)
        <tr>
            <td><strong>{{ $f->hostname ?: 'Unnamed' }}</strong><small class="dim blk">{{ $f->uid }}</small></td>
            @if ($partner)<td>{{ $f->organisation?->name }}</td>@endif
            <td>{{ $f->model }}</td><td>{{ $f->version }}</td>
            <td>@if ($f->licence)<span class="mono">{{ $f->licence->key }}</span><small class="dim blk">Ends {{ $f->licence->ends_on?->shownDate() }}</small>@elseif ($f->trial_ends_at)Trial until {{ $f->trial_ends_at->shownDate() }}@endif</td>
            <td>{{ $f->last_seen_at?->shownTime() }}</td>
            <td>@if ($f->online())<span class="pill ok">Online</span>@else<span class="pill nt">Not seen lately</span>@endif</td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">No firewalls yet. A firewall shows here once it is activated with a licence key.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
