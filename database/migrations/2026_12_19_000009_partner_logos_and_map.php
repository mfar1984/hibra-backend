<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The Partner Locator on hibra.org: each partner's logo (a new one waits for the admin),
// what it does and for whom, and its spot on the map.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $t) {
            $t->string('logo_path')->nullable()->after('website');
            $t->string('logo_new_path')->nullable()->after('logo_path');
            $t->json('activities')->nullable()->after('logo_new_path');
            $t->json('sectors')->nullable()->after('activities');
            $t->decimal('lat', 9, 6)->nullable()->after('country');
            $t->decimal('lon', 9, 6)->nullable()->after('lat');
        });
        Schema::table('partner_applications', function (Blueprint $t) {
            $t->string('logo_path')->nullable()->after('website');
        });
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['logo_path', 'logo_new_path', 'activities', 'sectors', 'lat', 'lon']));
        Schema::table('partner_applications', fn (Blueprint $t) => $t->dropColumn('logo_path'));
    }
};
