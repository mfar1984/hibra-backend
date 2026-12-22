@extends('admin.auth.layout', ['area' => 'portal'])
@section('title', 'Register')
@section('intro', 'Make your account and get the key for your firewall. The key is yours at once; a licence you buy later is added to it.')
@section('content')
<form method="post" action="{{ route('portal.register') }}" class="stack">
    @csrf
    <label>Your name<input name="name" value="{{ old('name') }}" maxlength="120" autocomplete="name" required autofocus></label>
    @error('name')<p class="err">{{ $message }}</p>@enderror
    <label>Organisation<input name="organisation" value="{{ old('organisation') }}" maxlength="200" autocomplete="organization" placeholder="Company, school or household" required></label>
    @error('organisation')<p class="err">{{ $message }}</p>@enderror
    <label>Sector<select name="sector">@foreach ($sectors as $k => $t)<option value="{{ $k }}" @selected(old('sector', 'business') === $k)>{{ $t }}</option>@endforeach</select></label>
    <label>Country<select name="country" required><option value="">Choose</option>@foreach (config('countries') as $c)<option @selected(old('country') === $c)>{{ $c }}</option>@endforeach</select></label>
    @error('country')<p class="err">{{ $message }}</p>@enderror
    <label>Phone (optional)<input name="phone" value="{{ old('phone') }}" maxlength="40" autocomplete="tel"></label>
    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
    @error('email')<p class="err">{{ $message }}</p>@enderror
    <label>Password<input type="password" name="password" autocomplete="new-password" required></label>
    <label>Password again<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
    @error('password')<p class="err">{{ $message }}</p>@enderror
    <label class="agree"><input type="checkbox" name="agree" value="1" @checked(old('agree')) required><span>HibraOS may keep these details to run my licence and to help me.</span></label>
    @error('agree')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Register</button>
</form>
<p class="small">Have an account? <a href="{{ route('portal.login') }}">Sign in</a></p>
@endsection
