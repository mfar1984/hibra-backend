<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\PartnerApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnerApplicationApiTest extends TestCase
{
    use RefreshDatabase;

    private array $form = [
        'company' => 'Example Net', 'country' => 'Malaysia', 'state' => 'Sarawak', 'city' => 'Sibu', 'staff' => '1-5',
        'contact_name' => 'Sam', 'position' => 'Director', 'email' => 'sam@example.test', 'phone' => '+60 12-345 6789',
        'activities' => ['resell', 'install'], 'sectors' => ['schools'], 'message' => 'Hello', 'ip' => '203.0.113.7',
    ];

    public function test_needs_a_valid_key(): void
    {
        $this->postJson('/api/v1/partner-applications', $this->form)->assertStatus(401);
        $this->postJson('/api/v1/partner-applications', $this->form, ['Authorization' => 'Bearer hk_wrong'])->assertStatus(401);
        [$k, $plain] = ApiKey::issue('hibra.org', null);
        $k->forceFill(['revoked_at' => now()])->save();
        $this->postJson('/api/v1/partner-applications', $this->form, ['Authorization' => 'Bearer '.$plain])->assertStatus(401);
        $this->assertSame(0, PartnerApplication::count());
    }

    public function test_stores_once_and_checks_the_choices(): void
    {
        [, $plain] = ApiKey::issue('hibra.org', null);
        $h = ['Authorization' => 'Bearer '.$plain];
        $this->postJson('/api/v1/partner-applications', $this->form, $h)->assertCreated();
        $this->postJson('/api/v1/partner-applications', $this->form, $h)->assertOk()->assertJson(['duplicate' => true]);
        $a = PartnerApplication::sole();
        $this->assertSame(['resell', 'install'], $a->activities);
        $this->assertSame('203.0.113.7', $a->ip);

        $bad = ['activities' => ['hacking']] + $this->form;
        $bad['email'] = 'other@example.test';
        $this->postJson('/api/v1/partner-applications', $bad, $h)->assertStatus(422)->assertJsonValidationErrors('activities.0');
    }
}
