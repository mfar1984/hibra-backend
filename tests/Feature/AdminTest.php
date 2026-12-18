<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SecurityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function url(string $p = ''): string
    {
        return '/'.config('admin.path').($p ? '/'.$p : '');
    }

    private function member(string $role = 'Super Admin', array $extra = []): User
    {
        return User::create(array_merge([
            'name' => 'Test Person', 'email' => 'person@example.test', 'password' => 'correct horse battery',
            'kind' => 'administrator', 'status' => 'active', 'role_id' => Role::where('name', $role)->value('id'),
        ], $extra));
    }

    private function signedIn(User $u): self
    {
        return $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);
    }

    public function test_the_admin_is_not_at_slash_admin_and_root_is_the_portal(): void
    {
        $this->get('/admin')->assertNotFound();
        $this->get('/')->assertRedirect('/sign-in');
        $this->get($this->url())->assertRedirect(route('admin.login'));
    }

    public function test_sign_in_needs_password_then_code_set_up(): void
    {
        $u = $this->member();
        $this->post($this->url('sign-in'), ['email' => $u->email, 'password' => 'wrong one'])->assertSessionHasErrors('email');
        $this->assertSame(1, SecurityLog::where('event', 'sign_in_failed')->count());

        $this->post($this->url('sign-in'), ['email' => 'PERSON@example.test', 'password' => 'correct horse battery'])->assertRedirect(route('admin.code.setup'));
        $this->get($this->url())->assertRedirect(route('admin.login'));   // not in before the code

        $this->get($this->url('code/set-up'))->assertOk()->assertSee('Set up your code');
        $secret = session('admin.new_secret');
        $this->post($this->url('code/set-up'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post($this->url('code/set-up'), ['code' => Totp::code($secret, intdiv(time(), 30))])->assertRedirect(route('admin.overview'));
        $this->get($this->url())->assertOk()->assertSee('Overview');
        $this->assertNotNull($u->fresh()->two_factor_confirmed_at);
        $this->assertSame(1, SecurityLog::where('event', 'signed_in')->count());
    }

    public function test_partners_and_customers_cannot_sign_in_to_the_admin(): void
    {
        $u = $this->member('Viewer', ['kind' => 'customer']);
        $this->post($this->url('sign-in'), ['email' => $u->email, 'password' => 'correct horse battery'])->assertSessionHasErrors('email');
        $this->signedIn($u)->get($this->url())->assertRedirect(route('admin.login'));
    }

    public function test_too_many_wrong_passwords_hold_back(): void
    {
        $u = $this->member();
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->url('sign-in'), ['email' => $u->email, 'password' => 'nope']);
        }
        $this->post($this->url('sign-in'), ['email' => $u->email, 'password' => 'correct horse battery'])->assertSessionHasErrors('email');
        $this->assertSame(1, SecurityLog::where('event', 'locked')->count());
    }

    public function test_roles_limit_pages(): void
    {
        $v = $this->member('Viewer');
        $this->signedIn($v)->get($this->url())->assertOk()->assertDontSee('Roles Management');
        $this->signedIn($v)->get($this->url('system/roles'))->assertForbidden();
        $this->signedIn($v)->get($this->url('system/accounts'))->assertForbidden();

        $s = $this->member('Support', ['email' => 'support@example.test']);
        $this->signedIn($s)->get($this->url('system/accounts'))->assertOk()->assertDontSee('Add administrator');
        $this->signedIn($s)->post($this->url('system/accounts'), [])->assertForbidden();
    }

    public function test_roles_matrix_saves_and_view_comes_with_edit(): void
    {
        $su = $this->member();
        $support = Role::where('name', 'Support')->first();
        $this->signedIn($su)->put($this->url('system/roles'), ['p' => [$support->id => ['_seen' => 1, 'system.logging' => ['E' => 1]]]])->assertSessionHas('ok');
        $this->assertSame(['system.logging' => 'VE'], $support->fresh()->permissions);
        $this->assertNotEmpty(Role::where('name', 'Viewer')->first()->permissions);   // roles not on the form stay
        $this->assertTrue(Role::where('locked', true)->first()->allows('system.roles', 'D'));
        $this->assertStringContainsString('Role Support', AuditLog::latest('id')->first()->subject);
    }

    public function test_logs_cannot_be_changed_or_deleted(): void
    {
        $su = $this->member();
        $this->signedIn($su)->post($this->url('system/general'), ['tab' => 'general', 'site__name' => 'HibraOS Test', 'site__timezone' => 'Asia/Kuala_Lumpur'])->assertSessionHas('ok');
        $line = AuditLog::first();
        $this->assertSame('General: Site name', $line->subject);
        $this->expectException(LogicException::class);
        $line->delete();
    }

    public function test_secret_settings_are_encrypted_and_not_shown(): void
    {
        $su = $this->member();
        $this->signedIn($su)->post($this->url('system/integration'), ['tab' => 'email', 'mail__host' => 'mail.example.test', 'mail__port' => 587, 'mail__encryption' => 'tls', 'mail__password' => 'smtp-secret-value'])->assertSessionHas('ok');
        $this->assertSame('smtp-secret-value', Setting::get('mail.password'));
        $this->assertStringNotContainsString('smtp-secret-value', Setting::find('mail.password')->value);
        $this->signedIn($su)->get($this->url('system/integration?tab=email'))->assertOk()->assertDontSee('smtp-secret-value')->assertSee('Saved. Type to replace it');
    }

    public function test_address_list_cannot_lock_out_the_admin_saving_it(): void
    {
        $su = $this->member();
        $this->signedIn($su)->post($this->url('system/general'), ['tab' => 'security', 'security__admin_ips' => '203.0.113.0/24'])->assertSessionHasErrors('security__admin_ips');
        $this->signedIn($su)->post($this->url('system/general'), ['tab' => 'security', 'security__admin_ips' => 'not-an-ip'])->assertSessionHasErrors('security__admin_ips');
        $this->signedIn($su)->post($this->url('system/general'), ['tab' => 'security', 'security__admin_ips' => "127.0.0.1\n203.0.113.0/24"])->assertSessionHas('ok');
    }

    public function test_accounts_new_staff_must_change_password_and_last_super_admin_stays(): void
    {
        $su = $this->member();
        $this->signedIn($su)->post($this->url('system/accounts'), [
            'name' => 'New Staff', 'email' => 'staff@example.test', 'kind' => 'staff', 'status' => 'active',
            'role_id' => Role::where('name', 'Support')->value('id'), 'password' => 'a first password 1',
        ])->assertRedirect();
        $staff = User::where('email', 'staff@example.test')->first();
        $this->assertTrue($staff->must_change_password);
        $this->signedIn($staff)->get($this->url())->assertRedirect(route('admin.profile', ['tab' => 'password']));

        $this->signedIn($su)->delete($this->url('system/accounts/'.$su->id))->assertStatus(422);
        $this->signedIn($staff->fresh())->withSession(['admin.2fa' => $staff->id]);
    }

    public function test_only_a_super_admin_gives_out_super_admin(): void
    {
        $admin = $this->member('Administrator');
        $this->signedIn($admin)->post($this->url('system/accounts'), [
            'name' => 'Sneaky', 'email' => 'sneaky@example.test', 'kind' => 'administrator', 'status' => 'active',
            'role_id' => Role::where('locked', true)->value('id'), 'password' => 'a first password 1',
        ])->assertForbidden();
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $su = $this->member();
        AuditLog::create(['user_name' => '=HYPERLINK("x")', 'action' => 'Edited', 'area' => 'system.accounts', 'subject' => '@SUM(1)']);
        $csv = $this->signedIn($su)->get($this->url('system/logging/export'))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM", $csv);
    }

    public function test_api_key_is_shown_once_and_stored_as_hash(): void
    {
        $su = $this->member();
        $r = $this->signedIn($su)->post($this->url('system/integration/keys'), ['name' => 'hibra.org website']);
        $plain = session('newkey');
        $this->assertStringStartsWith('hk_', $plain);
        $this->assertNotNull(\App\Models\ApiKey::findActive($plain));
        $this->assertDatabaseMissing('api_keys', ['hash' => $plain]);
    }

    public function test_security_headers(): void
    {
        $this->get(route('admin.login'))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
