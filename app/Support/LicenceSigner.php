<?php

namespace App\Support;

use RuntimeException;

// Signs what the portal tells a firewall about its licence, so the firewall can check the
// answer itself later, offline. Ed25519 through PHP's sodium. The secret key lives in
// storage/app/private/licence-signing.key (never in git); the firewall carries the public
// key. Make it once with: php artisan licence:keys
class LicenceSigner
{
    public static function path(): string
    {
        return storage_path('app/private/licence-signing.key');
    }

    public static function ready(): bool
    {
        return function_exists('sodium_crypto_sign_detached') && is_readable(self::path());
    }

    // A new key pair; refuses to replace one unless told to, since every firewall
    // activated so far trusts the old public key.
    public static function create(bool $replace = false): string
    {
        if (! function_exists('sodium_crypto_sign_keypair')) {
            throw new RuntimeException('PHP has no sodium extension. Turn it on in the PHP settings.');
        }
        if (is_file(self::path()) && ! $replace) {
            throw new RuntimeException('A signing key exists already. Replacing it breaks every firewall activated with it.');
        }
        @mkdir(dirname(self::path()), 0700, true);
        $pair = sodium_crypto_sign_keypair();
        file_put_contents(self::path(), base64_encode(sodium_crypto_sign_secretkey($pair)));
        @chmod(self::path(), 0600);

        return self::publicKey();
    }

    public static function publicKey(): ?string
    {
        if (! self::ready()) {
            return null;
        }

        return base64_encode(sodium_crypto_sign_publickey_from_secretkey(self::secret()));
    }

    // The answer as compact JSON with its signature beside it: the firewall checks the
    // signature over exactly the "licence" string it receives.
    public static function sign(array $claims): array
    {
        $body = json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return ['licence' => $body, 'signature' => base64_encode(sodium_crypto_sign_detached($body, self::secret()))];
    }

    // Whether this portal signed exactly that text: how a firewall shows the answer it was given.
    public static function verify(string $body, string $signature): bool
    {
        $sig = base64_decode($signature, true);
        if (! self::ready() || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($sig, $body, sodium_crypto_sign_publickey_from_secretkey(self::secret()));
    }

    private static function secret(): string
    {
        $raw = base64_decode(trim((string) file_get_contents(self::path())), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('The licence signing key is damaged.');
        }

        return $raw;
    }
}
