<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Patterns from the field: what an admin's own WAF rule looks for, sent by a firewall whose
// admin chose to (System > Licence > Privacy on the firewall). The team studies them and puts
// the good ones into the rule pack every firewall gets. Only the pattern and counts come: no
// rule name, no site, no address of a visitor or a device, and the sender's address is not kept.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pattern_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firewall_id')->nullable()->constrained()->nullOnDelete();
            // The pattern by what it looks for: the same from every firewall that sends it.
            $t->char('fingerprint', 64)->index();
            $t->string('method', 10)->default('');
            $t->string('path', 200)->default('');
            $t->string('target', 20)->default('');
            $t->string('param', 120)->default('');
            $t->string('match', 20)->default('');
            $t->text('value')->nullable();
            $t->string('action', 10)->default('refuse');
            // What it met in the flood that had most of it, on that firewall.
            $t->date('seen_on')->nullable();
            $t->unsignedBigInteger('requests')->default(0);
            $t->unsignedBigInteger('met')->default(0);
            $t->unsignedBigInteger('let_through')->default(0);
            $t->unsignedInteger('addresses')->default(0);
            $t->unsignedInteger('seconds')->default(0);
            $t->unsignedInteger('peak')->default(0);
            $t->string('pack', 40)->nullable();
            $t->string('version', 60)->nullable();
            $t->string('status', 20)->default('new')->index();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->unique(['firewall_id', 'fingerprint']);
        });

        $grant = [
            'Administrator' => 'VCED',
            'Support' => 'V',
            'Viewer' => 'V',
        ];
        foreach ($grant as $role => $letters) {
            $row = DB::table('roles')->where('name', $role)->first();
            if ($row) {
                $p = json_decode($row->permissions, true) ?: [];
                $p['threats.patterns'] ??= $letters;
                DB::table('roles')->where('id', $row->id)->update(['permissions' => json_encode($p)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pattern_reports');
    }
};
