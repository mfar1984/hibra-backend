@extends('admin.layout')
@section('title', 'My account')
@section('intro', 'Your details, password, two-step code, the devices you are signed in on, and your history.')
@section('content')
@php
    $tabs = collect(\App\Http\Controllers\Admin\ProfileController::TABS)->map(fn ($t, $k) => ['title' => $t, 'href' => route('admin.profile', $k === 'profile' ? [] : ['tab' => $k])])->all();
    $tabs['devices']['count'] = $devices->count();
    $codeAt = $user->two_factor_last_step ? \Illuminate\Support\Carbon::createFromTimestamp($user->two_factor_last_step * 30) : null;
@endphp

<div class="me-head">
    <span class="av big">{{ $user->initials() }}</span>
    <div class="me-name"><b>{{ $user->name }}</b><small>{{ $user->email }}</small></div>
    <dl class="me-facts">
        <div><dt>Role</dt><dd>{{ $user->role?->name ?? '–' }}</dd></div>
        <div><dt>Account type</dt><dd>{{ config('admin.kinds.'.$user->kind, ucfirst($user->kind)) }}</dd></div>
        <div><dt>Status</dt><dd><span class="pill {{ $user->status === 'active' ? 'ok' : 'bad' }}">{{ ucfirst($user->status) }}</span></dd></div>
        <div><dt>Member since</dt><dd>{{ $user->created_at?->format('j M Y') ?? '–' }}</dd></div>
        <div><dt>Previous sign-in</dt><dd>{{ $lastSignIn ? $lastSignIn->created_at->format('j M Y, H:i') : 'This is the first' }}@if ($lastSignIn?->ip)<small>{{ $lastSignIn->ip }}</small>@endif</dd></div>
        <div><dt>Failed tries, 30 days</dt><dd><span class="pill {{ $failed30 ? 'warn' : 'ok' }}">{{ $failed30 }}</span></dd></div>
    </dl>
</div>

@include('admin.partials.tabs', ['items' => $tabs, 'on' => $tab])

@if ($tab === 'profile')
<form method="post" action="{{ route('admin.profile.update') }}">
    @csrf
    <fieldset class="form">
        <div class="row"><label for="name">Name<small>Shown in the top bar and in the logs</small></label><div><input id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="120" required>@error('name')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="phone">Phone<small>For the team to reach you</small></label><div><input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="40" inputmode="tel">@error('phone')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label>E-mail<small>Your sign-in name</small></label><div class="plain">{{ $user->email }} · changed by a Super Admin under Account Management</div></div>
        <div class="row"><label>Role<small>What you may see and change</small></label><div class="plain">{{ $user->role?->name ?? '–' }}@if ($user->isSuperAdmin()) · every page, every action @endif</div></div>
        <div class="row"><label>This sign-in<small>When and from where</small></label><div class="plain">{{ $user->last_login_at?->format('j M Y, H:i') ?? '–' }} from {{ $user->last_login_ip ?? '–' }}</div></div>
        <div class="row"><label>Changes, 30 days<small>Lines in the Audit Log</small></label><div class="plain">{{ $changes30 }} · <a href="{{ route('admin.profile', ['tab' => 'changes']) }}">see them</a></div></div>
    </fieldset>
    <div class="save"><button class="btn">Save</button></div>
</form>

@elseif ($tab === 'password')
<form method="post" action="{{ route('admin.profile.password') }}">
    @csrf
    <fieldset class="form">
        <div class="row"><label>Last changed</label><div class="plain">{{ $passwordAt ? $passwordAt->format('j M Y, H:i').' ('.$passwordAt->diffForHumans().')' : 'Not since the account was made' }}</div></div>
        <div class="row"><label for="current">Current password</label><div><input id="current" type="password" name="current" autocomplete="current-password" required>@error('current')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="password">New password<small>At least 12 characters; a short sentence works well</small></label><div><input id="password" type="password" name="password" autocomplete="new-password" minlength="12" required>@error('password')<p class="err">{{ $message }}</p>@enderror</div></div>
        <div class="row"><label for="password_confirmation">New password again</label><div><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div></div>
    </fieldset>
    <div class="save"><button class="btn">Change password</button></div>
</form>

@elseif ($tab === 'code')
<fieldset class="form">
    <div class="row"><label>Status</label><div class="plain"><span class="pill {{ $user->two_factor_confirmed_at ? 'ok' : 'warn' }}">{{ $user->two_factor_confirmed_at ? 'On' : 'Not set up' }}</span></div></div>
    <div class="row"><label>Set up on</label><div class="plain">{{ $user->two_factor_confirmed_at?->format('j M Y, H:i') ?? '–' }}</div></div>
    <div class="row"><label>Last code used</label><div class="plain">{{ $codeAt ? $codeAt->format('j M Y, H:i').' ('.$codeAt->diffForHumans().')' : '–' }}</div></div>
    <div class="row"><label>Kind of code<small>Any authenticator app</small></label><div class="plain">6 digits, a new one every 30 seconds (Google Authenticator, Microsoft Authenticator, 1Password and others)</div></div>
    <div class="row"><label>Lost your phone?</label><div class="plain">A Super Admin resets your code under System › Account Management; you set it up again at your next sign-in.</div></div>
</fieldset>

@elseif ($tab === 'devices')
<table>
    <thead><tr><th>Device</th><th>Address</th><th>Last active</th><th></th></tr></thead>
    <tbody>
    @forelse ($devices as $d)
        <tr><td>{{ $d->browser }}</td><td class="mono">{{ $d->ip ?? '–' }}</td><td>{{ $d->at->diffForHumans() }}</td>
            <td class="right">@if ($d->here)<span class="pill blue">This device</span>@endif</td></tr>
    @empty
        <tr><td colspan="4" class="empty">No signed-in devices are recorded.</td></tr>
    @endforelse
    </tbody>
</table>
@if ($devices->where('here', false)->count())
<form method="post" action="{{ route('admin.profile.devices') }}">
    @csrf
    <fieldset class="form">
        <div class="row"><label for="cur2">Sign out the others<small>Type your password to confirm</small></label><div><input id="cur2" type="password" name="current" autocomplete="current-password" required>@error('current')<p class="err">{{ $message }}</p>@enderror</div></div>
    </fieldset>
    <div class="save"><button class="ghost danger">Sign out other devices</button></div>
</form>
@endif

@elseif ($tab === 'sign-ins')
<table>
    <thead><tr><th>Time</th><th>Event</th><th>From</th><th>Device</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        @php [$label, $cls] = $events[$r->event] ?? [$r->event, 'nt']; @endphp
        <tr><td class="mono">{{ $r->created_at->format('j M Y, H:i:s') }}</td><td><span class="pill {{ $cls }}">{{ $label }}</span></td>
            <td class="mono">{{ $r->ip ?? '–' }}</td><td>{{ \App\Http\Controllers\Admin\ProfileController::browser((string) $r->user_agent) }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty">No sign-in events yet.</td></tr>
    @endforelse
    </tbody>
</table>
@if ($rows->hasPages())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif

@else
<table>
    <thead><tr><th>Time</th><th>Action</th><th>What</th><th>From</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td class="mono">{{ $r->created_at->format('j M Y, H:i:s') }}</td>
            <td><span class="pill {{ ['Deleted' => 'bad', 'Suspended' => 'bad', 'Revoked' => 'bad', 'Created' => 'ok', 'Activated' => 'ok', 'Exported' => 'nt', 'Tested' => 'nt'][$r->action] ?? 'blue' }}">{{ $r->action }}</span></td>
            <td class="wrap">{{ $r->subject }}</td><td class="mono">{{ $r->ip ?? '–' }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty">You have not changed anything yet.</td></tr>
    @endforelse
    </tbody>
</table>
@if ($rows->hasPages())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif
@endif
@endsection
