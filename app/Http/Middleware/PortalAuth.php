<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Every portal page: a partner or customer account, active, past the code, within the
// longest session (System > General > Security), with a password that need not change.
class PortalAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || ! $user->isPortal() || $user->status !== 'active' || $request->session()->get('portal.2fa') !== $user->id) {
            if ($user) {
                Auth::logout();
                $request->session()->invalidate();
            }

            return redirect()->route('portal.login');
        }
        $hours = \App\Support\Policy::int('security.session_max_hours', 12);
        if ($hours > 0 && time() - (int) $request->session()->get('portal.started', time()) > $hours * 3600) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('portal.login')->withErrors(['email' => 'Your session reached its time limit. Sign in again.']);
        }
        if ($user->must_change_password && ! $request->routeIs('portal.account*', 'portal.logout')) {
            return redirect()->route('portal.account')->with('warn', 'Choose a new password before you go on.');
        }
        if ($user->partner && $user->partner->status !== 'active' && ! $request->routeIs('portal.overview', 'portal.account*', 'portal.logout')) {
            return redirect()->route('portal.overview')->with('warn', 'Your partner account is not active, so only this page is open. Write to the partner team.');
        }

        return $next($request);
    }
}
