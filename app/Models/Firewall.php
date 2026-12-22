<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Firewall extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['trial_ends_at' => 'datetime', 'last_seen_at' => 'datetime', 'sharing' => 'boolean', 'sharing_since' => 'datetime', 'copy_suspected_at' => 'datetime', 'private_since' => 'datetime']; }

    public function organisation() { return $this->belongsTo(Organisation::class); }

    public function licence() { return $this->belongsTo(Licence::class); }

    // On the trial, running or ended: no key, or a registered key with no licence on it.
    public function scopeOnTrial($q)
    {
        return $q->whereNotNull('trial_ends_at')->where(fn ($q) => $q->whereNull('licence_id')
            ->orWhereHas('licence', fn ($l) => $l->whereNotNull('registered_at')->whereNull('starts_on')->where('months', 0)));
    }

    // Without a licence, whether or not it has a registered key.
    public function unlicensed(): bool { return ! $this->licence_id || (bool) $this->licence?->isBare(); }

    public function reports() { return $this->hasMany(ThreatReport::class); }

    public function patterns() { return $this->hasMany(PatternReport::class); }

    // Seen in the last 15 minutes.
    public function online(): bool { return $this->last_seen_at && $this->last_seen_at->gt(now()->subMinutes(15)); }

    public function publicNames() { return $this->hasMany(PublicName::class); }

    // How a firewall stands by its daily check: online, checking in (within 7 days), quiet
    // for 7 or 30 days, never seen, its ID seen on other hardware, or private (its admin
    // turned the daily check off and said so).
    public function checkState(): string
    {
        return match (true) {
            (bool) $this->copy_suspected_at => 'copy',
            ! $this->last_seen_at => 'unknown',
            $this->online() => 'online',
            (bool) $this->private_since => 'private',
            $this->last_seen_at->gt(now()->subDays(7)) => 'seen',
            $this->last_seen_at->gt(now()->subDays(30)) => 'quiet',
            default => 'gone',
        };
    }
}
