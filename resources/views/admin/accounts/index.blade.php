@extends('admin.layout')
@section('group', 'System')
@section('title', 'Account Management')
@section('intro', 'Everyone who can sign in, by kind of account.')
@section('actions')
    @if (auth()->user()->allows('system.accounts', 'C'))<a class="btn" href="{{ route('admin.accounts.create', ['kind' => $kind]) }}">Add {{ strtolower($kinds[$kind]) }}</a>@endif
@endsection
@section('content')
@php $items = collect($kinds)->map(fn ($t, $k) => ['title' => $t, 'count' => $counts[$k] ?? 0, 'href' => route('admin.accounts', ['kind' => $k])])->all(); $team = in_array($kind, ['administrator', 'staff']); @endphp
@include('admin.partials.tabs', ['items' => $items, 'on' => $kind])
<form class="tools" method="get">
    <input type="hidden" name="kind" value="{{ $kind }}">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, e-mail{{ $team ? '' : ' or organisation' }}" aria-label="Search">
    <span class="grow"></span>
    @if ($team)
        @include('admin.partials.sel', ['label' => 'Role', 'name' => 'role', 'value' => request('role', ''), 'options' => ['' => 'All'] + $roles->pluck('name', 'id')->all()])
    @endif
    @include('admin.partials.sel', ['label' => 'Status', 'name' => 'status', 'value' => request('status', ''), 'options' => ['' => 'All', 'active' => 'Active', 'suspended' => 'Suspended']])
    @include('admin.partials.sel', ['label' => 'Sort', 'name' => 'order', 'value' => $sort['key'].'.'.$sort['dir'], 'options' => \App\Admin\Sorter::options($sort['keys'])])
    <button class="hide" tabindex="-1">Search</button>
</form>
<table>
    <thead><tr>@include('admin.partials.th', ['key' => 'name', 'label' => 'Name'])@if ($team)@include('admin.partials.th', ['key' => 'role_id', 'label' => 'Role'])@include('admin.partials.th', ['key' => 'two_factor_confirmed_at', 'label' => 'Code app'])@else @include('admin.partials.th', ['key' => 'organisation', 'label' => 'Organisation'])@include('admin.partials.th', ['key' => 'phone', 'label' => 'Phone'])@endif @include('admin.partials.th', ['key' => 'last_login_at', 'label' => 'Last sign-in'])@include('admin.partials.th', ['key' => 'status', 'label' => 'Status'])<th></th></tr></thead>
    <tbody>
    @forelse ($users as $u)
        <tr>
            <td><div class="who"><span class="av">{{ $u->initials() }}</span><span>{{ $u->name }}@if ($u->id === auth()->id()) <em class="you">you</em>@endif<small>{{ $u->email }}</small></span></div></td>
            @if ($team)
                <td><span class="pill blue">{{ $u->role?->name ?? 'None' }}</span></td>
                <td>@if ($u->two_factor_confirmed_at)<span class="pill ok">On</span>@else<span class="pill warn">At next sign-in</span>@endif</td>
            @else
                <td>{{ $u->organisation ?: '–' }}</td><td>{{ $u->phone ?: '–' }}</td>
            @endif
            <td>{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
            <td>@if ($u->status === 'active')<span class="pill ok">Active</span>@else<span class="pill nt">Suspended</span>@endif</td>
            <td class="right">@if (auth()->user()->allows('system.accounts', 'E'))<a class="ghost sm" href="{{ route('admin.accounts.edit', $u) }}">Edit</a>@endif</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">@if (request()->hasAny(['q', 'role', 'status']))Nothing matches. Clear the search to see everyone.@else No {{ strtolower($kinds[$kind]) }} accounts yet.@endif</td></tr>
    @endforelse
    </tbody>
</table>
@if ($users->total())<div class="pager">{{ $users->links('admin.partials.pager') }}</div>@endif
@endsection
