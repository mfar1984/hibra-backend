<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'kind', 'role_id', 'status', 'phone', 'organisation', 'partner_id', 'organisation_id', 'must_change_password'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime', 'password_changed_at' => 'datetime',
            'notifications_seen_at' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    // The partner company a partner account works for.
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    // The customer organisation a customer account belongs to (the "organisation" column is
    // only the name typed on older accounts).
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    // Partners and customers with a company to look after work in the portal.
    public function isPortal(): bool
    {
        return ($this->kind === 'partner' && $this->partner_id) || ($this->kind === 'customer' && $this->organisation_id);
    }

    // Administrators and staff work in the admin; partners and customers do not.
    public function isTeam(): bool
    {
        return in_array($this->kind, ['administrator', 'staff'], true);
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->locked;
    }

    // $letter is V (view), C (create), E (edit) or D (delete).
    public function allows(string $area, string $letter = 'V'): bool
    {
        if (! $this->isTeam() || $this->status !== 'active' || ! $this->role) {
            return false;
        }

        return $this->role->allows($area, $letter);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));

        return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }
}
