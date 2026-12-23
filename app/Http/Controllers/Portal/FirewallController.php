<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\Firewall;
use App\Support\Audit;
use App\Support\Registrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Registering a firewall with a phone. The firewall shows a QR code with its own id and a word
// it made up; the phone opens this page with them, the owner gives an e-mail address, and the
// page shows a short code to type on the firewall. The code is worked out from the word, so the
// firewall can check it with no internet. It says that the firewall is registered and opens
// nothing that is paid for: a licence is always signed.
class FirewallController extends Controller
{
    public function show(string $id, string $word)
    {
        abort_unless(Registrations::open(), 404);

        return view('portal.phone', ['id' => $id, 'word' => $word, 'code' => null]);
    }

    public function register(Request $request, string $id, string $word)
    {
        abort_unless(Registrations::open(), 404);
        $data = $request->validate([
            'email' => 'required|email|max:200', 'organisation' => 'required|string|max:200', 'agree' => 'accepted',
        ], ['agree.accepted' => 'Tick this to register.']);
        $uid = 'fw-'.$id;
        $f = Firewall::firstOrCreate(['uid' => $uid], ['trial_ends_at' => now()->addDays(\App\Http\Controllers\Api\ActivationController::TRIAL_DAYS)]);
        if ($f->wasRecentlyCreated) {
            Activation::create(['firewall_id' => $f->id, 'uid' => $uid, 'result' => 'trial', 'reason' => 'Registered by phone', 'ip' => $request->ip()]);
        }
        $sent = Registrations::letter($data['email'], $data['organisation'], $uid, $f->hostname);

        return view('portal.phone', ['id' => $id, 'word' => $word, 'code' => self::code($uid, $word), 'email' => $data['email'], 'sent' => $sent]);
    }

    // Eight letters and digits; the firewall works out the same (licence/first.go).
    public static function code(string $uid, string $word): string
    {
        $mac = hash_hmac('sha256', 'hibra-phone-1|'.$uid, $word, true);
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= $abc[ord($mac[$i]) & 31];
        }

        return substr($out, 0, 4).' '.substr($out, 4);
    }

    // The link only shows a button: programs that look into e-mails open links by themselves.
    public function letter(string $token)
    {
        $row = Registrations::letterOf($token);

        return response()->view('portal.letter', ['row' => $row, 'done' => null, 'name' => $row ? Firewall::where('uid', $row->uid)->value('hostname') ?: $row->uid : null], $row ? 200 : 410);
    }

    public function confirm(string $token)
    {
        $row = Registrations::letterOf($token);
        if (! $row) {
            return response()->view('portal.letter', ['row' => null, 'done' => null, 'name' => null], 410);
        }
        $done = DB::transaction(function () use ($row) {
            $data = $row->data;
            if (! Registrations::useLetter($row)) {
                return null;
            }
            $row->data = $data;
            [$user, $new] = Registrations::customer($row);
            $f = Firewall::where('uid', $row->uid)->lockForUpdate()->first();
            $key = $user && $f ? Registrations::keyFor($f->uid, $f->fingerprint, $user->organisation_id) : null;
            if (! $key) {
                return ['ok' => false];
            }
            // The same machine installed afresh: its key comes along.
            Firewall::where('licence_id', $key->id)->whereKeyNot($f->id)->update(['licence_id' => null]);
            $f->update(['licence_id' => $key->id, 'organisation_id' => $user->organisation_id]);
            Audit::record('Registered', 'firewalls.all', 'Firewall '.($f->hostname ?: $f->uid).' confirmed by its owner');

            return ['ok' => true, 'new' => $new, 'email' => $user->email];
        });

        return view('portal.letter', ['row' => null, 'done' => $done ?? ['ok' => false], 'name' => null]);
    }
}
