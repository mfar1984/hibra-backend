<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerApplication extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['reviewed_at' => 'datetime', 'activities' => 'array', 'sectors' => 'array']; }

    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function partner() { return $this->belongsTo(Partner::class); }
}
