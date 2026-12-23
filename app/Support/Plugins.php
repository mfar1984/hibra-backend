<?php

namespace App\Support;

use App\Models\CoinEntry;
use App\Models\Firewall;
use App\Models\Partner;
use App\Models\Plugin;
use App\Models\PluginSubscription;
use DomainException;
use Illuminate\Support\Facades\DB;

// Subscriptions to plugins. A firewall names the plugins it has installed with its licence
// check; one it never had starts its 30 days then. The signed answer carries every plugin of
// the firewall with its last day, so the firewall can hold to it offline.
class Plugins
{
    public const TRIAL_DAYS = 30;

    // Starts the trial of each installed plugin that this machine never had. Installing it
    // again, or the whole firewall afresh, gives no second trial.
    public static function sync(Firewall $f, array $slugs): void
    {
        self::adopt($f);
        $have = PluginSubscription::where('firewall_id', $f->id)->pluck('plugin_id');
        foreach (Plugin::where('offered', true)->whereIn('slug', $slugs)->whereNotIn('id', $have)->get() as $p) {
            PluginSubscription::firstOrCreate(['firewall_id' => $f->id, 'plugin_id' => $p->id],
                ['trial' => true, 'starts_on' => now()->startOfDay(), 'ends_on' => now()->addDays(self::TRIAL_DAYS)->startOfDay()]);
        }
    }

    // The same machine installed afresh has a new id: its plugins come along.
    private static function adopt(Firewall $f): void
    {
        if (! $f->fingerprint || $f->copy_suspected_at) {
            return;
        }
        $have = PluginSubscription::where('firewall_id', $f->id)->pluck('plugin_id')->all();
        PluginSubscription::whereIn('firewall_id', Firewall::where('fingerprint', $f->fingerprint)->whereKeyNot($f->id)->select('id'))
            ->orderByDesc('ends_on')->get()->each(function ($s) use ($f, &$have) {
                if (! in_array($s->plugin_id, $have)) {
                    $have[] = $s->plugin_id;
                    $s->update(['firewall_id' => $f->id]);
                }
            });
    }

    // What goes into the signed answer. No coins and no price: those are not the customer's.
    public static function claims(Firewall $f): array
    {
        $rows = PluginSubscription::with('plugin')->where('firewall_id', $f->id)->get()
            ->map(fn ($s) => ['id' => $s->plugin->slug, 'ends_on' => $s->ends_on->toDateString()] + ($s->trial ? ['trial' => true] : []))
            ->sortBy('id')->values()->all();

        return $rows ? ['plugins' => $rows] : [];
    }

    // What turning a plugin on for some months costs a partner.
    public static function cost(Plugin $p, int $months): int
    {
        return intdiv((int) $p->coins * $months, 12);
    }

    // A partner turns a plugin on, or longer, and pays with coins. All or nothing.
    public static function buy(Partner $partner, Firewall $f, Plugin $p, int $months, ?int $userId = null): PluginSubscription
    {
        return DB::transaction(function () use ($partner, $f, $p, $months, $userId) {
            Partner::whereKey($partner->id)->lockForUpdate()->first(); // two presses cannot spend the same coins
            if (! $p->offered || $p->coins === null) {
                throw new DomainException($p->name.' cannot be turned on yet. Ask the partner team.');
            }
            $cost = self::cost($p, $months);
            $have = CoinEntry::balance($partner);
            if ($cost > $have) {
                throw new DomainException("This takes $cost coins and you have $have. Buy more from HibraOS first.");
            }
            $s = self::extend($f, $p, $months, $partner->id);
            if ($cost > 0) {
                CoinEntry::create(['partner_id' => $partner->id, 'amount' => -$cost, 'kind' => 'spent', 'subscription_id' => $s->id, 'user_id' => $userId,
                    'reference' => mb_substr($p->name.', '.$months.' months, '.($f->hostname ?: $f->uid), 0, 200)]);
            }

            return $s;
        });
    }

    // Moves the last day on by some months: from the day after it while it runs (a trial's
    // days are not lost), from today once it has ended.
    public static function extend(Firewall $f, Plugin $p, int $months, ?int $partnerId = null): PluginSubscription
    {
        $s = PluginSubscription::where('firewall_id', $f->id)->where('plugin_id', $p->id)->lockForUpdate()->first();
        $runs = $s && ! $s->ended();
        $from = $runs ? $s->ends_on->copy()->addDay() : now()->startOfDay();
        $start = $runs && ! $s->trial ? $s->starts_on : now()->startOfDay();
        $s ??= new PluginSubscription(['firewall_id' => $f->id, 'plugin_id' => $p->id]);
        $s->fill(['trial' => false, 'partner_id' => $partnerId, 'starts_on' => $start,
            'ends_on' => $from->copy()->addMonthsNoOverflow($months)->subDay()])->save();

        return $s;
    }

    // HibraOS adds coins to a partner's account, or takes some back.
    public static function coins(Partner $partner, int $amount, ?string $reference, ?int $userId = null): CoinEntry
    {
        return DB::transaction(function () use ($partner, $amount, $reference, $userId) {
            Partner::whereKey($partner->id)->lockForUpdate()->first();
            $have = CoinEntry::balance($partner);
            if ($amount === 0 || $have + $amount < 0) {
                throw new DomainException($amount === 0 ? 'Enter a number other than 0.' : "$partner->name has $have coins; no more than that can be taken back.");
            }

            return CoinEntry::create(['partner_id' => $partner->id, 'amount' => $amount, 'kind' => $amount > 0 ? 'bought' : 'corrected', 'reference' => $reference, 'user_id' => $userId]);
        });
    }
}
