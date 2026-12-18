@extends('admin.layout')
@section('group', 'Partners')
@section('title', 'Levels')
@section('intro', 'What each partner level needs. The portal works out the level each partner has earned; you approve every change.')
@section('content')
@php
    $me = auth()->user();
    $canEdit = $me->allows('partners.levels', 'E');
    $canMove = $me->allows('partners.partners', 'E');
    $names = \App\Support\PartnerLevels::NAMES;
@endphp
<form method="post" action="{{ route('admin.levels') }}">
    @csrf
    <h3 class="set-h">What each level needs<small>A partner earns the highest level whose every need it meets. Leave a level's needs at 0 and "No" to keep it unused.</small></h3>
    <fieldset class="lv-wrap" @unless ($canEdit) disabled @endunless>
    <table class="lv">
        <thead><tr>
            <th>Level</th>
            <th>Licences sold<small>In the last 12 months</small></th>
            <th>Staff who passed Training</th>
            <th>Own first-line support</th>
            <th>What the partner gets<small>Shown on the Partner Program page</small></th>
        </tr></thead>
        <tbody>
        @foreach ($rules as $level => $r)
            @php $v = fn ($k) => old("levels.$level.$k", $r[$k]); @endphp
            <tr>
                <td><span class="pill blue">{{ $names[$level] }}</span>
                    @if ($level === 'registered')<small class="lv-note">Every approved partner</small>
                    @elseif (! \App\Support\PartnerLevels::inUse($r))<small class="lv-note">Not in use</small>@endif
                </td>
                @if ($level === 'registered')
                    <td class="muted">–</td><td class="muted">–</td><td class="muted">–</td>
                @else
                    <td><input type="number" name="levels[{{ $level }}][licences]" value="{{ $v('licences') }}" min="0" max="100000" aria-label="{{ $names[$level] }}: licences sold"></td>
                    <td><input type="number" name="levels[{{ $level }}][staff]" value="{{ $v('staff') }}" min="0" max="10000" aria-label="{{ $names[$level] }}: trained staff"></td>
                    <td><select name="levels[{{ $level }}][support]" aria-label="{{ $names[$level] }}: own support">
                        <option value="0" @selected(! $v('support'))>No</option><option value="1" @selected((bool) $v('support'))>Needed</option>
                    </select></td>
                @endif
                <td><textarea name="levels[{{ $level }}][benefits]" rows="2" maxlength="1000" placeholder="One per row" aria-label="{{ $names[$level] }}: what the partner gets">{{ $v('benefits') }}</textarea></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </fieldset>
    @if ($canEdit)
    <div class="save">
        <a class="ghost" href="{{ route('admin.levels') }}">Cancel</a>
        <button class="btn">Save</button>
    </div>
    @endif
</form>

<section class="keys-sec">
    <h3 class="set-h">Partners whose level should change<small>Measured now: licences that started in the last 12 months, and the Training and support marked on each partner.</small></h3>
    <table>
        <thead><tr><th>Partner</th><th>Now</th><th>Earned</th><th>Licences sold</th><th>Trained staff</th><th>Own support</th><th></th></tr></thead>
        <tbody>
        @forelse ($changes as $c)
            @php $up = \App\Support\PartnerLevels::rank($c['level']) > \App\Support\PartnerLevels::rank($c['partner']->tier); @endphp
            <tr>
                <td><b>{{ $c['partner']->name }}</b></td>
                <td><span class="pill nt">{{ $names[$c['partner']->tier] ?? $c['partner']->tier }}</span></td>
                <td><span class="pill {{ $up ? 'ok' : 'warn' }}">{{ $names[$c['level']] }}</span></td>
                <td>{{ number_format($c['licences']) }}</td>
                <td>{{ number_format($c['staff']) }}</td>
                <td>{{ $c['support'] ? 'Yes' : 'No' }}</td>
                <td class="right">@if ($canMove)
                    <form method="post" action="{{ route('admin.levels.apply', $c['partner']) }}" data-confirm="Make {{ $c['partner']->name }} {{ $names[$c['level']] }}?">@csrf
                        <input type="hidden" name="level" value="{{ $c['level'] }}">
                        <button class="ghost sm {{ $up ? '' : 'danger' }}">{{ $up ? 'Move up' : 'Move down' }} to {{ $names[$c['level']] }}</button>
                    </form>
                @endif</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">{{ $inUse ? 'Every active partner is at the level it has earned.' : 'Set what Silver, Gold or Platinum needs above, and partners who meet it show here.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
