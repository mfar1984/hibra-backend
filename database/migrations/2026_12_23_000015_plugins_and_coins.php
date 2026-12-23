<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Plugins a firewall runs on a subscription. Each firewall tries a plugin once for 30 days;
// after that a partner turns it on with coins it bought from HibraOS, or HibraOS does. What a
// partner asks its customer for is between the two of them and is kept nowhere here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugins', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 40)->unique(); // the name the firewall knows it by
            $t->string('name', 80);
            $t->string('about', 250)->nullable();
            $t->unsignedInteger('coins')->nullable(); // for one firewall for 12 months; null: not set
            $t->boolean('offered')->default(false);
            $t->timestamps();
        });
        Schema::create('plugin_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $t->foreignId('plugin_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete(); // who turned it on last
            $t->boolean('trial')->default(true);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
            $t->unique(['firewall_id', 'plugin_id']);
        });
        // Every coin that came or went. A partner's balance is the sum; no line is ever changed.
        Schema::create('coin_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->integer('amount');
            $t->string('kind', 20); // bought, spent, corrected
            $t->string('reference', 200)->nullable();
            $t->foreignId('subscription_id')->nullable()->constrained('plugin_subscriptions')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        foreach ([
            ['log-archive', 'Log archive', 'Keeps the logs outside the firewall, on a schedule'],
            ['cloud-apps', 'Cloud applications', 'Which cloud applications are used, by whom, and which are allowed'],
            ['vulnerabilities', 'Vulnerabilities', 'Finds weak devices and stops attacks on them'],
            ['attack-simulation', 'Attack simulation', 'The firewall tests itself with safe pretend attacks'],
            ['log-centre', 'Log centre', 'Search in every log, and events of all protections joined'],
        ] as [$slug, $name, $about]) {
            DB::table('plugins')->insert(['slug' => $slug, 'name' => $name, 'about' => $about, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_entries');
        Schema::dropIfExists('plugin_subscriptions');
        Schema::dropIfExists('plugins');
    }
};
