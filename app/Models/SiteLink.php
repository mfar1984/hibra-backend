<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A sealed package one firewall left for another site to join its VPN with. Nothing in it can
// be read here: see the migration.
class SiteLink extends Model
{
    public const MAX_OPEN = 20;

    public const MAX_PACKAGE = 90000;

    protected $guarded = ['id'];

    protected function casts(): array { return ['taken_at' => 'datetime', 'answered_at' => 'datetime', 'expires_at' => 'datetime']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }

    public function state(): string
    {
        return match (true) {
            (bool) $this->answered_at => 'answered',
            (bool) $this->taken_at => 'taken',
            default => 'waiting',
        };
    }
}
