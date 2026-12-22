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
            <td>@if ($f->licence && $f->unlicensed())<span class="mono">{{ $f->licence->key }}</span><small class="dim blk">Trial until {{ $f->trial_ends_at?->shownDate() }}</small>@elseif ($f->licence)<span class="mono">{{ $f->licence->key }}</span><small class="dim blk">Ends {{ $f->licence->ends_on?->shownDate() }}</small>@elseif ($f->trial_ends_at)Trial until {{ $f->trial_ends_at->shownDate() }}@endif</td>
            <td>{{ $f->last_seen_at?->shownTime() }}</td>
            @php [$sl, $sc] = ['online' => ['Online', 'ok'], 'seen' => ['Checking in', 'ok'], 'quiet' => ['Quiet 7+ days', 'warn'], 'gone' => ['Quiet 30+ days', 'bad'], 'copy' => ['Ask HibraOS support', 'bad'], 'private' => ['Private', 'blue'], 'unknown' => ['Never seen', 'nt']][$f->checkState()]; @endphp
            <td><span class="pill {{ $sc }}">{{ $sl }}</span></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">No firewalls yet. A firewall shows here once it is registered or your key is entered on it.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
