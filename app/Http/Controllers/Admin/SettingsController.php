<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAuth;
use App\Models\ApiKey;
use App\Models\Setting;
use App\Support\Audit;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

// System > General and System > Integration: tabbed forms of settings.
class SettingsController extends Controller
{
    public function show(Request $request, string $page)
    {
        $tabs = config("admin_settings.$page");
        $tab = $request->query('tab', array_key_first($tabs));
        abort_unless(isset($tabs[$tab]), 404);

        $values = [];
        foreach ($tabs[$tab]['fields'] as $key => $f) {
            if (isset($f['heading'])) {
                continue;
            }
            $values[$key] = ($f['type'] ?? '') === 'secret' ? '' : Setting::get($key, $f['default'] ?? '');
        }

        return view('admin.system.settings', [
            'page' => $page,
            'title' => $page === 'general' ? 'General' : 'Integration',
            'intro' => $page === 'general' ? 'The site and company details, sign-in rules and the API.' : 'Services the portal talks to.',
            'tabs' => $tabs,
            'tab' => $tab,
            'values' => $values,
            'saved' => collect($tabs[$tab]['fields'])->reject(fn ($f) => isset($f['heading']))->filter(fn ($f, $k) => ($f['type'] ?? '') === 'secret' && Setting::has($k))->keys()->all(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'keys' => $tab === 'api' && $request->user()->allows('system.integration', 'V') ? ApiKey::latest()->get() : null,
            'area' => "system.$page",
        ]);
    }

    public function update(Request $request, string $page)
    {
        $tabs = config("admin_settings.$page");
        $tab = $request->input('tab');
        abort_unless(isset($tabs[$tab]) && $tabs[$tab]['fields'], 404);

        $fields = array_filter($tabs[$tab]['fields'], fn ($f) => ! isset($f['heading']));
        $rules = [];
        foreach ($fields as $key => $f) {
            $name = str_replace('.', '__', $key);
            $rules[$name] = match ($f['type'] ?? 'text') {
                'email' => 'nullable|email|max:250',
                'url' => 'nullable|url|max:250',
                'number' => 'nullable|integer|min:'.($f['min'] ?? 0).'|max:'.($f['max'] ?? 999999),
                'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'select' => ['nullable', \Illuminate\Validation\Rule::in(array_map('strval', array_keys($f['options'])))],
                'timezone' => 'nullable|timezone:all',
                'textarea' => 'nullable|string|max:2000',
                default => 'nullable|string|max:250',
            };
        }
        $data = $request->validate($rules);

        if ($tab === 'security') {
            $this->guardOwnAddress($request, (string) ($data['security__admin_ips'] ?? ''));
        }
        if ($tab === 'api') {
            self::checkRanges((string) ($data['api__allow_ips'] ?? ''), 'api__allow_ips');
        }

        $changed = [];
        foreach ($fields as $key => $f) {
            $name = str_replace('.', '__', $key);
            $new = trim((string) ($data[$name] ?? ''));
            if (($f['type'] ?? '') === 'secret') {
                if ($request->boolean($name.'__clear')) {
                    Setting::put($key, null);
                    $changed[] = $f['label'].' (removed)';
                } elseif ($new !== '') {
                    Setting::put($key, $new);
                    $changed[] = $f['label'];
                }

                continue;
            }
            if ($new === '') {
                $new = (string) ($f['default'] ?? '');   // an emptied field goes back to its default
            }
            if ($new !== (string) Setting::get($key, $f['default'] ?? '')) {
                Setting::put($key, $new);
                $changed[] = $f['label'];
            }
        }

        if ($changed) {
            Audit::record('Changed', "system.$page", $tabs[$tab]['title'].': '.implode(', ', $changed));
        }

        return redirect()->route("admin.$page", ['tab' => $tab])->with('ok', $changed ? 'Saved.' : 'Nothing was changed.');
    }

    public function testMail(Request $request)
    {
        $to = $request->user()->email;
        try {
            Mail::raw('This is a test from the HibraOS portal. If you can read it, e-mail works.', fn ($m) => $m->to($to)->subject('HibraOS portal: test e-mail'));
        } catch (\Throwable $e) {
            return back()->with('err', 'The e-mail did not go: '.mb_substr($e->getMessage(), 0, 200));
        }
        Audit::record('Tested', 'system.integration', 'Test e-mail to '.$to);

        return back()->with('ok', 'A test e-mail was sent to '.$to.'.');
    }

    public function checkCloudflare()
    {
        $token = Setting::get('cloudflare.token');
        if (! $token) {
            return back()->with('err', 'Save an API token first.');
        }
        try {
            $r = Http::timeout(10)->withToken($token)->get('https://api.cloudflare.com/client/v4/user/tokens/verify');
        } catch (\Throwable $e) {
            return back()->with('err', 'Cloudflare could not be reached: '.mb_substr($e->getMessage(), 0, 150));
        }
        Audit::record('Tested', 'system.integration', 'Cloudflare token check: '.($r->json('success') ? 'valid' : 'refused'));

        return back()->with($r->json('success') ? 'ok' : 'err', $r->json('success') ? 'Cloudflare accepts the token.' : 'Cloudflare refused the token.');
    }

    public function createKey(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80']);
        [$key, $plain] = ApiKey::issue($data['name'], $request->user()->id);
        Audit::record('Created', 'system.integration', 'API key '.$key->name.' ('.$key->prefix.'…)');

        return redirect()->route('admin.general', ['tab' => 'api'])->with('newkey', $plain);
    }

    public function revokeKey(ApiKey $key)
    {
        if (! $key->revoked_at) {
            $key->forceFill(['revoked_at' => now()])->save();
            Audit::record('Revoked', 'system.integration', 'API key '.$key->name.' ('.$key->prefix.'…)');
        }

        return redirect()->route('admin.general', ['tab' => 'api'])->with('ok', 'The key no longer works.');
    }

    // Refuse an address list that would shut out the admin saving it.
    private function guardOwnAddress(Request $request, string $list): void
    {
        self::checkRanges($list, 'security__admin_ips');
        $old = Setting::get('security.admin_ips');
        Setting::put('security.admin_ips', $list);
        $ok = AdminAuth::addressAllowed($request->ip());
        Setting::put('security.admin_ips', $old);
        if (! $ok) {
            throw ValidationException::withMessages(['security__admin_ips' => 'Your own address ('.$request->ip().') is not in the list, so saving would lock you out.']);
        }
    }

    private static function checkRanges(string $list, string $field): void
    {
        foreach (array_filter(array_map('trim', preg_split('/[\r\n,]+/', $list))) as $entry) {
            [$ip, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $v6 = str_contains($ip, ':');
            if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > ($v6 ? 128 : 32)))) {
                throw ValidationException::withMessages([$field => '"'.$entry.'" is not an address or range.']);
            }
        }
    }
}
