<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A firewall whose admin turned off the daily check for privacy: it said so in its last
// call, so the lists show it as private and not as quiet or gone.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewalls', fn (Blueprint $t) => $t->timestamp('private_since')->nullable());
    }

    public function down(): void
    {
        Schema::table('firewalls', fn (Blueprint $t) => $t->dropColumn('private_since'));
    }
};
