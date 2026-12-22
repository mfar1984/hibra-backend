<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The country the reporting firewall is in, for the threat map: nothing finer is kept.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('threat_reports', function (Blueprint $t) {
            $t->string('target_country', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('threat_reports', function (Blueprint $t) {
            $t->dropColumn('target_country');
        });
    }
};
