<?php

namespace App\Support;

use App\Models\Firewall;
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
            if ($l->status === 'registered') {
                $l->status = 'unused'; // starts at the firewall's next check
            }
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

    // What a key is when nothing holds it back: what lifting a suspension gives.
    public static function standing(Licence $l): string
    {
        return match (true) {
            (bool) $l->attached_to_id => 'attached',
            $l->isBare() => 'registered',
            default => $l->firewall && $l->starts_on ? 'active' : 'unused',
        };
    }

    // Whether the licence $from may be added to the registered key $to: never used, and the
    // key not held back.
    public static function mayAttach(Licence $from, Licence $to): bool
    {
        return $from->id !== $to->id && $to->registered_at && ! $to->attached_to_id && $to->status !== 'suspended'
            && ! $from->registered_at && ! $from->attached_to_id && ! $from->starts_on && $from->months > 0
            && $from->status === 'unused' && ! Firewall::where('licence_id', $from->id)->exists();
    }

    // Adds a bought licence to the key a customer registered: the key stays, its end moves on
    // by the licence's months, and the bought key is used up. It still counts as sold by its
    // partner, who may renew the customer's key from then on.
    public static function attach(Licence $from, Licence $to): Licence
    {
        $to->partner_id = $from->partner_id ?? $to->partner_id;
        $to->model = $from->model ?? $to->model;
        self::renew($to, $from->months);
        $from->update(['status' => 'attached', 'attached_to_id' => $to->id, 'starts_on' => now()->startOfDay(),
            'organisation_id' => $from->organisation_id ?? $to->organisation_id]);

        return $to;
    }

    public static function endsText(Licence $l): string
    {
        return $l->starts_on ? 'ends on '.$l->ends_on->shownDate() : 'runs '.$l->months.' months from its first activation';
    }
}
