<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Firewall;
use App\Models\Setting;
use App\Models\SiteLink;
use App\Support\LicenceSigner;
use Illuminate\Http\Request;

// /api/v1/links: a firewall that set up a VPN for another site leaves a sealed package, the
// other site's firewall takes it with the code its admin was given, answers with its own
// networks, and the first firewall reads that answer and removes the row. Both prove who they
// are with the licence answer this portal signed, and both must belong to one organisation.
// The packages are sealed with a key only the two firewalls have.
class SiteLinkController extends Controller
{
    protected function refuse(string $reason, string $message, int $code = 403)
    {
        return response()->json(['result' => 'refused', 'reason' => $reason, 'message' => $message], $code);
    }

    // The firewall that speaks, or the answer that refuses it.
    protected function speaker(Request $request): Firewall|\Illuminate\Http\JsonResponse
    {
        if (Setting::get('api.links', 'on') !== 'on') {
            return $this->refuse('closed', 'HibraOS joins no sites for now.', 503);
        }
        if (! LicenceSigner::ready()) {
            return $this->refuse('not_ready', 'HibraOS cannot join sites just now. Try again later.', 503);
        }
        $data = $request->validate([
            'uid' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'licence' => ['required', 'string', 'max:2000'],
            'signature' => ['required', 'string', 'max:200'],
        ]);
        $claims = LicenceSigner::verify($data['licence'], $data['signature']) ? json_decode($data['licence'], true) : null;
        $firewall = is_array($claims) && ($claims['uid'] ?? null) === $data['uid'] ? Firewall::where('uid', $data['uid'])->first() : null;
        if (! $firewall) {
            return $this->refuse('unknown', 'HibraOS does not know this firewall by its licence. Press Check now in System > Licence, then try again.');
        }
        if (! $firewall->organisation_id) {
            return $this->refuse('not_registered', 'Register this firewall first (System > Licence): sites are joined between firewalls of one account.');
        }
        SiteLink::where('expires_at', '<', now())->delete();

        return $firewall;
    }

    protected const ID = ['required', 'string', 'regex:/^[0-9a-f]{64}$/'];

    protected const PACKAGE = ['required', 'string', 'max:'.SiteLink::MAX_PACKAGE, 'regex:/^[A-Za-z0-9+\/=]+$/'];

    public function store(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['id' => self::ID, 'package' => self::PACKAGE, 'hours' => ['required', 'integer', 'min:1', 'max:72']]);
        if (SiteLink::where('firewall_id', $fw->id)->count() >= SiteLink::MAX_OPEN) {
            return $this->refuse('too_many', 'This firewall has '.SiteLink::MAX_OPEN.' codes that wait already. Forget some first.', 409);
        }
        if (SiteLink::where('lookup', $data['id'])->exists()) {
            return $this->refuse('exists', 'This code exists already. Make a new one.', 409);
        }
        $link = SiteLink::create(['lookup' => $data['id'], 'firewall_id' => $fw->id, 'organisation_id' => $fw->organisation_id,
            'package' => $data['package'], 'expires_at' => now()->addHours($data['hours'])]);

        return response()->json(['result' => 'kept', 'expires' => $link->expires_at->toIso8601String()]);
    }

    // The link a joining firewall names, or null: the same answer whatever is wrong with it,
    // so nobody learns which codes exist.
    private function forJoiner(Firewall $fw, string $id): ?SiteLink
    {
        $link = SiteLink::where('lookup', $id)->first();
        if (! $link || $link->organisation_id !== $fw->organisation_id || $link->firewall_id === $fw->id
            || ($link->taken_by_id && $link->taken_by_id !== $fw->id)) {
            return null;
        }

        return $link;
    }

    private function noCode()
    {
        return $this->refuse('no_code', 'This code is not known, was used by another firewall, is over, or is from another account. Ask the other site for a new one.', 404);
    }

    public function take(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['id' => self::ID]);
        $link = $this->forJoiner($fw, $data['id']);
        if (! $link) {
            return $this->noCode();
        }
        if (! $link->taken_by_id) {
            $link->update(['taken_by_id' => $fw->id, 'taken_at' => now()]);
        }

        return response()->json(['result' => 'given', 'package' => $link->package, 'expires' => $link->expires_at->toIso8601String()]);
    }

    public function answer(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['id' => self::ID, 'package' => self::PACKAGE]);
        $link = $this->forJoiner($fw, $data['id']);
        if (! $link || $link->taken_by_id !== $fw->id) {
            return $this->noCode();
        }
        $link->update(['answer' => $data['package'], 'answered_at' => now()]);

        return response()->json(['result' => 'kept']);
    }

    // The maker asks how its codes stand, and gets the answers that came.
    public function state(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.SiteLink::MAX_OPEN], 'ids.*' => self::ID]);
        $found = SiteLink::where('firewall_id', $fw->id)->whereIn('lookup', $data['ids'])->get()->keyBy('lookup');

        return response()->json(['result' => 'listed', 'links' => collect($data['ids'])->unique()->values()->map(function ($id) use ($found) {
            $l = $found->get($id);

            return $l ? ['id' => $id, 'state' => $l->state(), 'answer' => $l->answer, 'expires' => $l->expires_at->toIso8601String()]
                : ['id' => $id, 'state' => 'gone'];
        })]);
    }

    public function forget(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.SiteLink::MAX_OPEN], 'ids.*' => self::ID]);

        return response()->json(['result' => 'forgotten', 'count' => SiteLink::where('firewall_id', $fw->id)->whereIn('lookup', $data['ids'])->delete()]);
    }
}
