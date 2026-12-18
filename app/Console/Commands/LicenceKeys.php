<?php

namespace App\Console\Commands;

use App\Support\LicenceSigner;
use Illuminate\Console\Command;

// php artisan licence:keys — makes the key that signs licence answers, once, and
// prints the public key the firewalls are built with.
class LicenceKeys extends Command
{
    protected $signature = 'licence:keys {--replace : Make a new key even though one exists (old firewalls stop trusting answers)}';

    protected $description = 'Make the licence signing key and show its public key';

    public function handle(): int
    {
        if (LicenceSigner::ready() && ! $this->option('replace')) {
            $this->info('The signing key exists. Public key for the firewalls:');
            $this->line(LicenceSigner::publicKey());

            return self::SUCCESS;
        }
        try {
            $public = LicenceSigner::create((bool) $this->option('replace'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Made '.LicenceSigner::path().'. Keep a copy somewhere safe. Public key for the firewalls:');
        $this->line($public);

        return self::SUCCESS;
    }
}
