<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\MeshCard;
use App\Models\Organisation;
use App\Support\LicenceSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

// Site meshes: one sealed card for each firewall, read by the others of the same account.
class MeshApiTest extends TestCase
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

    private function firewall(string $uid, ?Organisation $org): array
    {
        $r = $this->postJson('/api/v1/activate', ['uid' => $uid, 'hostname' => 'gw-'.$uid])->assertOk()->json();
        Firewall::where('uid', $uid)->update(['organisation_id' => $org?->id]);

        return ['uid' => $uid, 'licence' => $r['licence'], 'signature' => $r['signature']];
    }

    public function test_sites_of_one_account_leave_cards_read_them_and_leave(): void
    {
        $org = Organisation::create(['name' => 'Acme']);
        $a = $this->firewall('fw-mesh-000a', $org);
        $b = $this->firewall('fw-mesh-000b', $org);
        $c = $this->firewall('fw-mesh-000c', $org);
        $mesh = str_repeat('ab', 32);

        // Nobody finds a mesh before its first card.
        $this->postJson('/api/v1/links/mesh/cards', $b + ['mesh' => $mesh])->assertStatus(404)->assertJson(['reason' => 'no_mesh']);
        $this->postJson('/api/v1/links/mesh/card', $a + ['mesh' => $mesh, 'card' => 'QQ=='])->assertOk()->assertJson(['result' => 'kept'])->assertJsonCount(1, 'cards');
        $this->postJson('/api/v1/links/mesh/cards', $b + ['mesh' => $mesh])->assertOk()->assertJsonPath('cards.0.uid', 'fw-mesh-000a')->assertJsonPath('cards.0.mine', false);
        $this->postJson('/api/v1/links/mesh/card', $b + ['mesh' => $mesh, 'card' => 'Qg=='])->assertOk()->assertJsonCount(2, 'cards');
        // A card is replaced, never doubled.
        $this->postJson('/api/v1/links/mesh/card', $b + ['mesh' => $mesh, 'card' => 'QjI='])->assertOk()->assertJsonCount(2, 'cards')->assertJsonPath('cards.1.card', 'QjI=')->assertJsonPath('cards.1.mine', true);
        $this->postJson('/api/v1/links/mesh/card', $c + ['mesh' => $mesh, 'card' => 'Qw=='])->assertOk()->assertJsonCount(3, 'cards');

        // A member removes a site that is gone; a site leaves by itself.
        $this->postJson('/api/v1/links/mesh/leave', $a + ['mesh' => $mesh, 'site' => 'fw-mesh-000c'])->assertOk()->assertJson(['result' => 'left', 'count' => 1]);
        $this->postJson('/api/v1/links/mesh/leave', $b + ['mesh' => $mesh])->assertOk()->assertJson(['count' => 1]);
        $this->postJson('/api/v1/links/mesh/cards', $a + ['mesh' => $mesh])->assertOk()->assertJsonCount(1, 'cards');
        // Who is not in the mesh removes nobody.
        $this->postJson('/api/v1/links/mesh/leave', $b + ['mesh' => $mesh, 'site' => 'fw-mesh-000a'])->assertStatus(404);
        $this->assertSame(1, MeshCard::count());
    }

    public function test_another_account_and_an_unregistered_firewall_get_nothing(): void
    {
        $a = $this->firewall('fw-mesh-100a', Organisation::create(['name' => 'Acme']));
        $other = $this->firewall('fw-mesh-100b', Organisation::create(['name' => 'Other']));
        $none = $this->firewall('fw-mesh-100c', null);
        $mesh = str_repeat('12', 32);

        $this->postJson('/api/v1/links/mesh/card', $none + ['mesh' => $mesh, 'card' => 'eA=='])->assertStatus(403)->assertJson(['reason' => 'not_registered']);
        $this->postJson('/api/v1/links/mesh/card', $a + ['mesh' => $mesh, 'card' => 'eA=='])->assertOk();
        $this->postJson('/api/v1/links/mesh/cards', $other + ['mesh' => $mesh])->assertStatus(404);
        $this->postJson('/api/v1/links/mesh/card', $other + ['mesh' => $mesh, 'card' => 'eA=='])->assertStatus(404);
        $this->postJson('/api/v1/links/mesh/leave', $other + ['mesh' => $mesh, 'site' => 'fw-mesh-100a'])->assertStatus(404);
        // A forged licence answer is nobody.
        $this->postJson('/api/v1/links/mesh/cards', ['uid' => 'fw-mesh-100b', 'licence' => $a['licence'], 'signature' => $a['signature'], 'mesh' => $mesh])->assertStatus(403);
        $this->assertSame(1, MeshCard::count());
    }
}
