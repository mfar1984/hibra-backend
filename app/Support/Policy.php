<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\Rules\Password;

// The rules set under System > General > Security, in one place.
class Policy
{
    public static function int(string $key, int $default): int
    {
        return (int) Setting::get($key, $default);
    }

    public static function password(): Password
    {
        $rule = Password::min(max(10, self::int('security.password_min', 12)))->max(200);

        return match (Setting::get('security.password_mix', 'any')) {
            'letters_numbers' => $rule->letters()->numbers(),
            'all' => $rule->mixedCase()->numbers()->symbols(),
            default => $rule,
        };
    }

    // A password older than "Change every" must be changed before going on.
    public static function passwordExpired(User $user): bool
    {
        $days = self::int('security.password_days', 0);

        return $days > 0 && $user->password_changed_at && $user->password_changed_at->lt(now()->subDays($days));
    }
}
