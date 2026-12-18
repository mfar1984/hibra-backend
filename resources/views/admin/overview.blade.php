@extends('admin.layout')
@section('title', 'Overview')
@section('intro', 'Accounts and what has happened in the last day.')
@section('content')
@php $me = auth()->user(); $events = \App\Http\Controllers\Admin\LogController::EVENTS; @endphp
<div class="tiles">
    @foreach (config('admin.kinds') as $k => $t)
        <a class="tile" @if ($me->allows('system.accounts')) href="{{ route('admin.accounts', ['kind' => $k]) }}" @endif><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $t }} {{ \Illuminate\Support\Str::plural('account', $counts[$k] ?? 0) }}</span></a>
    @endforeach
    <div class="tile"><b>{{ $signins }}</b><span>Sign-ins, last 24 hours</span></div>
    <div class="tile {{ $failed ? 'warn' : '' }}"><b>{{ $failed }}</b><span>Failed sign-ins, last 24 hours</span></div>
</div>
@if ($me->allows('system.logging'))
<div class="duo">
    <section>
        <h2>Latest changes <a href="{{ route('admin.logs') }}">Audit Log</a></h2>
        <table><tbody>
        @forelse ($changes as $r)
            <tr><td class="mono">{{ $r->created_at->format('j M, H:i') }}</td><td>{{ $r->user_name }}</td><td class="wrap">{{ $r->action }}: {{ $r->subject }}</td></tr>
        @empty
            <tr><td class="empty">No changes yet.</td></tr>
        @endforelse
        </tbody></table>
    </section>
    <section>
        <h2>Latest sign-ins <a href="{{ route('admin.logs', ['tab' => 'security']) }}">Security Log</a></h2>
        <table><tbody>
        @forelse ($security as $r)
            @php [$label, $cls] = $events[$r->event] ?? [$r->event, 'nt']; @endphp
            <tr><td class="mono">{{ $r->created_at->format('j M, H:i') }}</td><td>{{ $r->email }}</td><td><span class="pill {{ $cls }}">{{ $label }}</span></td><td class="mono">{{ $r->ip }}</td></tr>
        @empty
            <tr><td class="empty">No sign-ins yet.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>
@endif
@endsection
