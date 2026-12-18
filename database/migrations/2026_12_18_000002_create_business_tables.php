<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Firewalls and their licences, customers, partners, releases, the shared
// threat data and the published content.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tier', 20)->default('registered');
            $t->string('country', 80)->nullable();
            $t->string('state', 80)->nullable();
            $t->string('city', 80)->nullable();
            $t->text('address')->nullable();
            $t->string('contact_name')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('website')->nullable();
            $t->string('status', 20)->default('active');
            $t->boolean('listed')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('organisations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('sector', 20)->default('business');
            $t->string('registration', 80)->nullable();
            $t->string('country', 80)->nullable();
            $t->string('state', 80)->nullable();
            $t->text('address')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('email')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('role', 20)->default('officer');
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('licences', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->string('model', 60)->nullable();
            $t->unsignedSmallInteger('months')->default(12);
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('status', 20)->default('unused');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('firewalls', function (Blueprint $t) {
            $t->id();
            $t->string('uid', 80)->unique();
            $t->string('hostname')->nullable();
            $t->string('model', 60)->nullable();
            $t->string('version', 40)->nullable();
            $t->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('licence_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('trial_ends_at')->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->boolean('sharing')->default(false);
            $t->timestamp('sharing_since')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('activations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firewall_id')->nullable()->constrained()->nullOnDelete();
            $t->string('uid', 80)->nullable();
            $t->string('licence_key', 40)->nullable();
            $t->string('result', 20);
            $t->string('reason')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('public_names', function (Blueprint $t) {
            $t->id();
            $t->string('name', 63)->unique();
            $t->foreignId('firewall_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ip', 45);
            $t->boolean('proxied')->default(false);
            $t->string('cf_record_id', 64)->nullable();
            $t->string('status', 20)->default('pending');
            $t->string('message')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });

        Schema::create('releases', function (Blueprint $t) {
            $t->id();
            $t->string('version', 40);
            $t->string('channel', 20)->default('stable');
            $t->date('released_on')->nullable();
            $t->string('file_name')->nullable();
            $t->unsignedBigInteger('size_bytes')->nullable();
            $t->string('sha256', 64)->nullable();
            $t->string('url')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('published')->default(false);
            $t->timestamps();
        });

        Schema::create('downloads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('marketing_assets', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('category', 20)->default('brochure');
            $t->string('audience', 20)->default('all');
            $t->string('file_path')->nullable();
            $t->string('file_name')->nullable();
            $t->unsignedBigInteger('size_bytes')->nullable();
            $t->unsignedInteger('downloads')->default(0);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('partner_applications', function (Blueprint $t) {
            $t->id();
            $t->string('company');
            $t->string('contact_name');
            $t->string('email');
            $t->string('phone', 40)->nullable();
            $t->string('country', 80)->nullable();
            $t->string('website')->nullable();
            $t->text('message')->nullable();
            $t->string('status', 20)->default('new');
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('threat_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firewall_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20);
            $t->string('source_ip', 45);
            $t->string('country', 2)->nullable();
            $t->unsignedInteger('port')->nullable();
            $t->unsignedInteger('hits')->default(1);
            $t->timestamp('first_seen')->nullable();
            $t->timestamp('last_seen')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('advisories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('title');
            $t->string('severity', 10)->default('medium');
            $t->string('affected', 120)->nullable();
            $t->string('fixed_in', 40)->nullable();
            $t->text('summary')->nullable();
            $t->longText('body')->nullable();
            $t->string('status', 20)->default('draft');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });

        Schema::create('release_notes', function (Blueprint $t) {
            $t->id();
            $t->string('version', 40);
            $t->date('released_on')->nullable();
            $t->string('title');
            $t->longText('body')->nullable();
            $t->string('status', 20)->default('draft');
            $t->timestamps();
        });

        // The seeded roles get the new areas.
        $areas = ['firewalls.all', 'firewalls.activations', 'firewalls.trials', 'firewalls.names', 'customers.organisations', 'customers.contacts',
            'partners.partners', 'partners.applications', 'partners.kit', 'releases.iso', 'releases.downloads', 'threats.shared', 'threats.sources',
            'content.advisories', 'content.notes'];
        $grant = [
            'Administrator' => fn ($a) => 'VCED',
            'Support' => fn ($a) => in_array(explode('.', $a)[0], ['firewalls', 'customers'], true) ? 'VCE' : 'V',
            'Viewer' => fn ($a) => 'V',
        ];
        foreach ($grant as $role => $f) {
            $row = DB::table('roles')->where('name', $role)->first();
            if ($row) {
                $p = json_decode($row->permissions, true) ?: [];
                foreach ($areas as $a) {
                    $p[$a] ??= $f($a);
                }
                DB::table('roles')->where('id', $row->id)->update(['permissions' => json_encode($p)]);
            }
        }
    }

    public function down(): void
    {
        foreach (['release_notes', 'advisories', 'threat_reports', 'partner_applications', 'marketing_assets', 'downloads', 'releases', 'public_names', 'activations'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('firewalls', fn (Blueprint $t) => $t->dropConstrainedForeignId('licence_id'));
        Schema::dropIfExists('firewalls');
        Schema::dropIfExists('licences');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('partner_id');
            $t->dropConstrainedForeignId('organisation_id');
        });
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('organisations');
        Schema::dropIfExists('partners');
    }
};
