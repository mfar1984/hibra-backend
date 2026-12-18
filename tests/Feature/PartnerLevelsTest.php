<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Licence;
use App\Models\Partner;
use App\Models\Role;
use App\Models\User;
use App\Support\PartnerLevels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnerLevelsTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $u = User::create(['name' => 'Test Person', 'email' => 'person@example.test', 'password' => 'correct horse battery',
            'kind' => 'administrator', 'status' => 'active', 'role_id' => Role::where('name', 'Super Admin')->value('id')]);
        $this->actingAs($u)->withSession(['admin.2fa' => $u->id, 'admin.started' => time()]);
    }

    private function url(string $p): string
    {
        return '/'.config('admin.path').'/'.$p;
    }

    private function levels(array $silver, array $gold = []): array
    {
        return ['levels' => [
            'registered' => ['benefits' => "Partner login\nMarketing Kit"],
            'silver' => $silver + ['licences' => 0, 'staff' => 0, 'support' => 0, 'benefits' => ''],
            'gold' => $gold + ['licences' => 0, 'staff' => 0, 'support' => 0, 'benefits' => ''],
            'platinum' => ['licences' => 0, 'staff' => 0, 'support' => 0, 'benefits' => ''],
        ]];
    }

    private function sell(Partner $p, int $n, string $when = 'now'): void
    {
        for ($i = 0; $i < $n; $i++) {
            Licence::create(['key' => 'K'.$p->id.'-'.$i.'-'.md5($when), 'partner_id' => $p->id, 'starts_on' => now()->modify($when)->toDateString(), 'status' => 'active']);
        }
    }

    public function test_no_level_is_earned_until_needs_are_set(): void
    {
        $p = Partner::create(['name' => 'Alpha Net']);
        $this->sell($p, 30);
        $this->assertSame('registered', PartnerLevels::earned($p)['level']);
        $this->assertTrue(PartnerLevels::changes()->isEmpty());
    }

    public function test_earned_level_is_suggested_and_applied_on_approval(): void
    {
        $this->signIn();
        $this->post($this->url('partners/levels'), $this->levels(['licences' => 5], ['licences' => 20, 'staff' => 2, 'support' => 1]))->assertSessionHas('ok');

        $a = Partner::create(['name' => 'Alpha Net']);
        $this->sell($a, 6);
        $this->sell($a, 50, '-2 years');                 // old sales do not count
        $b = Partner::create(['name' => 'Bravo IT', 'trained_staff' => 3, 'own_support' => true]);
        $this->sell($b, 25);
        $c = Partner::create(['name' => 'Charlie', 'tier' => 'gold']);

        $this->assertSame('silver', PartnerLevels::earned($a)['level']);
        $this->assertSame('gold', PartnerLevels::earned($b)['level']);
        $this->assertSame(['Alpha Net', 'Bravo IT', 'Charlie'], PartnerLevels::changes()->map(fn ($r) => $r['partner']->name)->all());

        $this->get($this->url('partners/levels'))->assertOk()->assertSee('Move up to Gold')->assertSee('Move down to Registered');
        $this->post($this->url('partners/'.$b->id.'/level'), ['level' => 'gold'])->assertSessionHas('ok');
        $this->assertSame('gold', $b->fresh()->tier);
        $this->assertNotNull($b->fresh()->tier_changed_at);
        $this->assertNotContains('Bravo IT', PartnerLevels::changes()->map(fn ($r) => $r['partner']->name));
    }

    public function test_a_higher_level_cannot_ask_for_less(): void
    {
        $this->signIn();
        $this->post($this->url('partners/levels'), $this->levels(['licences' => 20], ['licences' => 10]))->assertSessionHas('err');
        $this->assertFalse(PartnerLevels::anyInUse());
    }

    public function test_the_website_reads_levels_in_use(): void
    {
        $this->signIn();
        $this->post($this->url('partners/levels'), $this->levels(['licences' => 5, 'benefits' => "Listed in the Partner Locator\n"]));
        [, $plain] = ApiKey::issue('site', null);
        $this->getJson('/api/v1/partner-levels', ['Authorization' => 'Bearer '.$plain])->assertOk()
            ->assertJsonCount(2, 'levels')
            ->assertJsonPath('levels.0.benefits', ['Partner login', 'Marketing Kit'])
            ->assertJsonPath('levels.1.needs.licences_in_12_months', 5)
            ->assertJsonPath('levels.1.benefits', ['Listed in the Partner Locator']);
    }
}
