@extends('portal.layout')
@section('title', 'My account')
@section('intro', 'Your details and password. Your sign-in code stays in your authenticator app.')
@section('content')
<fieldset class="form" disabled>
    <div class="row"><label>Name</label><div class="plain">{{ $me->name }}</div></div>
    <div class="row"><label>E-mail</label><div class="plain">{{ $me->email }}</div></div>
    <div class="row"><label>Company</label><div class="plain">{{ $me->kind === 'partner' ? $me->partner?->name : $me->customer?->name }}</div></div>
</fieldset>
<form method="post" action="{{ route('portal.account.password') }}">
    @csrf
    <h3 class="set-h">Change password</h3>
    <fieldset class="form">
        <div class="row"><label for="current">Current password</label><div><input id="current" type="password" name="current" autocomplete="current-password" required>@error('current')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="password">New password<small>At least {{ \App\Support\Policy::int('security.password_min', 12) }} characters</small></label><div><input id="password" type="password" name="password" autocomplete="new-password" required>@error('password')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="password_confirmation">Again</label><div><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div></div>
    </fieldset>
    <div class="save"><button class="btn">Change password</button></div>
</form>
<p class="small pad">Lost your phone with the code app? Write to {{ \App\Models\Setting::get('site.support_email', 'support@hibra.org') }} from this account's e-mail.</p>
@endsection
