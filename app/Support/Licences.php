<?php

namespace App\Support;

use App\Models\Licence;

// Renewing keeps the same key: the end date moves on and the firewall sees it at its next
// daily check. Time added counts from the current end, or from today once it has ended, so
// renewing early loses no days. A key never activated just gets longer.
class Licences
{
    public static function renew(Licence $l, int $months): Licence
    {
        if (! $l->starts_on) {
            $l->months += $months;
        } else {
            $from = $l->ends_on && $l->ends_on->endOfDay()->isFuture() ? $l->ends_on->copy()->addDay() : now()->startOfDay();
            $l->ends_on = $from->copy()->addMonths($months)->subDay();
            if ($l->status === 'expired') {
                $l->status = $l->firewall ? 'active' : 'unused';
            }
        }
        $l->save();

        return $l;
    }

    public static function endsText(Licence $l): string
    {
        return $l->starts_on ? 'ends on '.$l->ends_on->shownDate() : 'runs '.$l->months.' months from its first activation';
    }
}
