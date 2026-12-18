<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// admin.can:system.roles,E — the role must have that letter for that area.
class AdminCan
{
    public function handle(Request $request, Closure $next, string $area, string $letter = 'V'): Response
    {
        abort_unless($request->user()?->allows($area, $letter), 403);

        return $next($request);
    }
}
