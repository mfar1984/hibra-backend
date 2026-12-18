<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activation;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Setting;
use App\Support\LicenceSigner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// POST /api/v1/activate: a firewall, at install or later from System > Licence, sends its
// licence key (or none, for the 30-day trial) and its own id. The answer is signed, so the
// firewall can show and check its licence offline. Asking again with the same key from the
// same firewall is a check and changes nothing. Every answer is kept under
// Firewalls > Activations > History.
class ActivationController extends Controller
{
    public const TRIAL_DAYS = 30;

    public function store(Request $request)
    {
        if (Setting::get('api.activations', 'on') !== 'on') {
            return response()->json(['result' => 'refused', 'reason' => 'closed', 'message' => 'Activation is closed for now. The firewall keeps working; try again later.'], 503);
        }
        if (! LicenceSigner::ready()) {
            return response()->json(['result' => 'refused', 'reason' => 'not_ready', 'message' => 'Activation is not ready on the server. The firewall keeps working; try again later.'], 503);
        }
        $data = $request->validate([
            'uid' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'key' => ['nullable', 'string', 'max:40'],
            'hostname' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:60'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);
        $key = strtoupper(trim((string) ($data['key'] ?? '')));

        return DB::transaction(fn () => $key === '' ? $this->trial($request, $data) : $this->licence($request, $data, $key));
    }

    private function licence(Request $request, array $data, string $key)
    {
        $licence = Licence::where('key', $key)->lockForUpdate()->first();
        $refuse = fn (string $reason, string $message, int $code = 403) => $this->refuse($request, $data, $key, $reason, $message, $code);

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
        $holder = Firewall::where('licence_id', $licence->id)->first();
        if ($holder && $holder->uid !== $data['uid']) {
            return $refuse('in_use', 'This licence is in use on another firewall. Ask HibraOS support to move it.', 409);
        }

        $firewall = $this->firewall($request, $data);
        $first = ! $licence->starts_on;
        $start = $licence->starts_on ?? now()->startOfDay();
        $licence->update([
            'status' => 'active',
            'starts_on' => $start,
            'ends_on' => $licence->ends_on ?? $start->copy()->addMonths($licence->months)->subDay(),
        ]);
        $firewall->update(['licence_id' => $licence->id, 'organisation_id' => $licence->organisation_id ?? $firewall->organisation_id]);
        $this->log($request, $data, $key, $firewall, 'activated', $first ? 'First activation' : ($holder ? 'Checked again' : 'Activated on this firewall'));

        return response()->json(['result' => 'activated'] + LicenceSigner::sign([
            'kind' => 'licence', 'key' => $licence->key, 'uid' => $firewall->uid,
            'model' => $licence->model, 'organisation' => $licence->organisation?->name,
            'starts_on' => $licence->starts_on->toDateString(), 'ends_on' => $licence->ends_on->toDateString(),
            'issued_at' => now()->toIso8601String(),
        ]));
    }

    // No key: the 30-day trial, once for each firewall. Asking again answers with the same end.
    private function trial(Request $request, array $data)
    {
        $firewall = $this->firewall($request, $data);
        $new = ! $firewall->trial_ends_at;
        if ($new) {
            $firewall->update(['trial_ends_at' => now()->addDays(self::TRIAL_DAYS)]);
        }
        $this->log($request, $data, null, $firewall, 'trial', $new ? 'Trial started' : 'Trial checked');

        return response()->json(['result' => 'trial'] + LicenceSigner::sign([
            'kind' => 'trial', 'uid' => $firewall->uid,
            'ends_on' => $firewall->trial_ends_at->toDateString(), 'issued_at' => now()->toIso8601String(),
        ]));
    }

    private function firewall(Request $request, array $data): Firewall
    {
        $f = Firewall::firstOrNew(['uid' => $data['uid']]);
        $f->fill(array_filter([
            'hostname' => $data['hostname'] ?? null, 'model' => $data['model'] ?? null, 'version' => $data['version'] ?? null,
        ]) + ['last_ip' => $request->ip(), 'last_seen_at' => now()])->save();

        return $f;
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
