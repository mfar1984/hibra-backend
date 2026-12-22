<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Site meshes: every firewall of a mesh leaves one card here that says where it is reached and
// which networks it has, and reads the cards of the others to make a tunnel to each. The cards
// are sealed with a key that is part of the mesh's code, which only the admin and the
// firewalls have: this table never holds anything that can be read here. A card stays until
// its firewall leaves the mesh or another member removes it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesh_cards', function (Blueprint $t) {
            $t->id();
            // What the code works out to find the mesh: never the code itself.
            $t->char('mesh', 64)->index();
            $t->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $t->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $t->mediumText('card');
            // When this firewall last read the cards: the others show it as seen then.
            $t->timestamp('seen_at')->nullable();
            $t->timestamps();
            $t->unique(['mesh', 'firewall_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesh_cards');
    }
};
