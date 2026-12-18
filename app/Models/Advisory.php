<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Advisory extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['published_at' => 'datetime']; }
}
