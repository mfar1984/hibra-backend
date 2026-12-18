<?php

namespace Tests\Feature;

use App\Models\Activation;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Setting;
use App\Support\LicenceSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ActivationApiTest extends TestCase
{
    use RefreshDatabase;

    private string $keyFile;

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

    private ?string $backup = null;

    protected function tearDown(): void
    {
        if (isset($this->keyFile)) {
            $this->backup !== null ? file_put_contents($this->keyFile, $this->backup) : @unlink($this->keyFile);
        }
        parent::tearDown();
    }

    private function verify(array $json): array
    {
        $pub = base64_decode(LicenceSigner::publicKey());
        $this->assertTrue(sodium_crypto_sign_verify_detached(base64_decode($json['signature']), $json['licence'], $pub));

        return json_decode($json['licence'], true);
    }

    public function test_a_key_activates_once_and_is_signed(): void
    {
        $org = Organisation::create(['name' => 'Sekolah Contoh']);
        $l = Licence::create(['key' => 'HBR-AAAA-BBBB-CCCC-DDDD', 'organisation_id' => $org->id, 'months' => 12, 'model' => 'H100']);

        $r = $this->postJson('/api/v1/activate', ['key' => 'hbr-aaaa-bbbb-cccc-dddd ', 'uid' => 'fw-0001-abcd', 'hostname' => 'gw1'])->assertOk()->json();
        $this->assertSame('activated', $r['result']);
        $c = $this->verify($r);
        $this->assertSame(['licence', 'HBR-AAAA-BBBB-CCCC-DDDD', 'fw-0001-abcd', 'Sekolah Contoh'], [$c['kind'], $c['key'], $c['uid'], $c['organisation']]);
        $this->assertSame(now()->addMonths(12)->subDay()->toDateString(), $c['ends_on']);

        $l->refresh();
        $this->assertSame('active', $l->status);
        $fw = Firewall::where('uid', 'fw-0001-abcd')->first();
        $this->assertSame($l->id, $fw->licence_id);
        $this->assertSame($org->id, $fw->organisation_id);

        // The same firewall again is a check; another firewall is refused.
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-0001-abcd'])->assertOk();
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-0002-zzzz'])->assertStatus(409)->assertJson(['reason' => 'in_use']);
        // A check that changes nothing is not kept in the history.
        $this->assertSame(['activated', 'refused'], Activation::orderBy('id')->pluck('result')->all());
    }

    public function test_unknown_suspended_and_ended_keys_are_refused(): void
    {
        $this->postJson('/api/v1/activate', ['key' => 'HBR-NOPE-NOPE-NOPE-NOPE', 'uid' => 'fw-0001-abcd'])->assertNotFound()->assertJson(['reason' => 'unknown_key']);
        Licence::create(['key' => 'HBR-SSSS-SSSS-SSSS-SSSS', 'status' => 'suspended']);
        $this->postJson('/api/v1/activate', ['key' => 'HBR-SSSS-SSSS-SSSS-SSSS', 'uid' => 'fw-0001-abcd'])->assertForbidden()->assertJson(['reason' => 'suspended']);
        $old = Licence::create(['key' => 'HBR-EEEE-EEEE-EEEE-EEEE', 'status' => 'active', 'starts_on' => now()->subYears(2), 'ends_on' => now()->subYear()]);
        $this->postJson('/api/v1/activate', ['key' => $old->key, 'uid' => 'fw-0001-abcd'])->assertForbidden()->assertJson(['reason' => 'expired']);
        $this->assertSame('expired', $old->fresh()->status);
    }

    public function test_no_key_starts_the_trial_once(): void
    {
        $r = $this->postJson('/api/v1/activate', ['uid' => 'fw-trial-0001'])->assertOk()->json();
        $c = $this->verify($r);
        $this->assertSame('trial', $c['kind']);
        $this->assertSame(now()->addDays(30)->toDateString(), $c['ends_on']);
        $this->travel(5)->days();
        $again = $this->verify($this->postJson('/api/v1/activate', ['uid' => 'fw-trial-0001'])->json());
        $this->assertSame($c['ends_on'], $again['ends_on']);
    }

    public function test_bad_ids_switch_off_and_missing_key(): void
    {
        $this->postJson('/api/v1/activate', ['uid' => 'bad id!'])->assertStatus(422);
        Setting::put('api.activations', 'off');
        $this->postJson('/api/v1/activate', ['uid' => 'fw-0001-abcd'])->assertStatus(503)->assertJson(['reason' => 'closed']);
        Setting::put('api.activations', 'on');
        unlink(LicenceSigner::path());
        $this->postJson('/api/v1/activate', ['uid' => 'fw-0001-abcd'])->assertStatus(503)->assertJson(['reason' => 'not_ready']);
    }

    public function test_the_same_machine_installed_afresh_takes_its_key_along(): void
    {
        $fp = str_repeat('a', 64);
        $l = Licence::create(['key' => 'HBR-MOVE-MOVE-MOVE-MOVE', 'months' => 12]);
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-old-install', 'fingerprint' => $fp])->assertOk();

        // Other hardware: refused. The same hardware with a new id: the key moves.
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-other-box', 'fingerprint' => str_repeat('b', 64)])->assertStatus(409);
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-new-install', 'fingerprint' => $fp])->assertOk();
        $this->assertSame($l->id, Firewall::where('uid', 'fw-new-install')->value('licence_id'));
        $this->assertNull(Firewall::where('uid', 'fw-old-install')->value('licence_id'));
        $this->assertTrue(Activation::where('reason', 'like', '%fresh install%')->exists());
    }

    public function test_an_id_from_other_hardware_is_marked_and_not_cut_off(): void
    {
        $l = Licence::create(['key' => 'HBR-COPY-COPY-COPY-COPY', 'months' => 12]);
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-copied-id', 'fingerprint' => str_repeat('a', 64)])->assertOk();
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-copied-id', 'fingerprint' => str_repeat('c', 64)])->assertOk();
        $fw = Firewall::where('uid', 'fw-copied-id')->first();
        $this->assertNotNull($fw->copy_suspected_at);
        $this->assertSame('copy', $fw->checkState());
        $this->assertSame(1, Activation::where('reason', 'like', '%other hardware%')->count());
        // Asked again from the copy: noted once, not every day.
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-copied-id', 'fingerprint' => str_repeat('c', 64)])->assertOk();
        $this->assertSame(1, Activation::where('reason', 'like', '%other hardware%')->count());
    }

    public function test_a_public_name_is_made_when_turned_on_and_taken_away_when_off(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'api.cloudflare.com/*' => \Illuminate\Support\Facades\Http::response(['success' => true, 'result' => ['id' => 'rec123']]),
        ]);
        Setting::put('cloudflare.zone', 'zone1');
        Setting::put('cloudflare.token', 'token1');
        Setting::put('cloudflare.domain', 'hibraos.com');
        $l = Licence::create(['key' => 'HBR-NAME-NAME-NAME-NAME', 'months' => 12]);

        $r = $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-named-0001', 'public_name' => true])->assertOk()->json();
        $fw = Firewall::where('uid', 'fw-named-0001')->first();
        $this->assertSame($fw->public_id.'.fw.hibraos.com', $r['public_name']);
        $this->assertSame('synced', $r['public_name_status']);
        $this->assertStringNotContainsString('fw-named', $r['public_name']);

        // A daily check from the same address sends nothing new.
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-named-0001', 'public_name' => true])->assertOk();
        \Illuminate\Support\Facades\Http::assertSentCount(1);

        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-named-0001', 'public_name' => false])->assertOk()->assertJson(['public_name' => null]);
        $this->assertSame(0, \App\Models\PublicName::count());

        // A trial gets no name.
        $t = $this->postJson('/api/v1/activate', ['uid' => 'fw-trial-0001', 'public_name' => true])->assertOk()->json();
        $this->assertArrayNotHasKey('public_name', $t);
    }

    public function test_renewing_keeps_the_key_and_moves_the_end(): void
    {
        $l = Licence::create(['key' => 'HBR-RENW-RENW-RENW-RENW', 'months' => 12]);
        \App\Support\Licences::renew($l, 12);
        $this->assertSame(24, $l->fresh()->months); // never activated: just longer

        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-renew-0001'])->assertOk();
        $end = $l->fresh()->ends_on->copy();
        \App\Support\Licences::renew($l->fresh(), 12);
        $this->assertSame($end->copy()->addDay()->addMonths(12)->subDay()->toDateString(), $l->fresh()->ends_on->toDateString());

        // Ended: counts from today, and the firewall gets it at its next check.
        $l->forceFill(['ends_on' => now()->subDays(5), 'status' => 'expired'])->save();
        \App\Support\Licences::renew($l->fresh(), 12);
        $this->assertSame(['active', now()->addMonths(12)->subDay()->toDateString()], [$l->fresh()->status, $l->fresh()->ends_on->toDateString()]);
        $c = $this->verify($this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-renew-0001'])->assertOk()->json());
        $this->assertSame($l->fresh()->ends_on->toDateString(), $c['ends_on']);
    }

    public function test_a_firewall_that_turns_the_daily_check_off_shows_as_private(): void
    {
        $l = Licence::create(['key' => 'HBR-PRIV-PRIV-PRIV-PRIV', 'months' => 12]);
        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-private-01', 'daily' => false])->assertOk();
        $fw = Firewall::where('uid', 'fw-private-01')->first();
        $fw->forceFill(['last_seen_at' => now()->subDays(60)])->save();
        $this->assertSame('private', $fw->fresh()->checkState());
        $this->assertTrue(Activation::where('reason', 'like', '%private%')->exists());

        $this->postJson('/api/v1/activate', ['key' => $l->key, 'uid' => 'fw-private-01', 'daily' => true])->assertOk();
        $this->assertNull($fw->fresh()->private_since);
    }
}
