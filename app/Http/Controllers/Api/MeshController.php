<?php

namespace App\Http\Controllers\Api;

use App\Models\Firewall;
use App\Models\MeshCard;
use Illuminate\Http\Request;

// /api/v1/links/mesh: the firewalls of one site mesh leave a sealed card each and read the
// cards of the others. They prove who they are as for site links, and all belong to one
// organisation: the first card decides which. A mesh of another organisation answers as a
// mesh that does not exist.
class MeshController extends SiteLinkController
{
    private const CARD = ['required', 'string', 'max:'.MeshCard::MAX_CARD, 'regex:/^[A-Za-z0-9+\/=]+$/'];

    private function noMesh()
    {
        return $this->refuse('no_mesh', 'This mesh is not known, or is from another account. Check the code with the site that made it.', 404);
    }

    // Whether the mesh has cards of another organisation.
    private function foreign(Firewall $fw, string $mesh): bool
    {
        return MeshCard::where('mesh', $mesh)->where('organisation_id', '!=', $fw->organisation_id)->exists();
    }

    private function cards(Firewall $fw, string $mesh)
    {
        return MeshCard::with('firewall')->where('mesh', $mesh)->where('organisation_id', $fw->organisation_id)->orderBy('id')->get()
            ->map(fn (MeshCard $c) => ['uid' => $c->firewall->uid, 'card' => $c->card, 'mine' => $c->firewall_id === $fw->id,
                'seen' => $c->seen_at?->toIso8601String(), 'changed' => $c->updated_at->toIso8601String()])->values();
    }

    // Leaves or replaces this firewall's card, and answers with every card of the mesh.
    public function card(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['mesh' => self::ID, 'card' => self::CARD]);
        if ($this->foreign($fw, $data['mesh'])) {
            return $this->noMesh();
        }
        $mine = MeshCard::where('mesh', $data['mesh'])->where('firewall_id', $fw->id)->first();
        if (! $mine) {
            if (MeshCard::where('mesh', $data['mesh'])->count() >= MeshCard::MAX_SITES) {
                return $this->refuse('full', 'This mesh has '.MeshCard::MAX_SITES.' sites already.', 409);
            }
            if (MeshCard::where('firewall_id', $fw->id)->count() >= MeshCard::MAX_MESHES) {
                return $this->refuse('too_many', 'This firewall is in '.MeshCard::MAX_MESHES.' meshes already. Leave one first.', 409);
            }
            $mine = new MeshCard(['mesh' => $data['mesh'], 'firewall_id' => $fw->id, 'organisation_id' => $fw->organisation_id]);
        }
        $mine->fill(['card' => $data['card'], 'seen_at' => now()])->save();

        return response()->json(['result' => 'kept', 'cards' => $this->cards($fw, $data['mesh'])]);
    }

    // Every card of the mesh, for a firewall of the same organisation. A firewall that has a
    // card is marked as seen now.
    public function cardsOf(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['mesh' => self::ID]);
        $cards = $this->cards($fw, $data['mesh']);
        if ($cards->isEmpty()) {
            return $this->noMesh();
        }
        MeshCard::where('mesh', $data['mesh'])->where('firewall_id', $fw->id)->update(['seen_at' => now()]);

        return response()->json(['result' => 'listed', 'cards' => $cards]);
    }

    // Removes this firewall's card, or the card of another site of the mesh when a member
    // names it: a site that is gone cannot leave by itself.
    public function leave(Request $request)
    {
        $fw = $this->speaker($request);
        if (! $fw instanceof Firewall) {
            return $fw;
        }
        $data = $request->validate(['mesh' => self::ID, 'site' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/']]);
        $own = MeshCard::where('mesh', $data['mesh'])->where('firewall_id', $fw->id);
        $who = $fw->id;
        if (($data['site'] ?? '') !== '' && $data['site'] !== $fw->uid) {
            if (! $own->exists()) {
                return $this->noMesh();
            }
            $who = Firewall::where('uid', $data['site'])->where('organisation_id', $fw->organisation_id)->value('id');
        }

        return response()->json(['result' => 'left', 'count' => $who ? MeshCard::where('mesh', $data['mesh'])->where('firewall_id', $who)->delete() : 0]);
    }
}
