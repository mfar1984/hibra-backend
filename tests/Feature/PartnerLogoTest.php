<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Partner logos for the Partner Locator: sent with the application, approved with it,
// changed from the portal with the admin's approval, and shown only for listed partners.
class PartnerLogoTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): self
    {
        $u = User::firstOrCreate(['email' => 'su@example.test'], ['name' => 'Admin', 'password' => 'correct horse battery', 'kind' => 'staff', 'status' => 'active', 'role_id' => Role::where('name', 'Super Admin')->value('id')]);

        return $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);
    }

    private function url(string $p): string
    {
        return '/'.config('admin.path').'/'.$p;
    }

    public function test_the_logo_travels_from_the_application_to_the_locator(): void
    {
        Storage::fake('local');
        [, $plain] = ApiKey::issue('hibra.org', null);
        $form = ['company' => 'Logo Net', 'country' => 'Malaysia', 'state' => 'Sabah', 'city' => 'Tawau', 'contact_name' => 'Sam',
            'email' => 'sam@example.test', 'phone' => '+60 12-345 6789', 'activities' => ['resell', 'isp'], 'sectors' => ['schools']];
        $h = ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json'];

        // Only a PNG up to 2 MB.
        $this->post('/api/v1/partner-applications', $form + ['logo' => UploadedFile::fake()->image('logo.jpg', 200, 80)], $h)->assertStatus(422)->assertJsonValidationErrors('logo');
        $this->post('/api/v1/partner-applications', $form + ['logo' => UploadedFile::fake()->image('logo.png', 200, 80)->size(2100)], $h)->assertStatus(422);
        $this->post('/api/v1/partner-applications', $form + ['logo' => UploadedFile::fake()->image('logo.png', 200, 80)], $h)->assertCreated();
        $a = PartnerApplication::sole();
        Storage::disk('local')->assertExists($a->logo_path);

        $this->admin()->post($this->url('partners/applications/'.$a->id.'/approve'))->assertRedirect();
        $p = Partner::sole();
        $this->assertSame([$a->logo_path, ['resell', 'isp'], ['schools']], [$p->logo_path, $p->activities, $p->sectors]);

        // Not listed: no logo for the public, and not in the list.
        $this->get('/api/v1/partners/'.$p->id.'/logo')->assertNotFound();
        $p->forceFill(['listed' => true, 'lat' => 4.24, 'lon' => 117.89])->save();
        $this->get('/api/v1/partners/'.$p->id.'/logo')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/v1/partners', $h)->assertOk()->assertJsonPath('partners.0.activities', ['resell', 'isp'])
            ->assertJsonPath('partners.0.lat', 4.24)->assertJsonPath('partners.0.logo', $p->logoUrl());
    }

    public function test_a_new_logo_from_the_portal_waits_for_the_admin(): void
    {
        Storage::fake('local');
        $p = Partner::create(['name' => 'Rangkaian', 'status' => 'active', 'listed' => true, 'logo_path' => UploadedFile::fake()->image('old.png', 100, 100)->store('partner-logos', 'local')]);
        $old = $p->logo_path;
        $u = User::create(['name' => 'P', 'email' => 'p@example.test', 'password' => 'correct horse battery', 'kind' => 'partner', 'status' => 'active']);
        $u->forceFill(['partner_id' => $p->id])->save();

        $this->actingAs($u)->withSession(['portal.2fa' => $u->id, 'portal.started' => time()])
            ->post('/account/logo', ['logo' => UploadedFile::fake()->image('new.png', 300, 100)])->assertRedirect()->assertSessionHas('ok');
        $p->refresh();
        $this->assertSame($old, $p->logo_path);
        $this->assertNotNull($p->logo_new_path);
        $this->get('/account')->assertOk()->assertSee('Waiting for the partner team');

        $this->admin()->get($this->url('partners'))->assertOk()->assertSee('New one waiting')->assertSee('Use new logo');
        $new = $p->logo_new_path;
        $this->admin()->post($this->url('partners/'.$p->id.'/logo/approve'))->assertRedirect();
        $p->refresh();
        $this->assertSame([$new, null], [$p->logo_path, $p->logo_new_path]);
        Storage::disk('local')->assertMissing($old);
    }

    public function test_the_admin_sets_what_a_partner_does_and_its_map_spot(): void
    {
        $p = Partner::create(['name' => 'Rangkaian', 'status' => 'active']);
        $this->admin()->put($this->url('partners/'.$p->id), ['name' => 'Rangkaian', 'tier' => 'registered', 'status' => 'active', 'trained_staff' => 0,
            'activities' => ['install'], 'sectors' => ['health', 'homes'], 'lat' => '3.1390', 'lon' => '101.6869', 'country' => 'Malaysia'])->assertRedirect();
        $p->refresh();
        $this->assertSame([['install'], ['health', 'homes'], 3.139, 101.6869], [$p->activities, $p->sectors, $p->lat, $p->lon]);
        $this->admin()->put($this->url('partners/'.$p->id), ['name' => 'Rangkaian', 'tier' => 'registered', 'status' => 'active', 'trained_staff' => 0, 'activities' => ['spying']])
            ->assertSessionHasErrors('activities.0');
    }
}
