<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Firewall extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['trial_ends_at' => 'datetime', 'last_seen_at' => 'datetime', 'sharing' => 'boolean', 'sharing_since' => 'datetime']; }

    public function organisation() { return $this->belongsTo(Organisation::class); }

    public function licence() { return $this->belongsTo(Licence::class); }

    public function reports() { return $this->hasMany(ThreatReport::class); }

    // Seen in the last 15 minutes.
    public function online(): bool { return $this->last_seen_at && $this->last_seen_at->gt(now()->subMinutes(15)); }
}
