<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\FirewallController;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Partner;
use App\Models\User;
use App\Support\LicenceSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstStartTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '0123456789abcdef01234567';

    private const WORD = 'ABCDEFGH234567AB';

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

    private function link(): string
    {
        $m = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getTextBody();
        $this->assertSame(1, preg_match('~/confirm-firewall/([A-Za-z0-9]{48})~', $m, $x), $m);

        return $x[0];
    }

    private function fw(string $fp = 'a'): array
    {
        return ['uid' => 'fw-'.self::ID, 'hostname' => 'gw1', 'fingerprint' => str_repeat($fp, 64)];
    }

    public function test_an_address_alone_starts_the_trial_and_a_letter_makes_it_theirs(): void
    {
        $r = $this->postJson('/api/v1/register/now', $this->fw() + ['email' => 'Aminah@example.test', 'organisation' => 'Sekolah Contoh'])->assertOk()->assertJson(['result' => 'trial', 'letter' => true])->json();
        $this->assertArrayNotHasKey('key', json_decode($r['licence'], true));
        $this->assertSame(0, User::count(), 'no account before the address is confirmed');

        $link = $this->link();
        $this->get($link)->assertOk()->assertSee('Yes, this is mine');
        $this->assertSame(0, User::count(), 'opening the link alone does nothing');
        $this->post($link)->assertOk()->assertSee('The firewall is yours');
        $this->post($link)->assertStatus(410);
        $u = User::where('email', 'aminah@example.test')->firstOrFail();
        $this->assertSame('Sekolah Contoh', Organisation::find($u->organisation_id)->name);

        // The firewall is told its key by itself; other hardware with the same id is not.
        $c = json_decode($this->postJson('/api/v1/activate', $this->fw())->assertOk()->json('licence'), true);
        $this->assertSame(['trial', Licence::first()->key], [$c['kind'], $c['key']]);
        $this->assertArrayNotHasKey('key', json_decode($this->postJson('/api/v1/activate', $this->fw('b'))->assertOk()->json('licence'), true));
    }

    public function test_by_phone_the_code_is_the_one_the_firewall_works_out(): void
    {
        $at = '/r/'.self::ID.'/'.self::WORD;
        // The same figure stands in the firewall's own test (licence/first_test.go).
        $this->assertSame('984K NLFX', $code = FirewallController::code('fw-'.self::ID, self::WORD));
        $this->get($at)->assertOk()->assertSee('Register this firewall');
        $this->post($at, ['email' => 'a@example.test', 'organisation' => 'Rumah'])->assertSessionHasErrors('agree');
        $this->post($at, ['email' => 'a@example.test', 'organisation' => 'Rumah', 'agree' => 1])->assertOk()->assertSee($code)->assertSee('A letter is on its way');
        $this->post($this->link())->assertSee('The firewall is yours');
        $f = Firewall::firstOrFail();
        $this->assertNotNull($f->licence_id);
        $c = json_decode($this->postJson('/api/v1/activate', $this->fw())->assertOk()->json('licence'), true);
        $this->assertSame($f->licence->key, $c['key']);
        $this->get('/r/'.self::ID.'/short')->assertNotFound();
    }

    public function test_a_letter_cannot_take_another_ones_firewall(): void
    {
        $theirs = Organisation::create(['name' => 'Lain']);
        $l = Licence::create(['key' => 'HBR-AAAA-BBBB-CCCC-EEEE', 'organisation_id' => $theirs->id, 'months' => 12]);
        $this->postJson('/api/v1/activate', $this->fw() + ['key' => $l->key])->assertOk();
        $this->post('/r/'.self::ID.'/'.self::WORD, ['email' => 'thief@example.test', 'organisation' => 'X', 'agree' => 1])->assertOk();
        $this->post($this->link())->assertSee('another account');
        $this->assertSame($l->id, Firewall::first()->licence_id);

        // A partner's address is told so by e-mail, and the page says nothing of it.
        $p = Partner::create(['name' => 'P']);
        User::create(['name' => 'P', 'email' => 'p@example.test', 'password' => 'correct horse battery', 'kind' => 'partner', 'status' => 'active'])->forceFill(['partner_id' => $p->id])->save();
        $this->post('/r/'.self::ID.'/'.self::WORD, ['email' => 'p@example.test', 'organisation' => 'X', 'agree' => 1])->assertOk()->assertSee('A letter is on its way');
        $this->assertStringContainsString('cannot be used', app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getSubject());
    }
}
