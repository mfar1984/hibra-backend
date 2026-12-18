@extends('admin.layout')
@section('title', 'My account')
@section('intro', $user->email.' · '.($user->role?->name ?? ''))
@section('content')
<form method="post" action="{{ route('admin.profile.password') }}">
    @csrf
    <fieldset class="form">
        <div class="row"><label for="current">Current password</label><div><input id="current" type="password" name="current" autocomplete="current-password" required>@error('current')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="password">New password<small>At least 12 characters</small></label><div><input id="password" type="password" name="password" autocomplete="new-password" minlength="12" required>@error('password')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="password_confirmation">New password again</label><div><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div></div>
        <div class="row"><label>Authenticator app</label><div class="plain">On since {{ $user->two_factor_confirmed_at?->format('j M Y') ?? '–' }}. A lost phone is reset by a Super Admin under Account Management.</div></div>
    </fieldset>
    <div class="save"><button class="btn">Change password</button></div>
</form>
@endsection
