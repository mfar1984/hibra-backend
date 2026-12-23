<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A plugin of our own that firewalls run on a subscription.
class Plugin extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['offered' => 'boolean', 'coins' => 'integer']; }

    public function subscriptions() { return $this->hasMany(PluginSubscription::class); }
}
