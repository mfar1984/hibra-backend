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
    }
}
