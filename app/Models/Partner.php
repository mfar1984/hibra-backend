<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['listed' => 'boolean']; }

    public function organisations() { return $this->hasMany(Organisation::class); }
}
