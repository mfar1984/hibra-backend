<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The tables behind the admin: roles, settings, the two logs, the firewall
// API keys, and what an account needs beyond Laravel's own users table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->boolean('locked')->default(false);   // Super Admin: can always do everything
            $table->json('permissions');                  // {"system.roles": "VCED", ...}
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('kind', 20)->default('customer')->index()->after('email'); // administrator, staff, partner, customer
            $table->foreignId('role_id')->nullable()->after('kind')->constrained('roles')->nullOnDelete();
            $table->string('status', 20)->default('active')->after('role_id');       // active, suspended
            $table->string('phone', 40)->nullable();
            $table->string('organisation')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();          // stops a code being used twice
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('user_name');
            $table->string('action', 40);
            $table->string('area', 60)->index();
            $table->string('subject');
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('security_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('email')->nullable();
            $table->string('event', 40)->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('prefix', 16);
            $table->string('hash', 64)->unique();
            $table->foreignId('created_by')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        $now = now();
        $all = 'VCED';
        DB::table('roles')->insert([
            ['name' => 'Super Admin', 'description' => 'Everything, always', 'locked' => true, 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Administrator', 'description' => 'Runs the site', 'locked' => false, 'permissions' => json_encode([
                'system.general' => $all, 'system.integration' => $all, 'system.accounts' => $all, 'system.roles' => 'V', 'system.logging' => 'V',
            ]), 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Support', 'description' => 'Helps customers and partners', 'locked' => false, 'permissions' => json_encode([
                'system.accounts' => 'V',
            ]), 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Viewer', 'description' => 'Can look, cannot change', 'locked' => false, 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
        Schema::dropIfExists('security_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn(['kind', 'status', 'phone', 'organisation', 'two_factor_secret', 'two_factor_confirmed_at',
                'two_factor_last_step', 'must_change_password', 'last_login_at', 'last_login_ip']);
        });
        Schema::dropIfExists('roles');
    }
};
