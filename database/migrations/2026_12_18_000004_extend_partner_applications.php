<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The fuller Partner Application on hibra.org.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_applications', function (Blueprint $t) {
            $t->string('registration', 80)->nullable()->after('company');
            $t->string('state', 80)->nullable()->after('country');
            $t->string('city', 80)->nullable()->after('state');
            $t->string('position', 80)->nullable()->after('contact_name');
            $t->string('staff', 10)->nullable()->after('website');
            $t->json('activities')->nullable()->after('staff');
            $t->json('sectors')->nullable()->after('activities');
            $t->string('ip', 45)->nullable()->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('partner_applications', function (Blueprint $t) {
            $t->dropColumn(['registration', 'state', 'city', 'position', 'staff', 'activities', 'sectors', 'ip']);
        });
    }
};
