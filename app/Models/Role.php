<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = ['name', 'description', 'locked', 'permissions'];

    protected function casts(): array
    {
        return ['locked' => 'boolean', 'permissions' => 'array'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function allows(string $area, string $letter = 'V'): bool
    {
        if ($this->locked) {
            return true;
        }

        return str_contains($this->permissions[$area] ?? '', $letter);
    }
}
