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
        $this->assertSame(['activated', 'activated', 'refused'], Activation::orderBy('id')->pluck('result')->all());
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
}
