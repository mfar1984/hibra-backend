<?php

namespace App\Http\Controllers\Api;

use App\Models\Firewall;
use App\Models\Licence;
use App\Support\Registrations;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// A firewall registers itself, with no approval:
//
//	POST /api/v1/register          who runs it and an e-mail address; a code goes to the address
//	POST /api/v1/register/confirm  the code; the answer is the signed one of /activate
//
// The first time, the address gets a customer account and the firewall a key kept under it.
// An address with an account gets the firewall added to that account; that is why the code
// comes first. A licence bought later is added to the key.
class RegistrationController extends ActivationController
{
    public function start(Request $request)
    {
        if ($closed = $this->notNow()) {
            return $closed;
        }
        $data = $request->validate(self::FACTS + [
            'name' => ['required', 'string', 'max:120'],
            'organisation' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:200'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);
        $token = Registrations::start('firewall', $data['email'], array_intersect_key($data, array_flip(['name', 'organisation', 'phone'])), $data['uid']);
        if (! $token) {
            return $this->say('mail', 'The e-mail with the code could not be sent. Try again later.', 503);
        }

        return response()->json(['result' => 'code_sent', 'token' => $token, 'minutes' => Registrations::MINUTES]);
    }

    public function confirm(Request $request)
    {
        if ($closed = $this->notNow()) {
            return $closed;
        }
        $data = $request->validate(self::FACTS + ['token' => ['required', 'string', 'max:100'], 'code' => ['required', 'string', 'max:12']]);
        $row = Registrations::take('firewall', $data['token'], $data['code'], $data['uid']);
        if (! $row) {
            return $this->say('wrong_code', 'The code is wrong or no longer works. Check the e-mail, or ask for a new code.', 403);
        }

        [$answer, $user, $new, $key] = DB::transaction(function () use ($request, $data, $row) {
            [$user, $new] = Registrations::customer($row);
            if (! $user) {
                throw new HttpResponseException($this->say('address', 'This e-mail address cannot be used to register. Use another one.', 409));
            }
            $licence = $this->keyFor($data, $user->organisation_id);
            if (! $licence) {
                // Thrown, so an account just made is taken back.
                throw new HttpResponseException($this->say('registered', 'This firewall is registered to another account. Ask HibraOS support to move it.', 409));
            }

            return [$this->licence($request, $data, $licence->key), $user, $new, $licence->key];
        });
        if ($answer->getStatusCode() === 200) {
            $url = Registrations::portalUrl();
            rescue(fn () => Registrations::send($user->email, 'Your HibraOS firewall is registered',
                'The firewall '.($data['hostname'] ?? $data['uid'])." is registered.\n\nIts key: $key\n\nThe key stays with this firewall. A licence you buy is added to it: type the licence on the firewall under System > Licence, or in the portal under Licences.\n\n"
                .($new ? "Your account in the portal has your keys and firewalls. Set its password first: $url/password" : "Your keys and firewalls: $url/sign-in")), null, false);
            $answer->setData((array) $answer->getData(true) + ['account' => ['email' => $user->email, 'new' => $new, 'portal' => $url]]);
        }

        return $answer;
    }

    // The key the firewall runs on under this organisation: the one it has, the one the same
    // machine had before a fresh install, or a new one. Null when it is another organisation's.
    private function keyFor(array $data, int $org): ?Licence
    {
        $here = Firewall::with('licence')->where('uid', $data['uid'])->first();
        if ($l = $here?->licence) {
            if ($l->organisation_id === null) {
                $l->update(['organisation_id' => $org]); // a key given out with no name on it yet
            }

            return $l->organisation_id === $org ? $l : null;
        }
        if ($fp = $data['fingerprint'] ?? null) {
            $before = Firewall::with('licence')->where('fingerprint', $fp)->whereHas('licence', fn ($q) => $q->where('organisation_id', $org))->latest('last_seen_at')->first();
            if ($before) {
                return $before->licence;
            }
        }

        return Registrations::newKey($org, 'Registered from a firewall');
    }

    private function notNow()
    {
        if ($closed = $this->closed()) {
            return $closed;
        }
        if (! Registrations::open()) {
            return $this->say('closed', 'Registration is closed for now. Ask your HibraOS partner for a key.', 503);
        }
        if (! Registrations::mailReady()) {
            return $this->say('not_ready', 'Registration is not ready on the server. The firewall keeps working; try again later.', 503);
        }

        return null;
    }

    private function say(string $reason, string $message, int $code)
    {
        return response()->json(['result' => 'refused', 'reason' => $reason, 'message' => $message], $code);
    }
}
