<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PartnerApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// hibra.org sends each Partner Application here; it shows under Partners > Applications.
class PartnerApplicationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        if (\App\Models\Setting::get('api.applications', 'on') === 'off') {
            return response()->json(['error' => 'Partner applications are not being accepted.'], 403);
        }
        $d = $request->validate([
            'company' => 'required|string|max:160',
            'registration' => 'nullable|string|max:80',
            'country' => ['required', Rule::in(config('countries'))],
            'state' => 'nullable|string|max:80',
            'city' => 'nullable|string|max:80',
            'website' => 'nullable|url:http,https|max:200',
            'staff' => ['nullable', Rule::in(array_keys(config('partners.staff')))],
            'contact_name' => 'required|string|max:120',
            'position' => 'nullable|string|max:80',
            'email' => 'required|email:rfc|max:160',
            'phone' => 'required|string|max:40|regex:/^[0-9 +()\-]{6,}$/',
            'activities' => 'required|array|min:1',
            'activities.*' => Rule::in(array_keys(config('partners.activities'))),
            'sectors' => 'nullable|array',
            'sectors.*' => Rule::in(array_keys(config('partners.sectors'))),
            'message' => 'nullable|string|max:2000',
            'ip' => 'nullable|ip',
            'logo' => ['nullable', ...\App\Models\Partner::LOGO_RULES],
        ]);
        unset($d['logo']);

        // The same company sending twice in a day is kept once.
        $same = PartnerApplication::where('email', $d['email'])->where('status', 'new')->where('created_at', '>=', now()->subDay())->first();
        if ($same) {
            return response()->json(['id' => $same->id, 'duplicate' => true]);
        }

        $logo = $request->file('logo');
        $a = PartnerApplication::create($d + ['status' => 'new', 'logo_path' => $logo ? \App\Models\Partner::storeLogo($logo) : null]);
        AuditLog::create(['user_id' => null, 'user_name' => 'hibra.org', 'action' => 'Received', 'area' => 'partners.applications',
            'subject' => 'Partner application from '.$a->company, 'ip' => $request->ip()]);

        // System > General > Partner e-mail hears of it; a mail fault does not lose the application.
        if (($to = \App\Models\Setting::get('site.partner_email', 'partner@hibra.org')) && config('mail.default') !== 'log') {
            rescue(fn () => \Illuminate\Support\Facades\Mail::raw(
                "A new partner application came from hibra.org.\n\nCompany: {$a->company}\nPerson: {$a->contact_name}\nE-mail: {$a->email}\nPhone: {$a->phone}\n\nOpen Partners > Applications in the admin to approve or turn it down.",
                fn ($m) => $m->to($to)->replyTo($a->email, $a->contact_name)->subject('Partner application: '.$a->company)
            ), null, false);
        }

        return response()->json(['id' => $a->id], 201);
    }
}
