@extends('admin.auth.layout')
@section('title', 'Enter your code')
@section('intro', 'Open your authenticator app and type the six-digit code for HibraOS Admin.')
@section('content')
<form method="post" action="{{ route('admin.code') }}" class="stack">
    @csrf
    <label>Code<input class="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
    @error('code')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Sign in</button>
</form>
<p class="small">Lost the phone? Another Super Admin can reset your code under Account Management.</p>
@endsection
