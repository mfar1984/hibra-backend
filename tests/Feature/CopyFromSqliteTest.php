<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

// hibra:copy-from-sqlite fills a database just made by "migrate" from the old SQLite file,
// and refuses one that already holds accounts.
class CopyFromSqliteTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_copies_into_an_empty_database_once(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'hibra').'.sqlite';
        touch($file);
        config(['database.connections.src' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Artisan::call('migrate', ['--database' => 'src', '--force' => true]);
        $src = \DB::connection('src');
        $src->table('partners')->insert(['id' => 7, 'name' => 'KF Test', 'tier' => 'platinum', 'status' => 'active', 'listed' => 1, 'activities' => '["resell"]', 'created_at' => now(), 'updated_at' => now()]);
        $src->table('users')->insert(['name' => 'Noc', 'email' => 'noc@example.test', 'password' => bcrypt('x'), 'kind' => 'administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('hibra:copy-from-sqlite', ['--file' => $file, '--yes' => true])->assertSuccessful();
        $this->assertSame(['resell'], Partner::findOrFail(7)->activities);
        $this->assertSame('noc@example.test', User::sole()->email);

        $this->artisan('hibra:copy-from-sqlite', ['--file' => $file, '--yes' => true])->assertFailed();
        @unlink($file);
    }
}
