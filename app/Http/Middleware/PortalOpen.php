<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// System > General > Portal > Sign-in: when closed, the portal answers "not found".
class PortalOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(\App\Models\Setting::get('portal.open', 'on') !== 'on', 404);

        return $next($request);
    }
}
