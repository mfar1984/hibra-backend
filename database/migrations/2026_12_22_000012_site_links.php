<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Site links: one firewall sets up a VPN for another site and leaves here, for a day, what the
// other firewall needs to join it. The package is sealed on the firewall that made it, and its
// key is part of the code the admin carries to the other site: this table never holds anything
// that can be read here. A row is for one joining firewall, and goes when the link is complete,
// when its maker forgets it, or when its time is over.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_links', function (Blueprint $t) {
            $t->id();
            // What the code works out to find the package: never the code itself.
            $t->char('lookup', 64)->unique();
            $t->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $t->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $t->mediumText('package');
            $t->foreignId('taken_by_id')->nullable()->constrained('firewalls')->nullOnDelete();
            $t->timestamp('taken_at')->nullable();
            // What the joining firewall tells the maker, sealed with the same key.
            $t->mediumText('answer')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_links');
    }
};
