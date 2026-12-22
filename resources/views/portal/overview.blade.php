@extends('portal.layout')
@section('title', 'Overview')
@section('intro', $partner ? 'Your customers, their firewalls and the licences you sold.' : 'Your firewalls and licences.')
@section('content')
<div class="tiles">
    @if ($partner)<a class="tile" href="{{ route('portal.customers') }}"><b>{{ $customers }}</b><span>{{ \Illuminate\Support\Str::plural('Customer', $customers) }}</span></a>@endif
    <a class="tile" href="{{ route('portal.firewalls') }}"><b>{{ $online }} / {{ $firewalls }}</b><span>Firewalls online</span></a>
    <a class="tile" href="{{ route('portal.licences') }}"><b>{{ $active }}</b><span>Active {{ \Illuminate\Support\Str::plural('licence', $active) }}</span></a>
    @if ($partner)
        <a class="tile" href="{{ route('portal.licences') }}"><b>{{ $unused }}</b><span>Keys not used yet</span></a>
        <div class="tile"><b>{{ \App\Support\PartnerLevels::NAMES[$partner->tier] ?? ucfirst($partner->tier) }}</b><span>Your partner level</span></div>
        <div class="tile"><b>{{ $sold }}</b><span>Licences activated in the last 12 months</span></div>
    @endif
</div>
@if ($partner && \App\Support\PartnerLevels::rank($earned['level']) > \App\Support\PartnerLevels::rank($partner->tier))
    <div class="flash ok inset">You have reached what {{ \App\Support\PartnerLevels::NAMES[$earned['level']] }} needs. The partner team will move you up.</div>
@endif
@if ($next)
<section class="portal-sec">
    <h2>Your key</h2>
    <p>Enter it on your firewall under System &gt; Licence: <code class="key" id="next-key">{{ $next }}</code> <button type="button" class="ghost sm" data-copy="next-key">Copy</button></p>
</section>
@endif
<section class="portal-sec">
    <h2>Licences ending in the next 60 days</h2>
    <table><tbody>
    @forelse ($ending as $l)
        <tr><td class="mono">{{ $l->key }}</td><td>{{ $l->organisation?->name }}</td><td>{{ $l->firewall?->hostname }}</td><td>Ends {{ $l->ends_on->shownDate() }}</td></tr>
    @empty
        <tr><td class="empty">None. Every active licence runs for more than 60 days.</td></tr>
    @endforelse
    </tbody></table>
</section>
@endsection
