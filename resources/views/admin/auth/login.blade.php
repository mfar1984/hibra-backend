@extends('admin.auth.layout')
@section('title', 'Sign in')
@section('content')
<form method="post" action="{{ route($area.'.login') }}" class="stack">
    @csrf
    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
    <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
    @error('email')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Continue</button>
</form>
@endsection
