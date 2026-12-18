@php
    $isOn = isset($sort['keys'][$key]) && $sort['key'] === $key;
    $next = $isOn ? ($sort['dir'] === 'asc' ? 'desc' : 'asc') : (($sort['keys'][$key][1] ?? 'text') === 'text' ? 'asc' : 'desc');
@endphp
@if (isset($sort['keys'][$key]))
<th class="s {{ $isOn ? 'on '.$sort['dir'] : '' }}" @if ($isOn) aria-sort="{{ $sort['dir'] === 'asc' ? 'ascending' : 'descending' }}" @endif><a href="{{ request()->fullUrlWithQuery(['order' => $key.'.'.$next, 'page' => null]) }}">{{ $label }}<span class="ar" aria-hidden="true"><b class="u"></b><b class="d"></b></span></a></th>
@else
<th>{{ $label }}</th>
@endif
