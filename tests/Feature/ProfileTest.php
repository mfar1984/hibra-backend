<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function me(): User
    {
        $u = User::create(['name' => 'Viewer Person', 'email' => 'v@example.test', 'password' => 'correct horse battery', 'kind' => 'staff', 'status' => 'active', 'role_id' => Role::where('name', 'Viewer')->value('id')]);
        $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);

        return $u;
    }

    private function url(string $p = ''): string
    {
        return '/'.config('admin.path').'/me'.$p;
    }

    public function test_every_tab_opens(): void
    {
        $this->me();
        foreach (['', '?tab=password', '?tab=code', '?tab=devices', '?tab=sign-ins', '?tab=changes'] as $t) {
            $this->get($this->url($t))->assertOk()->assertSee('Viewer Person');
        }
    }

    public function test_details_save_but_email_and_role_do_not_change(): void
    {
        $u = $this->me();
        $role = $u->role_id;
        $this->post($this->url(), ['name' => 'New Name', 'phone' => '+60 12-345 6789', 'email' => 'evil@example.test', 'role_id' => 1])->assertRedirect();
        $u->refresh();
        $this->assertSame(['New Name', '+60 12-345 6789', 'v@example.test', $role], [$u->name, $u->phone, $u->email, $u->role_id]);
        $this->assertStringContainsString('name, phone', AuditLog::latest('id')->value('subject'));
    }

    public function test_other_devices_sign_out_needs_the_password(): void
    {
        $u = $this->me();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $u->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        $this->post($this->url('/devices/sign-out'), ['current' => 'wrong'])->assertSessionHasErrors('current');
        $this->assertTrue(DB::table('sessions')->where('id', 'other-device')->exists());
        $this->post($this->url('/devices/sign-out'), ['current' => 'correct horse battery'])->assertSessionHas('ok');
        $this->assertFalse(DB::table('sessions')->where('id', 'other-device')->exists());
    }
}
