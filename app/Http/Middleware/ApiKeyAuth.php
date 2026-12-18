<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Calls from outside (the public website, later the firewalls) carry a key made under
// System > Integration: "Authorization: Bearer hk_...". Only its hash is stored.
class ApiKeyAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();
        $key = str_starts_with($plain, 'hk_') ? ApiKey::findActive($plain) : null;
        if (! $key) {
            return response()->json(['error' => 'A valid API key is needed.'], 401);
        }
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
