<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Our own plugins are in the list from the start, each with a price in coins, so a partner can
// turn one on without anybody having to fill the list in first. A price already set stays.
return new class extends Migration
{
    private const OWN = [
        'log-archive' => ['Log archive', 'Keeps every log for years on your own storage, locked so that only you can read it.'],
        'sentinel' => ['Microsoft Sentinel', 'Sends this firewall\'s logs to your Microsoft Sentinel workspace.'],
        'cloud-apps' => ['Cloud applications', 'Shows which cloud applications are used, by whom and how much, and stops the ones you do not allow.'],
        'vulnerabilities' => ['Vulnerabilities', 'Finds devices with known weaknesses and shields them until they are repaired.'],
        'attack-sim' => ['Attack simulation', 'Tests this firewall with safe pretend attacks and scores what was stopped.'],
        'cloud-posture' => ['Cloud posture', 'Reads the settings of your cloud accounts and lists what is open that should not be.'],
    ];

    // For one firewall for 12 months. Changed in the admin under Plugins.
    private const COINS = 1200;

    public function up(): void
    {
        foreach (self::OWN as $slug => [$name, $about]) {
            if (! DB::table('plugins')->where('slug', $slug)->exists()) {
                DB::table('plugins')->insert(['slug' => $slug, 'name' => $name, 'about' => $about, 'coins' => self::COINS, 'offered' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('plugins')->whereIn('slug', array_keys(self::OWN))->update(['offered' => true]);
        DB::table('plugins')->where('offered', true)->whereNull('coins')->update(['coins' => self::COINS]);
    }

    public function down(): void {}
};
