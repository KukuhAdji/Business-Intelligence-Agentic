<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_bistro_homepage_and_auth_pages_render_without_demo_mode(): void
    {
        Http::fake(['*' => Http::response(['status' => 'healthy'], 200)]);

        $this->get('/')
            ->assertOk()
            ->assertSee('BRISE')
            ->assertDontSee('Quick Demo Switcher');

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('demo-switch')
            ->assertDontSee('Quick Demo');

        $this->get('/register')->assertOk();

        $this->post('/demo-switch')->assertNotFound();
    }
}
