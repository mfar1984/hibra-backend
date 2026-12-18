<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ThreatReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['first_seen' => 'datetime', 'last_seen' => 'datetime']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }
}
