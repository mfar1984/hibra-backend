@extends('admin.layout')
@section('group', 'System')
@section('title', $title)
@section('intro', $intro)
@section('content')
@php
    $items = collect($tabs)->map(fn ($t, $k) => ['title' => $t['title'], 'href' => route('admin.'.$page, ['tab' => $k])])->all();
    $canEdit = auth()->user()->allows($area, 'E');
@endphp
@include('admin.partials.tabs', ['items' => $items, 'on' => $tab])

<form method="post" action="{{ route('admin.'.$page) }}">
    @csrf
    <input type="hidden" name="tab" value="{{ $tab }}">
    <fieldset class="form" @unless ($canEdit) disabled @endunless>
    @foreach ($tabs[$tab]['fields'] as $key => $f)
        @if (isset($f['heading']))
            <h3 class="set-h">{{ $f['heading'] }}@isset($f['help'])<small>{{ $f['help'] }}</small>@endisset</h3>
            @continue
        @endif
        @php $name = str_replace('.', '__', $key); $type = $f['type'] ?? 'text'; $val = old($name, $values[$key]); @endphp
        <div class="row">
            <label for="{{ $name }}">{{ $f['label'] }}@isset($f['help'])<small>{{ $f['help'] }}</small>@endisset</label>
            <div>
            @switch($type)
                @case('textarea')<textarea id="{{ $name }}" name="{{ $name }}" rows="3">{{ $val }}</textarea>@break
                @case('select')<select id="{{ $name }}" name="{{ $name }}">@foreach ($f['options'] as $ov => $ol)<option value="{{ $ov }}" @selected($val === $ov)>{{ $ol }}</option>@endforeach</select>@break
                @case('timezone')<select id="{{ $name }}" name="{{ $name }}">@foreach ($timezones as $tz)<option @selected($val === $tz)>{{ $tz }}</option>@endforeach</select>@break
                @case('secret')
                    <input id="{{ $name }}" type="password" name="{{ $name }}" autocomplete="new-password" placeholder="{{ in_array($key, $saved) ? 'Saved. Type to replace it' : 'Not set' }}">
                    @if (in_array($key, $saved))<label class="check"><input type="checkbox" name="{{ $name }}__clear" value="1"> Remove the saved one</label>@endif
                    @break
                @case('color')<input id="{{ $name }}" type="color" name="{{ $name }}" value="{{ $val }}" class="swatch">@break
                @case('number')<input id="{{ $name }}" type="number" name="{{ $name }}" value="{{ $val }}" min="{{ $f['min'] ?? '' }}" max="{{ $f['max'] ?? '' }}">@break
                @default<input id="{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $val }}">
            @endswitch
            @error($name)<p class="err">{{ $message }}</p>@enderror
            </div>
        </div>
    @endforeach
    </fieldset>
    @if ($canEdit)
    <div class="save">
        @if ($tab === 'email')<button class="ghost" form="test-mail">Send me a test e-mail</button>@endif
        @if ($tab === 'cloudflare')<button class="ghost" form="check-cf">Check the token</button>@endif
        <a class="ghost" href="{{ route('admin.'.$page, ['tab' => $tab]) }}">Cancel</a>
        <button class="btn">Save</button>
    </div>
    @endif
</form>
@if ($tab === 'email')<form id="test-mail" method="post" action="{{ route('admin.integration.mail') }}">@csrf</form>@endif
@if ($tab === 'cloudflare')<form id="check-cf" method="post" action="{{ route('admin.integration.cloudflare') }}">@csrf</form>@endif
@if ($keys !== null)
<section class="keys-sec">
    <h3 class="set-h">API keys<small>One key for each website or service that calls the API. Only the start of a key is kept here.</small></h3>
    @if (session('newkey'))
        <div class="flash ok inset">Copy this key now; it is not shown again. <code class="key" id="new-key">{{ session('newkey') }}</code> <button type="button" class="ghost sm" data-copy="new-key">Copy</button></div>
    @endif
    @if (auth()->user()->allows('system.integration', 'C'))
    <form method="post" action="{{ route('admin.keys.store') }}" class="tools">
        @csrf
        <input name="name" placeholder="What the key is for, e.g. hibra.org website" maxlength="80" required class="grow">
        <button class="btn">Make a key</button>
    </form>
    @endif
    <table>
        <thead><tr><th>Name</th><th>Starts with</th><th>Made</th><th>Last used</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($keys as $k)
            <tr>
                <td>{{ $k->name }}</td><td class="mono">{{ $k->prefix }}…</td>
                <td>{{ $k->created_at->shownTime() }}</td>
                <td>{{ $k->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                <td>@if ($k->revoked_at)<span class="pill nt">Revoked</span>@else<span class="pill ok">Active</span>@endif</td>
                <td class="right">@if (! $k->revoked_at && auth()->user()->allows('system.integration', 'D'))
                    <form method="post" action="{{ route('admin.keys.revoke', $k) }}" data-confirm="Revoke {{ $k->name }}? Whatever uses it stops working.">@csrf @method('delete')<button class="ghost sm danger">Revoke</button></form>
                @endif</td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">No keys yet. Make one for each firewall service or website that calls the API.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endif
@if ($page === 'general' && $tab === 'api')
<section class="keys-sec">
    <h3 class="set-h">Licence signing<small>Answers to firewall activations are signed, so a firewall can check its licence without the internet.</small></h3>
    @if ($pub = \App\Support\LicenceSigner::publicKey())
        <div class="flash ok inset">Public key, built into the firewalls: <code class="key" id="licence-pub">{{ $pub }}</code> <button type="button" class="ghost sm" data-copy="licence-pub">Copy</button></div>
    @else
        <div class="flash warn inset">There is no signing key yet, so firewalls cannot activate. On the server, in the portal's folder, run <code>php artisan licence:keys</code> once{{ function_exists('sodium_crypto_sign_detached') ? '' : ', after turning on PHP\'s sodium extension' }}.</div>
    @endif
</section>
@endif
@endsection
