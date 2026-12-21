<?php

namespace Tests\Feature;

use App\Admin\Resources;
use App\Models\AuditLog;
use App\Models\Firewall;
use App\Models\Licence;
use App\Models\MarketingAsset;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResourceTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): self
    {
        $u = User::firstOrCreate(['email' => strtolower(str_replace(' ', '', $role)).'@example.test'], ['name' => $role.' Person', 'password' => 'correct horse battery',
            'kind' => 'staff', 'status' => 'active', 'role_id' => Role::where('name', $role)->value('id')]);

        return $this->actingAs($u)->withSession(['admin.2fa' => $u->id]);
    }

    private function url(string $p): string
    {
        return '/'.config('admin.path').'/'.$p;
    }

    public function test_every_page_opens_and_every_form_opens(): void
    {
        $su = $this->as('Super Admin');
        foreach (Resources::all() as $slug => $r) {
            $su->get($this->url($slug))->assertOk()->assertSee($r['title']);
            if (empty($r['readonly']) && empty($r['noadd'])) {
                $su->get($this->url($slug.'/new'))->assertOk();
            }
        }
    }

    public function test_every_page_opens_with_rows_in_it(): void
    {
        $p = Partner::create(['name' => 'Row Partner', 'tier' => 'gold', 'status' => 'active']);
        $o = \App\Models\Organisation::create(['name' => 'Row Org', 'state' => 'Sarawak', 'partner_id' => $p->id]);
        \App\Models\Contact::create(['name' => 'Row Contact', 'organisation_id' => $o->id]);
        $l = Licence::create(['key' => 'HBR-ROWS-ROWS-ROWS-ROWS', 'months' => 12, 'organisation_id' => $o->id, 'partner_id' => $p->id]);
        Firewall::create(['uid' => 'fw-rows', 'hostname' => 'rows', 'organisation_id' => $o->id, 'licence_id' => $l->id, 'last_seen_at' => now()->subDays(9)]);
        Firewall::create(['uid' => 'fw-rows-trial', 'hostname' => 'trial', 'trial_ends_at' => now()->addDays(5)]);

        $su = $this->as('Super Admin');
        foreach (Resources::all() as $slug => $r) {
            $su->get($this->url($slug))->assertOk();
        }
        $su->get($this->url('organisations'))->assertSee('Sarawak');
    }

        public function test_viewer_sees_but_cannot_add(): void
    {
        $v = $this->as('Viewer');
        $v->get($this->url('partners'))->assertOk()->assertDontSee('Add partner');
        $v->get($this->url('partners/new'))->assertForbidden();
        $v->post($this->url('partners'), ['name' => 'X', 'tier' => 'gold', 'status' => 'active'])->assertForbidden();
    }

    public function test_a_new_licence_gets_a_key_and_is_logged(): void
    {
        $this->as('Super Admin')->post($this->url('licences'), ['months' => 12, 'model' => 'Hibra 100'])->assertRedirect();
        $l = Licence::first();
        $this->assertMatchesRegularExpression('/^HBR(-[A-Z2-9]{4}){4}$/', $l->key);
        $this->assertSame('unused', $l->fresh()->status);
        $this->assertStringContainsString($l->key, AuditLog::latest('id')->value('subject'));
    }

    public function test_approving_an_application_makes_a_partner(): void
    {
        $a = PartnerApplication::create(['company' => 'Example Net', 'contact_name' => 'Sam', 'email' => 'sam@example.test']);
        $this->as('Administrator')->post($this->url('partners/applications/'.$a->id.'/approve'))->assertSessionHas('ok');
        $this->assertSame('approved', $a->fresh()->status);
        $this->assertSame('Example Net', Partner::find($a->fresh()->partner_id)->name);
    }

    public function test_trials_stretch_and_end(): void
    {
        $f = Firewall::create(['uid' => 'X1', 'trial_ends_at' => now()->addDays(5)]);
        $su = $this->as('Super Admin');
        $su->post($this->url('firewalls/trials/'.$f->id.'/extend'), ['days' => 30]);
        $this->assertEqualsWithDelta(35, now()->diffInDays($f->fresh()->trial_ends_at), 1);
        $su->post($this->url('firewalls/trials/'.$f->id.'/end'));
        $this->assertFalse($f->fresh()->trial_ends_at->isFuture());
    }

    public function test_kit_files_are_private_and_download_through_the_admin(): void
    {
        Storage::fake('local');
        $su = $this->as('Super Admin');
        $su->post($this->url('kit'), ['title' => 'Brochure', 'category' => 'brochure', 'audience' => 'all', 'file' => UploadedFile::fake()->create('brochure.pdf', 120, 'application/pdf')])->assertRedirect();
        $a = MarketingAsset::first();
        Storage::disk('local')->assertExists($a->file_path);
        $this->assertStringStartsNotWith('public', $a->file_path);
        $su->get($this->url('partners/kit/'.$a->id.'/download'))->assertOk()->assertDownload('brochure.pdf');
    }

    public function test_public_name_must_be_a_plain_label(): void
    {
        $this->as('Super Admin')->post($this->url('public-names'), ['name' => 'Bad Name!', 'ip' => '203.0.113.5'])->assertSessionHasErrors('name');
        $this->as('Super Admin')->post($this->url('public-names'), ['name' => 'fw-7q2k', 'ip' => 'not-ip'])->assertSessionHasErrors('ip');
    }

    public function test_advisory_code_is_suggested(): void
    {
        $this->as('Super Admin')->get($this->url('advisories/new'))->assertSee('HSA-'.now()->year.'-001');
    }
}
