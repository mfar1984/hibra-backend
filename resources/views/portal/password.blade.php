@extends('admin.auth.layout', ['area' => 'portal'])
@section('title', 'Set a password')
@section('intro', 'For a lost password, or the first one of an account made from a firewall. A code goes to your e-mail address.')
@section('content')
<form method="post" action="{{ route('portal.password') }}" class="stack">
    @csrf
    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
    @error('email')<p class="err">{{ $message }}</p>@enderror
    <button class="btn wide">Send the code</button>
</form>
<p class="small"><a href="{{ route('portal.login') }}">Back to sign in</a></p>
@endsection
