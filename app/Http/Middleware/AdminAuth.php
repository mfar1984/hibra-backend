<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Every admin page: signed in, a team account, active, past the two-step
// code, from an allowed address, and with a password that need not change.
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! AdminAuth::addressAllowed($request->ip())) {
            abort(404);
        }

        $user = Auth::user();
        if (! $user || ! $user->isTeam() || $user->status !== 'active' || $request->session()->get('admin.2fa') !== $user->id) {
            if ($user) {
                Auth::logout();
                $request->session()->invalidate();
            }

            return redirect()->route('admin.login');
        }

        if ($user->must_change_password && ! $request->routeIs('admin.profile*', 'admin.logout')) {
            return redirect()->route('admin.profile')->with('warn', 'Choose a new password before you go on.');
        }

        return $next($request);
    }

    public static function addressAllowed(?string $ip): bool
    {
        $list = array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) Setting::get('security.admin_ips', ''))));
        if (! $list) {
            return true;
        }
        foreach ($list as $entry) {
            if (\Symfony\Component\HttpFoundation\IpUtils::checkIp((string) $ip, $entry)) {
                return true;
            }
        }

        return false;
    }
}
