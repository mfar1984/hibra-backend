<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Firewall;
use App\Models\PatternReport;
use App\Models\Setting;
use App\Support\LicenceSigner;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// POST /api/v1/patterns: a firewall whose admin chose to (System > Licence > Privacy there)
// sends what its own WAF rules look for, so the team can study a pattern one network met and
// put it into the rule pack for all. The firewall proves who it is with the licence answer
// this portal signed for it. Nothing but the pattern and counts is taken, and the address the
// call comes from is not kept.
class PatternController extends Controller
{
    public const MAX = 50;

    public function store(Request $request)
    {
        $refuse = fn (string $reason, string $message, int $code = 403) => response()->json(['result' => 'refused', 'reason' => $reason, 'message' => $message], $code);
        if (Setting::get('api.patterns', 'on') !== 'on') {
            return $refuse('closed', 'HibraOS takes no patterns for now. Yours are kept on the firewall and sent later.', 503);
        }
        if (! LicenceSigner::ready()) {
            return $refuse('not_ready', 'HibraOS cannot take patterns just now. Yours are kept on the firewall and sent later.', 503);
        }
        $data = $request->validate([
            'uid' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'licence' => ['required', 'string', 'max:2000'],
            'signature' => ['required', 'string', 'max:200'],
            'version' => ['nullable', 'string', 'max:60'],
            'pack' => ['nullable', 'string', 'max:40'],
            'patterns' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'patterns.*.method' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z]*$/'],
            'patterns.*.path' => ['nullable', 'string', 'max:200'],
            'patterns.*.target' => ['nullable', 'string', Rule::in(['', ...array_keys(PatternReport::TARGETS)])],
            'patterns.*.param' => ['nullable', 'string', 'max:120'],
            'patterns.*.match' => ['nullable', 'string', Rule::in(['', ...array_keys(PatternReport::MATCHES)])],
            'patterns.*.value' => ['nullable', 'string', 'max:500'],
            'patterns.*.action' => ['required', 'string', Rule::in(['refuse', 'note'])],
            'patterns.*.seen' => ['nullable', 'array'],
            'patterns.*.seen.day' => ['nullable', 'date_format:Y-m-d'],
            'patterns.*.seen.requests' => ['nullable', 'integer', 'min:0'],
            'patterns.*.seen.met' => ['nullable', 'integer', 'min:0'],
            'patterns.*.seen.let_through' => ['nullable', 'integer', 'min:0'],
            'patterns.*.seen.addresses' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'patterns.*.seen.seconds' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'patterns.*.seen.peak' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
        ]);

        // Who is speaking: the answer this portal signed, for this firewall.
        $claims = LicenceSigner::verify($data['licence'], $data['signature']) ? json_decode($data['licence'], true) : null;
        if (! is_array($claims) || ($claims['uid'] ?? null) !== $data['uid']) {
            return $refuse('unknown', 'HibraOS does not know this firewall by its licence. Press Check now in System > Licence, then send again.');
        }
        $firewall = Firewall::where('uid', $data['uid'])->first();
        if (! $firewall) {
            return $refuse('unknown', 'This firewall is not known to HibraOS. Press Check now in System > Licence, then send again.');
        }

        $count = 0;
        foreach ($data['patterns'] as $p) {
            $p = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $p);
            $row = ['method' => strtoupper($p['method'] ?? ''), 'path' => $p['path'] ?? '', 'action' => $p['action'],
                'target' => '', 'param' => '', 'match' => '', 'value' => ''];
            if (($p['value'] ?? '') !== '') {
                $row = ['target' => $p['target'] ?? '', 'param' => $p['param'] ?? '', 'match' => $p['match'] ?? '', 'value' => $p['value']] + $row;
                if ($row['target'] === '' || $row['match'] === '') {
                    continue; // a text with no place to look for it is no rule
                }
            } elseif ($row['path'] === '') {
                continue; // a rule on nothing would match everything
            }
            $seen = $p['seen'] ?? [];
            $figures = ['seen_on' => $seen['day'] ?? null, 'requests' => $seen['requests'] ?? 0, 'met' => $seen['met'] ?? 0, 'let_through' => $seen['let_through'] ?? 0,
                'addresses' => $seen['addresses'] ?? 0, 'seconds' => $seen['seconds'] ?? 0, 'peak' => $seen['peak'] ?? 0];
            $report = PatternReport::firstOrNew(['firewall_id' => $firewall->id, 'fingerprint' => PatternReport::fingerprint($row)]);
            // Sent again, it met more since: the figures move, what the team decided stays.
            if (! $report->exists || $figures['met'] >= $report->met) {
                $report->fill($figures);
            }
            $report->fill($row + ['pack' => $data['pack'] ?? null, 'version' => $data['version'] ?? null])->save();
            $count++;
        }

        return response()->json(['result' => 'received', 'count' => $count]);
    }
}
