<?php

namespace Tests\Feature;

use App\Models\CoinEntry;
use App\Models\Firewall;
use App\Models\Organisation;
use App\Models\Partner;
use App\Models\Plugin;
use App\Models\PluginSubscription;
use App\Models\Role;
use App\Models\User;
use App\Support\Plugins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

// What a partner does with coins on its Plugins page, from a list nobody had to fill in first.
class PartnerCoinsTest extends TestCase
{
    use RefreshDatabase;

    private function partner(): array
    {
        $p = Partner::create(['name' => 'Rangkaian Sdn Bhd']);
        $u = User::create(['name' => 'Partner Person', 'email' => 'p@example.test', 'password' => 'correct horse battery', 'kind' => 'partner', 'status' => 'active']);
        $u->forceFill(['partner_id' => $p->id])->save();
        $org = Organisation::create(['name' => 'Sekolah Seri', 'partner_id' => $p->id]);
        $f = Firewall::create(['uid' => 'fw-coins-01', 'hostname' => 'gw-sekolah', 'organisation_id' => $org->id]);
        $this->actingAs($u)->withSession(['portal.2fa' => $u->id, 'portal.started' => time()]);

        return [$p, $f];
    }

    public function test_our_own_plugins_are_offered_with_a_price_from_the_start(): void
    {
        foreach (['log-archive', 'sentinel', 'cloud-apps', 'vulnerabilities', 'attack-sim', 'cloud-posture'] as $slug) {
            $p = Plugin::where('slug', $slug)->first();
            $this->assertNotNull($p, $slug);
            $this->assertTrue((bool) $p->offered, $slug);
            $this->assertSame(1200, (int) $p->coins, $slug);
        }
    }

    public function test_a_partner_turns_a_trial_on_from_its_row_and_sees_the_cost_first(): void
    {
        [$p, $f] = $this->partner();
        $plugin = Plugin::where('slug', 'log-archive')->first();
        Plugins::sync($f, ['log-archive']);
        Plugins::coins($p, 3000, 'INV-1');

        $page = $this->get('/plugins')->assertOk()->assertSee('gw-sekolah')->assertSee('1 year, 1,200 coins')->assertSee('2 years, 2,400 coins')->assertSee('Turn on');
        $page->assertDontSee('No plugin has a price');

        $this->post('/plugins', ['firewall_id' => $f->id, 'plugin_id' => $plugin->id, 'months' => 24, 'once' => (string) Str::uuid()])->assertSessionHas('ok');
        $this->assertSame(600, CoinEntry::balance($p));
        $s = PluginSubscription::first();
        $this->assertSame('active', $s->standing());
        $this->assertSame($p->id, $s->partner_id);
        // Running now: the row offers more time, and three years are more than is left.
        $this->get('/plugins')->assertOk()->assertSee('Add time')->assertSee('600 coins');
        $this->post('/plugins', ['firewall_id' => $f->id, 'plugin_id' => $plugin->id, 'months' => 36, 'once' => (string) Str::uuid()])->assertSessionHas('err');
        $this->assertSame(600, CoinEntry::balance($p));
    }

    public function test_an_offered_plugin_needs_a_price(): void
    {
        $a = User::create(['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'correct horse battery', 'kind' => 'administrator', 'status' => 'active']);
        $a->forceFill(['role_id' => Role::where('locked', true)->value('id')])->save();
        $this->actingAs($a)->withSession(['admin.2fa' => $a->id]);
        $at = '/'.config('admin.path').'/plugins';
        $this->post($at, ['name' => 'Log centre', 'slug' => 'made-one', 'offered' => '1', 'coins' => ''])->assertSessionHasErrors('coins');
        $this->post($at, ['name' => 'Log centre', 'slug' => 'made-two', 'offered' => '0', 'coins' => ''])->assertSessionHasNoErrors();
        $this->post($at, ['name' => 'Log centre 2', 'slug' => 'made-three', 'offered' => '1', 'coins' => '0'])->assertSessionHasNoErrors();
    }
}
