<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

// Keys firewalls and the public website use to call api.hibra.org.
// Only a hash is kept; the key itself is shown once, when it is made.
class ApiKey extends Model
{
    protected $fillable = ['name', 'prefix', 'hash', 'created_by'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return array{0: ApiKey, 1: string} */
    public static function issue(string $name, ?int $by): array
    {
        $plain = 'hk_'.Str::random(40);
        $key = static::create(['name' => $name, 'prefix' => substr($plain, 0, 10), 'hash' => hash('sha256', $plain), 'created_by' => $by]);

        return [$key, $plain];
    }

    public static function findActive(string $plain): ?self
    {
        return static::where('hash', hash('sha256', $plain))->whereNull('revoked_at')->first();
    }
}
