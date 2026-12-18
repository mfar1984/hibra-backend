<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Release extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['released_on' => 'date', 'published' => 'boolean']; }

    public function downloads() { return $this->hasMany(Download::class); }
}
