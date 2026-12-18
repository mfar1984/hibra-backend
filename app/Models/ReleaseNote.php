<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReleaseNote extends Model
{
    protected $guarded = ['id'];

    protected $table = 'release_notes';

    protected function casts(): array { return ['released_on' => 'date']; }
}
