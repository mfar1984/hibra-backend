<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Setting;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = $this->user();
        $this->actingAs($u)->withSession(['admin.2fa' => $u->id, 'admin.started' => time(), 'admin.ip' => '127.0.0.1']);

        return $u;
    }

    private function user(): User
    {
        return User::create(['name' => 'Test Person', 'email' => 'person@example.test', 'password' => 'correct horse battery',
            'kind' => 'administrator', 'status' => 'active', 'role_id' => \App\Models\Role::where('name', 'Super Admin')->value('id')]);
    }

    private function url(string $p = ''): string
    {
        return '/'.config('admin.path').($p ? '/'.$p : '');
    }

    public function test_every_tab_opens_and_the_api_tab_lists_keys(): void
    {
        $this->admin();
        ApiKey::issue('hibra.org website', null);
        foreach (['general', 'branding', 'security', 'api'] as $tab) {
            $this->get($this->url('system/general?tab='.$tab))->assertOk();
        }
        $this->get($this->url('system/general?tab=general'))->assertSee('Manufacturer')->assertSee('Rows per page');
        $this->get($this->url('system/general?tab=api'))->assertSee('hibra.org website')->assertSee('Calls a minute');
        $this->get($this->url('system/integration?tab=keys'))->assertNotFound();
    }

    public function test_rows_per_page_and_date_format_take_effect(): void
    {
        $this->admin();
        for ($i = 0; $i < 60; $i++) {
            SecurityLog::create(['email' => "u$i@example.test", 'event' => 'signed_in', 'ip' => '203.0.113.1']);
        }
        Setting::put('site.per_page', '50');
        Setting::put('site.date_format', 'Y-m-d');
        $this->get($this->url('system/logging?tab=security'))->assertSee('Showing <b>1–50</b>', false)->assertSee(now()->format('Y-m-d'));
    }

    public function test_longest_session_and_address_change_sign_out(): void
    {
        $u = $this->admin();
        Setting::put('security.session_max_hours', '1');
        $this->withSession(['admin.2fa' => $u->id, 'admin.started' => time() - 7200])->get($this->url())->assertRedirect(route('admin.login'));

        $this->actingAs($u);
        Setting::put('security.bind_ip', 'out');
        $this->withSession(['admin.2fa' => $u->id, 'admin.started' => time(), 'admin.ip' => '198.51.100.9'])->get($this->url())->assertRedirect(route('admin.login'));
    }

    public function test_old_passwords_must_change_and_new_ones_follow_the_rules(): void
    {
        $u = $this->admin();
        Setting::put('security.password_days', '90');
        $u->forceFill(['password_changed_at' => now()->subDays(91)])->save();
        $this->get($this->url())->assertRedirect(route('admin.profile', ['tab' => 'password']));

        Setting::put('security.password_mix', 'all');
        $this->post($this->url('me/password'), ['current' => 'x', 'password' => 'alllowercaseletters', 'password_confirmation' => 'alllowercaseletters'])
            ->assertSessionHasErrors('password');
    }

    public function test_one_device_at_a_time(): void
    {
        $u = $this->user();
        Setting::put('security.single_session', 'one');
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        config(['session.driver' => 'database']);
        $this->withSession(['admin.pending' => ['id' => $u->id, 'at' => time()], 'admin.new_secret' => null]);
        // Finishing sign-in goes through the code page; call the step that signs in directly.
        $c = new \App\Http\Controllers\Admin\AuthController;
        $r = new \ReflectionMethod($c, 'finish');
        $req = request();
        $req->setLaravelSession($this->app['session.store']);
        $r->invoke($c, $req, $u);
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
    }

    public function test_api_switches(): void
    {
        [, $plain] = ApiKey::issue('site', null);
        $h = ['Authorization' => 'Bearer '.$plain];
        Setting::put('api.enabled', 'off');
        $this->postJson('/api/v1/partner-applications', [], $h)->assertStatus(503);
        Setting::put('api.enabled', 'on');
        Setting::put('api.allow_ips', '203.0.113.0/24');
        $this->postJson('/api/v1/partner-applications', [], $h)->assertStatus(403);
        Setting::put('api.allow_ips', '');
        Setting::put('api.applications', 'off');
        $this->postJson('/api/v1/partner-applications', [], $h)->assertStatus(403);
        Setting::put('api.applications', 'on');
        Setting::put('api.rate', '5');
        \Illuminate\Support\Facades\RateLimiter::clear('api-key|1');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/partner-applications', [], $h)->assertStatus(422);
        }
        $this->postJson('/api/v1/partner-applications', [], $h)->assertStatus(429);
    }
}
