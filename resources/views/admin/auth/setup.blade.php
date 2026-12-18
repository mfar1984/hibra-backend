@extends('admin.auth.layout')
@section('title', 'Set up your code')
@section('intro', 'Every admin account signs in with a code from an authenticator app, such as Google Authenticator, Microsoft Authenticator or 2FAS.')
@section('content')
<ol class="setup">
    <li>In the app, add an account and choose <b>Enter a setup key</b>. On a phone you can also <a href="{{ $uri }}">open it in the app</a>.</li>
    <li>Account: <b>{{ $user->email }}</b><br>Key: <code class="key" id="otp-key">{{ $secret }}</code> <button type="button" class="ghost sm" data-copy="otp-key">Copy</button><br>Type: time based</li>
    <li>Type the six-digit code the app shows.</li>
</ol>
<form method="post" action="{{ route('admin.code.setup') }}" class="stack">
    @csrf
    <label>Code<input class="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
    @error('code')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Turn on and sign in</button>
</form>
@endsection
