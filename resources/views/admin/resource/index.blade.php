@extends('admin.layout')
@section('group', $r['group'])
@section('title', $r['title'])
@section('intro', $r['intro'])
@section('actions')
    @if (! $r['readonly'] && ! $r['noadd'] && auth()->user()->allows($r['area'], 'C'))<a class="btn" href="{{ route('admin.r.create', $r['slug']) }}">Add {{ $r['single'] }}</a>@endif
@endsection
@section('content')
@php $me = auth()->user(); $canEdit = $me->allows($r['area'], 'E'); $acts = $r['actions']; @endphp
@if ($tabs)@include('admin.partials.tabs', ['items' => $tabs, 'on' => $r['slug']])@endif
<form class="tools" method="get">
    @if ($r['search'])<input type="search" name="q" value="{{ request('q') }}" placeholder="Search {{ strtolower($r['title']) }}" aria-label="Search">@endif
    <span class="grow"></span>
    @foreach ($r['filters'] as $col => $f)
        @include('admin.partials.sel', ['label' => $f['label'], 'name' => $col, 'value' => request($col, ''), 'options' => ['' => 'All'] + $f['options']])
    @endforeach
    @if ($sort['keys'])
        @include('admin.partials.sel', ['label' => 'Sort', 'name' => 'order', 'value' => $sort['key'] === '' ? '' : $sort['key'].'.'.$sort['dir'], 'options' => ($sort['key'] === '' ? ['' => 'Default'] : []) + \App\Admin\Sorter::options($sort['keys'])])
    @endif
    <button class="hide" tabindex="-1">Search</button>
</form>
@if (in_array('prune', $acts) && $me->allows($r['area'], 'D'))
<form class="tools" method="post" action="{{ route('admin.act.prune') }}" data-confirm="Remove reports not seen in that many days?">
    @csrf <span class="dim">Keep the map current: remove reports not seen for</span>
    <select name="days"><option value="30">30 days</option><option value="90" selected>90 days</option><option value="365">a year</option></select>
    <button class="ghost">Remove old reports</button>
</form>
@endif
<div class="scroll">
<table>
    <thead><tr>@foreach ($r['columns'] as $c)@include('admin.partials.th', ['key' => $c[0], 'label' => $c[1]])@endforeach<th></th></tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            @foreach ($r['columns'] as $c)<td class="{{ ($c[2] ?? '') === 'wrap' ? 'wrap' : '' }}">@include('admin.resource.cell', ['c' => $c, 'row' => $row])</td>@endforeach
            <td class="right"><span class="row-acts">
                @if (in_array('renew', $acts) && $canEdit && ! in_array($row->status, ['suspended', 'attached'], true))
                    <form method="post" action="{{ route('admin.act.renew', $row) }}" class="inline" data-confirm="Renew {{ $row->key }}? The same key keeps working; its end moves on.">@csrf<select name="months" class="sm"><option value="12">12 months</option><option value="24">24 months</option><option value="36">36 months</option></select><button class="ghost sm">Renew</button></form>
                @endif
                @if (in_array('clearcopy', $acts) && $canEdit && $row->copy_suspected_at)
                    <form method="post" action="{{ route('admin.act.clearcopy', $row) }}" data-confirm="Take the hardware {{ $row->hostname ?? $row->uid }} reports now as its own? Do this only when its board or network ports were changed on purpose.">@csrf<button class="ghost sm">Hardware changed</button></form>
                @endif
                @if (in_array('suspend', $acts) && $canEdit && $row->status !== 'attached')
                    <form method="post" action="{{ route('admin.act.suspend', $row) }}" data-confirm="{{ $row->status === 'suspended' ? 'Lift the suspension of' : 'Suspend' }} {{ $row->key }}?">@csrf<button class="ghost sm {{ $row->status === 'suspended' ? '' : 'danger' }}">{{ $row->status === 'suspended' ? 'Lift' : 'Suspend' }}</button></form>
                @endif
                @if (in_array('extend', $acts) && $canEdit)
                    <form method="post" action="{{ route('admin.act.extend', $row) }}" class="inline">@csrf<select name="days" class="sm"><option value="7">7 days</option><option value="14">14 days</option><option value="30" selected>30 days</option></select><button class="ghost sm">Extend</button></form>
                    @if ($row->trial_ends_at?->isFuture())<form method="post" action="{{ route('admin.act.end', $row) }}" data-confirm="End the trial of {{ $row->hostname ?? $row->uid }} now?">@csrf<button class="ghost sm danger">End</button></form>@endif
                @endif
                @if (in_array('plugin', $acts) && $canEdit)
                    <form method="post" action="{{ route('admin.act.plugin.give', $row) }}" class="inline" data-confirm="Turn {{ $row->plugin->name }} on for longer without taking coins?">@csrf<select name="months" class="sm"><option value="1">1 month</option><option value="12" selected>12 months</option><option value="24">24 months</option><option value="36">36 months</option></select><button class="ghost sm">Turn on</button></form>
                    @if (! $row->ended())<form method="post" action="{{ route('admin.act.plugin.end', $row) }}" data-confirm="End {{ $row->plugin->name }} on {{ $row->firewall->hostname ?? $row->firewall->uid }} now?">@csrf<button class="ghost sm danger">End</button></form>@endif
                @endif
                @if (in_array('sync', $acts) && $canEdit)
                    <form method="post" action="{{ route('admin.act.sync', $row) }}" @if ($row->message) title="{{ $row->message }}" @endif>@csrf<button class="ghost sm">Send to Cloudflare</button></form>
                @endif
                @if (in_array('approve', $acts) && $canEdit && $row->status === 'new')
                    <form method="post" action="{{ route('admin.act.approve', $row) }}" data-confirm="Make {{ $row->company }} a partner?">@csrf<button class="ghost sm">Approve</button></form>
                    <form method="post" action="{{ route('admin.act.reject', $row) }}" data-confirm="Turn down {{ $row->company }}?">@csrf<button class="ghost sm danger">Turn down</button></form>
                @endif
                @if (in_array('applogo', $acts) && $row->logo_path)
                    <a class="ghost sm" href="{{ route('admin.act.applogo', $row) }}" target="_blank">Logo</a>
                @endif
                @if (in_array('logo', $acts) && $canEdit && $row->logo_new_path)
                    <a class="ghost sm" href="{{ route('admin.act.logo', [$row, 'new']) }}" target="_blank">See new logo</a>
                    <form method="post" action="{{ route('admin.act.logo.approve', $row) }}" data-confirm="Show the new logo of {{ $row->name }} in the Partner Locator?">@csrf<button class="ghost sm">Use new logo</button></form>
                    <form method="post" action="{{ route('admin.act.logo.reject', $row) }}" data-confirm="Turn down the new logo of {{ $row->name }}? The old one stays.">@csrf<button class="ghost sm danger">Turn down logo</button></form>
                @endif
                @if (in_array('download', $acts) && $row->file_path)
                    <a class="ghost sm" href="{{ route('admin.act.download', $row) }}">Download</a>
                @endif
                @if (! $r['readonly'] && ! $r['addonly'] && $canEdit)<a class="ghost sm" href="{{ route('admin.r.edit', [$r['slug'], $row->id]) }}">Edit</a>@endif
            </span></td>
        </tr>
    @empty
        <tr><td colspan="{{ count($r['columns']) + 1 }}" class="empty">
            @if (request()->hasAny(array_merge(['q'], array_keys($r['filters']))))Nothing matches. Clear the search to see everything.
            @else{{ __('admin.empty.'.$r['slug']) }}@endif
        </td></tr>
    @endforelse
    </tbody>
</table>
</div>
@if ($rows->total())<div class="pager">{{ $rows->links('admin.partials.pager') }}</div>@endif
@endsection
