<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Customers register themselves, in the portal or from the firewall: an e-mail with a code
// proves the address, and a key is made at once, with no approval. The key stays the
// firewall's; a licence bought later is added to it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $t) {
            $t->id();
            $t->string('purpose', 20); // portal, firewall, password
            $t->string('email')->index();
            $t->char('token_hash', 64)->unique();
            $t->char('code_hash', 64)->nullable(); // none: no code can be right
            $t->unsignedTinyInteger('tries')->default(0);
            $t->string('uid', 80)->nullable();
            $t->text('data')->nullable(); // encrypted, emptied once used
            $t->string('ip', 45)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::table('licences', function (Blueprint $t) {
            $t->timestamp('registered_at')->nullable();   // the key came from a registration
            $t->foreignId('attached_to_id')->nullable()->constrained('licences')->nullOnDelete(); // its time went to that key
        });
    }

    public function down(): void
    {
        Schema::table('licences', function (Blueprint $t) {
            $t->dropConstrainedForeignId('attached_to_id');
            $t->dropColumn('registered_at');
        });
        Schema::dropIfExists('registrations');
    }
};
