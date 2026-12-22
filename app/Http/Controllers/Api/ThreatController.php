<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Firewall;
use App\Models\Setting;
use App\Models\ThreatReport;
use App\Support\LicenceSigner;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// POST /api/v1/threats: a firewall whose admin agreed to (System > Licence > Privacy there)
// reports the attacks it met from the internet: the attacker's address and country, the kind
// of attack, the port it went for and how often, and the country the firewall itself is in.
// Nothing else of the customer is taken: no device, no address of theirs, no name. The firewall proves who it is with the
// licence answer this portal signed for it. "stop" says the admin turned sharing off.
class ThreatController extends Controller
{
    public const MAX = 100;

    public const KINDS = ['attack', 'scan', 'bruteforce', 'malware', 'other'];

    public function store(Request $request)
    {
        $refuse = fn (string $reason, string $message, int $code = 403) => response()->json(['result' => 'refused', 'reason' => $reason, 'message' => $message], $code);
        if (Setting::get('api.threats', 'on') !== 'on') {
            return $refuse('closed', 'HibraOS takes no attack reports for now. They are sent later.', 503);
        }
        if (! LicenceSigner::ready()) {
            return $refuse('not_ready', 'HibraOS cannot take attack reports just now. They are sent later.', 503);
        }
        $data = $request->validate([
            'uid' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'licence' => ['required', 'string', 'max:2000'],
            'signature' => ['required', 'string', 'max:200'],
            'stop' => ['nullable', 'boolean'],
            'reports' => ['nullable', 'array', 'max:'.self::MAX],
            'reports.*.kind' => ['required', 'string', Rule::in(self::KINDS)],
            'reports.*.source' => ['required', 'ip'],
            'reports.*.country' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'reports.*.port' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'reports.*.hits' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reports.*.first' => ['nullable', 'date'],
            'reports.*.last' => ['nullable', 'date'],
        ]);

        // Who is speaking: the answer this portal signed, for this firewall.
        $claims = LicenceSigner::verify($data['licence'], $data['signature']) ? json_decode($data['licence'], true) : null;
        if (! is_array($claims) || ($claims['uid'] ?? null) !== $data['uid']) {
            return $refuse('unknown', 'HibraOS does not know this firewall by its licence. Press Check now in System > Licence, then try again.');
        }
        $firewall = Firewall::where('uid', $data['uid'])->first();
        if (! $firewall) {
            return $refuse('unknown', 'This firewall is not known to HibraOS. Press Check now in System > Licence, then try again.');
        }
        if ($data['stop'] ?? false) {
            $firewall->forceFill(['sharing' => false, 'sharing_since' => null])->save();

            return response()->json(['result' => 'received', 'count' => 0]);
        }
        if (! $firewall->sharing) {
            $firewall->forceFill(['sharing' => true, 'sharing_since' => now()])->save();
        }

        // The country this firewall reports from (Cloudflare tells it): the map draws a line to
        // it. Only the country is kept, and the admin was told so before agreeing.
        $to = strtoupper((string) $request->header('CF-IPCountry'));
        $to = preg_match('/^[A-Z]{2}$/', $to) && ! in_array($to, ['XX', 'T1'], true) ? $to : null;

        $count = 0;
        foreach ($data['reports'] ?? [] as $r) {
            // Only an address of the internet is an attacker worth a place on the map: one
            // of a private or reserved range would be the customer's own.
            if (! filter_var($r['source'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                continue;
            }
            $last = isset($r['last']) ? min(now(), \Illuminate\Support\Carbon::parse($r['last'])) : now();
            $first = isset($r['first']) ? min($last, \Illuminate\Support\Carbon::parse($r['first'])) : $last;
            $row = ThreatReport::firstOrNew(['firewall_id' => $firewall->id, 'source_ip' => strtolower($r['source']), 'kind' => $r['kind'], 'port' => ($r['port'] ?? 0) ?: null]);
            $row->hits = min(4000000000, ($row->exists ? $row->hits : 0) + $r['hits']);
            $row->country = strtoupper($r['country'] ?? '') ?: $row->country;
            $row->target_country = $to ?: $row->target_country;
            $row->first_seen = $row->first_seen ? min($row->first_seen, $first) : $first;
            $row->last_seen = $row->last_seen ? max($row->last_seen, $last) : $last;
            $row->save();
            $count++;
        }

        return response()->json(['result' => 'received', 'count' => $count]);
    }

    // GET /api/v1/threat-map: what hibra.org's threat map shows, from the last seven days.
    // Nothing in it says which firewall met an attack, and an attacker's address is given
    // only in part.
    public function map()
    {
        $rows = ThreatReport::where('last_seen', '>=', now()->subDays(7))->get(['firewall_id', 'kind', 'source_ip', 'country', 'target_country', 'port', 'hits', 'last_seen']);
        $top = fn ($by, int $n) => $rows->groupBy($by)->map(fn ($g, $k) => ['key' => (string) $k, 'hits' => (int) $g->sum('hits'), 'sources' => $g->unique('source_ip')->count()])
            ->sortByDesc('hits')->take($n)->values();
        $day = $rows->where('last_seen', '>=', now()->subDay());

        return response()->json(['map' => [
            'days' => 7,
            'hits' => (int) $rows->sum('hits'),
            'hits_today' => (int) $day->sum('hits'),
            'sources' => $rows->unique('source_ip')->count(),
            'firewalls' => $rows->unique('firewall_id')->count(),
            'countries' => $top(fn ($r) => $r->country ?: '??', 60),
            // Where the firewalls that met them are, by country, and from where to where.
            'targets' => $top(fn ($r) => $r->target_country ?: '??', 60)->reject(fn ($t) => $t['key'] === '??')->values(),
            'flows' => $rows->groupBy(fn ($r) => ($r->country ?: '??').'>'.($r->target_country ?: '??'))
                ->map(fn ($g, $k) => ['from' => explode('>', $k)[0], 'to' => explode('>', $k)[1], 'hits' => (int) $g->sum('hits')])->sortByDesc('hits')->take(60)->values(),
            'kinds' => $top('kind', 5),
            'ports' => $top(fn ($r) => $r->port ?: 0, 11)->reject(fn ($p) => $p['key'] === '0')->take(10)->values(),
            'recent' => $rows->sortByDesc('last_seen')->take(40)->values()->map(fn ($r) => [
                'at' => $r->last_seen->toIso8601String(), 'country' => $r->country, 'kind' => $r->kind, 'port' => $r->port, 'hits' => $r->hits, 'source' => self::part($r->source_ip),
            ]),
        ]]);
    }

    // An address with its last half left out.
    public static function part(string $ip): string
    {
        if (str_contains($ip, ':')) {
            return implode(':', array_slice(explode(':', $ip), 0, 2)).'::';
        }

        return implode('.', array_slice(explode('.', $ip), 0, 2)).'.x.x';
    }
}
