{{-- A filter or sort list with its name inside the box; it applies when chosen. --}}
<label class="sel"><small>{{ $label }}</small><select name="{{ $name }}" data-submit>
    @foreach ($options as $v => $t)<option value="{{ $v }}" @selected((string) $value === (string) $v)>{{ $t }}</option>@endforeach
</select></label>
