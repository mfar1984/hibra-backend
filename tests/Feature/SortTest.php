<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SortTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'Sorter', 'email' => 's@example.test', 'password' => 'correct horse battery', 'kind' => 'administrator', 'status' => 'active', 'role_id' => Role::where('name', 'Super Admin')->value('id')]);
        $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);
    }

    private function url(string $p): string
    {
        return '/'.config('admin.path').'/'.$p;
    }

    public function test_security_log_sorts_by_any_column_and_shows_the_count(): void
    {
        foreach (['zed@example.test', 'amy@example.test', 'max@example.test'] as $e) {
            SecurityLog::create(['email' => $e, 'event' => 'sign_in_failed', 'ip' => '203.0.113.1']);
        }
        $this->get($this->url('system/logging?tab=security&order=email.asc'))->assertOk()
            ->assertSeeInOrder(['amy@example.test', 'max@example.test', 'zed@example.test'])
            ->assertSee('Showing <b>1–3</b> of <b>3</b>', false);
        $this->get($this->url('system/logging?tab=security&order=email.desc'))->assertSeeInOrder(['zed@example.test', 'max@example.test', 'amy@example.test']);
        $this->get($this->url('system/logging?tab=security&order=password.asc'))->assertOk();   // unknown keys fall back
    }

    public function test_page_numbers_show_on_long_lists(): void
    {
        for ($i = 0; $i < 60; $i++) {
            SecurityLog::create(['email' => "u$i@example.test", 'event' => 'signed_in', 'ip' => '203.0.113.1']);
        }
        $this->get($this->url('system/logging?tab=security'))->assertSee('Showing <b>1–50</b> of <b>60</b>', false)
            ->assertSee('aria-current="page">1<', false)->assertSee('rel="next"', false);
        $this->get($this->url('system/logging?tab=security&page=2'))->assertSee('Showing <b>51–60</b> of <b>60</b>', false);
    }

    public function test_resource_sorts_by_a_related_name(): void
    {
        $b = Organisation::create(['name' => 'Bravo School']);
        $a = Organisation::create(['name' => 'Alpha School']);
        Firewall::create(['uid' => 'U1', 'hostname' => 'fw-bravo', 'organisation_id' => $b->id]);
        Firewall::create(['uid' => 'U2', 'hostname' => 'fw-alpha', 'organisation_id' => $a->id]);
        $this->get($this->url('firewalls?order=organisation.name.asc'))->assertOk()->assertSeeInOrder(['fw-alpha', 'fw-bravo']);
        $this->get($this->url('firewalls?order=organisation.name.desc'))->assertSeeInOrder(['fw-bravo', 'fw-alpha']);
    }

    public function test_every_list_opens_with_every_sort(): void
    {
        foreach (\App\Admin\Resources::all() as $slug => $r) {
            foreach (array_keys(\App\Admin\Sorter::resourceKeys(\App\Admin\Resources::get($slug))) as $k) {
                $this->get($this->url("$slug?order=$k.asc"))->assertOk();
            }
        }
    }
}
