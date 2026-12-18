<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Sorter;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;

// System > Logging: the audit log and the security log, to read and export.
class LogController extends Controller
{
    public const EVENTS = [
        'signed_in' => ['Signed in', 'ok'],
        'signed_out' => ['Signed out', 'nt'],
        'sign_in_failed' => ['Wrong password', 'warn'],
        'code_failed' => ['Wrong code', 'warn'],
        'code_set_up' => ['Code app set up', 'blue'],
        'locked' => ['Held back', 'bad'],
        'password_changed' => ['Password changed', 'blue'],
        'signed_out_others' => ['Other devices signed out', 'blue'],
    ];

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'audit') === 'security' ? 'security' : 'audit';

        return view('admin.system.logs', [
            'tab' => $tab,
            'sort' => $this->sort($request, $tab),
            'totals' => ['audit' => AuditLog::count(), 'security' => SecurityLog::count()],
            'rows' => $this->query($request, $tab)->paginate((int) \App\Models\Setting::get('site.per_page', 25))->withQueryString(),
            'people' => User::where('kind', '!=', 'customer')->orderBy('name')->get(['id', 'name']),
            'areas' => collect(config('admin.areas'))->collapse(),
            'events' => self::EVENTS,
        ]);
    }

    public function export(Request $request)
    {
        $tab = $request->query('tab', 'audit') === 'security' ? 'security' : 'audit';
        Audit::record('Exported', 'system.logging', ($tab === 'audit' ? 'Audit' : 'Security').' log as CSV');
        $rows = $this->query($request, $tab)->limit(50000)->get();

        return response()->streamDownload(function () use ($rows, $tab) {
            $out = fopen('php://output', 'w');
            $cell = fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'".$v : $v;   // no formulas in Excel
            if ($tab === 'audit') {
                fputcsv($out, ['Time', 'Who', 'Action', 'Area', 'What', 'From']);
                foreach ($rows as $r) {
                    fputcsv($out, array_map($cell, [$r->created_at, $r->user_name, $r->action, $r->area, $r->subject, $r->ip]));
                }
            } else {
                fputcsv($out, ['Time', 'E-mail', 'Event', 'From', 'Browser']);
                foreach ($rows as $r) {
                    fputcsv($out, array_map($cell, [$r->created_at, $r->email, self::EVENTS[$r->event][0] ?? $r->event, $r->ip, $r->user_agent]));
                }
            }
            fclose($out);
        }, "hibra-{$tab}-log-".now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function sort(Request $request, string $tab): array
    {
        $keys = $tab === 'audit'
            ? ['created_at' => ['Time', 'date'], 'user_name' => ['Who', 'text'], 'action' => ['Action', 'text'], 'area' => ['Area', 'text'], 'subject' => ['What', 'text'], 'ip' => ['From', 'text']]
            : ['created_at' => ['Time', 'date'], 'email' => ['E-mail', 'text'], 'event' => ['Event', 'text'], 'ip' => ['From', 'text']];

        return Sorter::read($request, $keys, 'created_at', 'desc');
    }

    private function query(Request $request, string $tab)
    {
        $days = (int) $request->query('days', 7);
        $sort = $this->sort($request, $tab);
        $q = ($tab === 'audit' ? AuditLog::query() : SecurityLog::query())->orderBy($sort['key'], $sort['dir'])->orderBy('id', $sort['dir']);
        if ($days > 0) {
            $q->where('created_at', '>=', now()->subDays($days));
        }
        if ($who = $request->query('who')) {
            $q->where('user_id', $who);
        }
        if ($s = addcslashes(trim((string) $request->query('q')), '%_\\')) {
            $q->where(fn ($w) => $tab === 'audit'
                ? $w->where('subject', 'like', "%$s%")->orWhere('user_name', 'like', "%$s%")->orWhere('ip', 'like', "%$s%")
                : $w->where('email', 'like', "%$s%")->orWhere('ip', 'like', "%$s%"));
        }
        if ($tab === 'audit' && ($a = $request->query('area'))) {
            $q->where('area', $a);
        }
        if ($tab === 'security' && ($e = $request->query('event'))) {
            $q->where('event', $e);
        }

        return $q;
    }
}
