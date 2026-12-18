<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Organisation extends Model
{
    protected $guarded = ['id'];

    public function partner() { return $this->belongsTo(Partner::class); }

    public function contacts() { return $this->hasMany(Contact::class); }

    public function firewalls() { return $this->hasMany(Firewall::class); }
}
