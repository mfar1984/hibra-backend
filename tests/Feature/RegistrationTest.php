<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Partner;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use App\Support\LicenceSigner;
use App\Support\PartnerLevels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const FW = ['uid' => 'fw-0001-abcd', 'hostname' => 'gw1', 'fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'];

    private const WHO = ['name' => 'Aminah', 'organisation' => 'Sekolah Contoh', 'email' => 'Aminah@example.test'];

    private ?string $backup = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('sodium_crypto_sign_detached')) {
            $this->markTestSkipped('PHP sodium is off (run with -d extension=sodium).');
        }
        $this->backup = is_file(LicenceSigner::path()) ? file_get_contents(LicenceSigner::path()) : null;
        @unlink(LicenceSigner::path());
        LicenceSigner::create();
    }

    protected function tearDown(): void
    {
        if (function_exists('sodium_crypto_sign_detached')) {
            $this->backup !== null ? file_put_contents(LicenceSigner::path(), $this->backup) : @unlink(LicenceSigner::path());
        }
        parent::tearDown();
    }

    private function mails(): \Illuminate\Support\Collection
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
    }

    private function code(): string
    {
        $this->assertSame(1, preg_match('/^\s+(\d{6})$/m', $this->mails()->last()->getTextBody(), $m), 'the last e-mail has a code');

        return $m[1];
    }

    private function register(array $fw = self::FW, array $who = self::WHO)
    {
        $token = $this->postJson('/api/v1/register', $who + $fw)->assertOk()->assertJson(['result' => 'code_sent'])->json('token');

        return $this->postJson('/api/v1/register/confirm', ['token' => $token, 'code' => $this->code()] + $fw);
    }

    private function claims($r): array
    {
        $this->assertTrue(LicenceSigner::verify($r->json('licence'), $r->json('signature')));

        return json_decode($r->json('licence'), true);
    }

    public function test_a_firewall_registers_itself_and_gets_a_key_at_once(): void
    {
        $r = $this->register()->assertOk()->assertJson(['result' => 'trial', 'account' => ['email' => 'aminah@example.test', 'new' => true]]);
        $c = $this->claims($r);
        $l = Licence::sole();
        $this->assertSame(['trial', $l->key, 'fw-0001-abcd', 'Sekolah Contoh', now()->addDays(30)->toDateString()], [$c['kind'], $c['key'], $c['uid'], $c['organisation'], $c['ends_on']]);
        $this->assertSame('registered', $l->status);
        $u = User::sole();
        $this->assertSame(['customer', 'active', $l->organisation_id], [$u->kind, $u->status, $u->organisation_id]);
        $this->assertStringContainsString($l->key, $this->mails()->last()->getTextBody());
        $this->assertNull(Registration::sole()->data);

        // The daily check with the key moves nothing.
        $again = $this->claims($this->postJson('/api/v1/activate', ['key' => $l->key] + self::FW)->assertOk());
        $this->assertSame($c['ends_on'], $again['ends_on']);
        // Counted as a trial, not as licensed.
        $this->assertSame(1, Firewall::onTrial()->count());
    }

    public function test_a_bought_licence_goes_on_the_registered_key(): void
    {
        $this->register()->assertOk();
        $key = Licence::sole()->key;
        $p = Partner::create(['name' => 'Rangkaian']);
        $bought = Licence::create(['key' => 'HBR-BUYY-BUYY-BUYY-BUYY', 'partner_id' => $p->id, 'months' => 12, 'status' => 'unused', 'model' => 'H100']);

        $r = $this->postJson('/api/v1/activate', ['key' => $bought->key] + self::FW)->assertOk()->assertJson(['result' => 'activated']);
        $c = $this->claims($r);
        $this->assertSame(['licence', $key, 'H100', now()->addMonths(12)->subDay()->toDateString()], [$c['kind'], $c['key'], $c['model'], $c['ends_on']]);
        $this->assertSame('attached', $bought->fresh()->status);
        $this->assertSame(1, PartnerLevels::licencesSold($p));

        // Sent again, as after a lost answer: nothing is added twice.
        $c2 = $this->claims($this->postJson('/api/v1/activate', ['key' => $bought->key] + self::FW)->assertOk());
        $this->assertSame([$key, $c['ends_on']], [$c2['key'], $c2['ends_on']]);
        // On another firewall it is in use.
        $this->postJson('/api/v1/activate', ['key' => $bought->key, 'uid' => 'fw-0002-zzzz'])->assertStatus(409);

        // A second licence adds its time.
        $more = Licence::create(['key' => 'HBR-MORE-MORE-MORE-MORE', 'months' => 24, 'status' => 'unused']);
        $c3 = $this->claims($this->postJson('/api/v1/activate', ['key' => $more->key] + self::FW)->assertOk());
        $this->assertSame([$key, now()->startOfDay()->addMonths(12)->addMonths(24)->subDay()->toDateString()], [$c3['key'], $c3['ends_on']]);
    }

    public function test_a_wrong_code_makes_nothing_and_runs_out(): void
    {
        $token = $this->postJson('/api/v1/register', self::WHO + self::FW)->assertOk()->json('token');
        $good = $this->code();
        $bad = $good === '000000' ? '111111' : '000000';
        // The right code from another firewall is no good either.
        $this->postJson('/api/v1/register/confirm', ['token' => $token, 'code' => $good, 'uid' => 'fw-other-0001'])->assertForbidden();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/register/confirm', ['token' => $token, 'code' => $bad] + self::FW)->assertForbidden()->assertJson(['reason' => 'wrong_code']);
        }
        $this->postJson('/api/v1/register/confirm', ['token' => $token, 'code' => $good] + self::FW)->assertForbidden();
        $this->assertSame([0, 0, 0], [User::count(), Licence::count(), Organisation::count()]);

        // An old code does not work.
        $token = $this->postJson('/api/v1/register', self::WHO + self::FW)->assertOk()->json('token');
        $code = $this->code();
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/register/confirm', ['token' => $token, 'code' => $code] + self::FW)->assertForbidden();
    }

    public function test_the_same_owner_adds_firewalls_and_the_same_machine_keeps_its_key(): void
    {
        $this->register()->assertOk();
        $first = Licence::sole();
        $this->travel(10)->days();
        $end = Firewall::sole()->trial_ends_at->toDateString();

        // Installed afresh: a new id, the same machine, so the same key and the same trial.
        $c = $this->claims($this->register(['uid' => 'fw-fresh-0001'] + self::FW)->assertOk()->assertJson(['account' => ['new' => false]]));
        $this->assertSame([$first->key, $end], [$c['key'], $c['ends_on']]);

        // Another machine gets a key of its own under the same account.
        $this->register(['uid' => 'fw-second-001', 'fingerprint' => str_repeat('b', 64)])->assertOk();
        $this->assertSame([2, 1, 1], [Licence::count(), User::count(), Organisation::count()]);

        // A firewall of one account is not taken by another.
        $this->register(['uid' => 'fw-second-001', 'fingerprint' => str_repeat('b', 64)], ['email' => 'lain@example.test'] + self::WHO)->assertStatus(409)->assertJson(['reason' => 'registered']);
        $this->assertSame([2, 1, 1], [Licence::count(), User::count(), Organisation::count()]);
    }

    public function test_team_and_partner_addresses_get_no_code(): void
    {
        User::create(['name' => 'Team', 'email' => 'team@example.test', 'password' => 'correct horse battery', 'kind' => 'administrator', 'status' => 'active']);
        $this->postJson('/api/v1/register', ['email' => 'team@example.test'] + self::WHO + self::FW)->assertOk()->assertJson(['result' => 'code_sent']);
        $this->assertDoesNotMatchRegularExpression('/\d{6}/', $this->mails()->last()->getTextBody());

        // A new password is for the portal's accounts only: nothing is sent.
        $n = $this->mails()->count();
        $this->post('/password', ['email' => 'team@example.test'])->assertRedirect('/confirm');
        $this->assertSame($n, $this->mails()->count());
    }

    public function test_registration_can_be_closed(): void
    {
        Setting::put('portal.register', 'off');
        $this->postJson('/api/v1/register', self::WHO + self::FW)->assertStatus(503)->assertJson(['reason' => 'closed']);
        $this->get('/register')->assertNotFound();
        $this->get('/sign-in')->assertOk()->assertDontSee('New here?');
    }

    public function test_a_customer_registers_in_the_portal_and_uses_the_key(): void
    {
        $this->get('/sign-in')->assertOk()->assertSee('New here?');
        $this->get('/register')->assertOk();
        $form = self::WHO + ['sector' => 'education', 'country' => 'Malaysia', 'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery', 'agree' => '1'];
        $this->post('/register', array_diff_key($form, ['agree' => 1]))->assertSessionHasErrors('agree');
        $this->post('/register', $form)->assertRedirect('/confirm');
        $this->get('/confirm')->assertOk()->assertSee('aminah@example.test');
        $this->assertSame(0, User::count());
        $this->post('/confirm', ['code' => $this->code()])->assertRedirect('/code/set-up');
        $this->get('/code/set-up')->assertOk();

        $u = User::sole();
        $this->assertTrue(Hash::check('correct horse battery', $u->password));
        $l = Licence::sole();
        $this->actingAs($u)->withSession(['portal.2fa' => $u->id, 'portal.started' => time()]);
        $this->get('/')->assertOk()->assertSee($l->key);
        $this->get('/licences')->assertOk()->assertSee($l->key)->assertSee('No licence yet');

        // The key typed on the firewall runs the trial under the customer's account.
        $c = $this->claims($this->postJson('/api/v1/activate', ['key' => $l->key] + self::FW)->assertOk()->assertJson(['result' => 'trial']));
        $this->assertSame($l->key, $c['key']);
        $this->get('/firewalls')->assertOk()->assertSee('gw1')->assertSee('Trial until');

        // Another key, up to the limit.
        Setting::put('portal.customer_keys', '1');
        $this->post('/licences/new-key')->assertRedirect('/licences');
        $this->post('/licences/new-key')->assertSessionHas('err');
        $this->assertSame(2, Licence::count());

        // A licence bought is added in the portal, once; the firewall sees it at its next check.
        $bought = Licence::create(['key' => 'HBR-BUYY-BUYY-BUYY-BUYY', 'months' => 12, 'status' => 'unused']);
        $this->post('/licences/add', ['licence' => strtolower($bought->key), 'key' => $l->id])->assertSessionHas('ok');
        $this->post('/licences/add', ['licence' => $bought->key, 'key' => $l->id])->assertSessionHasErrors('licence');
        $c = $this->claims($this->postJson('/api/v1/activate', ['key' => $l->key] + self::FW)->assertOk()->assertJson(['result' => 'activated']));
        $this->assertSame(['licence', $l->key], [$c['kind'], $c['key']]);
        $this->get('/licences')->assertOk()->assertSee('Added to another key');

        // Not onto somebody else's key, and not somebody else's licence.
        $other = Organisation::create(['name' => 'Lain']);
        $theirs = Licence::create(['key' => 'HBR-THEY-THEY-THEY-THEY', 'organisation_id' => $other->id, 'months' => 0, 'status' => 'registered', 'registered_at' => now()]);
        $sold = Licence::create(['key' => 'HBR-SOLD-SOLD-SOLD-SOLD', 'organisation_id' => $other->id, 'months' => 12, 'status' => 'unused']);
        $this->post('/licences/add', ['licence' => $bought->key, 'key' => $theirs->id])->assertNotFound();
        $this->post('/licences/add', ['licence' => $sold->key, 'key' => $l->id])->assertSessionHasErrors('licence');
    }

    public function test_an_account_made_from_a_firewall_sets_its_password(): void
    {
        $this->register()->assertOk();
        $this->post('/password', ['email' => 'aminah@example.test'])->assertRedirect('/confirm');
        $code = $this->code();
        $this->post('/confirm', ['code' => $code, 'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery'])->assertRedirect('/sign-in');
        $this->post('/sign-in', ['email' => 'aminah@example.test', 'password' => 'correct horse battery'])->assertRedirect('/code/set-up');

        // Registering again in the portal changes nothing about the account.
        $this->post('/register', self::WHO + ['sector' => 'education', 'country' => 'Malaysia', 'password' => 'another long password', 'password_confirmation' => 'another long password', 'agree' => '1'])->assertRedirect('/confirm');
        $this->assertStringContainsString('has an account already', $this->mails()->last()->getTextBody());
        $this->assertTrue(Hash::check('correct horse battery', User::sole()->password));
    }
}
