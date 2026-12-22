<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One e-mail with a code, waiting for its code (see App\Support\Registrations).
class Registration extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['data', 'code_hash', 'token_hash'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
