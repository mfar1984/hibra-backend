@extends('admin.auth.layout', ['area' => 'portal'])
@section('title', $code ? 'Type this on the firewall' : 'Register this firewall')
@section('intro', $code ? 'It works once, for this firewall.' : 'Give an e-mail address and get the code for the firewall.')
@section('content')
@if ($code)
<p style="font:30px/1.3 ui-monospace,Consolas,monospace;letter-spacing:3px;text-align:center;margin:8px 0 16px">{{ $code }}</p>
<p class="small">{{ $sent ? 'A letter is on its way to '.$email.'. Open the link in it, and the firewall is kept in your account.' : 'The letter to '.$email.' could not be sent now. The firewall works all the same; register again later to have it in your account.' }}</p>
@else
<form method="post" action="{{ route('portal.phone', [$id, $word]) }}" class="stack">
    @csrf
    <p class="small">Firewall fw-{{ $id }}</p>
    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus></label>
    @error('email')<p class="err">{{ $message }}</p>@enderror
    <label>Organisation<input name="organisation" value="{{ old('organisation') }}" maxlength="200" autocomplete="organization" placeholder="Company, school or household" required></label>
    @error('organisation')<p class="err">{{ $message }}</p>@enderror
    <label class="agree"><input type="checkbox" name="agree" value="1" @checked(old('agree')) required><span>HibraOS may keep these details to run my licence and to help me.</span></label>
    @error('agree')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Register</button>
</form>
@endif
@endsection
