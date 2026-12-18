<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Setting;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\IpUtils;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Calls from outside (the public website, later the firewalls) carry a key made under
// System > Integration: "Authorization: Bearer hk_...". Only its hash is stored.
class ApiKeyAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // System > General > API.
        if (Setting::get('api.enabled', 'on') === 'off') {
            return response()->json(['error' => 'The API is closed for now.'], 503);
        }
        $only = array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) Setting::get('api.allow_ips', ''))));
        if ($only && ! IpUtils::checkIp((string) $request->ip(), $only)) {
            return response()->json(['error' => 'Calls are not accepted from this address.'], 403);
        }

        $plain = (string) $request->bearerToken();
        $key = str_starts_with($plain, 'hk_') ? ApiKey::findActive($plain) : null;
        $days = (int) Setting::get('api.key_days', 0);
        if (! $key || ($days > 0 && $key->created_at->lt(now()->subDays($days)))) {
            return response()->json(['error' => 'A valid API key is needed.'], 401);
        }

        $limit = max(5, (int) Setting::get('api.rate', 30));
        if (RateLimiter::tooManyAttempts('api-key|'.$key->id, $limit)) {
            return response()->json(['error' => 'Too many calls. Try again in '.RateLimiter::availableIn('api-key|'.$key->id).' seconds.'], 429);
        }
        RateLimiter::hit('api-key|'.$key->id, 60);
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
