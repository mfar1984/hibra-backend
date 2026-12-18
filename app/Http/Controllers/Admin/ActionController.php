<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Resources;
use App\Http\Controllers\Controller;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\MarketingAsset;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\PublicName;
use App\Models\Setting;
use App\Models\ThreatReport;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

// Buttons special to one page: suspend a licence, stretch a trial, approve a
// partner, send a name to Cloudflare, download a kit file, clear old data.
class ActionController extends Controller
{
    public function suspend(Request $request, Licence $licence)
    {
        $this->can($request, 'licences', 'E');
        $licence->status = $licence->status === 'suspended' ? ($licence->firewall ? 'active' : 'unused') : 'suspended';
        $licence->save();
        Audit::record($licence->status === 'suspended' ? 'Suspended' : 'Activated', 'firewalls.activations', 'Licence '.$licence->key);

        return back()->with('ok', 'Licence '.$licence->key.' is now '.($licence->status === 'suspended' ? 'suspended. The firewall keeps the network running; updates and support stop.' : $licence->status.'.'));
    }

    public function extend(Request $request, Firewall $firewall)
    {
        $this->can($request, 'trials', 'E');
        $data = $request->validate(['days' => 'required|integer|min:1|max:90']);
        $from = $firewall->trial_ends_at?->isFuture() ? $firewall->trial_ends_at : now();
        $firewall->trial_ends_at = $from->copy()->addDays((int) $data['days']);
        $firewall->save();
        Audit::record('Extended', 'firewalls.trials', 'Trial of '.ResourceController::label($firewall).' by '.$data['days'].' days, to '.$firewall->trial_ends_at->format('j M Y'));

        return back()->with('ok', 'The trial now ends on '.$firewall->trial_ends_at->format('j M Y').'.');
    }

    public function end(Request $request, Firewall $firewall)
    {
        $this->can($request, 'trials', 'E');
        $firewall->trial_ends_at = now();
        $firewall->save();
        Audit::record('Ended', 'firewalls.trials', 'Trial of '.ResourceController::label($firewall));

        return back()->with('ok', 'The trial has ended. The firewall keeps the network running.');
    }

    public function approve(Request $request, PartnerApplication $application)
    {
        $this->can($request, 'applications', 'E');
        abort_if($application->status !== 'new', 422, 'This application was already decided.');
        $partner = Partner::create([
            'name' => $application->company, 'contact_name' => $application->contact_name, 'email' => $application->email,
            'phone' => $application->phone, 'country' => $application->country, 'website' => $application->website,
            'state' => $application->state, 'city' => $application->city,
            'tier' => 'registered', 'status' => 'active', 'listed' => false,
        ]);
        $application->forceFill(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'partner_id' => $partner->id])->save();
        Audit::record('Approved', 'partners.applications', 'Partner application of '.$application->company);

        return back()->with('ok', $application->company.' is now a partner. Make them a Partner account under Account Management so they can sign in.');
    }

    public function reject(Request $request, PartnerApplication $application)
    {
        $this->can($request, 'applications', 'E');
        abort_if($application->status !== 'new', 422, 'This application was already decided.');
        $note = $request->validate(['note' => 'nullable|string|max:250'])['note'] ?? null;
        $application->forceFill(['status' => 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $note])->save();
        Audit::record('Turned down', 'partners.applications', 'Partner application of '.$application->company);

        return back()->with('ok', 'Turned down.');
    }

    public function download(Request $request, MarketingAsset $asset)
    {
        $this->can($request, 'kit', 'V');
        abort_unless($asset->file_path && Storage::disk('local')->exists($asset->file_path), 404);

        return Storage::disk('local')->download($asset->file_path, $asset->file_name);
    }

    public function prune(Request $request)
    {
        $this->can($request, 'threats', 'D');
        $days = (int) $request->validate(['days' => 'required|integer|min:7|max:3650'])['days'];
        $n = ThreatReport::where('last_seen', '<', now()->subDays($days))->delete();
        Audit::record('Deleted', 'threats.shared', $n.' threat reports older than '.$days.' days');

        return back()->with('ok', $n.' old '.($n === 1 ? 'report' : 'reports').' removed.');
    }

    // Create or update the A/AAAA record in Cloudflare. Only on the admin's press.
    public function sync(Request $request, PublicName $name)
    {
        $this->can($request, 'public-names', 'E');
        $zone = Setting::get('cloudflare.zone');
        $token = Setting::get('cloudflare.token');
        if (! $zone || ! $token) {
            return back()->with('err', 'Fill in the Cloudflare zone and token under System > Integration first.');
        }
        $fqdn = Resources::value($name, 'fqdn');
        $body = ['type' => str_contains($name->ip, ':') ? 'AAAA' : 'A', 'name' => $fqdn, 'content' => $name->ip, 'ttl' => 300, 'proxied' => $name->proxied];
        $base = 'https://api.cloudflare.com/client/v4/zones/'.rawurlencode($zone).'/dns_records';
        try {
            $res = $name->cf_record_id
                ? Http::timeout(15)->withToken($token)->put($base.'/'.rawurlencode($name->cf_record_id), $body)
                : Http::timeout(15)->withToken($token)->post($base, $body);
        } catch (\Throwable $e) {
            $name->forceFill(['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 250)])->save();

            return back()->with('err', 'Cloudflare could not be reached.');
        }
        if ($res->json('success')) {
            $name->forceFill(['status' => 'synced', 'cf_record_id' => $res->json('result.id'), 'synced_at' => now(), 'message' => null])->save();
            Audit::record('Sent', 'firewalls.names', $fqdn.' → '.$name->ip.' to Cloudflare');

            return back()->with('ok', $fqdn.' is in Cloudflare.');
        }
        $msg = mb_substr((string) ($res->json('errors.0.message') ?? 'HTTP '.$res->status()), 0, 250);
        $name->forceFill(['status' => 'failed', 'message' => $msg])->save();

        return back()->with('err', 'Cloudflare refused: '.$msg);
    }

    private function can(Request $request, string $slug, string $letter): void
    {
        abort_unless($request->user()->allows(Resources::get($slug)['area'], $letter), 403);
    }
}
