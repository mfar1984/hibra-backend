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

        // System > General > Security: longest session, and signing out when the address changes.
        $hours = \App\Support\Policy::int('security.session_max_hours', 12);
        $started = (int) $request->session()->get('admin.started', time());
        $moved = Setting::get('security.bind_ip', 'keep') === 'out' && $request->session()->get('admin.ip', $request->ip()) !== $request->ip();
        if (($hours > 0 && time() - $started > $hours * 3600) || $moved) {
            \App\Support\Audit::security('signed_out', $user->email, $user->id);
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('admin.login')->withErrors(['email' => $moved ? 'You were signed out because your address changed. Sign in again.' : 'Your session reached its time limit. Sign in again.']);
        }

        $expired = \App\Support\Policy::passwordExpired($user);
        if (($user->must_change_password || $expired) && ! $request->routeIs('admin.profile*', 'admin.logout')) {
            return redirect()->route('admin.profile', ['tab' => 'password'])->with('warn', $expired ? 'Your password is too old. Choose a new one before you go on.' : 'Choose a new password before you go on.');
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
