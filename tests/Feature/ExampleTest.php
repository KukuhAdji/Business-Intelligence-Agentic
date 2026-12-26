<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_bistro_homepage_and_staff_login_render_without_visitor_registration(): void
    {
        Http::fake(['*' => Http::response(['status' => 'healthy'], 200)]);

        $this->get('/')
            ->assertOk()
            ->assertSee('BRISE')
            ->assertSee('Masuk')
            ->assertDontSee('Quick Demo Switcher');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Khusus untuk akun internal Manager dan Pemilik')
            ->assertDontSee('akun pelanggan')
            ->assertDontSee('Daftar Akun Baru')
            ->assertDontSee('demo-switch')
            ->assertDontSee('Quick Demo');

        // Visitor self-registration, Google OAuth, and customer activity routes are removed.
        $this->get('/register')->assertNotFound();
        $this->get('/aktivitas-saya')->assertNotFound();
        $this->get('/auth/google')->assertNotFound();
        $this->post('/demo-switch')->assertNotFound();
    }
}
