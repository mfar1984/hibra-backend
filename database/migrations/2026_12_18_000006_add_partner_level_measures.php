<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What partner levels are measured by, besides licences sold.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $t) {
            $t->unsignedSmallInteger('trained_staff')->default(0)->after('tier');
            $t->boolean('own_support')->default(false)->after('trained_staff');
            $t->timestamp('tier_changed_at')->nullable()->after('own_support');
        });
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['trained_staff', 'own_support', 'tier_changed_at']));
    }
};
