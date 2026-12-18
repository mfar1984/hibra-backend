<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Download extends Model
{
    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array { return ['created_at' => 'datetime']; }

    public function release() { return $this->belongsTo(Release::class); }

    public function user() { return $this->belongsTo(User::class); }

    public function organisation() { return $this->belongsTo(Organisation::class); }
}
