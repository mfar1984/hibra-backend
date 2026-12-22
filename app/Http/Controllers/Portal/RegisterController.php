<?php

namespace App\Http\Controllers\Portal;

use App\Admin\Resources;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Policy;
use App\Support\Registrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

// Making a customer account in the portal, and setting a new password: both go through a
// code sent by e-mail. No approval: a right code makes the account and its first key.
class RegisterController extends Controller
{
    public function show()
    {
        abort_unless(Registrations::open(), 404);

        return view('portal.register', ['sectors' => Resources::SECTORS]);
    }

    public function start(Request $request)
    {
        abort_unless(Registrations::open(), 404);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'organisation' => 'required|string|max:200',
            'sector' => ['required', Rule::in(array_keys(Resources::SECTORS))],
            'country' => ['required', Rule::in(config('countries'))],
            'phone' => 'nullable|string|max:40', 'email' => 'required|email|max:200',
            'password' => ['required', 'confirmed', Policy::password()], 'agree' => 'accepted',
        ], ['agree.accepted' => 'Tick this to register.']);
        $email = $data['email'];
        $data['password'] = Hash::make($data['password']);

        return $this->sent($request, 'portal', $email, array_diff_key($data, ['email' => 1, 'agree' => 1]));
    }

    public function passwordShow()
    {
        return view('portal.password');
    }

    public function passwordStart(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:200']);

        return $this->sent($request, 'password', $data['email'], []);
    }

    public function code(Request $request)
    {
        $p = $request->session()->get('portal.register');

        return $p ? view('portal.confirm', $p) : redirect()->route('portal.login');
    }

    public function confirm(Request $request)
    {
        $p = $request->session()->get('portal.register');
        if (! $p) {
            return redirect()->route('portal.login');
        }
        $rules = ['code' => 'required|string|max:12'];
        if ($p['purpose'] === 'password') {
            $rules['password'] = ['required', 'confirmed', Policy::password()];
        }
        $data = $request->validate($rules);
        $row = Registrations::take($p['purpose'], $p['token'], $data['code']);
        if (! $row) {
            return back()->withErrors(['code' => 'The code is wrong or no longer works. Check the e-mail, or start again for a new code.']);
        }
        $request->session()->forget('portal.register');

        if ($p['purpose'] === 'password') {
            $user = User::where('email', $row->email)->first();
            if (! $user || ! $user->isPortal() || $user->status !== 'active') {
                return redirect()->route('portal.login');
            }
            $user->forceFill(['password' => $data['password'], 'must_change_password' => false, 'password_changed_at' => now(), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            Audit::security('password_changed', $user->email, $user->id);

            return redirect()->route('portal.login')->with('ok', 'Your password is set. Sign in with it.');
        }

        $user = DB::transaction(function () use ($row) {
            [$user, $new] = Registrations::customer($row);
            if ($user && $new) {
                Registrations::newKey($user->organisation_id, 'Registered in the portal');
            }

            return $new ? $user : null;
        });
        if (! $user) {
            return redirect()->route('portal.login');
        }
        // On to the authenticator app, as at every account's first sign-in.
        $request->session()->regenerate();
        $request->session()->put('portal.pending', ['id' => $user->id, 'at' => time()]);

        return redirect()->route('portal.code.setup');
    }

    private function sent(Request $request, string $purpose, string $email, array $data)
    {
        $token = Registrations::mailReady() ? Registrations::start($purpose, $email, $data) : null;
        if (! $token) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors(['email' => 'The e-mail with the code could not be sent. Try again later.']);
        }
        $request->session()->put('portal.register', ['purpose' => $purpose, 'token' => $token, 'email' => mb_strtolower($email)]);

        return redirect()->route('portal.confirm');
    }
}
