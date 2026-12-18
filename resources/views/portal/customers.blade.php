@extends('portal.layout')
@section('title', 'Customers')
@section('intro', 'The organisations you look after. Add one before making licence keys for it.')
@section('content')
<div class="scroll">
<table>
    <thead><tr><th>Organisation</th><th>Sector</th><th>Where</th><th>Contact</th><th>Firewalls</th></tr></thead>
    <tbody>
    @forelse ($rows as $o)
        <tr><td><strong>{{ $o->name }}</strong></td><td>{{ $sectors[$o->sector] ?? $o->sector }}</td><td>{{ collect([$o->state, $o->country])->filter()->join(', ') }}</td>
            <td>{{ collect([$o->email, $o->phone])->filter()->join(' · ') }}</td><td>{{ $o->firewalls_count }}</td></tr>
    @empty
        <tr><td colspan="5" class="empty">No customers yet. Add the first one below.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<form method="post" action="{{ route('portal.customers') }}">
    @csrf
    <h3 class="set-h">Add a customer</h3>
    <fieldset class="form">
        <div class="row"><label for="name">Name</label><div><input id="name" name="name" value="{{ old('name') }}" maxlength="200" required>@error('name')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="sector">Sector</label><div><select id="sector" name="sector">@foreach ($sectors as $k => $v)<option value="{{ $k }}" @selected(old('sector') === $k)>{{ $v }}</option>@endforeach</select></div></div>
        <div class="row"><label for="country">Country</label><div><select id="country" name="country">@foreach (config('countries') as $c)<option @selected(old('country', \App\Models\Setting::get('site.country', 'Malaysia')) === $c)>{{ $c }}</option>@endforeach</select></div></div>
        <div class="row"><label for="state">State<small>Optional</small></label><div><input id="state" name="state" value="{{ old('state') }}" maxlength="80"></div></div>
        <div class="row"><label for="email">E-mail<small>Optional</small></label><div><input id="email" type="email" name="email" value="{{ old('email') }}" maxlength="200">@error('email')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="phone">Phone<small>Optional</small></label><div><input id="phone" name="phone" value="{{ old('phone') }}" maxlength="40"></div></div>
    </fieldset>
    <div class="save"><button class="btn">Add customer</button></div>
</form>
@endsection
