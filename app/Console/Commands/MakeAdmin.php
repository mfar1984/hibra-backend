<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

// php artisan hibra:admin — makes the first Super Admin (or another one) from
// the server's shell, so the site never needs a public set-up page.
class MakeAdmin extends Command
{
    protected $signature = 'hibra:admin {email} {--name=}';

    protected $description = 'Create a Super Admin account and show the admin address';

    public function handle(): int
    {
        $email = mb_strtolower($this->argument('email'));
        $name = $this->option('name') ?: $this->ask('Full name');
        $password = $this->secret('Password (at least 12 characters)');
        $again = $this->secret('Password again');

        $v = Validator::make(['email' => $email, 'name' => $name, 'password' => $password],
            ['email' => 'required|email|unique:users,email', 'name' => 'required|max:120', 'password' => 'required|min:12']);
        if ($v->fails() || $password !== $again) {
            $this->error($password !== $again ? 'The two passwords differ.' : $v->errors()->first());

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name, 'email' => $email, 'password' => $password,
            'kind' => 'administrator', 'status' => 'active',
            'role_id' => Role::where('locked', true)->value('id'),
        ]);
        Audit::record('Created', 'system.accounts', 'Super Admin '.$user->name.' from the server shell');

        $this->info('Super Admin created. Sign in at:');
        $this->line(rtrim(config('app.url'), '/').'/'.config('admin.path'));
        $this->line('The first sign-in asks you to set up an authenticator app.');

        return self::SUCCESS;
    }
}
