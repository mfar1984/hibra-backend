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
//	letter    a firewall registered with an e-mail address alone, or by phone: it runs its trial at
//	          once, and a letter with a link asks the owner to confirm the address
class Registrations
{
    public const MINUTES = 15;

    public const TRIES = 5;

    public const LETTER_DAYS = 14;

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
        self::tidy();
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

    private static function tidy(): void
    {
        Registration::where('expires_at', '<', now()->subDay())->delete();
    }

    /** Sends the letter that confirms a firewall's owner. False when it could not be sent. */
    public static function letter(string $email, string $organisation, string $uid, ?string $hostname = null): bool
    {
        if (! self::mailReady()) {
            return false;
        }
        $email = mb_strtolower(trim($email));
        self::tidy();
        $user = User::where('email', $email)->first();
        $customer = $user && self::isCustomer($user);
        $fits = ! $user || $customer;
        $token = Str::random(48);
        // One letter waits for each firewall: the newest.
        Registration::where('purpose', 'letter')->where('uid', $uid)->whereNull('used_at')->delete();
        $row = $fits ? Registration::create(['purpose' => 'letter', 'email' => $email, 'token_hash' => hash('sha256', $token), 'uid' => $uid,
            'data' => ['name' => $organisation, 'organisation' => $organisation], 'ip' => request()?->ip(), 'expires_at' => now()->addDays(self::LETTER_DAYS)]) : null;
        [$subject, $text] = $fits
            ? ['Confirm your HibraOS firewall', 'The firewall '.($hostname ?: $uid)." was registered with this e-mail address. It works already.\n\nOpen this to confirm that the address is yours, and the firewall is kept in your account:\n\n    ".self::portalUrl().'/confirm-firewall/'.$token."\n\nThe link works for ".self::LETTER_DAYS.' days. If this was not you, do nothing: the firewall is then in no account.']
            : self::otherMail('firewall', false);
        try {
            self::send($email, $subject, $text);
        } catch (\Throwable $e) {
            report($e);
            $row?->delete();

            return false;
        }

        return true;
    }

    /** The letter a link belongs to while it can be used, or null. */
    public static function letterOf(string $token): ?Registration
    {
        return Registration::where('token_hash', hash('sha256', $token))->where('purpose', 'letter')->whereNull('used_at')->where('expires_at', '>', now())->first();
    }

    /** Uses a letter up: true for the one who was first. */
    public static function useLetter(Registration $row): bool
    {
        return (bool) Registration::whereKey($row->id)->whereNull('used_at')->update(['used_at' => now(), 'data' => null]);
    }

    /** The key a firewall runs on in an organisation: the one it has, the one the same machine had
     * before a fresh install, or a new one. Null when it is another organisation's. */
    public static function keyFor(string $uid, ?string $fingerprint, int $org): ?Licence
    {
        $here = \App\Models\Firewall::with('licence')->where('uid', $uid)->first();
        if ($l = $here?->licence) {
            if ($l->organisation_id === null) {
                $l->update(['organisation_id' => $org]); // a key given out with no name on it yet
            }

            return $l->organisation_id === $org ? $l : null;
        }
        if ($fingerprint) {
            $before = \App\Models\Firewall::with('licence')->where('fingerprint', $fingerprint)->whereHas('licence', fn ($q) => $q->where('organisation_id', $org))->latest('last_seen_at')->first();
            if ($before) {
                return $before->licence;
            }
        }

        return self::newKey($org, 'Registered from a firewall');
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
