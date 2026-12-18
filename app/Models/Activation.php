<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Activation extends Model
{
    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array { return ['created_at' => 'datetime']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }
}
