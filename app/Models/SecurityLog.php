<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

// Every sign-in, failed code and locked account. Lines are written once and never changed or removed.
class SecurityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'email', 'event', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log lines cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Log lines cannot be removed.'));
    }
}
