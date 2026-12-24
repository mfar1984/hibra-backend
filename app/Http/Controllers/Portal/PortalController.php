<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\CoinEntry;
use App\Models\Download;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\MarketingAsset;
use App\Models\Organisation;
use App\Models\Partner;
use App\Models\Plugin;
use App\Models\PluginSubscription;
use App\Models\Release;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\PartnerLevels;
use App\Support\Licences;
use App\Support\Plugins;
use App\Support\Policy;
use App\Support\Registrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

// The partner and customer portal. A partner sees its customers, their firewalls and the
// licences it sold, makes licence keys and downloads the Marketing Kit. A customer sees its
// own firewalls and licences. Both download HibraOS and change their password.
class PortalController extends Controller
{
    public const MONTHS = [12 => '1 year', 24 => '2 years', 36 => '3 years'];

    private function me()
    {
        return Auth::user();
    }

    private function partner()
    {
        return $this->me()->kind === 'partner' ? $this->me()->partner : null;
    }

    // The customers this account may see.
    private function orgIds(): array
    {
        $p = $this->partner();

        return $p ? Organisation::where('partner_id', $p->id)->pluck('id')->all() : [(int) $this->me()->organisation_id];
    }

    private function firewalls()
    {
        $p = $this->partner();

        return Firewall::with(['organisation', 'licence'])->where(function ($q) use ($p) {
            $q->whereIn('organisation_id', $this->orgIds());
            if ($p) {
                $q->orWhereHas('licence', fn ($l) => $l->where('partner_id', $p->id));
            }
        });
    }

    private function licences()
    {
        $p = $this->partner();

        return Licence::with(['organisation', 'firewall'])->where(fn ($q) => $p ? $q->where('partner_id', $p->id) : $q->whereIn('organisation_id', $this->orgIds()));
    }

    private function mustBePartner(): void
    {
        abort_unless($this->partner(), 404);
    }

    public function overview()
    {
        $p = $this->partner();
        $fw = $this->firewalls()->get();

        return view('portal.overview', [
            'partner' => $p,
            'customer' => $p ? null : $this->me()->customer,
            'customers' => $p ? count($this->orgIds()) : null,
            'online' => $fw->filter->online()->count(),
            'firewalls' => $fw->count(),
            'active' => $this->licences()->where('status', 'active')->count(),
            'unused' => $p ? $this->licences()->where('status', 'unused')->count() : null,
            'next' => $p ? null : $this->freeKeys()->orderBy('id')->value('key'),
            'ending' => $this->licences()->where('status', 'active')->whereBetween('ends_on', [now()->startOfDay(), now()->addDays(60)])->orderBy('ends_on')->get(),
            'sold' => $p ? PartnerLevels::licencesSold($p) : null,
            'earned' => $p ? PartnerLevels::earned($p) : null,
        ]);
    }

    public function customers()
    {
        $this->mustBePartner();

        return view('portal.customers', [
            'rows' => Organisation::where('partner_id', $this->partner()->id)->withCount('firewalls')->orderBy('name')->get(),
            'sectors' => \App\Admin\Resources::SECTORS,
        ]);
    }

    public function storeCustomer(Request $request)
    {
        $this->mustBePartner();
        $data = $request->validate([
            'name' => 'required|string|max:200',
            'sector' => ['required', Rule::in(array_keys(\App\Admin\Resources::SECTORS))],
            'country' => ['required', Rule::in(config('countries'))],
            'state' => 'nullable|string|max:80',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:40',
        ]);
        $org = Organisation::create($data + ['partner_id' => $this->partner()->id]);
        Audit::record('Added', 'portal.customers', 'Customer '.$org->name.' by partner '.$this->partner()->name);

        return redirect()->route('portal.customers')->with('ok', $org->name.' added.');
    }

    public function firewallsPage()
    {
        return view('portal.firewalls', ['rows' => $this->firewalls()->orderByDesc('last_seen_at')->get(), 'partner' => $this->partner()]);
    }

    public function licencesPage()
    {
        $p = $this->partner();

        return view('portal.licences', [
            'rows' => $this->licences()->orderByDesc('id')->paginate(25),
            'partner' => $p,
            'canMake' => $p && Setting::get('portal.make_keys', 'on') === 'on',
            'canRenew' => $p && Setting::get('portal.renew', 'on') === 'on',
            'customers' => $p ? Organisation::where('partner_id', $p->id)->orderBy('name')->pluck('name', 'id') : collect(),
            'months' => self::MONTHS,
            'own' => $p ? collect() : $this->licences()->whereNotNull('registered_at')->where('status', '!=', 'suspended')->orderBy('id')->get(),
            'keyRoom' => $p ? 0 : $this->keyRoom(),
            'batch' => Policy::int('portal.batch_max', 10),
            'room' => $p ? max(0, Policy::int('portal.unused_max', 20) - $this->licences()->where('status', 'unused')->count()) : 0,
        ]);
    }

    // A partner renews a licence it sold: the same key, a later end. Recorded in the audit log.
    public function renew(Request $request, Licence $licence)
    {
        $p = $this->partner();
        abort_unless($p && Setting::get('portal.renew', 'on') === 'on' && $licence->partner_id === $p->id, 404);
        abort_if((bool) $licence->attached_to_id, 404);
        abort_if($licence->status === 'suspended', 422, 'A suspended licence is renewed by the HibraOS team.');
        $months = (int) $request->validate(['months' => ['required', Rule::in(array_keys(self::MONTHS))]])['months'];
        \App\Support\Licences::renew($licence, $months);
        \App\Support\Audit::record('Renewed', 'firewalls.activations', 'Licence '.$licence->key.' by '.$months.' months in the portal by '.$p->name.'; it '.\App\Support\Licences::endsText($licence));

        return back()->with('ok', 'Renewed: '.$licence->key.' '.\App\Support\Licences::endsText($licence).'. The firewall sees it at its next daily check.');
    }

    // A partner makes licence keys for its own customers (or to give out later). Each key
    // counts towards the partner's level once a firewall activates it.
    public function makeKeys(Request $request)
    {
        $p = $this->partner();
        abort_unless($p && Setting::get('portal.make_keys', 'on') === 'on', 404);
        $data = $request->validate([
            'organisation_id' => ['nullable', Rule::in($this->orgIds())],
            'model' => 'nullable|string|max:60',
            'months' => ['required', Rule::in(array_keys(self::MONTHS))],
            'count' => 'required|integer|min:1|max:'.Policy::int('portal.batch_max', 10),
        ]);
        $room = Policy::int('portal.unused_max', 20) - $this->licences()->where('status', 'unused')->count();
        if ($data['count'] > $room) {
            return back()->withInput()->with('err', $room > 0
                ? "You may hold $room more unused ".($room === 1 ? 'key' : 'keys').'. Use some first, or ask the partner team for more.'
                : 'You hold as many unused keys as you may. Use some first, or ask the partner team for more.');
        }
        $made = [];
        for ($i = 0; $i < $data['count']; $i++) {
            $made[] = Licence::create([
                'key' => Licence::newKey(), 'partner_id' => $p->id, 'organisation_id' => $data['organisation_id'] ?? null,
                'model' => $data['model'] ?? null, 'months' => (int) $data['months'], 'status' => 'unused',
                'notes' => 'Made in the portal by '.$this->me()->name,
            ])->key;
        }
        Audit::record('Made', 'portal.licences', count($made).' licence '.(count($made) === 1 ? 'key' : 'keys').' by partner '.$p->name.': '.implode(', ', $made));

        return redirect()->route('portal.licences')->with('made', $made);
    }

    // A customer's own keys that no firewall uses yet.
    private function freeKeys()
    {
        return Licence::where('organisation_id', $this->me()->organisation_id)->whereNotNull('registered_at')->where('status', '!=', 'suspended')->whereDoesntHave('firewall');
    }

    private function keyRoom(): int
    {
        return Registrations::open() ? max(0, Policy::int('portal.customer_keys', 5) - $this->freeKeys()->count()) : 0;
    }

    // A customer takes a key for one more firewall. No approval: it starts with no licence.
    public function newKey()
    {
        abort_if($this->me()->kind !== 'customer', 404);
        if ($this->keyRoom() < 1) {
            return back()->with('err', 'You hold as many unused keys as you may. Enter one on a firewall first.');
        }
        $l = Registrations::newKey($this->me()->organisation_id, 'Made in the portal by '.$this->me()->name);
        Audit::record('Made', 'portal.licences', 'Key '.$l->key.' by customer '.$this->me()->customer->name);

        return redirect()->route('portal.licences')->with('made', [$l->key]);
    }

    // A customer adds a licence they bought to one of their own keys.
    public function addLicence(Request $request)
    {
        abort_if($this->me()->kind !== 'customer', 404);
        $data = $request->validate(['licence' => 'required|string|max:40', 'key' => 'required|integer']);

        return DB::transaction(function () use ($data) {
            $org = $this->me()->organisation_id;
            $to = Licence::where('organisation_id', $org)->whereNotNull('registered_at')->lockForUpdate()->findOrFail($data['key']);
            $from = Licence::where('key', strtoupper(trim($data['licence'])))->where(fn ($q) => $q->whereNull('organisation_id')->orWhere('organisation_id', $org))->lockForUpdate()->first();
            if (! $from || ! Licences::mayAttach($from, $to)) {
                return back()->withInput()->withErrors(['licence' => 'This is not a licence that can be added. Check it against the one you were given; a licence is used once.']);
            }
            Licences::attach($from, $to);
            Audit::record('Added', 'portal.licences', 'Licence '.$from->key.' to key '.$to->key.' by customer '.$this->me()->customer->name);

            return redirect()->route('portal.licences')->with('ok', 'Added: '.$to->key.' '.Licences::endsText($to).'. The firewall sees it at its next daily check, or when you press Check now on it.');
        });
    }

    // Plugins on the firewalls this account may see, and for a partner its coins. A customer is
    // shown no coins and no price.
    public function plugins()
    {
        $p = $this->partner();
        $fw = $this->firewalls()->orderBy('hostname')->get();

        return view('portal.plugins', [
            'partner' => $p,
            'rows' => PluginSubscription::with(['plugin', 'firewall.organisation'])->whereIn('firewall_id', $fw->pluck('id'))->orderBy('ends_on')->paginate(25),
            'firewalls' => $fw,
            'offered' => $p ? Plugin::where('offered', true)->whereNotNull('coins')->orderBy('name')->get() : collect(),
            'months' => self::MONTHS,
            'balance' => $p ? CoinEntry::balance($p) : 0,
            'entries' => $p ? CoinEntry::where('partner_id', $p->id)->orderByDesc('id')->limit(20)->get() : collect(),
            'once' => $p ? (string) \Illuminate\Support\Str::uuid() : null,
        ]);
    }

    public function turnOnPlugin(Request $request)
    {
        $this->mustBePartner();
        $data = $request->validate([
            'firewall_id' => 'required|integer', 'plugin_id' => 'required|integer|exists:plugins,id',
            'months' => ['required', Rule::in(array_keys(self::MONTHS))], 'once' => 'required|uuid',
        ]);
        $f = $this->firewalls()->findOrFail($data['firewall_id']);
        $plugin = Plugin::findOrFail($data['plugin_id']);
        // The same form sent twice (a double press, Back) takes the coins once.
        if (! \Illuminate\Support\Facades\Cache::add('plugin-once|'.$this->me()->id.'|'.$data['once'], 1, now()->addDay())) {
            return redirect()->route('portal.plugins')->with('warn', 'This was sent already. The list shows where it stands.');
        }
        try {
            $s = Plugins::buy($this->partner(), $f, $plugin, (int) $data['months'], $this->me()->id);
        } catch (\DomainException $e) {
            return redirect()->route('portal.plugins')->withInput()->with('err', $e->getMessage());
        }
        Audit::record('Turned on', 'portal.plugins', $plugin->name.' on '.($f->hostname ?: $f->uid).' to '.$s->ends_on->shownDate().' by partner '.$this->partner()->name);

        return redirect()->route('portal.plugins')->with('ok', $plugin->name.' is on for '.($f->hostname ?: $f->uid).' until '.$s->ends_on->shownDate().'. The firewall sees it at its next daily check, or at once when its admin presses Check for more under System > Plugins.');
    }

    public function kit()
    {
        $this->mustBePartner();
        $gold = PartnerLevels::rank($this->partner()->tier) >= PartnerLevels::rank('gold');

        return view('portal.kit', ['rows' => MarketingAsset::whereNotNull('file_path')
            ->when(! $gold, fn ($q) => $q->where('audience', 'all'))->orderBy('category')->orderBy('title')->get()]);
    }

    public function kitDownload(MarketingAsset $asset)
    {
        $this->mustBePartner();
        $gold = PartnerLevels::rank($this->partner()->tier) >= PartnerLevels::rank('gold');
        abort_unless(($asset->audience === 'all' || $gold) && $asset->file_path && Storage::disk('local')->exists($asset->file_path), 404);
        $asset->increment('downloads');

        return Storage::disk('local')->download($asset->file_path, $asset->file_name);
    }

    public function downloads()
    {
        return view('portal.downloads', ['rows' => Release::where('published', true)->orderByDesc('released_on')->orderByDesc('id')->get()]);
    }

    public function download(Request $request, Release $release)
    {
        abort_unless($release->published && $release->url, 404);
        Download::create(['release_id' => $release->id, 'user_id' => $this->me()->id, 'organisation_id' => $this->me()->organisation_id, 'ip' => $request->ip()]);

        return redirect()->away($release->url);
    }

    public function account()
    {
        return view('portal.account', ['me' => $this->me()]);
    }

    // A partner sends a new logo; it shows in the Partner Locator once the admin approves it.
    public function sendLogo(Request $request)
    {
        $this->mustBePartner();
        $request->validate(['logo' => ['required', ...Partner::LOGO_RULES]], ['logo.dimensions' => 'The logo must be at least 64 pixels wide and high.']);
        $p = $this->partner();
        if ($p->logo_new_path) {
            Storage::disk('local')->delete($p->logo_new_path);
        }
        $p->forceFill(['logo_new_path' => Partner::storeLogo($request->file('logo'))])->save();
        Audit::record('Sent', 'portal.account', 'New logo from partner '.$p->name);

        return back()->with('ok', 'Thank you. The new logo shows in the Partner Locator once the partner team approves it.');
    }

    public function showLogo(string $which)
    {
        $this->mustBePartner();
        $p = $this->partner();

        return \App\Http\Controllers\Admin\ActionController::png($which === 'new' ? $p->logo_new_path : $p->logo_path);
    }

    public function password(Request $request)
    {
        $me = $this->me();
        $data = $request->validate(['current' => 'required|string', 'password' => ['required', 'confirmed', Policy::password()]]);
        if (! Hash::check($data['current'], $me->password)) {
            return back()->withErrors(['current' => 'Your current password is wrong.']);
        }
        $me->forceFill(['password' => $data['password'], 'must_change_password' => false, 'password_changed_at' => now()])->save();
        Audit::security('password_changed', $me->email, $me->id);

        return redirect()->route('portal.overview')->with('ok', 'Your password is changed.');
    }
}
