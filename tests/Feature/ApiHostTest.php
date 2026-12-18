<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiHostTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_api_address_answers_the_api_only(): void
    {
        $api = 'http://api.hibra.org';
        $this->get($api.'/sign-in')->assertNotFound();
        $this->get($api.'/'.config('admin.path', env('ADMIN_PATH', 'hq-local')).'/sign-in')->assertNotFound();
        $this->get($api.'/')->assertNotFound();
        $this->get($api.'/api/v1/activate')->assertStatus(405);
        $this->postJson($api.'/api/v1/activate', [])->assertStatus(422);

        // The portal's own address is untouched.
        $this->get('http://portal.hibra.org/sign-in')->assertOk();
    }
}
