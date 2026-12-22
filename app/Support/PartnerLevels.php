<?php

namespace App\Support;

use App\Models\Licence;
use App\Models\Partner;
use App\Models\Setting;
use Illuminate\Support\Collection;

// Partner levels: the admin types what each level needs under Partners > Levels;
// the portal works out the level each partner has earned and suggests the change.
// Nothing changes a partner's level by itself.
class PartnerLevels
{
    public const ORDER = ['registered', 'silver', 'gold', 'platinum'];

    public const NAMES = ['registered' => 'Registered', 'silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum'];

    /** @return array<string, array{licences:int, staff:int, support:bool, benefits:string}> */
    public static function rules(): array
    {
        $saved = json_decode((string) Setting::get('partner.levels', '{}'), true) ?: [];
        $out = [];
        foreach (self::ORDER as $l) {
            $r = $saved[$l] ?? [];
            $out[$l] = [
                'licences' => (int) ($r['licences'] ?? 0),
                'staff' => (int) ($r['staff'] ?? 0),
                'support' => (bool) ($r['support'] ?? false),
                'benefits' => (string) ($r['benefits'] ?? ''),
            ];
        }

        return $out;
    }

    // A level with no need set is not in use: no one earns it by doing nothing.
    public static function inUse(array $r): bool
    {
        return $r['licences'] > 0 || $r['staff'] > 0 || $r['support'];
    }

    public static function licencesSold(Partner $p): int
    {
        return Licence::where('partner_id', $p->id)->whereNull('registered_at')->whereNotNull('starts_on')->where('starts_on', '>=', now()->subYear()->toDateString())->count();
    }

    /** @return array{level:string, licences:int, staff:int, support:bool} */
    public static function earned(Partner $p, ?array $rules = null): array
    {
        $rules ??= self::rules();
        $m = ['licences' => self::licencesSold($p), 'staff' => (int) $p->trained_staff, 'support' => (bool) $p->own_support];
        $level = 'registered';
        foreach (array_reverse(array_slice(self::ORDER, 1)) as $l) {
            $r = $rules[$l];
            if (self::inUse($r) && $m['licences'] >= $r['licences'] && $m['staff'] >= $r['staff'] && (! $r['support'] || $m['support'])) {
                $level = $l;
                break;
            }
        }

        return ['level' => $level] + $m;
    }

    public static function anyInUse(?array $rules = null): bool
    {
        return collect($rules ?? self::rules())->except('registered')->contains(fn ($r) => self::inUse($r));
    }

    /** Active partners whose earned level differs from the one they have. */
    public static function changes(): Collection
    {
        $rules = self::rules();
        if (! self::anyInUse($rules)) {
            return collect();
        }

        return Partner::where('status', 'active')->orderBy('name')->get()
            ->map(fn ($p) => ['partner' => $p] + self::earned($p, $rules))
            ->filter(fn ($r) => $r['level'] !== $r['partner']->tier)->values();
    }

    public static function rank(string $level): int
    {
        return (int) array_search($level, self::ORDER, true);
    }
}
