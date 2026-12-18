<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAuth;
use App\Models\Setting;
use App\Models\User;
use App\Support\Audit;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

// Signing in: e-mail and password, then a six-digit code from an authenticator app. An
// account without a code app sets one up first. The admin uses it for the team; the
// partner and customer portal (PortalAuthController) for partners and customers.
class AuthController extends Controller
{
    private const PENDING_MINUTES = 5;

    // Route names and session keys start with this.
    protected string $area = 'admin';

    // Who may sign in here.
    protected function fits(User $user): bool
    {
        return $user->isTeam();
    }

    protected function addressOk(Request $request): bool
    {
        return AdminAuth::addressAllowed($request->ip());
    }

    protected function to(string $name): string
    {
        return route($this->area.'.'.$name);
    }

    protected function view(string $name, array $data = [])
    {
        return view('admin.auth.'.$name, $data + ['area' => $this->area]);
    }

    public function show(Request $request)
    {
        abort_unless($this->addressOk($request), 404);
        if (Auth::check() && $request->session()->get($this->area.'.2fa') === Auth::id()) {
            return redirect($this->to('overview'));
        }

        return $this->view('login');
    }

    public function login(Request $request)
    {
        abort_unless($this->addressOk($request), 404);
        $data = $request->validate(['email' => 'required|email|max:250', 'password' => 'required|string|max:200']);
        $email = mb_strtolower($data['email']);
        $key = $this->area.'-login|'.$email.'|'.$request->ip();
        $limit = (int) Setting::get('security.attempts', config('admin.sign_in_attempts'));
        $lock = 60 * \App\Support\Policy::int('security.lock_minutes', 1);

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            Audit::security('locked', $email);

            return back()->withErrors(['email' => 'Too many tries. Wait '.RateLimiter::availableIn($key).' seconds.'])->onlyInput('email');
        }

        $user = User::where('email', $email)->first();
        // Hash::check runs even without a user, so a wrong e-mail takes as long as a wrong password.
        $ok = Hash::check($data['password'], $user?->password ?? '$2y$12$'.str_repeat('a', 53));
        if (! $user || ! $ok || ! $this->fits($user) || $user->status !== 'active') {
            RateLimiter::hit($key, $lock);
            Audit::security('sign_in_failed', $email, $user?->id);

            return back()->withErrors(['email' => 'The e-mail or password is wrong.'])->onlyInput('email');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put($this->area.'.pending', ['id' => $user->id, 'at' => time()]);

        return redirect($this->to($user->two_factor_confirmed_at ? 'code' : 'code.setup'));
    }

    public function code(Request $request)
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect($this->to('login'));
        }
        if (! $user->two_factor_confirmed_at) {
            return redirect($this->to('code.setup'));
        }

        return $this->view('code', ['user' => $user]);
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request);
        if (! $user || ! $user->two_factor_confirmed_at) {
            return redirect($this->to('login'));
        }
        $request->validate(['code' => 'required|string|max:10']);

        $key = $this->area.'-code|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, \App\Support\Policy::int('security.code_attempts', 5))) {
            Audit::security('locked', $user->email, $user->id);

            return back()->withErrors(['code' => 'Too many wrong codes. Wait '.RateLimiter::availableIn($key).' seconds.']);
        }
        $step = Totp::verify($user->two_factor_secret, $request->input('code'), $user->two_factor_last_step);
        if ($step === null) {
            RateLimiter::hit($key, 60 * \App\Support\Policy::int('security.code_lock_minutes', 5));
            Audit::security('code_failed', $user->email, $user->id);

            return back()->withErrors(['code' => 'That code is wrong or already used.']);
        }
        RateLimiter::clear($key);
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return $this->finish($request, $user);
    }

    public function setup(Request $request)
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect($this->to('login'));
        }
        if ($user->two_factor_confirmed_at) {
            return redirect($this->to('code'));
        }
        $secret = $request->session()->get($this->area.'.new_secret') ?: Totp::newSecret();
        $request->session()->put($this->area.'.new_secret', $secret);

        return $this->view('setup', [
            'user' => $user,
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, $user->email, $this->area === 'admin' ? 'HibraOS Admin' : 'HibraOS Portal'),
        ]);
    }

    public function confirm(Request $request)
    {
        $user = $this->pending($request);
        $secret = $request->session()->get($this->area.'.new_secret');
        if (! $user || ! $secret || $user->two_factor_confirmed_at) {
            return redirect($this->to('login'));
        }
        $request->validate(['code' => 'required|string|max:10']);
        $key = $this->area.'-code|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, \App\Support\Policy::int('security.code_attempts', 5))) {
            return back()->withErrors(['code' => 'Too many wrong codes. Wait '.RateLimiter::availableIn($key).' seconds.']);
        }
        $step = Totp::verify($secret, $request->input('code'));
        if ($step === null) {
            RateLimiter::hit($key, 60 * \App\Support\Policy::int('security.code_lock_minutes', 5));

            return back()->withErrors(['code' => 'That code is wrong. Check the time on your phone and try again.']);
        }
        RateLimiter::clear($key);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $request->session()->forget($this->area.'.new_secret');
        Audit::security('code_set_up', $user->email, $user->id);

        return $this->finish($request, $user);
    }

    public function logout(Request $request)
    {
        Audit::security('signed_out', Auth::user()?->email, Auth::id());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($this->to('login'));
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get($this->area.'.pending');
        if (! $p || time() - $p['at'] > self::PENDING_MINUTES * 60) {
            return null;
        }
        $user = User::find($p['id']);

        return $user && $this->fits($user) && $user->status === 'active' ? $user : null;
    }

    private function finish(Request $request, User $user)
    {
        $request->session()->forget($this->area.'.pending');
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put($this->area.'.2fa', $user->id);
        $request->session()->put($this->area.'.started', time());
        $request->session()->put($this->area.'.ip', $request->ip());
        // One device at a time: this sign-in ends the account's other sessions.
        if (Setting::get('security.single_session', 'many') === 'one' && config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())->delete();
        }
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        Audit::security('signed_in', $user->email, $user->id);

        return redirect()->intended($this->to('overview'));
    }
}
