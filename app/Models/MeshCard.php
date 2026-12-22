<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// What one firewall of a site mesh tells the others, sealed: see the migration.
class MeshCard extends Model
{
    // Sites in one mesh, and meshes one firewall may be in.
    public const MAX_SITES = 16;

    public const MAX_MESHES = 4;

    public const MAX_CARD = 20000;

    protected $guarded = ['id'];

    protected function casts(): array { return ['seen_at' => 'datetime']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }
}
