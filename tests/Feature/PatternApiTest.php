<?php

namespace Tests\Feature;

use App\Models\Firewall;
use App\Models\PatternReport;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\LicenceSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

// Patterns from firewalls whose admin chose to share: taken only from a firewall this portal
// signed a licence answer for, kept without any address, and shown to the team to study.
class PatternApiTest extends TestCase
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
        foreach (['act-m', 'act-h', 'pat-m', 'pat-h'] as $k) {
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

    // A firewall on trial, with the answer the portal signed for it.
    private function firewall(string $uid): array
    {
        $r = $this->postJson('/api/v1/activate', ['uid' => $uid, 'hostname' => 'gw-'.$uid])->assertOk()->json();

        return ['uid' => $uid, 'licence' => $r['licence'], 'signature' => $r['signature'], 'version' => '1.0.0', 'pack' => '2026.12.21'];
    }

    private function tool(array $seen = []): array
    {
        return ['method' => '', 'path' => '', 'target' => 'ua', 'param' => '', 'match' => 'contains', 'value' => 'flood-tool', 'action' => 'refuse',
            'seen' => $seen + ['day' => '2026-12-21', 'requests' => 1000, 'met' => 700, 'let_through' => 100, 'addresses' => 40, 'seconds' => 70, 'peak' => 55]];
    }

    public function test_a_known_firewall_sends_its_patterns(): void
    {
        $fw = $this->firewall('fw-pattern-0001');
        $path = ['method' => 'post', 'path' => '/wp-login.php', 'target' => 'path', 'match' => 'starts', 'value' => '/wp-login.php', 'action' => 'refuse'];
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [$this->tool(), $path]])->assertOk()->assertJson(['result' => 'received', 'count' => 2]);

        $this->assertSame(2, PatternReport::count());
        $p = PatternReport::where('target', 'ua')->first();
        $this->assertSame('flood-tool', $p->value);
        $this->assertSame(700, (int) $p->met);
        $this->assertSame('new', $p->status);
        $this->assertSame('2026.12.21', $p->pack);
        $this->assertSame(Firewall::where('uid', 'fw-pattern-0001')->value('id'), $p->firewall_id);
        $this->assertSame('POST', PatternReport::where('target', 'path')->value('method'));
        // No address is kept with a pattern.
        $this->assertStringNotContainsString('127.0.0.1', json_encode(PatternReport::all()->toArray()));
    }

    public function test_sent_again_it_moves_the_figures_and_keeps_the_decision(): void
    {
        $fw = $this->firewall('fw-pattern-0002');
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [$this->tool()]])->assertOk();
        PatternReport::first()->update(['status' => 'studying', 'note' => 'looks real']);
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [$this->tool(['met' => 4000, 'requests' => 5000, 'day' => '2026-12-22'])]])->assertOk();

        $this->assertSame(1, PatternReport::count());
        $p = PatternReport::first();
        $this->assertSame(4000, (int) $p->met);
        $this->assertSame('studying', $p->status);
        $this->assertSame('looks real', $p->note);
        // A second firewall with the same pattern is a second row of the same pattern.
        $this->postJson('/api/v1/patterns', $this->firewall('fw-pattern-0003') + ['patterns' => [$this->tool()]])->assertOk();
        $this->assertSame(2, PatternReport::first()->firewalls());
    }

    public function test_it_is_refused_without_the_signed_answer_of_that_firewall(): void
    {
        $fw = $this->firewall('fw-pattern-0004');
        $other = $this->firewall('fw-pattern-0005');
        $this->postJson('/api/v1/patterns', ['signature' => base64_encode(str_repeat('x', 64))] + $fw + ['patterns' => [$this->tool()]])->assertStatus(403)->assertJson(['result' => 'refused']);
        $this->postJson('/api/v1/patterns', ['uid' => 'fw-pattern-0004'] + $other + ['patterns' => [$this->tool()]])->assertStatus(403);
        $this->postJson('/api/v1/patterns', ['uid' => 'fw-pattern-0004', 'patterns' => [$this->tool()]])->assertStatus(422);
        $this->assertSame(0, PatternReport::count());
    }

    public function test_a_rule_that_lets_through_or_looks_at_nothing_is_not_taken(): void
    {
        $fw = $this->firewall('fw-pattern-0006');
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [['action' => 'allow', 'target' => 'ua', 'match' => 'contains', 'value' => 'monitor']]])->assertStatus(422);
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [['action' => 'refuse']]])->assertOk()->assertJson(['count' => 0]);
        $this->assertSame(0, PatternReport::count());
    }

    public function test_it_can_be_closed_in_the_settings(): void
    {
        $fw = $this->firewall('fw-pattern-0007');
        Setting::put('api.patterns', 'off');
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [$this->tool()]])->assertStatus(503)->assertJson(['result' => 'refused', 'reason' => 'closed']);
    }

    public function test_the_team_reads_a_pattern_and_decides(): void
    {
        $fw = $this->firewall('fw-pattern-0008');
        $this->postJson('/api/v1/patterns', $fw + ['patterns' => [$this->tool()]])->assertOk();
        $p = PatternReport::first();
        $u = User::firstOrCreate(['email' => 'superadmin@example.test'], ['name' => 'Super Admin Person', 'password' => 'correct horse battery',
            'kind' => 'staff', 'status' => 'active', 'role_id' => Role::where('name', 'Super Admin')->value('id')]);
        $su = $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);
        $base = '/'.config('admin.path').'/patterns';

        $su->get($base)->assertOk()->assertSee('flood-tool')->assertSee('700 of 1,000 requests')->assertDontSee('Add pattern');
        $su->get($base.'/new')->assertNotFound();
        $su->get($base.'/'.$p->id)->assertOk()->assertSee('flood-tool')->assertSee('gw-fw-pattern-0008');
        $su->put($base.'/'.$p->id, ['status' => 'accepted', 'note' => 'Became rule 9123'])->assertRedirect();
        $this->assertSame('accepted', $p->fresh()->status);
        $su->get($base.'?status=accepted')->assertOk()->assertSee('In the rule pack');
    }
}
