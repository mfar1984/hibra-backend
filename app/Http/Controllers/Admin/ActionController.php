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
use Illuminate\Support\Facades\Storage;

// Buttons special to one page: suspend a licence, stretch a trial, approve a
// partner, send a name to Cloudflare, download a kit file, clear old data.
class ActionController extends Controller
{
    public function suspend(Request $request, Licence $licence)
    {
        $this->can($request, 'licences', 'E');
        $licence->status = $licence->status === 'suspended' ? \App\Support\Licences::standing($licence) : 'suspended';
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
        Audit::record('Extended', 'firewalls.trials', 'Trial of '.ResourceController::label($firewall).' by '.$data['days'].' days, to '.$firewall->trial_ends_at->shownDate());

        return back()->with('ok', 'The trial now ends on '.$firewall->trial_ends_at->shownDate().'.');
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
            'activities' => $application->activities, 'sectors' => $application->sectors, 'logo_path' => $application->logo_path,
            'tier' => 'registered', 'status' => 'active', 'listed' => false,
        ]);
        $application->forceFill(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'partner_id' => $partner->id])->save();
        Audit::record('Approved', 'partners.applications', 'Partner application of '.$application->company);

        return back()->with('ok', $application->company.' is now a partner. Make them a Partner account under Account Management so they can sign in.');
    }

    // A partner logo, as a picture only: never run as a page.
    public static function png(?string $path)
    {
        abort_unless($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return response(\Illuminate\Support\Facades\Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'", 'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function logo(Request $request, Partner $partner, string $which)
    {
        $this->can($request, 'partners', 'V');

        return self::png($which === 'new' ? $partner->logo_new_path : $partner->logo_path);
    }

    public function appLogo(Request $request, PartnerApplication $application)
    {
        $this->can($request, 'applications', 'V');

        return self::png($application->logo_path);
    }

    // A new logo the partner sent from the portal goes into the Partner Locator.
    public function logoApprove(Request $request, Partner $partner)
    {
        $this->can($request, 'partners', 'E');
        abort_unless($partner->logo_new_path, 422, 'No new logo waits.');
        $partner->useLogo($partner->logo_new_path);
        $partner->logo_new_path = null;
        $partner->save();
        Audit::record('Approved', 'partners.partners', 'New logo of '.$partner->name);

        return back()->with('ok', 'The new logo of '.$partner->name.' shows in the Partner Locator within ten minutes.');
    }

    public function logoReject(Request $request, Partner $partner)
    {
        $this->can($request, 'partners', 'E');
        abort_unless($partner->logo_new_path, 422, 'No new logo waits.');
        \Illuminate\Support\Facades\Storage::disk('local')->delete($partner->logo_new_path);
        $partner->logo_new_path = null;
        $partner->save();
        Audit::record('Turned down', 'partners.partners', 'New logo of '.$partner->name);

        return back()->with('ok', 'The new logo was turned down; the old one stays.');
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
        if (! \App\Support\PublicNames::ready()) {
            return back()->with('err', 'Fill in the Cloudflare zone and token under System > Integration first.');
        }
        $err = \App\Support\PublicNames::send($name);

        return $err ? back()->with('err', $err) : back()->with('ok', \App\Support\PublicNames::fqdn($name).' is in Cloudflare.');
    }

    public function renew(Request $request, Licence $licence)
    {
        $this->can($request, 'licences', 'E');
        $months = (int) $request->validate(['months' => 'required|in:12,24,36'])['months'];
        abort_if((bool) $licence->attached_to_id, 422, 'Its time was added to another key. Renew that one.');
        \App\Support\Licences::renew($licence, $months);
        Audit::record('Renewed', 'firewalls.activations', 'Licence '.$licence->key.' by '.$months.' months; it '.\App\Support\Licences::endsText($licence));

        return back()->with('ok', 'Licence '.$licence->key.' renewed: it '.\App\Support\Licences::endsText($licence).'. The firewall sees it at its next daily check.');
    }

    // HibraOS itself turns a plugin on for longer; no partner's coins are taken.
    public function pluginGive(Request $request, \App\Models\PluginSubscription $subscription)
    {
        $this->can($request, 'subscriptions', 'E');
        $months = (int) $request->validate(['months' => 'required|in:1,12,24,36'])['months'];
        $s = \Illuminate\Support\Facades\DB::transaction(fn () => \App\Support\Plugins::extend($subscription->firewall, $subscription->plugin, $months));
        Audit::record('Turned on', 'plugins.subscriptions', $s->plugin->name.' on '.ResourceController::label($s->firewall).' by '.$months.' months, to '.$s->ends_on->shownDate().', without coins');

        return back()->with('ok', $s->plugin->name.' is on until '.$s->ends_on->shownDate().'. The firewall sees it at its next daily check.');
    }

    public function pluginEnd(Request $request, \App\Models\PluginSubscription $subscription)
    {
        $this->can($request, 'subscriptions', 'E');
        $subscription->update(['ends_on' => now()->subDay()->startOfDay()]);
        Audit::record('Ended', 'plugins.subscriptions', $subscription->plugin->name.' on '.ResourceController::label($subscription->firewall));

        return back()->with('ok', $subscription->plugin->name.' has ended. The firewall turns it off at its next daily check. To give coins back, add them under Coins.');
    }

    public function clearCopy(Request $request, Firewall $firewall)
    {
        $this->can($request, 'firewalls', 'E');
        $firewall->forceFill(['copy_suspected_at' => null, 'fingerprint' => $firewall->last_fingerprint ?? $firewall->fingerprint])->save();
        Audit::record('Cleared', 'firewalls.all', 'Possible copy of '.ResourceController::label($firewall).'; its current hardware is now the known one');

        return back()->with('ok', 'Cleared. The hardware it reports now is taken as its own.');
    }

    private function can(Request $request, string $slug, string $letter): void
    {
        abort_unless($request->user()->allows(Resources::get($slug)['area'], $letter), 403);
    }
}
