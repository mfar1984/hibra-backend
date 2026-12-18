<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SecurityLog;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// My account: details, password, two-step code, devices, sign-ins and own changes.
class ProfileController extends Controller
{
    public const TABS = ['profile' => 'Profile', 'password' => 'Password', 'code' => 'Two-step code', 'devices' => 'Devices', 'sign-ins' => 'Sign-in history', 'changes' => 'My changes'];

    public function show(Request $request)
    {
        $user = $request->user();
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'profile';
        $data = ['user' => $user, 'tab' => $tab, 'events' => LogController::EVENTS];

        $data['lastSignIn'] = SecurityLog::where('user_id', $user->id)->where('event', 'signed_in')->latest('id')->skip(1)->first();
        $data['passwordAt'] = SecurityLog::where('user_id', $user->id)->where('event', 'password_changed')->latest('id')->value('created_at');
        $data['failed30'] = SecurityLog::where('user_id', $user->id)->whereIn('event', ['sign_in_failed', 'code_failed', 'locked'])->where('created_at', '>=', now()->subDays(30))->count();
        $data['changes30'] = AuditLog::where('user_id', $user->id)->where('created_at', '>=', now()->subDays(30))->count();
        $data['devices'] = $this->devices($request);

        if ($tab === 'sign-ins') {
            $data['rows'] = SecurityLog::where('user_id', $user->id)->latest('id')->paginate(30, ['*'], 'p')->withQueryString();
        } elseif ($tab === 'changes') {
            $data['rows'] = AuditLog::where('user_id', $user->id)->latest('id')->paginate(30, ['*'], 'p')->withQueryString();
        }

        return view('admin.profile', $data);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]*$/',
        ]);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $user->only(array_keys($data)))));
        $user->update($data);
        if ($changed) {
            Audit::record('Edited', 'system.accounts', 'Own profile: '.implode(', ', $changed));
        }

        return redirect()->route('admin.profile')->with('ok', 'Your details are saved.');
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current' => 'required|string',
            'password' => ['required', 'string', 'confirmed', \App\Support\Policy::password()],
        ]);
        if (! Hash::check($data['current'], $user->password)) {
            throw ValidationException::withMessages(['current' => 'That is not your current password.']);
        }
        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Choose a password you have not used here.']);
        }
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false, 'password_changed_at' => now()])->save();
        Audit::security('password_changed', $user->email, $user->id);

        return redirect()->route('admin.overview')->with('ok', 'Your password is changed.');
    }

    // Ends every other signed-in session of this account.
    public function signOutOthers(Request $request)
    {
        $user = $request->user();
        $request->validate(['current' => 'required|string']);
        if (! Hash::check($request->input('current'), $user->password)) {
            throw ValidationException::withMessages(['current' => 'That is not your current password.']);
        }
        $n = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        Audit::security('signed_out_others', $user->email, $user->id);

        return redirect()->route('admin.profile', ['tab' => 'devices'])->with('ok', $n === 1 ? '1 other device is signed out.' : $n.' other devices are signed out.');
    }

    private function devices(Request $request)
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table(config('session.table', 'sessions'))->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => (object) [
                'here' => $s->id === $request->session()->getId(),
                'ip' => $s->ip_address,
                'browser' => self::browser((string) $s->user_agent),
                'at' => Carbon::createFromTimestamp($s->last_activity),
            ]);
    }

    public static function browser(string $ua): string
    {
        $b = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return trim($b.($os ? ' on '.$os : ''));
    }
}
