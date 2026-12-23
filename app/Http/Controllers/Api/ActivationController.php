<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Setting;
use App\Support\Licences;
use App\Support\LicenceSigner;
use App\Support\Plugins;
use App\Support\PublicNames;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// POST /api/v1/activate: a firewall, at install, from System > Licence and once a day after,
// sends its licence key (or none, for the 30-day trial), its own id and a fingerprint of its
// hardware (a hash of its board and network ports). The answer is signed, so the firewall
// can show and check its licence offline.
//
// A key stays with the firewall it was first activated on. The same hardware installed
// afresh (a new id, the same fingerprint) takes its key along by itself; other hardware is
// refused. The same id seen on other hardware is marked as possibly copied for the team to
// look into; nothing is cut off. A firewall can say it stops the daily check (privacy): it is
// then shown as private, not as quiet. Daily checks only move "last seen"; what changes something
// is kept under Firewalls > Activations > History.
class ActivationController extends Controller
{
    public const TRIAL_DAYS = 30;

    // What a firewall says of itself.
    protected const FACTS = [
        'uid' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
        'hostname' => ['nullable', 'string', 'max:120'],
        'model' => ['nullable', 'string', 'max:60'],
        'version' => ['nullable', 'string', 'max:40'],
        'fingerprint' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
        'public_name' => ['nullable', 'boolean'],
        'daily' => ['nullable', 'boolean'],
        // The plugins installed on it: one it never had starts its trial.
        'plugins' => ['nullable', 'array', 'max:40'],
        'plugins.*' => ['string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
    ];

    public function store(Request $request)
    {
        if ($closed = $this->closed()) {
            return $closed;
        }
        $data = $request->validate(self::FACTS + ['key' => ['nullable', 'string', 'max:40']]);
        $key = strtoupper(trim((string) ($data['key'] ?? '')));

        return DB::transaction(fn () => $key === '' ? $this->trial($request, $data) : $this->licence($request, $data, $key));
    }

    // The answer while no firewall can activate, or null.
    protected function closed()
    {
        if (Setting::get('api.activations', 'on') !== 'on') {
            return response()->json(['result' => 'refused', 'reason' => 'closed', 'message' => 'Activation is closed for now. The firewall keeps working; try again later.'], 503);
        }
        if (! LicenceSigner::ready()) {
            return response()->json(['result' => 'refused', 'reason' => 'not_ready', 'message' => 'Activation is not ready on the server. The firewall keeps working; try again later.'], 503);
        }

        return null;
    }

    protected function licence(Request $request, array $data, string $key)
    {
        $licence = Licence::where('key', $key)->lockForUpdate()->first();
        $refuse = fn (string $reason, string $message, int $code = 403) => $this->refuse($request, $data, $key, $reason, $message, $code);

        // A licence added to a registered key: that key is the one the firewall runs on.
        if ($licence?->attached_to_id) {
            $licence = Licence::whereKey($licence->attached_to_id)->lockForUpdate()->first();
        }
        if (! $licence) {
            return $refuse('unknown_key', 'This licence key is not known. Check it against the one you were given.', 404);
        }
        if ($licence->status === 'suspended') {
            return $refuse('suspended', 'This licence is suspended. Ask the partner or HibraOS support.');
        }
        if ($licence->ends_on && $licence->ends_on->endOfDay()->isPast()) {
            $licence->update(['status' => 'expired']);

            return $refuse('expired', 'This licence ended on '.$licence->ends_on->toDateString().'. Renew it with your partner.');
        }
        // The firewall runs on a key its owner registered, and a bought licence is typed in: the
        // licence goes on that key.
        $here = Firewall::where('uid', $data['uid'])->first();
        $fpHere = $data['fingerprint'] ?? null;
        $own = $here?->licence_id ? Licence::whereKey($here->licence_id)->lockForUpdate()->first() : null;
        $added = null;
        if ($own && (! $here->fingerprint || ($fpHere && hash_equals($here->fingerprint, $fpHere))) && Licences::mayAttach($licence, $own)) {
            $added = 'Licence '.$licence->key.' added to the registered key';
            $licence = Licences::attach($licence, $own);
        }
        $holder = Firewall::where('licence_id', $licence->id)->first();
        $moved = null;
        if ($holder && $holder->uid !== $data['uid']) {
            $fp = $data['fingerprint'] ?? null;
            if (! $fp || ! $holder->fingerprint || ! hash_equals($holder->fingerprint, $fp)) {
                return $refuse('in_use', 'This licence is in use on another firewall. Ask HibraOS support to move it.', 409);
            }
            // The same machine installed afresh: the key goes with it.
            $moved = $holder;
            $holder->update(['licence_id' => null]);
            $this->log($request, $data, $key, $holder, 'activated', 'Licence moved to a fresh install of the same machine');
        }

        [$firewall, $changed] = $this->firewall($request, $data);
        if ($moved) {
            $firewall->update(['public_id' => $firewall->public_id ?? $this->takePublicId($moved),
                'trial_ends_at' => $moved->trial_ends_at ?? $firewall->trial_ends_at]);
        }
        if ($licence->isBare()) {
            return $this->registered($request, $data, $licence, $firewall, $changed);
        }
        $first = ! $licence->starts_on;
        $start = $licence->starts_on ?? now()->startOfDay();
        $licence->update([
            'status' => 'active',
            'starts_on' => $start,
            'ends_on' => $licence->ends_on ?? $start->copy()->addMonths($licence->months)->subDay(),
        ]);
        $newHere = $firewall->licence_id !== $licence->id;
        $firewall->update(['licence_id' => $licence->id, 'organisation_id' => $licence->organisation_id ?? $firewall->organisation_id]);
        if ($first || $newHere || $changed || $added) {
            $why = $first ? 'First activation' : ($newHere ? 'Activated on this firewall' : null);
            $this->log($request, $data, $key, $firewall, 'activated', implode('. ', array_filter([$why, $added, $changed])));
        }

        return response()->json(['result' => 'activated'] + LicenceSigner::sign([
            'kind' => 'licence', 'key' => $licence->key, 'uid' => $firewall->uid,
            'model' => $licence->model, 'organisation' => $licence->organisation?->name,
            'starts_on' => $licence->starts_on->toDateString(), 'ends_on' => $licence->ends_on->toDateString(),
            'issued_at' => now()->toIso8601String(),
        ] + Plugins::claims($firewall)) + $this->publicName($request, $data, $firewall));
    }

    // A registered key with no licence on it: the firewall runs the trial under its key, and
    // the licence shows here by itself once it is added to the key.
    private function registered(Request $request, array $data, Licence $licence, Firewall $firewall, ?string $changed)
    {
        $newHere = $firewall->licence_id !== $licence->id;
        $firewall->update(['licence_id' => $licence->id, 'organisation_id' => $licence->organisation_id ?? $firewall->organisation_id,
            'trial_ends_at' => $firewall->trial_ends_at ?? now()->addDays(self::TRIAL_DAYS)]);
        if ($newHere || $changed) {
            $this->log($request, $data, $licence->key, $firewall, $newHere ? 'activated' : 'trial', implode('. ', array_filter([$newHere ? 'Registered key, no licence yet: on trial' : null, $changed])));
        }

        return response()->json(['result' => 'trial'] + LicenceSigner::sign([
            'kind' => 'trial', 'key' => $licence->key, 'uid' => $firewall->uid, 'organisation' => $licence->organisation?->name,
            'ends_on' => $firewall->trial_ends_at->toDateString(), 'issued_at' => now()->toIso8601String(),
        ] + Plugins::claims($firewall)));
    }

    // No key: the 30-day trial, once for each firewall. Asking again answers with the same end.
    protected function trial(Request $request, array $data)
    {
        [$firewall, $changed] = $this->firewall($request, $data);
        // Its owner confirmed the letter, or HibraOS gave it a key: it is told so by itself. Only
        // the machine that was known before is, since a key is in the answer.
        $fp = $data['fingerprint'] ?? null;
        if ($firewall->licence && $firewall->licence->status !== 'suspended' && $fp && $firewall->fingerprint && hash_equals($firewall->fingerprint, $fp)) {
            return $this->licence($request, $data, $firewall->licence->key);
        }
        $new = ! $firewall->trial_ends_at;
        if ($new) {
            $firewall->update(['trial_ends_at' => now()->addDays(self::TRIAL_DAYS)]);
        }
        if ($new || $changed) {
            $this->log($request, $data, null, $firewall, 'trial', implode('. ', array_filter([$new ? 'Trial started' : null, $changed])));
        }

        return response()->json(['result' => 'trial'] + LicenceSigner::sign([
            'kind' => 'trial', 'uid' => $firewall->uid,
            'ends_on' => $firewall->trial_ends_at->toDateString(), 'issued_at' => now()->toIso8601String(),
        ] + Plugins::claims($firewall)));
    }

    /** @return array{0: Firewall, 1: ?string} the firewall, and what changed worth keeping */
    private function firewall(Request $request, array $data): array
    {
        $f = Firewall::firstOrNew(['uid' => $data['uid']]);
        $changed = null;
        $fp = $data['fingerprint'] ?? null;
        if ($fp) {
            if (! $f->fingerprint) {
                $f->fingerprint = $fp;
            } elseif (! hash_equals($f->fingerprint, $fp)) {
                if (! $f->copy_suspected_at || $f->last_fingerprint !== $fp) {
                    $changed = 'The same firewall ID came from other hardware: copied, or its board or network ports were changed';
                }
                $f->copy_suspected_at ??= now();
            }
            $f->last_fingerprint = $fp;
        }
        if (array_key_exists('daily', $data) && $data['daily'] !== null) {
            if (! $data['daily'] && ! $f->private_since) {
                $f->private_since = now();
                $changed ??= 'Daily check turned off on the firewall (private)';
            } elseif ($data['daily'] && $f->private_since) {
                $f->private_since = null;
                $changed ??= 'Daily check turned on again';
            }
        }
        $f->fill(array_filter([
            'hostname' => $data['hostname'] ?? null, 'model' => $data['model'] ?? null, 'version' => $data['version'] ?? null,
        ]) + ['last_ip' => $request->ip(), 'last_seen_at' => now()])->save();
        Plugins::sync($f, $data['plugins'] ?? []);

        return [$f, $changed];
    }

    private function takePublicId(Firewall $old): ?string
    {
        $id = $old->public_id;
        if ($id) {
            $old->update(['public_id' => null]);
            \App\Models\PublicName::where('firewall_id', $old->id)->update(['firewall_id' => null]);
        }

        return $id;
    }

    // The firewall's own name {id}.fw.<domain>, made when its admin turned it on (licences
    // only) and taken away when they turn it off. Not signed: it is for showing.
    private function publicName(Request $request, array $data, Firewall $f): array
    {
        if (! array_key_exists('public_name', $data) || $data['public_name'] === null) {
            return [];
        }
        if (! $data['public_name']) {
            PublicNames::drop($f);

            return ['public_name' => null];
        }
        if ($f->public_id) {
            \App\Models\PublicName::whereNull('firewall_id')->where('name', $f->public_id)->where('automatic', true)->update(['firewall_id' => $f->id]);
        }
        $name = PublicNames::keep($f, $request->ip());

        return ['public_name' => PublicNames::fqdn($name), 'public_name_status' => $name->status];
    }

    private function refuse(Request $request, array $data, string $key, string $reason, string $message, int $code)
    {
        $this->log($request, $data, $key, Firewall::where('uid', $data['uid'])->first(), 'refused', $message);

        return response()->json(['result' => 'refused', 'reason' => $reason, 'message' => $message], $code);
    }

    private function log(Request $request, array $data, ?string $key, ?Firewall $firewall, string $result, string $reason): void
    {
        Activation::create([
            'firewall_id' => $firewall?->id, 'uid' => $data['uid'], 'licence_key' => $key,
            'result' => $result, 'reason' => $reason, 'ip' => $request->ip(),
        ]);
    }
}
