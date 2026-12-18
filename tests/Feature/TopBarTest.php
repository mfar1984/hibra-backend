<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\Organisation;
use App\Models\PartnerApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopBarTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role)
    {
        $u = User::create(['name' => $role.' Person', 'email' => strtolower(str_replace(' ', '', $role)).'@example.test', 'password' => 'correct horse battery',
            'kind' => 'staff', 'status' => 'active', 'role_id' => Role::where('name', $role)->value('id')]);
        $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);

        return $u;
    }

    private function url(string $p = ''): string
    {
        return '/'.config('admin.path').($p ? '/'.$p : '');
    }

    public function test_counts_and_notices_show_and_can_be_marked_read(): void
    {
        PartnerApplication::create(['company' => 'Example Net', 'contact_name' => 'Sam', 'email' => 'sam@example.test']);
        Firewall::create(['uid' => 'T1', 'hostname' => 'fw-soon', 'trial_ends_at' => now()->addDays(3)]);
        $u = $this->as('Super Admin');

        $this->get($this->url())->assertOk()
            ->assertSee('1</b> application waiting', false)->assertSee('1</b> trial ends this week', false)
            ->assertSee('New partner application from Example Net')->assertSee('id="bell-n"', false);

        $this->postJson($this->url('notifications/seen'))->assertOk();
        $this->assertNotNull($u->fresh()->notifications_seen_at);
        $this->get($this->url())->assertDontSee('id="bell-n"', false);
    }

    public function test_search_finds_only_what_the_role_may_see(): void
    {
        Organisation::create(['name' => 'Sekolah Contoh']);
        User::create(['name' => 'Contoh Staff', 'email' => 'contoh@example.test', 'password' => 'correct horse battery', 'kind' => 'staff']);

        $this->as('Super Admin');
        $groups = collect($this->getJson($this->url('search?q=contoh'))->assertOk()->json('groups'))->pluck('title');
        $this->assertEquals(['Organisations', 'Accounts'], $groups->all());

        $this->as('Viewer');
        $groups = collect($this->getJson($this->url('search?q=contoh'))->json('groups'))->pluck('title');
        $this->assertNotContains('Accounts', $groups);
        $this->assertContains('Organisations', $groups);
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        Organisation::create(['name' => 'Alpha']);
        $this->as('Super Admin');
        $this->assertSame([], $this->getJson($this->url('search?q=%25%25'))->json('groups'));
    }
}
