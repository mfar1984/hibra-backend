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
use App\Support\LicenceSigner;
use App\Support\Plugins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class PluginTest extends TestCase
{
    use RefreshDatabase;

    private ?string $keyFile = null;

    private ?string $backup = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('sodium_crypto_sign_detached')) {
            $this->markTestSkipped('PHP sodium is off (run with -d extension=sodium).');
        }
        $this->keyFile = LicenceSigner::path();
        $this->backup = is_file($this->keyFile) ? file_get_contents($this->keyFile) : null;
        @unlink($this->keyFile);
        LicenceSigner::create();
        RateLimiter::clear('act-m|127.0.0.1');
        RateLimiter::clear('act-h|127.0.0.1');
    }

    protected function tearDown(): void
    {
        if ($this->keyFile) {
            $this->backup !== null ? file_put_contents($this->keyFile, $this->backup) : @unlink($this->keyFile);
        }
        parent::tearDown();
    }

    private function offer(string $slug = 'log-archive', ?int $coins = 12): Plugin
    {
        $p = Plugin::where('slug', $slug)->first();
        $p->update(['offered' => true, 'coins' => $coins]);

        return $p;
    }

    private function check(string $uid, array $plugins, ?string $fp = null): array
    {
        $r = $this->postJson('/api/v1/activate', ['uid' => $uid, 'plugins' => $plugins] + ($fp ? ['fingerprint' => $fp] : []))->assertOk()->json();
        $this->assertTrue(LicenceSigner::verify($r['licence'], $r['signature']));

        return json_decode($r['licence'], true)['plugins'] ?? [];
    }

    private function partner(string $name = 'Rangkaian Sdn Bhd'): array
    {
        $p = Partner::create(['name' => $name]);
        $u = User::create(['name' => 'Partner Person', 'email' => Str::slug($name).'@example.test', 'password' => 'correct horse battery', 'kind' => 'partner', 'status' => 'active']);
        $u->forceFill(['partner_id' => $p->id])->save();
        $org = Organisation::create(['name' => 'Customer of '.$name, 'partner_id' => $p->id]);

        return [$p, $u, $org];
    }

    private function as(User $u): void
    {
        $this->actingAs($u)->withSession(['portal.2fa' => $u->id, 'portal.started' => time()]);
    }

    private function form(Firewall $f, Plugin $p, int $months = 12): array
    {
        return ['firewall_id' => $f->id, 'plugin_id' => $p->id, 'months' => $months, 'once' => (string) Str::uuid()];
    }

    public function test_an_installed_plugin_is_tried_once_for_30_days(): void
    {
        $this->offer();
        $end = now()->addDays(30)->toDateString();
        // One that is not offered, or not known, starts nothing.
        $this->assertSame([['id' => 'log-archive', 'ends_on' => $end, 'trial' => true]], $this->check('fw-plugin-01', ['log-archive', 'log-centre', 'nothing']));

        $this->travel(31)->days();
        $this->assertSame($end, $this->check('fw-plugin-01', [])[0]['ends_on']);
        $this->assertSame($end, $this->check('fw-plugin-01', ['log-archive'])[0]['ends_on']);
        $this->assertSame('ended', PluginSubscription::first()->standing());
    }

    public function test_the_same_machine_installed_afresh_gets_no_second_trial(): void
    {
        $this->offer();
        $fp = str_repeat('ab', 32);
        $end = $this->check('fw-plugin-old', ['log-archive'], $fp)[0]['ends_on'];
        $this->travel(10)->days();
        $this->assertSame($end, $this->check('fw-plugin-new', ['log-archive'], $fp)[0]['ends_on']);
        $this->assertSame(1, PluginSubscription::count());
    }

    public function test_a_partner_turns_a_plugin_on_with_coins_and_keeps_the_trial_days(): void
    {
        [$p, $u, $org] = $this->partner();
        $plugin = $this->offer();
        $this->check('fw-plugin-01', ['log-archive']);
        $f = Firewall::first();
        $f->update(['organisation_id' => $org->id, 'hostname' => 'gw-sekolah']);
        $this->as($u);

        $this->post('/plugins', $this->form($f, $plugin))->assertRedirect('/plugins')->assertSessionHas('err');
        $this->assertTrue(PluginSubscription::first()->trial);

        Plugins::coins($p, 30, 'INV-1');
        $form = $this->form($f, $plugin, 24);
        $this->post('/plugins', $form)->assertSessionHas('ok');
        $this->assertSame(6, CoinEntry::balance($p));
        $s = PluginSubscription::first();
        $this->assertSame('active', $s->standing());
        $this->assertSame(now()->addDays(31)->startOfDay()->addMonthsNoOverflow(24)->subDay()->toDateString(), $s->ends_on->toDateString());
        // The same form once more takes nothing.
        $this->post('/plugins', $form)->assertSessionHas('warn');
        $this->assertSame(6, CoinEntry::balance($p));

        // The firewall is told the new end, and nothing of coins.
        $r = $this->postJson('/api/v1/activate', ['uid' => 'fw-plugin-01'])->assertOk();
        $this->assertSame([['id' => 'log-archive', 'ends_on' => $s->ends_on->toDateString()]], json_decode($r->json('licence'), true)['plugins']);
        $this->assertStringNotContainsStringIgnoringCase('coin', $r->getContent());
        $this->get('/plugins')->assertOk()->assertSee('gw-sekolah')->assertSee('INV-1');
    }

    public function test_a_partner_cannot_turn_on_what_is_not_its_customers_or_has_no_price(): void
    {
        [$p, $u] = $this->partner();
        [, , $theirs] = $this->partner('Lain Sdn Bhd');
        Plugins::coins($p, 100, null);
        $f = Firewall::create(['uid' => 'fw-theirs-01', 'organisation_id' => $theirs->id]);
        $this->as($u);
        $this->post('/plugins', $this->form($f, $this->offer()))->assertNotFound();

        $f->update(['organisation_id' => Organisation::where('partner_id', $p->id)->value('id')]);
        $this->post('/plugins', $this->form($f, $this->offer('log-centre', null)))->assertSessionHas('err');
        $this->assertSame(100, CoinEntry::balance($p));
        $this->assertSame(0, PluginSubscription::count());
    }

    public function test_a_customer_sees_the_plugin_but_no_coins(): void
    {
        [$p, , $org] = $this->partner();
        $plugin = $this->offer();
        Plugins::coins($p, 50, 'INV-7');
        $f = Firewall::create(['uid' => 'fw-cust-001', 'hostname' => 'gw-cust', 'organisation_id' => $org->id]);
        Plugins::buy($p, $f, $plugin, 12);
        $c = User::create(['name' => 'Customer', 'email' => 'c@example.test', 'password' => 'correct horse battery', 'kind' => 'customer', 'status' => 'active']);
        $c->forceFill(['organisation_id' => $org->id])->save();
        $this->as($c);
        $page = $this->get('/plugins')->assertOk()->assertSee('gw-cust')->assertSee('Log archive');
        $this->assertStringNotContainsStringIgnoringCase('coin', strstr($page->getContent(), '<div class="pagecard">'));
        $this->post('/plugins', $this->form($f, $plugin))->assertNotFound();
    }

    public function test_the_admin_sells_coins_and_a_line_cannot_be_changed(): void
    {
        [$p] = $this->partner();
        $a = User::create(['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'correct horse battery', 'kind' => 'administrator', 'status' => 'active']);
        $a->forceFill(['role_id' => Role::where('locked', true)->value('id')])->save();
        $this->actingAs($a)->withSession(['admin.2fa' => $a->id]);
        $at = '/'.config('admin.path').'/';

        $this->post($at.'coins', ['partner_id' => $p->id, 'amount' => 40, 'reference' => 'INV-9'])->assertSessionHas('ok');
        $this->post($at.'coins', ['partner_id' => $p->id, 'amount' => -41])->assertSessionHasErrors('amount');
        $this->assertSame(40, CoinEntry::balance($p));
        $id = CoinEntry::value('id');
        $this->get($at.'coins/'.$id)->assertNotFound();
        $this->put($at.'coins/'.$id, ['partner_id' => $p->id, 'amount' => 999])->assertNotFound();
        $this->delete($at.'coins/'.$id)->assertNotFound();

        $f = Firewall::create(['uid' => 'fw-admin-001', 'hostname' => 'gw-admin']);
        $s = Plugins::buy($p, $f, $this->offer(), 12);
        foreach (['plugins', 'subscriptions', 'coins', 'partners'] as $slug) {
            $this->get($at.$slug)->assertOk();
        }
        $this->get($at.'coins/new')->assertOk();
        $this->post($at."subscriptions/$s->id/end")->assertSessionHas('ok');
        $this->assertSame('ended', $s->fresh()->standing());
        $this->post($at."subscriptions/$s->id/give", ['months' => 1])->assertSessionHas('ok');
        $this->assertSame('active', $s->fresh()->standing());
        $this->assertSame(28, CoinEntry::balance($p));
    }
}
