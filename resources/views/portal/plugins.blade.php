@extends('portal.layout')
@section('title', 'Plugins')
@section('intro', $partner ? 'Plugins on your customers\' firewalls. You turn them on with coins; your customers see no coins and no price.' : 'Plugins on your firewalls. After a trial of 30 days your partner turns them on.')
@section('content')
@php $marks = ['trial' => ['Trial', 'warn'], 'active' => ['On', 'ok'], 'ended' => ['Ended', 'bad']]; @endphp
<div class="scroll">
<table>
    <thead><tr><th>Plugin</th><th>Firewall</th>@if ($partner)<th>Customer</th>@endif<th>Last day</th><th>State</th>@if ($partner)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($rows as $s)
        <tr><td>{{ $s->plugin->name }}</td><td>{{ $s->firewall->hostname ?: $s->firewall->uid }}</td>@if ($partner)<td>{{ $s->firewall->organisation?->name }}</td>@endif
            <td>{{ $s->ends_on->shownDate() }}</td><td><span class="pill {{ $marks[$s->standing()][1] }}">{{ $marks[$s->standing()][0] }}</span></td>
            @if ($partner)<td>@if ($s->plugin->offered && $s->plugin->coins !== null)
                <form method="post" action="{{ route('portal.plugins') }}" class="inline" data-confirm="{{ $s->trial || $s->ended() ? 'Turn' : 'Keep' }} {{ $s->plugin->name }} on for {{ $s->firewall->hostname ?: $s->firewall->uid }}? The coins of the length you chose are taken at once.">@csrf
                    <input type="hidden" name="once" value="{{ $once }}"><input type="hidden" name="firewall_id" value="{{ $s->firewall_id }}"><input type="hidden" name="plugin_id" value="{{ $s->plugin_id }}">
                    <select name="months" class="sm" aria-label="Length">@foreach ($months as $m => $t)<option value="{{ $m }}">{{ $t }}, {{ number_format(\App\Support\Plugins::cost($s->plugin, $m)) }} coins</option>@endforeach</select>
                    <button class="ghost sm">{{ $s->trial || $s->ended() ? 'Turn on' : 'Add time' }}</button>
                </form>@else<span style="color:#8a9bab">No price yet</span>@endif</td>@endif</tr>
    @empty
        <tr><td colspan="6" class="empty">No plugins yet. One shows here once it is installed on a firewall.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@if ($rows->total())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif
@if ($partner)
<form method="post" action="{{ route('portal.plugins') }}" data-confirm="Turn this plugin on? The coins are taken at once.">
    @csrf
    <h3 class="set-h">Turn on a plugin a firewall does not have yet<small>You have {{ number_format($balance) }} {{ \Illuminate\Support\Str::plural('coin', $balance) }}. Time is added after the last day, so no day of a trial is lost.</small></h3>
    @if ($offered->isEmpty())
        <p class="empty">No plugin has a price in coins yet, so none can be turned on from here. Ask the partner team.</p>
    @elseif ($firewalls->isEmpty())
        <p class="empty">You have no customer with a firewall yet.</p>
    @else
    <input type="hidden" name="once" value="{{ $once }}">
    <fieldset class="form">
        <div class="row"><label for="firewall_id">Firewall</label><div><select id="firewall_id" name="firewall_id" required>@foreach ($firewalls as $f)<option value="{{ $f->id }}" @selected((string) old('firewall_id') === (string) $f->id)>{{ $f->hostname ?: $f->uid }}{{ $f->organisation ? ' ('.$f->organisation->name.')' : '' }}</option>@endforeach</select>@error('firewall_id')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="plugin_id">Plugin</label><div><select id="plugin_id" name="plugin_id" required>@foreach ($offered as $p)<option value="{{ $p->id }}" @selected((string) old('plugin_id') === (string) $p->id)>{{ $p->name }}: {{ number_format($p->coins) }} coins a year</option>@endforeach</select>@error('plugin_id')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="months">Length</label><div><select id="months" name="months">@foreach ($months as $m => $t)<option value="{{ $m }}" @selected((string) old('months', 12) === (string) $m)>{{ $t }}</option>@endforeach</select></div></div>
    </fieldset>
    <div class="save"><button class="btn">Turn on</button></div>
    @endif
</form>
<h3 class="set-h">Your coins<small>The last 20 lines. Ask the partner team to buy more.</small></h3>
<div class="scroll">
<table>
    <thead><tr><th>Day</th><th>What</th><th>For</th><th>Coins</th></tr></thead>
    <tbody>
    @forelse ($entries as $e)
        <tr><td>{{ $e->created_at->shownDate() }}</td><td>{{ ['bought' => 'Bought', 'spent' => 'Used', 'corrected' => 'Corrected'][$e->kind] ?? $e->kind }}</td><td>{{ $e->reference }}</td><td>{{ $e->amount > 0 ? '+' : '' }}{{ number_format($e->amount) }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty">No coins yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endif
@endsection
