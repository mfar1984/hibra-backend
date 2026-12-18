@extends('admin.auth.layout')
@section('title', 'Enter your code')
@section('intro', 'Open your authenticator app and type the six-digit code for HibraOS '.($area === 'admin' ? 'Admin' : 'Portal').'.')
@section('content')
<form method="post" action="{{ route($area.'.code') }}" class="stack">
    @csrf
    <label>Code<input class="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
    @error('code')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Sign in</button>
</form>
@if ($area === 'admin')<p class="small">Lost the phone? Another Super Admin can reset your code under Account Management.</p>
@else<p class="small">Lost the phone? Write to <a href="mailto:{{ \App\Models\Setting::get('site.support_email', 'support@hibra.org') }}">{{ \App\Models\Setting::get('site.support_email', 'support@hibra.org') }}</a> from your account's e-mail to have it reset.</p>@endif
@endsection
