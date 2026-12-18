<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

// Key and value pairs set on the admin's General and Integration pages.
// Keys listed in SECRET are stored encrypted and never shown back.
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public const SECRET = ['mail.password', 'cloudflare.token'];

    public static function values(): array
    {
        return Cache::rememberForever('settings', fn () => static::query()->pluck('value', 'key')->all());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = static::values()[$key] ?? null;
        if ($v === null || $v === '') {
            return $default;
        }

        return in_array($key, self::SECRET, true) ? rescue(fn () => Crypt::decryptString($v), $default, false) : $v;
    }

    public static function has(string $key): bool
    {
        return (static::values()[$key] ?? '') !== '';
    }

    public static function put(string $key, ?string $value): void
    {
        if ($value !== null && $value !== '' && in_array($key, self::SECRET, true)) {
            $value = Crypt::encryptString($value);
        }
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings');
    }
}
