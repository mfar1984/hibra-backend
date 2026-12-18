@extends('admin.layout')
@section('group', 'System / Account Management')
@section('title', $user->exists ? $user->name : 'Add '.strtolower(config('admin.kinds')[$user->kind]))
@section('intro', $user->exists ? $user->email : 'They choose their own password the first time they sign in.')
@section('content')
@php $me = auth()->user(); $self = $user->id === $me->id; @endphp
<form method="post" action="{{ $user->exists ? route('admin.accounts.update', $user) : route('admin.accounts.store') }}">
    @csrf @if ($user->exists) @method('put') @endif
    <fieldset class="form">
        <div class="row"><label for="name">Full name</label><div><input id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="120">@error('name')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="email">E-mail<small>They sign in with it</small></label><div><input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required>@error('email')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="kind">Kind of account</label><div>
            <select id="kind" name="kind" data-kind @disabled($self)>@foreach (config('admin.kinds') as $k => $t)<option value="{{ $k }}" @selected(old('kind', $user->kind) === $k)>{{ $t }}</option>@endforeach</select>
            @if ($self)<input type="hidden" name="kind" value="{{ $user->kind }}">@endif
        </div></div>
        <div class="row" data-team><label for="role_id">Role<small>What they may do in the admin</small></label><div>
            <select id="role_id" name="role_id" @disabled($self)><option value="">Choose a role</option>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id', $user->role_id) == $r->id)>{{ $r->name }}</option>@endforeach</select>
            @if ($self)<input type="hidden" name="role_id" value="{{ $user->role_id }}">@endif
            @error('role_id')<p class="err">{{ $message }}</p>@enderror
        </div></div>
        <div class="row" data-for="partner"><label for="partner_id">Partner company<small>What they see and sell for in the portal</small></label><div>
            <select id="partner_id" name="partner_id"><option value="">Choose a partner</option>@foreach (\App\Models\Partner::orderBy('name')->pluck('name', 'id') as $id => $n)<option value="{{ $id }}" @selected((string) old('partner_id', $user->partner_id) === (string) $id)>{{ $n }}</option>@endforeach</select>
            @error('partner_id')<p class="err">{{ $message }}</p>@enderror
        </div></div>
        <div class="row" data-for="customer"><label for="organisation_id">Customer organisation<small>What they see in the portal</small></label><div>
            <select id="organisation_id" name="organisation_id"><option value="">Choose an organisation</option>@foreach (\App\Models\Organisation::orderBy('name')->pluck('name', 'id') as $id => $n)<option value="{{ $id }}" @selected((string) old('organisation_id', $user->organisation_id) === (string) $id)>{{ $n }}</option>@endforeach</select>
            @error('organisation_id')<p class="err">{{ $message }}</p>@enderror
        </div></div>
        <div class="row"><label for="phone">Phone</label><div><input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="40"></div></div>
        <div class="row"><label for="status">Status</label><div>
            <select id="status" name="status" @disabled($self)><option value="active" @selected(old('status', $user->status) === 'active')>Active</option><option value="suspended" @selected(old('status', $user->status) === 'suspended')>Suspended: cannot sign in</option></select>
            @if ($self)<input type="hidden" name="status" value="{{ $user->status }}">@endif
        </div></div>
        <div class="row"><label for="password">{{ $user->exists ? 'New password' : 'First password' }}<small>{{ $user->exists ? 'Leave empty to keep it. They change it at next sign-in' : 'At least 12 characters; they change it at first sign-in' }}</small></label><div><input id="password" type="password" name="password" autocomplete="new-password" minlength="12" @unless ($user->exists) required @endunless>@error('password')<p class="err">{{ $message }}</p>@enderror</div></div>
    </fieldset>
    <div class="save">
        <a class="ghost" href="{{ route('admin.accounts', ['kind' => $user->kind]) }}">Cancel</a>
        <button class="btn">{{ $user->exists ? 'Save' : 'Add account' }}</button>
    </div>
</form>
@if ($user->exists && ! $self)
<div class="danger-zone">
    <div><b>Status</b><span>{{ $user->status === 'active' ? 'Suspending stops them signing in at once.' : 'Activating lets them sign in again.' }}</span></div>
    <form method="post" action="{{ route('admin.accounts.status', $user) }}">@csrf<button class="ghost">{{ $user->status === 'active' ? 'Suspend' : 'Activate' }}</button></form>
    @if ($user->two_factor_confirmed_at)
    <div><b>Authenticator app</b><span>For a lost phone: they set it up again at next sign-in.</span></div>
    <form method="post" action="{{ route('admin.accounts.reset-code', $user) }}" data-confirm="Reset the authenticator app of {{ $user->name }}?">@csrf<button class="ghost">Reset code app</button></form>
    @endif
    @if ($me->allows('system.accounts', 'D'))
    <div><b>Delete</b><span>The account goes; its lines in the logs stay.</span></div>
    <form method="post" action="{{ route('admin.accounts.destroy', $user) }}" data-confirm="Delete {{ $user->name }} for good?">@csrf @method('delete')<button class="ghost danger">Delete account</button></form>
    @endif
</div>
@endif
@endsection
