<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A firewall's hardware fingerprint (a hash of its board and network ports), a mark when the
// same firewall ID shows up on other hardware, its short public ID for {id}.fw.<domain>, and
// whether a public name was made for it automatically.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewalls', function (Blueprint $t) {
            $t->string('fingerprint', 64)->nullable()->index();
            $t->string('last_fingerprint', 64)->nullable();
            $t->timestamp('copy_suspected_at')->nullable();
            $t->string('public_id', 16)->nullable()->unique();
        });
        Schema::table('public_names', function (Blueprint $t) {
            $t->boolean('automatic')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('firewalls', function (Blueprint $t) {
            $t->dropIndex(['fingerprint']);
            $t->dropUnique(['public_id']);
            $t->dropColumn(['fingerprint', 'last_fingerprint', 'copy_suspected_at', 'public_id']);
        });
        Schema::table('public_names', fn (Blueprint $t) => $t->dropColumn('automatic'));
    }
};
