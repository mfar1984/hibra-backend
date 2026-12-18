@extends('admin.layout')
@section('group', 'System')
@section('title', 'Roles Management')
@section('intro', 'What each role may do in each part of the admin. Super Admin cannot be changed.')
@section('content')
@php $me = auth()->user(); $canEdit = $me->allows('system.roles', 'E'); $names = ['V' => 'View', 'C' => 'Create', 'E' => 'Edit', 'D' => 'Delete']; @endphp
@if ($me->allows('system.roles', 'C'))
<form class="tools" method="post" action="{{ route('admin.roles.store') }}">
    @csrf
    <input name="name" placeholder="New role name" maxlength="60" required>
    <input name="description" placeholder="What it is for" maxlength="200" class="grow">
    <select name="copy"><option value="">Start empty</option>@foreach ($roles as $r)<option value="{{ $r->id }}">Copy {{ $r->name }}</option>@endforeach</select>
    <button class="btn">Add role</button>
</form>
@error('name')<p class="err pad">{{ $message }}</p>@enderror
@endif
<form method="post" action="{{ route('admin.roles.update') }}">
    @csrf @method('put')
    <div class="scroll">
    <table class="mx">
        <thead><tr><th>Area</th>@foreach ($roles as $r)<th class="role">{{ $r->name }}<small>{{ $r->locked ? 'Everything' : $r->users_count.' '.\Illuminate\Support\Str::plural('person', $r->users_count) }}</small></th>@endforeach</tr></thead>
        <tbody>
        @foreach ($areas as $group => $list)
            <tr class="sec"><td colspan="{{ $roles->count() + 1 }}">{{ $group }}</td></tr>
            @foreach ($list as $area => $label)
            <tr>
                <td>{{ $label }}</td>
                @foreach ($roles as $r)
                <td class="c">@if ($loop->parent->first && $loop->parent->parent->first && ! $r->locked)<input type="hidden" name="p[{{ $r->id }}][_seen]" value="1">@endif<span class="acts">
                    @foreach ($names as $l => $word)
                        @php $on = $r->allows($area, $l); @endphp
                        <label class="k" title="{{ $word }}"><input type="checkbox" name="p[{{ $r->id }}][{{ $area }}][{{ $l }}]" value="1" @checked($on) @disabled($r->locked || ! $canEdit) aria-label="{{ $r->name }}: {{ $word }} {{ $label }}"><span>{{ $l }}</span></label>
                    @endforeach
                </span></td>
                @endforeach
            </tr>
            @endforeach
        @endforeach
        <tr class="foot"><td></td>@foreach ($roles as $r)<td class="c">
            @if (! $r->locked && $me->allows('system.roles', 'D'))<button class="ghost sm danger" form="del-{{ $r->id }}">Delete role</button>@endif
        </td>@endforeach</tr>
        </tbody>
    </table>
    </div>
    <div class="legend">
        @foreach ($names as $l => $word)<span><span class="k static on"><span>{{ $l }}</span></span>{{ $word }}</span>@endforeach
        <span class="grow">Create, edit and delete include view.</span>
        @if ($canEdit)<button class="btn">Save roles</button>@endif
    </div>
</form>
@foreach ($roles as $r)@unless ($r->locked)<form id="del-{{ $r->id }}" method="post" action="{{ route('admin.roles.destroy', $r) }}" data-confirm="Delete the role {{ $r->name }}?">@csrf @method('delete')</form>@endunless @endforeach
@endsection
