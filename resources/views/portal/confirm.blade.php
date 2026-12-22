@extends('admin.auth.layout', ['area' => 'portal'])
@section('title', 'Check your e-mail')
@section('intro', $purpose === 'password' ? 'If '.$email.' has an account, a code is on its way to it. It works for 15 minutes.' : 'An e-mail is on its way to '.$email.'. Type the code in it; it works for 15 minutes.')
@section('content')
<form method="post" action="{{ route('portal.confirm') }}" class="stack">
    @csrf
    <label>Code<input class="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
    @error('code')<p class="err">{{ $message }}</p>@enderror
    @if ($purpose === 'password')
        <label>New password<input type="password" name="password" autocomplete="new-password" required></label>
        <label>New password again<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
        @error('password')<p class="err">{{ $message }}</p>@enderror
    @endif
    <button class="btn wide">{{ $purpose === 'password' ? 'Set the password' : 'Continue' }}</button>
</form>
<p class="small">No e-mail? Look in the spam folder, or <a href="{{ route($purpose === 'password' ? 'portal.password' : 'portal.register') }}">start again</a>.</p>
@endsection
