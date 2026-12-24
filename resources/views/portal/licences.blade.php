@extends('portal.layout')
@section('title', 'Licences')
@section('intro', $partner ? 'The licence keys you sold or made. A key starts its time the day a firewall activates it.' : 'Your keys, one for each firewall. A licence you buy is added to a key.')
@section('content')
@if (session('made'))
    <div class="flash ok inset">Made {{ count(session('made')) }} {{ \Illuminate\Support\Str::plural('key', count(session('made'))) }}:
        <code class="key" id="made-keys">{{ implode(' ', session('made')) }}</code> <button type="button" class="ghost sm" data-copy="made-keys">Copy</button></div>
@endif
@php $statuses = ['registered' => ['No licence yet', 'warn'], 'attached' => ['Added to another key', 'nt'], 'unused' => ['Not used yet', 'blue'], 'active' => ['Active', 'ok'], 'suspended' => ['Suspended', 'bad'], 'expired' => ['Ended', 'nt']]; @endphp
<div class="scroll">
<table>
    <thead><tr><th>Key</th>@if ($partner)<th>Customer</th>@endif<th>Model</th><th>Length</th><th>Firewall</th><th>Ends</th><th>Status</th>@if ($canRenew)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($rows as $l)
        @php [$lbl, $cls] = $statuses[$l->status] ?? [$l->status, 'nt']; @endphp
        <tr><td class="mono">{{ $l->key }}</td>@if ($partner)<td>{{ $l->organisation?->name }}</td>@endif<td>{{ $l->model }}</td>
            <td>{{ $l->isBare() ? '' : ($months[$l->months] ?? $l->months.' months') }}</td><td>{{ $l->firewall?->hostname }}</td><td>@if ($l->isBare() && $l->firewall?->trial_ends_at)Trial until {{ $l->firewall->trial_ends_at->shownDate() }}@else{{ $l->ends_on?->shownDate() }}@endif</td>
            <td><span class="pill {{ $cls }}">{{ $lbl }}</span>@if ($l->attached_to_id)<small class="dim blk">{{ $l->attachedTo?->key }}</small>@endif</td>
            @if ($canRenew)<td class="right">@if (! in_array($l->status, ['suspended', 'attached'], true))<form method="post" action="{{ route('portal.licences.renew', $l) }}" class="inline" data-confirm="Renew {{ $l->key }}? The same key keeps working; its end moves on.">@csrf<select name="months" class="sm">@foreach ($months as $m => $t)<option value="{{ $m }}">{{ $t }}</option>@endforeach</select><button class="ghost sm">Renew</button></form>@endif</td>@endif</tr>
    @empty
        <tr><td colspan="8" class="empty">No licences yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@if ($rows->total())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif
@if (! $partner)
@if ($own->isNotEmpty())
<form method="post" action="{{ route('portal.licences.add') }}">
    @csrf
    <h3 class="set-h">Add a licence<small>The licence from your partner goes on one of your keys. The firewall keeps its key.</small></h3>
    <fieldset class="form">
        <div class="row"><label for="licence">Licence</label><div><input id="licence" name="licence" class="monoin" value="{{ old('licence') }}" maxlength="40" placeholder="HBR-XXXX-XXXX-XXXX-XXXX" required>@error('licence')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="key">Add it to</label><div><select id="key" name="key">@foreach ($own as $l)<option value="{{ $l->id }}" @selected((string) old('key') === (string) $l->id)>{{ $l->key }}{{ $l->firewall ? ' ('.($l->firewall->hostname ?: 'firewall').')' : '' }}</option>@endforeach</select></div></div>
    </fieldset>
    <div class="save"><button class="btn">Add licence</button></div>
</form>
@endif
<form method="post" action="{{ route('portal.licences.new') }}">
    @csrf
    <h3 class="set-h">Another firewall<small>Every firewall has a key of its own. You may take {{ $keyRoom }} more before using them.</small></h3>
    <div class="save"><button class="btn" @disabled($keyRoom < 1)>Get a key</button></div>
</form>
@endif
@if ($canMake)
<form method="post" action="{{ route('portal.licences') }}">
    @csrf
    <h3 class="set-h">Make licence keys<small>You may hold {{ $room }} more unused {{ \Illuminate\Support\Str::plural('key', $room) }}.</small></h3>
    <fieldset class="form" @disabled($room < 1)>
        <div class="row"><label for="organisation_id">For<small>Leave empty to give it out later</small></label><div><select id="organisation_id" name="organisation_id"><option value="">No customer yet</option>@foreach ($customers as $id => $n)<option value="{{ $id }}" @selected((string) old('organisation_id') === (string) $id)>{{ $n }}</option>@endforeach</select></div></div>
        <div class="row"><label for="model">Model<small>Optional: the appliance or edition</small></label><div><input id="model" name="model" value="{{ old('model') }}" maxlength="60"></div></div>
        <div class="row"><label for="months">Length</label><div><select id="months" name="months">@foreach ($months as $m => $t)<option value="{{ $m }}" @selected((string) old('months', 12) === (string) $m)>{{ $t }}</option>@endforeach</select></div></div>
        <div class="row"><label for="count">How many</label><div><input id="count" type="number" name="count" min="1" max="{{ min($batch, max(1, $room)) }}" value="{{ old('count', 1) }}">@error('count')<p class="err">{{ $message }}</p>@enderror</div></div>
    </fieldset>
    @if ($room > 0)<div class="save"><button class="btn">Make keys</button></div>@endif
</form>
@endif
@endsection
