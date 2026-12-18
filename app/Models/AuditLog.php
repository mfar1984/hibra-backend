<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

// Who changed what. Lines are written once and never changed or removed.
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'user_name', 'action', 'area', 'subject', 'details', 'ip'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log lines cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Log lines cannot be removed.'));
    }
}
