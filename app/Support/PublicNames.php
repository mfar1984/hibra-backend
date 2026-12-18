<?php

namespace App\Support;

use App\Models\Firewall;
use App\Models\PublicName;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Public names {id}.fw.<domain> in Cloudflare. The admin makes and sends them by hand
// (Firewalls > Public names); a licensed firewall whose admin turned the name on gets one
// by itself at activation, kept pointing at the address the firewall calls from.
class PublicNames
{
    public static function domain(): string
    {
        return (string) Setting::get('cloudflare.domain', 'hibraos.com');
    }

    public static function fqdn(PublicName $n): string
    {
        return $n->name.'.fw.'.self::domain();
    }

    public static function ready(): bool
    {
        return Setting::get('cloudflare.zone') && Setting::get('cloudflare.token');
    }

    // The short public ID: eight letters and digits, never the firewall's licence ID.
    public static function publicId(Firewall $f): string
    {
        if (! $f->public_id) {
            do {
                $id = strtolower(Str::random(8));
            } while (! preg_match('/^[a-z][a-z0-9]{7}$/', $id) || Firewall::where('public_id', $id)->exists());
            $f->forceFill(['public_id' => $id])->save();
        }

        return $f->public_id;
    }

    // Makes or moves the automatic name of a firewall to $ip and sends it when it changed.
    public static function keep(Firewall $f, string $ip): PublicName
    {
        $name = PublicName::firstOrNew(['firewall_id' => $f->id, 'automatic' => true]);
        $name->name ??= self::publicId($f);
        if (! $name->exists || $name->ip !== $ip || $name->status !== 'synced') {
            $name->ip = $ip;
            $name->status = 'pending';
            $name->save();
            if (self::ready()) {
                self::send($name);
            }
        }

        return $name;
    }

    // Takes the automatic name away again, in Cloudflare too.
    public static function drop(Firewall $f): void
    {
        foreach (PublicName::where('firewall_id', $f->id)->where('automatic', true)->get() as $name) {
            if ($name->cf_record_id && self::ready()) {
                try {
                    self::client()->delete(self::base().'/'.rawurlencode($name->cf_record_id));
                } catch (\Throwable) {
                    // The record stays in Cloudflare; the admin can remove it there.
                }
            }
            $name->delete();
            Audit::record('Removed', 'firewalls.names', self::fqdn($name).' (turned off on the firewall)');
        }
    }

    /** Sends one name to Cloudflare; returns null when it worked, else why not. */
    public static function send(PublicName $name): ?string
    {
        $fqdn = self::fqdn($name);
        $body = ['type' => str_contains($name->ip, ':') ? 'AAAA' : 'A', 'name' => $fqdn, 'content' => $name->ip, 'ttl' => 300, 'proxied' => (bool) $name->proxied];
        try {
            $res = $name->cf_record_id
                ? self::client()->put(self::base().'/'.rawurlencode($name->cf_record_id), $body)
                : self::client()->post(self::base(), $body);
        } catch (\Throwable $e) {
            $name->forceFill(['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 250)])->save();

            return 'Cloudflare could not be reached.';
        }
        if ($res->json('success')) {
            $name->forceFill(['status' => 'synced', 'cf_record_id' => $res->json('result.id'), 'synced_at' => now(), 'message' => null])->save();
            Audit::record('Sent', 'firewalls.names', $fqdn.' → '.$name->ip.' to Cloudflare');

            return null;
        }
        $msg = mb_substr((string) ($res->json('errors.0.message') ?? 'HTTP '.$res->status()), 0, 250);
        $name->forceFill(['status' => 'failed', 'message' => $msg])->save();

        return 'Cloudflare refused: '.$msg;
    }

    private static function base(): string
    {
        return 'https://api.cloudflare.com/client/v4/zones/'.rawurlencode((string) Setting::get('cloudflare.zone')).'/dns_records';
    }

    private static function client()
    {
        return Http::timeout(10)->withToken((string) Setting::get('cloudflare.token'));
    }
}
