<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\Organisation;
use App\Models\SiteLink;
use App\Support\LicenceSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

// Site links: a sealed package left by one firewall, taken once by another firewall of the
// same account, answered, read and removed.
class SiteLinkApiTest extends TestCase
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
        foreach (['act-m', 'act-h', 'lnk-m', 'lnk-h'] as $k) {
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

    // A firewall with the answer the portal signed for it, in an organisation or in none.
    private function firewall(string $uid, ?Organisation $org): array
    {
        $r = $this->postJson('/api/v1/activate', ['uid' => $uid, 'hostname' => 'gw-'.$uid])->assertOk()->json();
        Firewall::where('uid', $uid)->update(['organisation_id' => $org?->id]);

        return ['uid' => $uid, 'licence' => $r['licence'], 'signature' => $r['signature']];
    }

    public function test_two_sites_of_one_account_are_joined_and_nothing_stays(): void
    {
        $org = Organisation::create(['name' => 'Acme']);
        $a = $this->firewall('fw-link-000a', $org);
        $b = $this->firewall('fw-link-000b', $org);
        $c = $this->firewall('fw-link-000c', $org);
        $id = str_repeat('ab', 32);

        $this->postJson('/api/v1/links', $a + ['id' => $id, 'package' => 'c2VhbGVk', 'hours' => 24])->assertOk()->assertJson(['result' => 'kept']);
        $this->postJson('/api/v1/links/state', $a + ['ids' => [$id]])->assertOk()->assertJsonPath('links.0.state', 'waiting');

        // The maker cannot take its own, B takes it (twice is the same), C then finds nothing.
        $this->postJson('/api/v1/links/take', $a + ['id' => $id])->assertStatus(404);
        $this->postJson('/api/v1/links/take', $b + ['id' => $id])->assertOk()->assertJson(['result' => 'given', 'package' => 'c2VhbGVk']);
        $this->postJson('/api/v1/links/take', $b + ['id' => $id])->assertOk();
        $this->postJson('/api/v1/links/take', $c + ['id' => $id])->assertStatus(404)->assertJson(['reason' => 'no_code']);
        $this->postJson('/api/v1/links/answer', $c + ['id' => $id, 'package' => 'eA=='])->assertStatus(404);

        $this->postJson('/api/v1/links/answer', $b + ['id' => $id, 'package' => 'YW5zd2Vy'])->assertOk();
        $this->postJson('/api/v1/links/state', $a + ['ids' => [$id, str_repeat('cd', 32)]])->assertOk()
            ->assertJsonPath('links.0.state', 'answered')->assertJsonPath('links.0.answer', 'YW5zd2Vy')->assertJsonPath('links.1.state', 'gone');
        // B cannot read A's list or forget A's link.
        $this->postJson('/api/v1/links/state', $b + ['ids' => [$id]])->assertOk()->assertJsonPath('links.0.state', 'gone');
        $this->postJson('/api/v1/links/forget', $b + ['ids' => [$id]])->assertOk()->assertJson(['count' => 0]);

        $this->postJson('/api/v1/links/forget', $a + ['ids' => [$id]])->assertOk()->assertJson(['result' => 'forgotten', 'count' => 1]);
        $this->assertSame(0, SiteLink::count());
    }

    public function test_another_account_an_unregistered_firewall_and_a_late_code_get_nothing(): void
    {
        $a = $this->firewall('fw-link-100a', Organisation::create(['name' => 'Acme']));
        $other = $this->firewall('fw-link-100b', Organisation::create(['name' => 'Other']));
        $none = $this->firewall('fw-link-100c', null);
        $id = str_repeat('12', 32);

        $this->postJson('/api/v1/links', $none + ['id' => $id, 'package' => 'eA==', 'hours' => 24])->assertStatus(403)->assertJson(['reason' => 'not_registered']);
        $this->postJson('/api/v1/links', $a + ['id' => $id, 'package' => 'eA==', 'hours' => 1])->assertOk();
        $this->postJson('/api/v1/links', $a + ['id' => $id, 'package' => 'eA==', 'hours' => 1])->assertStatus(409);
        $this->postJson('/api/v1/links/take', $other + ['id' => $id])->assertStatus(404);
        $this->assertNull(SiteLink::first()->taken_by_id);

        // A forged licence answer is nobody.
        $this->postJson('/api/v1/links/take', ['uid' => 'fw-link-100b', 'licence' => $a['licence'], 'signature' => $a['signature'], 'id' => $id])->assertStatus(403);

        $this->travel(2)->hours();
        $this->postJson('/api/v1/links/state', $a + ['ids' => [$id]])->assertOk()->assertJsonPath('links.0.state', 'gone');
        $this->assertSame(0, SiteLink::count());
    }
}
