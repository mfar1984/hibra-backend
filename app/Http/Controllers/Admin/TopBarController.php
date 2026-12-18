<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// The top bar's search box and the bell's "mark all read".
class TopBarController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }
        $like = '%'.addcslashes(mb_substr($q, 0, 80), '%_\\').'%';
        $me = $request->user();
        $groups = [];
        $add = function (string $title, string $area, $rows, callable $map) use (&$groups, $me) {
            if (! $me->allows($area, 'V')) {
                return;
            }
            $items = $rows()->map($map)->all();
            if ($items) {
                $groups[] = ['title' => $title, 'items' => $items];
            }
        };

        $add('Firewalls', 'firewalls.all', fn () => Firewall::where(fn ($w) => $w->where('uid', 'like', $like)->orWhere('hostname', 'like', $like)->orWhere('last_ip', 'like', $like))->limit(5)->get(),
            fn ($f) => ['text' => $f->hostname ?: $f->uid, 'note' => $f->uid, 'href' => route('admin.r.edit', ['firewalls', $f->id])]);
        $add('Licence keys', 'firewalls.activations', fn () => Licence::with('organisation')->where('key', 'like', $like)->limit(5)->get(),
            fn ($l) => ['text' => $l->key, 'note' => $l->organisation?->name, 'href' => route('admin.r.edit', ['licences', $l->id])]);
        $add('Organisations', 'customers.organisations', fn () => Organisation::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like))->limit(5)->get(),
            fn ($o) => ['text' => $o->name, 'note' => $o->state, 'href' => route('admin.r.edit', ['organisations', $o->id])]);
        $add('Partners', 'partners.partners', fn () => Partner::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like))->limit(5)->get(),
            fn ($p) => ['text' => $p->name, 'note' => $p->city, 'href' => route('admin.r.edit', ['partners', $p->id])]);
        if ($me->allows('system.accounts', 'E')) {
            $add('Accounts', 'system.accounts', fn () => User::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like))->limit(5)->get(),
                fn ($u) => ['text' => $u->name, 'note' => $u->email, 'href' => route('admin.accounts.edit', $u)]);
        }

        return response()->json(['groups' => $groups]);
    }

    public function seen(Request $request)
    {
        $request->user()->forceFill(['notifications_seen_at' => now()])->save();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
