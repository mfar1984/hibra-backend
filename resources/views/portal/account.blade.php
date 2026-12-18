@extends('portal.layout')
@section('title', 'My account')
@section('intro', 'Your details and password. Your sign-in code stays in your authenticator app.')
@section('content')
<fieldset class="form" disabled>
    <div class="row"><label>Name</label><div class="plain">{{ $me->name }}</div></div>
    <div class="row"><label>E-mail</label><div class="plain">{{ $me->email }}</div></div>
    <div class="row"><label>Company</label><div class="plain">{{ $me->kind === 'partner' ? $me->partner?->name : $me->customer?->name }}</div></div>
</fieldset>
@if ($me->kind === 'partner' && ($p = $me->partner))
<form method="post" action="{{ route('portal.account.logo') }}" enctype="multipart/form-data">
    @csrf
    <h3 class="set-h">Company logo</h3>
    <fieldset class="form">
        <div class="row"><label>In the Partner Locator<small>Shown on hibra.org when your company is listed</small></label><div>
            @if ($p->logo_path)<p class="logo-now"><img src="{{ route('portal.account.logo.show', 'shown') }}" alt="Your logo"> Shown now.</p>@else<div class="plain">No logo yet; your initials show instead.</div>@endif
            @if ($p->logo_new_path)<p class="logo-now"><img src="{{ route('portal.account.logo.show', 'new') }}" alt="Your new logo"> Waiting for the partner team to approve it.</p>@endif
        </div></div>
        <div class="row"><label for="logo">New logo<small>PNG, up to 2 MB; a wide logo on a clear background looks best</small></label><div><input id="logo" type="file" name="logo" accept="image/png" required>@error('logo')<p class="err">{{ $message }}</p>@enderror</div></div>
    </fieldset>
    <div class="save"><button class="btn">Send logo</button></div>
</form>
@endif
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
