<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// php artisan hibra:copy-from-sqlite — moves the portal from its SQLite file to the database
// in .env (MySQL). Run "artisan migrate" on the new database first; this then fills every
// table with the rows of the SQLite file. The file itself is only read, so going back is a
// matter of setting DB_CONNECTION=sqlite again.
class CopyFromSqlite extends Command
{
    protected $signature = 'hibra:copy-from-sqlite {--file= : The SQLite file (default database/database.sqlite)} {--yes : Do not ask before copying}';

    protected $description = 'Copy every row of the SQLite file into the database set in .env';

    // Kept for this server only, or made again on their own.
    private const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'];

    public function handle(): int
    {
        $file = $this->option('file') ?: database_path('database.sqlite');
        if (! is_file($file)) {
            $this->error("No SQLite file at $file.");

            return self::FAILURE;
        }
        $target = DB::connection();
        if ($target->getDriverName() === 'sqlite' && realpath((string) $target->getDatabaseName()) === realpath($file)) {
            $this->error('.env still points at this SQLite file. Set DB_CONNECTION=mysql and the DB_ lines first, then run "php artisan migrate".');

            return self::FAILURE;
        }
        if (! Schema::hasTable('users')) {
            $this->error('The new database has no tables yet. Run "php artisan migrate --force" first.');

            return self::FAILURE;
        }
        if (DB::table('users')->exists()) {
            $this->error('The new database already holds accounts; nothing was copied. Copy only into a database just made with "migrate".');

            return self::FAILURE;
        }

        config(['database.connections.hibra_old' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => false]]);
        $old = DB::connection('hibra_old');

        // The migrations of both must match, or columns would be lost on the way.
        $ran = fn ($db) => $db->table('migrations')->pluck('migration')->sort()->values()->all();
        $missing = array_diff($ran($old), $ran($target));
        if ($missing) {
            $this->error('The new database lacks these migrations: '.implode(', ', $missing).'. Run "git pull" and "php artisan migrate --force" first.');

            return self::FAILURE;
        }

        $tables = collect($old->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
            ->pluck('name')->reject(fn ($t) => in_array($t, self::SKIP, true))->filter(fn ($t) => Schema::hasTable($t))->values();
        $this->table(['Table', 'Rows'], $tables->map(fn ($t) => [$t, $old->table($t)->count()])->all());
        $this->line('Copying into '.$target->getDriverName().' database "'.$target->getDatabaseName().'". Rows the migrations put in the new tables are replaced.');
        if (! $this->option('yes') && ! $this->confirm('Copy now?', true)) {
            return self::FAILURE;
        }

        Schema::disableForeignKeyConstraints();
        try {
            $target->transaction(function () use ($tables, $old, $target) {
                foreach ($tables as $t) {
                    $target->table($t)->delete();
                    $cols = array_values(array_intersect(Schema::getColumnListing($t), Schema::connection('hibra_old')->getColumnListing($t)));
                    $order = in_array('id', $cols, true) ? 'id' : $cols[0];
                    $n = 0;
                    $old->table($t)->select($cols)->orderBy($order)->chunk(500, function ($rows) use ($target, $t, &$n) {
                        $target->table($t)->insert($rows->map(fn ($r) => (array) $r)->all());
                        $n += $rows->count();
                    });
                    $this->line(sprintf('  %-28s %d', $t, $n));
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // New rows carry on after the highest id copied.
        if ($target->getDriverName() === 'mysql') {
            foreach ($tables as $t) {
                if (Schema::hasColumn($t, 'id') && ($max = (int) $target->table($t)->max('id')) > 0) {
                    $target->statement('ALTER TABLE `'.$t.'` AUTO_INCREMENT = '.($max + 1));
                }
            }
        }

        $this->info('Done. Sign in to the admin to check, then run "php artisan optimize". The SQLite file was left as it was.');

        return self::SUCCESS;
    }
}
