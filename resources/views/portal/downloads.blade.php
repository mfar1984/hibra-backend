@extends('portal.layout')
@section('title', 'Downloads')
@section('intro', 'HibraOS install files. Check the SHA-256 after downloading.')
@section('content')
<div class="scroll">
<table>
    <thead><tr><th>Version</th><th>Released</th><th>File</th><th>SHA-256</th><th></th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td><strong>{{ $r->version }}</strong><small class="dim blk">{{ ucfirst($r->channel) }}</small></td><td>{{ $r->released_on?->shownDate() }}</td>
            <td>{{ $r->file_name }}<small class="dim blk">{{ $r->size_bytes ? \Illuminate\Support\Number::fileSize($r->size_bytes) : '' }}</small></td>
            <td class="mono wrap">{{ $r->sha256 }}</td>
            <td class="right">@if ($r->url)<a class="ghost sm" href="{{ route('portal.download', $r) }}">Download</a>@endif</td></tr>
    @empty
        <tr><td colspan="5" class="empty">No release is published yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
