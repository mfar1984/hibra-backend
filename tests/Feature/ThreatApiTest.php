<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\ThreatReport;
use App\Support\LicenceSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

// Attack reports from firewalls whose admin agreed to share: taken only from a firewall this
// portal signed a licence answer for, and only about addresses of the internet.
class ThreatApiTest extends TestCase
{
    use RefreshDatabase;

    private string $keyFile;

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
        foreach (['act-m', 'act-h', 'thr-m', 'thr-h'] as $k) {
            RateLimiter::clear($k.'|127.0.0.1');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->keyFile)) {
            $this->backup !== null ? file_put_contents($this->keyFile, $this->backup) : @unlink($this->keyFile);
        }
        parent::tearDown();
    }

    public function test_a_known_firewall_reports_attacks_and_stops(): void
    {
        $r = $this->postJson('/api/v1/activate', ['uid' => 'fw-threat-0001', 'hostname' => 'gw'])->assertOk()->json();
        $who = ['uid' => 'fw-threat-0001', 'licence' => $r['licence'], 'signature' => $r['signature']];
        $scan = ['kind' => 'scan', 'source' => '8.8.4.4', 'country' => 'us', 'port' => 22, 'hits' => 40, 'first' => '2026-12-22T01:00:00Z', 'last' => '2026-12-22T01:05:00Z'];

        // Someone without the signed answer is refused, and nothing is kept.
        $this->postJson('/api/v1/threats', ['signature' => 'AAAA'] + $who + ['reports' => [$scan]])->assertStatus(403)->assertJsonPath('reason', 'unknown');
        $this->assertSame(0, ThreatReport::count());

        // An address of a private network is the customer's own: it is left out.
        $this->postJson('/api/v1/threats', $who + ['reports' => [$scan, ['kind' => 'attack', 'source' => '192.168.1.20', 'hits' => 3]]])
            ->assertOk()->assertJsonPath('count', 1);
        $fw = Firewall::where('uid', 'fw-threat-0001')->first();
        $this->assertTrue((bool) $fw->sharing);
        $this->assertNotNull($fw->sharing_since);
        $row = ThreatReport::sole();
        $this->assertSame(['scan', '8.8.4.4', 'US', 22, 40], [$row->kind, $row->source_ip, $row->country, $row->port, $row->hits]);

        // More of the same adds up in one line.
        $this->postJson('/api/v1/threats', $who + ['reports' => [['hits' => 5, 'last' => '2026-12-22T02:00:00Z'] + $scan]])->assertOk();
        $row = ThreatReport::sole();
        $this->assertSame(45, $row->hits);
        $this->assertSame('2026-12-22 02:00:00', $row->last_seen->format('Y-m-d H:i:s'));

        // A kind the portal does not know is refused whole.
        $this->postJson('/api/v1/threats', $who + ['reports' => [['kind' => 'gossip'] + $scan]])->assertStatus(422);

        // The admin turned sharing off.
        $this->postJson('/api/v1/threats', $who + ['stop' => true])->assertOk();
        $this->assertFalse((bool) $fw->fresh()->sharing);
    }
}
