@extends('portal.layout')
@section('title', 'Licences')
@section('intro', $partner ? 'The licence keys you sold or made. A key starts its time the day a firewall activates it.' : 'Your licence keys and when each ends.')
@section('content')
@if (session('made'))
    <div class="flash ok inset">Made {{ count(session('made')) }} {{ \Illuminate\Support\Str::plural('key', count(session('made'))) }}:
        <code class="key" id="made-keys">{{ implode(' ', session('made')) }}</code> <button type="button" class="ghost sm" data-copy="made-keys">Copy</button></div>
@endif
@php $statuses = ['unused' => ['Not used yet', 'blue'], 'active' => ['Active', 'ok'], 'suspended' => ['Suspended', 'bad'], 'expired' => ['Ended', 'nt']]; @endphp
<div class="scroll">
<table>
    <thead><tr><th>Key</th>@if ($partner)<th>Customer</th>@endif<th>Model</th><th>Length</th><th>Firewall</th><th>Ends</th><th>Status</th>@if ($canRenew)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($rows as $l)
        @php [$lbl, $cls] = $statuses[$l->status] ?? [$l->status, 'nt']; @endphp
        <tr><td class="mono">{{ $l->key }}</td>@if ($partner)<td>{{ $l->organisation?->name }}</td>@endif<td>{{ $l->model }}</td>
            <td>{{ $months[$l->months] ?? $l->months.' months' }}</td><td>{{ $l->firewall?->hostname }}</td><td>{{ $l->ends_on?->shownDate() }}</td>
            <td><span class="pill {{ $cls }}">{{ $lbl }}</span></td>
            @if ($canRenew)<td class="right">@if ($l->status !== 'suspended')<form method="post" action="{{ route('portal.licences.renew', $l) }}" class="inline" data-confirm="Renew {{ $l->key }}? The same key keeps working; its end moves on.">@csrf<select name="months" class="sm">@foreach ($months as $m => $t)<option value="{{ $m }}">{{ $t }}</option>@endforeach</select><button class="ghost sm">Renew</button></form>@endif</td>@endif</tr>
    @empty
        <tr><td colspan="8" class="empty">No licences yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@include('admin.partials.pager', ['paginator' => $rows])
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
