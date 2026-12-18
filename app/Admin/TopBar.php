<?php

namespace App\Admin;

use App\Models\Activation;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\PartnerApplication;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// What the admin's top bar shows: the greeting, live counts and the bell.
// Each piece only appears for people whose role may view that page.
class TopBar
{
    public static function greeting(): string
    {
        $h = (int) now()->format('G');

        return $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
    }

    /** @return array<int, array{n:int, text:string, href:string, dot:string}> */
    public static function counts(User $me): array
    {
        $out = [];
        if ($me->allows('firewalls.all', 'V')) {
            $n = Firewall::where('last_seen_at', '>=', now()->subMinutes(15))->count();
            $out[] = ['n' => $n, 'text' => $n === 1 ? 'firewall online' : 'firewalls online', 'href' => route('admin.r.index', ['firewalls', 'state' => 'online']), 'dot' => 'g'];
        }
        if ($me->allows('firewalls.all', 'V') && ($n = Firewall::whereNotNull('copy_suspected_at')->count()) > 0) {
            $out[] = ['n' => $n, 'text' => $n === 1 ? 'firewall may be copied' : 'firewalls may be copied', 'href' => route('admin.r.index', ['firewalls', 'state' => 'copy']), 'dot' => 'r'];
        }
        if ($me->allows('firewalls.trials', 'V')) {
            $n = self::trialsEnding()->count();
            $out[] = ['n' => $n, 'text' => $n === 1 ? 'trial ends this week' : 'trials end this week', 'href' => route('admin.r.index', 'trials'), 'dot' => 'y'];
        }
        if ($me->allows('partners.applications', 'V')) {
            $n = PartnerApplication::where('status', 'new')->count();
            $out[] = ['n' => $n, 'text' => $n === 1 ? 'application waiting' : 'applications waiting', 'href' => route('admin.r.index', ['applications', 'status' => 'new']), 'dot' => 'b'];
        }

        return $out;
    }

    /**
     * Notices worked out from the data itself, newest first.
     *
     * @return Collection<int, array{at:Carbon, text:string, where:string, href:string, kind:string, icon:string}>
     */
    public static function notices(User $me): Collection
    {
        $n = collect();
        if ($me->allows('partners.applications', 'V')) {
            foreach (PartnerApplication::where('status', 'new')->latest()->limit(5)->get() as $a) {
                $n->push(['at' => $a->created_at, 'text' => 'New partner application from '.$a->company, 'where' => 'Partners', 'href' => route('admin.r.index', ['applications', 'status' => 'new']), 'kind' => 'blue', 'icon' => 'hand']);
            }
        }
        if ($me->allows('partners.levels', 'V')) {
            $moves = \App\Support\PartnerLevels::changes();
            if ($moves->isNotEmpty()) {
                $n->push(['at' => now()->startOfDay(), 'text' => $moves->count().' '.($moves->count() === 1 ? 'partner has' : 'partners have').' earned a different level', 'where' => 'Partners', 'href' => route('admin.levels'), 'kind' => 'blue', 'icon' => 'hand']);
            }
        }
        if ($me->allows('firewalls.trials', 'V')) {
            foreach (self::trialsEnding()->orderBy('trial_ends_at')->limit(5)->get() as $f) {
                $n->push(['at' => $f->trial_ends_at->copy()->subDays(7), 'text' => 'Trial for '.($f->hostname ?: $f->uid).' ends '.$f->trial_ends_at->diffForHumans(), 'where' => 'Firewalls', 'href' => route('admin.r.index', 'trials'), 'kind' => 'warn', 'icon' => 'clock']);
            }
        }
        if ($me->allows('firewalls.activations', 'V')) {
            foreach (Licence::where('status', 'active')->whereBetween('ends_on', [today(), today()->addDays(30)])->orderBy('ends_on')->limit(5)->get() as $l) {
                $n->push(['at' => $l->ends_on->copy()->subDays(30), 'text' => 'Licence '.$l->key.' ends on '.$l->ends_on->shownDate(), 'where' => 'Activations', 'href' => route('admin.r.index', 'licences'), 'kind' => 'warn', 'icon' => 'key']);
            }
            foreach (Activation::where('result', 'activated')->where('created_at', '>=', now()->subDays(7))->latest('created_at')->limit(5)->get() as $a) {
                $n->push(['at' => $a->created_at, 'text' => ($a->uid ?: 'A firewall').' activated', 'where' => 'Activations', 'href' => route('admin.r.index', 'activations'), 'kind' => 'ok', 'icon' => 'shield']);
            }
        }
        if ($me->allows('system.logging', 'V')) {
            $bad = SecurityLog::whereIn('event', ['sign_in_failed', 'code_failed', 'locked'])->where('created_at', '>=', now()->subDay())
                ->selectRaw('email, ip, count(*) as n, max(created_at) as last')->groupBy('email', 'ip')->havingRaw('count(*) >= 3')->orderByDesc('last')->limit(5)->get();
            foreach ($bad as $b) {
                $n->push(['at' => Carbon::parse($b->last), 'text' => $b->n.' failed sign-ins for '.($b->email ?: 'an unknown address').' from '.$b->ip, 'where' => 'Security Log', 'href' => route('admin.logs', ['tab' => 'security']), 'kind' => 'bad', 'icon' => 'alert']);
            }
        }

        return $n->sortByDesc('at')->values()->take(12)
            ->map(fn ($x) => $x + ['unread' => ! $me->notifications_seen_at || $x['at']->gt($me->notifications_seen_at)]);
    }

    private static function trialsEnding()
    {
        return Firewall::whereNull('licence_id')->whereBetween('trial_ends_at', [now(), now()->addDays(7)]);
    }
}
