@extends('portal.layout')
@section('title', 'Marketing Kit')
@section('intro', 'Logos, brochures, datasheets and slides to use with your customers.')
@section('content')
@php $cats = ['brochure' => 'Brochure', 'datasheet' => 'Datasheet', 'logo' => 'Logo', 'slides' => 'Slides', 'video' => 'Video', 'other' => 'Other']; @endphp
<div class="scroll">
<table>
    <thead><tr><th>Title</th><th>Kind</th><th>Size</th><th></th></tr></thead>
    <tbody>
    @forelse ($rows as $a)
        <tr><td><strong>{{ $a->title }}</strong><small class="dim blk">{{ $a->file_name }}</small></td><td>{{ $cats[$a->category] ?? ucfirst($a->category) }}</td>
            <td>{{ $a->size_bytes ? \Illuminate\Support\Number::fileSize($a->size_bytes) : '' }}</td>
            <td class="right"><a class="ghost sm" href="{{ route('portal.kit.download', $a) }}">Download</a></td></tr>
    @empty
        <tr><td colspan="4" class="empty">The partner team has not put files here yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
