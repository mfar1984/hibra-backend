@extends('admin.auth.layout', ['area' => 'portal'])
@section('title', $row ? 'Confirm your firewall' : ($done && $done['ok'] ? 'The firewall is yours' : 'This link does not work'))
@section('intro', $row ? $name.' was registered with '.$row->email.'.' : ($done && $done['ok'] ? 'It is kept in your account. The firewall sees it at its next daily check, or when Check now is pressed on it.' : ($done ? 'The firewall is in another account, or this address cannot be used. Write to HibraOS support.' : 'It was used already, or it is too old. Register the firewall again for a new letter.')))
@section('content')
@if ($row)
<form method="post" class="stack">
    @csrf
    <button class="btn wide">Yes, this is mine</button>
</form>
<p class="small">Not yours? Close this page: nothing happens.</p>
@elseif ($done && $done['ok'])
<p class="small">@if ($done['new'])Your account is ready. <a href="{{ route('portal.password') }}">Set its password</a> to sign in.@else<a href="{{ route('portal.login') }}">Sign in</a> to see your firewalls.@endif</p>
@endif
@endsection
