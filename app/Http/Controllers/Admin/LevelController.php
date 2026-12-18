<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\PartnerLevels;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Partners > Levels: what each level needs, and partners whose level should change.
class LevelController extends Controller
{
    public function show()
    {
        return view('admin.levels', [
            'rules' => PartnerLevels::rules(),
            'changes' => PartnerLevels::changes(),
            'inUse' => PartnerLevels::anyInUse(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'levels' => 'required|array',
            'levels.*.licences' => 'nullable|integer|min:0|max:100000',
            'levels.*.staff' => 'nullable|integer|min:0|max:10000',
            'levels.*.support' => 'nullable|boolean',
            'levels.*.benefits' => 'nullable|string|max:1000',
        ]);
        $old = PartnerLevels::rules();
        $new = [];
        foreach (PartnerLevels::ORDER as $l) {
            $r = $data['levels'][$l] ?? [];
            $new[$l] = [
                'licences' => $l === 'registered' ? 0 : (int) ($r['licences'] ?? 0),
                'staff' => $l === 'registered' ? 0 : (int) ($r['staff'] ?? 0),
                'support' => $l !== 'registered' && ! empty($r['support']),
                'benefits' => trim((string) ($r['benefits'] ?? '')),
            ];
        }
        // Each level in use must ask for at least as much as the one below it.
        $prev = null;
        foreach (array_slice(PartnerLevels::ORDER, 1) as $l) {
            if (! PartnerLevels::inUse($new[$l])) {
                continue;
            }
            if ($prev && ($new[$l]['licences'] < $new[$prev]['licences'] || $new[$l]['staff'] < $new[$prev]['staff'] || ($new[$prev]['support'] && ! $new[$l]['support']))) {
                return back()->withInput()->with('err', PartnerLevels::NAMES[$l].' must ask for at least as much as '.PartnerLevels::NAMES[$prev].'.');
            }
            $prev = $l;
        }
        if ($new === $old) {
            return back()->with('ok', 'Nothing was changed.');
        }
        Setting::put('partner.levels', json_encode($new));
        $what = collect($new)->filter(fn ($r, $l) => $r !== $old[$l])->keys()->map(fn ($l) => PartnerLevels::NAMES[$l])->implode(', ');
        Audit::record('Changed', 'partners.levels', 'Partner levels: '.$what, ['before' => $old, 'after' => $new]);

        return back()->with('ok', 'Saved. The list below shows who the new needs move.');
    }

    public function apply(Request $request, Partner $partner)
    {
        $level = $request->validate(['level' => ['required', Rule::in(PartnerLevels::ORDER)]])['level'];
        abort_if($partner->tier === $level, 422, 'The partner is already at that level.');
        $from = $partner->tier;
        $partner->forceFill(['tier' => $level, 'tier_changed_at' => now()])->save();
        Audit::record('Changed', 'partners.partners', 'Level of '.$partner->name.': '.PartnerLevels::NAMES[$from].' to '.PartnerLevels::NAMES[$level]);

        return back()->with('ok', $partner->name.' is now '.PartnerLevels::NAMES[$level].'.');
    }
}
