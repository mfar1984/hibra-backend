<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $u): void
    {
        $this->actingAs($u)->withSession(['portal.2fa' => $u->id, 'portal.started' => time()]);
    }

    private function partnerUser(Partner $p, string $email = 'p@example.test'): User
    {
        $u = User::create(['name' => 'Partner Person', 'email' => $email, 'password' => 'correct horse battery', 'kind' => 'partner', 'status' => 'active']);
        $u->forceFill(['partner_id' => $p->id])->save();

        return $u;
    }

    public function test_a_partner_sees_only_its_own_customers_firewalls_and_keys(): void
    {
        $mine = Partner::create(['name' => 'Rangkaian Sdn Bhd']);
        $other = Partner::create(['name' => 'Lain Sdn Bhd']);
        $org = Organisation::create(['name' => 'Sekolah Satu', 'partner_id' => $mine->id]);
        $theirs = Organisation::create(['name' => 'Pejabat Lain', 'partner_id' => $other->id]);
        Firewall::create(['uid' => 'fw-mine-0001', 'hostname' => 'gw-sekolah', 'organisation_id' => $org->id]);
        Firewall::create(['uid' => 'fw-them-0001', 'hostname' => 'gw-lain', 'organisation_id' => $theirs->id]);
        Licence::create(['key' => 'HBR-MINE-0000-0000-0001', 'partner_id' => $mine->id]);
        Licence::create(['key' => 'HBR-THEM-0000-0000-0001', 'partner_id' => $other->id]);

        $this->as($this->partnerUser($mine));
        $this->get('/')->assertOk()->assertSee('Your partner level');
        $this->get('/customers')->assertOk()->assertSee('Sekolah Satu')->assertDontSee('Pejabat Lain');
        $this->get('/firewalls')->assertOk()->assertSee('gw-sekolah')->assertDontSee('gw-lain');
        $this->get('/licences')->assertOk()->assertSee('HBR-MINE-0000-0000-0001')->assertDontSee('HBR-THEM-0000-0000-0001');
        $this->get('/kit')->assertOk();
    }

    public function test_a_partner_makes_keys_within_its_limits_for_its_own_customers(): void
    {
        $p = Partner::create(['name' => 'Rangkaian Sdn Bhd']);
        $org = Organisation::create(['name' => 'Sekolah Satu', 'partner_id' => $p->id]);
        $theirs = Organisation::create(['name' => 'Pejabat Lain']);
        $this->as($this->partnerUser($p));
        Setting::put('portal.unused_max', '3');

        $this->post('/licences', ['organisation_id' => $org->id, 'months' => 12, 'count' => 2])->assertRedirect('/licences')->assertSessionHas('made');
        $this->assertSame(2, Licence::where('partner_id', $p->id)->where('organisation_id', $org->id)->where('status', 'unused')->count());
        $this->post('/licences', ['months' => 12, 'count' => 2])->assertSessionHas('err');
        $this->post('/licences', ['organisation_id' => $theirs->id, 'months' => 12, 'count' => 1])->assertSessionHasErrors('organisation_id');
        $this->post('/licences', ['months' => 7, 'count' => 1])->assertSessionHasErrors('months');
        Setting::put('portal.make_keys', 'off');
        $this->post('/licences', ['months' => 12, 'count' => 1])->assertNotFound();
        $this->assertSame(2, Licence::count());
    }

    public function test_a_partner_adds_a_customer(): void
    {
        $p = Partner::create(['name' => 'Rangkaian Sdn Bhd']);
        $this->as($this->partnerUser($p));
        $this->post('/customers', ['name' => 'Klinik Dua', 'sector' => 'healthcare', 'country' => 'Malaysia'])->assertRedirect('/customers');
        $this->assertSame($p->id, Organisation::where('name', 'Klinik Dua')->value('partner_id'));
        $this->post('/customers', ['name' => 'X', 'sector' => 'healthcare', 'country' => 'Msia'])->assertSessionHasErrors('country');
    }

    public function test_a_customer_sees_its_own_things_and_no_partner_pages(): void
    {
        $org = Organisation::create(['name' => 'Sekolah Satu']);
        Firewall::create(['uid' => 'fw-mine-0001', 'hostname' => 'gw-sekolah', 'organisation_id' => $org->id]);
        Firewall::create(['uid' => 'fw-them-0001', 'hostname' => 'gw-lain']);
        $u = User::create(['name' => 'Customer Person', 'email' => 'c@example.test', 'password' => 'correct horse battery', 'kind' => 'customer', 'status' => 'active']);
        $u->forceFill(['organisation_id' => $org->id])->save();
        $this->as($u);

        $this->get('/firewalls')->assertOk()->assertSee('gw-sekolah')->assertDontSee('gw-lain');
        $this->get('/customers')->assertNotFound();
        $this->get('/kit')->assertNotFound();
        $this->post('/licences', ['months' => 12, 'count' => 1])->assertNotFound();
    }

    public function test_who_may_sign_in_where(): void
    {
        $p = Partner::create(['name' => 'Rangkaian Sdn Bhd']);
        $this->partnerUser($p);
        User::create(['name' => 'Team', 'email' => 't@example.test', 'password' => 'correct horse battery', 'kind' => 'administrator', 'status' => 'active',
            'role_id' => Role::where('name', 'Super Admin')->value('id')]);

        // A team account cannot use the portal sign-in; a partner can, and goes on to the code.
        $this->post('/sign-in', ['email' => 't@example.test', 'password' => 'correct horse battery'])->assertSessionHasErrors('email');
        $this->post('/sign-in', ['email' => 'p@example.test', 'password' => 'correct horse battery'])->assertRedirect('/code/set-up');
        // A partner cannot use the admin.
        $this->post('/'.config('admin.path').'/sign-in', ['email' => 'p@example.test', 'password' => 'correct horse battery'])->assertSessionHasErrors('email');
        // Without the code step the portal sends you to sign in.
        $this->get('/')->assertRedirect('/sign-in');
        Setting::put('portal.open', 'off');
        $this->get('/sign-in')->assertNotFound();
    }

    public function test_the_admin_links_a_partner_account_to_its_company(): void
    {
        $p = Partner::create(['name' => 'Rangkaian Sdn Bhd']);
        $admin = User::create(['name' => 'Team', 'email' => 't@example.test', 'password' => 'correct horse battery', 'kind' => 'administrator', 'status' => 'active',
            'role_id' => Role::where('name', 'Super Admin')->value('id')]);
        $this->actingAs($admin)->withSession(['admin.2fa' => $admin->id, 'admin.started' => time()]);
        $url = '/'.config('admin.path').'/system/accounts';
        $form = ['name' => 'Ali', 'email' => 'ali@example.test', 'kind' => 'partner', 'status' => 'active', 'password' => 'a long enough password 1'];

        $this->post($url, $form)->assertSessionHasErrors('partner_id');
        $this->post($url, $form + ['partner_id' => $p->id])->assertRedirect();
        $u = User::where('email', 'ali@example.test')->first();
        $this->assertSame([$p->id, 'Rangkaian Sdn Bhd', true], [$u->partner_id, $u->organisation, $u->isPortal()]);
    }

    public function test_a_partner_renews_only_its_own_licences(): void
    {
        $p = Partner::create(['name' => 'Rangkaian Sdn Bhd', 'status' => 'active']);
        $other = Partner::create(['name' => 'Lain', 'status' => 'active']);
        $mine = Licence::create(['key' => 'HBR-MINE-MINE-MINE-MINE', 'partner_id' => $p->id, 'months' => 12, 'status' => 'active', 'starts_on' => now(), 'ends_on' => now()->addDays(10)]);
        $theirs = Licence::create(['key' => 'HBR-THRS-THRS-THRS-THRS', 'partner_id' => $other->id, 'months' => 12]);
        $this->as($this->partnerUser($p));

        $this->post('/licences/'.$mine->id.'/renew', ['months' => 12])->assertRedirect();
        $this->assertSame(now()->addDays(11)->addMonths(12)->subDay()->toDateString(), $mine->fresh()->ends_on->toDateString());
        $this->post('/licences/'.$theirs->id.'/renew', ['months' => 12])->assertNotFound();

        Setting::put('portal.renew', 'off');
        $this->post('/licences/'.$mine->id.'/renew', ['months' => 12])->assertNotFound();
    }
}
