<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

// One line of a partner's coins. Lines are only added: a mistake is put right by another line.
class CoinEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'integer']; }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A coin line is never changed.'));
        static::deleting(fn () => throw new LogicException('A coin line is never deleted.'));
    }

    public function partner() { return $this->belongsTo(Partner::class); }

    public function user() { return $this->belongsTo(User::class); }

    public static function balance(Partner|int|null $partner): int
    {
        return (int) static::where('partner_id', $partner instanceof Partner ? $partner->id : $partner)->sum('amount');
    }
}
