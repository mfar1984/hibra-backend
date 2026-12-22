@extends('admin.auth.layout')
@section('title', 'Sign in')
@section('content')
@if (session('ok'))<p class="flash ok inset" role="status">{{ session('ok') }}</p>@endif
<form method="post" action="{{ route($area.'.login') }}" class="stack">
    @csrf
    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
    <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
    @error('email')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Continue</button>
</form>
@if ($area === 'portal')
@if (\App\Support\Registrations::open())<p class="small">New here? <a href="{{ route('portal.register') }}">Register</a> to get the key for your firewall.</p>@endif
<p class="small"><a href="{{ route('portal.password') }}">Set a password, or lost it</a></p>
@endif
@endsection
