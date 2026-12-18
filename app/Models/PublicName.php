<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PublicName extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['proxied' => 'boolean', 'synced_at' => 'datetime']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }
}
