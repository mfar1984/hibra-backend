<?php

namespace App\Support;

use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// Registering without approval. The one thing checked is that the e-mail address is the
// person's own: a six-digit code goes to it, good for 15 minutes and five tries. The answer
// to whoever asks is the same whether the address has an account or not; what differs is
// only in the e-mail itself.
//
//	portal    a customer makes an account at portal.hibra.org
//	firewall  a firewall registers itself (System > Licence, or the setup wizard)
//	password  a partner or customer sets a new password
class Registrations
{
    public const MINUTES = 15;

    public const TRIES = 5;

    public static function open(): bool
    {
        return Setting::get('portal.register', 'on') === 'on';
    }

    // On the live server a code needs a mail server (System > Integration).
    public static function mailReady(): bool
    {
        return ! app()->environment('production') || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** Sends the code and returns the token that goes with it, or null when the e-mail could not be sent. */
    public static function start(string $purpose, string $email, array $data = [], ?string $uid = null): ?string
    {
        $email = mb_strtolower(trim($email));
        Registration::where('created_at', '<', now()->subDay())->delete();
        $user = User::where('email', $email)->first();
        $customer = $user && self::isCustomer($user);
        $fits = match ($purpose) {
            'portal' => ! $user,
            'firewall' => ! $user || $customer,
            'password' => $user && $user->isPortal() && $user->status === 'active',
        };
        $token = Str::random(48);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $row = Registration::create([
            'purpose' => $purpose, 'email' => $email, 'token_hash' => hash('sha256', $token),
            'code_hash' => $fits ? self::codeHash($token, $code) : null, 'uid' => $uid,
            'data' => $fits ? $data : null, 'ip' => request()?->ip(), 'expires_at' => now()->addMinutes(self::MINUTES),
        ]);
        if (! $fits && $purpose === 'password') {
            return $token; // no such account: no e-mail, and no code can be right
        }
        [$subject, $text] = $fits ? self::codeMail($purpose, $code) : self::otherMail($purpose, $customer);
        try {
            self::send($email, $subject, $text);
        } catch (\Throwable $e) {
            report($e);
            $row->delete();

            return null;
        }

        return $token;
    }

    /** The registration the code belongs to, used up; null when the code is wrong, old or tried too often. */
    public static function take(string $purpose, string $token, string $code, ?string $uid = null): ?Registration
    {
        $row = Registration::where('token_hash', hash('sha256', $token))->where('purpose', $purpose)->first();
        if (! $row || $row->used_at || $row->expires_at->isPast() || ($uid !== null && $row->uid !== $uid)) {
            return null;
        }
        // Counted before the code is looked at, so tries sent together count each.
        if (! Registration::whereKey($row->id)->where('tries', '<', self::TRIES)->increment('tries')) {
            return null;
        }
        $code = preg_replace('/\D/', '', $code);
        if (! $row->code_hash || ! hash_equals($row->code_hash, self::codeHash($token, $code))) {
            return null;
        }
        $data = $row->data;
        if (! Registration::whereKey($row->id)->whereNull('used_at')->update(['used_at' => now(), 'data' => null])) {
            return null;
        }
        $row->data = $data;

        return $row;
    }

    private static function isCustomer(User $u): bool
    {
        return $u->kind === 'customer' && $u->organisation_id && $u->status === 'active';
    }

    /**
     * The customer account of a registration whose code was right: the one the address has, or
     * a new one with its organisation. A new account from a firewall has no password anyone
     * knows; its owner sets one at the portal.
     *
     * @return array{0: ?User, 1: bool} the account (null: the address belongs to someone who is no customer) and whether it is new
     */
    public static function customer(Registration $row): array
    {
        if ($user = User::where('email', $row->email)->first()) {
            return [self::isCustomer($user) ? $user : null, false];
        }
        $d = $row->data ?? [];
        $org = Organisation::create([
            'name' => $d['organisation'], 'sector' => $d['sector'] ?? 'other', 'country' => $d['country'] ?? null,
            'email' => $row->email, 'phone' => $d['phone'] ?? null,
        ]);
        $user = User::create([
            'name' => $d['name'], 'email' => $row->email, 'password' => $d['password'] ?? Str::random(60),
            'kind' => 'customer', 'status' => 'active', 'organisation_id' => $org->id, 'organisation' => $org->name, 'phone' => $d['phone'] ?? null,
        ]);
        $user->forceFill(['email_verified_at' => now(), 'password_changed_at' => now()])->save();
        Audit::record('Registered', 'customers.organisations', $org->name.' registered '.($row->purpose === 'firewall' ? 'from a firewall' : 'in the portal'));

        return [$user, true];
    }

    // A key of the organisation's own, with no licence on it yet.
    public static function newKey(int $organisationId, string $note): Licence
    {
        return Licence::create([
            'key' => Licence::newKey(), 'organisation_id' => $organisationId, 'months' => 0,
            'status' => 'registered', 'registered_at' => now(), 'notes' => $note,
        ]);
    }

    public static function send(string $to, string $subject, string $text): void
    {
        Mail::raw($text, fn ($m) => $m->to($to)->subject($subject));
    }

    public static function portalUrl(): string
    {
        return rtrim(Setting::get('site.portal_url', 'https://portal.hibra.org'), '/');
    }

    private static function codeHash(string $token, string $code): string
    {
        return hash_hmac('sha256', $token.'|'.$code, (string) config('app.key'));
    }

    private static function codeMail(string $purpose, string $code): array
    {
        $what = match ($purpose) {
            'portal' => 'to finish making your HibraOS account',
            'firewall' => 'on your firewall to finish registering it',
            'password' => 'to set a new password for your HibraOS account',
        };

        return ['Your HibraOS code', "Type this code $what:\n\n    $code\n\nIt works for ".self::MINUTES." minutes. If you did not ask for it, do nothing: without the code nothing happens. Nobody from HibraOS will ever ask you for it."];
    }

    private static function otherMail(string $purpose, bool $customer): array
    {
        if ($purpose === 'portal' && $customer) {
            return ['You have a HibraOS account already', "Someone, probably you, tried to register with this e-mail address, but it has an account already.\n\nSign in: ".self::portalUrl()."/sign-in\nNo password yet, or lost it: ".self::portalUrl()."/password\n\nIf it was not you, do nothing."];
        }

        return ['This address cannot be used to register', "Someone, probably you, tried to register a HibraOS customer account or firewall with this e-mail address. The address is in use for another kind of account, or its account is closed.\n\nRegister with another address, or write to ".Setting::get('site.support_email', 'support@hibra.org').'.'];
    }
}
