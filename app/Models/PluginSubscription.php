<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One plugin on one firewall: on trial, turned on, or ended.
class PluginSubscription extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['trial' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }

    public function plugin() { return $this->belongsTo(Plugin::class); }

    public function partner() { return $this->belongsTo(Partner::class); }

    public function ended(): bool { return $this->ends_on->copy()->endOfDay()->isPast(); }

    public function standing(): string { return $this->ended() ? 'ended' : ($this->trial ? 'trial' : 'active'); }
}
