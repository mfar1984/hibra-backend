@extends('admin.layout')
@section('group', $r['group'].' / '.$r['title'])
@section('title', $row->exists ? ucfirst($r['single']).': '.\App\Http\Controllers\Admin\ResourceController::label($row) : 'Add '.$r['single'])
@section('content')
@php $canEdit = auth()->user()->allows($r['area'], $row->exists ? 'E' : 'C'); @endphp
<form method="post" action="{{ $row->exists ? route('admin.r.update', [$r['slug'], $row->id]) : route('admin.r.store', $r['slug']) }}" enctype="multipart/form-data">
    @csrf @if ($row->exists) @method('put') @endif
    <fieldset class="form" @unless ($canEdit) disabled @endunless>
    @if ($r['slug'] === 'licences' && $row->exists)
        <div class="row"><label>Key</label><div class="plain"><code class="key">{{ $row->key }}</code></div></div>
    @endif
    @foreach ($row->exists ? $r['facts'] : [] as $fact)
        @php $shown = \App\Admin\Resources::value($row, $fact[0]); @endphp
        @if ($shown !== null && $shown !== '')<div class="row"><label>{{ $fact[1] }}</label><div class="plain" style="overflow-wrap:anywhere">{{ $shown }}</div></div>@endif
    @endforeach
    @foreach ($r['fields'] as $k => $f)
        @php $type = $f['type'] ?? 'text'; $val = old($k, $row->{$k}); @endphp
        <div class="row">
            <label for="{{ $k }}">{{ $f['label'] }}@isset($f['help'])<small>{{ $f['help'] }}</small>@endisset</label>
            <div>
            @switch($type)
                @case('textarea')<textarea id="{{ $k }}" name="{{ $k }}" rows="{{ $f['rows'] ?? 3 }}">{{ $val }}</textarea>@break
                @case('select')<select id="{{ $k }}" name="{{ $k }}">@foreach ($f['options'] as $ov => $ol)<option value="{{ $ov }}" @selected((string) $val === (string) $ov)>{{ $ol }}</option>@endforeach</select>@break
                @case('country')<select id="{{ $k }}" name="{{ $k }}"><option value="">Choose a country</option>
                    @if ($val && ! in_array($val, config('countries'), true))<option value="{{ $val }}" selected>{{ $val }} (not in the list; choose one)</option>@endif
                    @foreach (config('countries') as $c)<option @selected($val === $c)>{{ $c }}</option>@endforeach</select>@break
                @case('belongs')<select id="{{ $k }}" name="{{ $k }}"><option value="">None</option>@foreach ($options[$k] as $ov => $ol)<option value="{{ $ov }}" @selected((string) $val === (string) $ov)>{{ $ol }}</option>@endforeach</select>@break
                @case('bool')<label class="check"><input type="hidden" name="{{ $k }}" value="0"><input id="{{ $k }}" type="checkbox" name="{{ $k }}" value="1" @checked($val)> On</label>@break
                @case('date')<input id="{{ $k }}" type="date" name="{{ $k }}" value="{{ $val instanceof \Carbon\CarbonInterface ? $val->format('Y-m-d') : $val }}">@break
                @case('number')<input id="{{ $k }}" type="number" name="{{ $k }}" value="{{ $val }}">@break
                @case('file')
                    <input id="{{ $k }}" type="file" name="{{ $k }}" @unless ($row->exists) required @endunless>
                    @if ($row->file_name)<p class="dim">Now: {{ $row->file_name }} ({{ \Illuminate\Support\Number::fileSize((int) $row->size_bytes, 1) }}). Choose a file only to replace it.</p>@endif
                    @break
                @case('decimal')<input id="{{ $k }}" type="number" step="any" name="{{ $k }}" value="{{ $val }}">@break
                @case('ticks')<div class="ticks">@foreach ($f['options'] as $ov => $ol)<label class="check"><input type="checkbox" name="{{ $k }}[]" value="{{ $ov }}" @checked(in_array($ov, (array) $val, true))> {{ $ol }}</label>@endforeach</div>@break
                @case('logo')
                    <input id="{{ $k }}" type="file" name="{{ $k }}" accept="image/png">
                    @if ($row->logo_path)<p class="logo-now"><img src="{{ route('admin.act.logo', [$row, 'shown']) }}" alt=""> Shown now. Choose a file only to replace it.</p>@endif
                    @if ($row->logo_new_path)<p class="logo-now"><img src="{{ route('admin.act.logo', [$row, 'new']) }}" alt=""> A new logo from the partner waits for you in the Partners list.</p>@endif
                    @break
                @case('mono')<input id="{{ $k }}" class="monoin" name="{{ $k }}" value="{{ $val }}">@break
                @default<input id="{{ $k }}" type="{{ in_array($type, ['email', 'url']) ? $type : 'text' }}" name="{{ $k }}" value="{{ $val }}">
            @endswitch
            @error($k)<p class="err">{{ $message }}</p>@enderror
            </div>
        </div>
    @endforeach
    </fieldset>
    @if ($canEdit)
    <div class="save">
        <a class="ghost" href="{{ route('admin.r.index', $r['slug']) }}">Cancel</a>
        <button class="btn">{{ $row->exists ? 'Save' : 'Add '.$r['single'] }}</button>
    </div>
    @endif
</form>
@if ($row->exists && auth()->user()->allows($r['area'], 'D'))
<div class="danger-zone">
    <div><b>Delete</b><span>It goes for good; the audit log keeps a line saying it was deleted.</span></div>
    <form method="post" action="{{ route('admin.r.destroy', [$r['slug'], $row->id]) }}" data-confirm="Delete this {{ $r['single'] }} for good?">@csrf @method('delete')<button class="ghost danger">Delete {{ $r['single'] }}</button></form>
</div>
@endif
@endsection
