<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// api.hibra.org shares the portal's folder but answers only the API: the portal, the admin
// and every other page give 404 there, so nobody signs in at the API's address.
class ApiHostOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower((string) config('app.api_host'));
        if ($host !== '' && strtolower($request->getHost()) === $host && ! $request->is('api', 'api/*', 'up')) {
            return response()->json(['message' => 'Not found. This address answers the HibraOS API only.'], 404);
        }

        return $next($request);
    }
}
