<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\SecurityLog;

// One line per change in the admin, and one per sign-in event.
class Audit
{
    public static function record(string $action, string $area, string $subject, array $details = []): void
    {
        $user = auth()->user();
        AuditLog::create([
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? 'System',
            'action' => $action,
            'area' => $area,
            'subject' => mb_substr($subject, 0, 250),
            'details' => $details ?: null,
            'ip' => request()?->ip(),
        ]);
        self::prune();
    }

    public static function security(string $event, ?string $email = null, ?int $userId = null): void
    {
        SecurityLog::create([
            'user_id' => $userId,
            'email' => $email ? mb_substr($email, 0, 250) : null,
            'event' => $event,
            'ip' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 300),
        ]);
        if ($event === 'locked') {
            self::alert($email);
        }
        self::prune();
    }

    // System > General > Security > Send alerts to: one e-mail per locked
    // address and e-mail every 15 minutes. A mail fault never stops a sign-in.
    private static function alert(?string $email): void
    {
        $to = \App\Models\Setting::get('security.alert_email');
        $ip = (string) request()?->ip();
        if (! $to || ! \Illuminate\Support\Facades\Cache::add('alert-locked|'.$email.'|'.$ip, 1, 900)) {
            return;
        }
        rescue(fn () => \Illuminate\Support\Facades\Mail::raw(
            "Sign-in to the HibraOS admin was locked after too many wrong tries.\n\nE-mail typed: ".($email ?: '(none)')."\nFrom address: $ip\nAt: ".now()->shownTime()."\n\nSee System > Logging > Security for the details.",
            fn ($m) => $m->to($to)->subject('HibraOS admin: sign-in locked')
        ), null, false);
    }

    // System > General > Security > Keep logs: older lines go, now and then.
    private static function prune(): void
    {
        $days = (int) \App\Models\Setting::get('security.log_days', 0);
        if ($days <= 0 || random_int(1, 50) !== 1) {
            return;
        }
        $before = now()->subDays($days);
        AuditLog::where('created_at', '<', $before)->delete();
        SecurityLog::where('created_at', '<', $before)->delete();
    }
}
