<?php

namespace Tests\Feature;

use App\Contracts\AiServiceInterface;
use App\Models\BusinessRule;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class StageTwoTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create([
            'name' => 'Raka Owner',
            'email' => 'owner@brise.id',
            'role' => User::ROLE_OWNER,
        ]);

        $this->manager = User::factory()->create([
            'name' => 'Nadia Manager',
            'email' => 'manager@brise.id',
            'role' => User::ROLE_STORE_MANAGER,
        ]);
    }

    public function test_guest_cannot_access_internal_bi_or_master_routes(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/forecasts')->assertRedirect(route('login'));
        $this->get('/master/menus')->assertRedirect(route('login'));
        $this->get('/master/ingredients')->assertRedirect(route('login'));
        $this->get('/master/suppliers')->assertRedirect(route('login'));
        $this->get('/master/sales')->assertRedirect(route('login'));
        $this->get('/master/business-rules')->assertRedirect(route('login'));
    }

    public function test_demo_switcher_works_only_when_demo_mode_is_enabled(): void
    {
        config(['app.demo_mode' => false]);
        $this->post(route('demo.switch'), ['role' => 'owner'])
            ->assertForbidden();

        config(['app.demo_mode' => true]);
        $this->post(route('demo.switch'), ['role' => 'store_manager'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->manager);
    }

    public function test_dashboard_renders_kpis_and_graceful_offline_banner(): void
    {
        $mockAi = Mockery::mock(AiServiceInterface::class);
        $mockAi->shouldReceive('healthCheck')->andReturn([
            'ai_connected' => false,
            'driver' => 'http',
            'status' => 'offline',
            'message' => 'Layanan AI sedang tidak terhubung.',
        ]);
        $this->app->instance(AiServiceInterface::class, $mockAi);

        $this->actingAs($this->owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dasbor Intelijen Bisnis (BI)')
            ->assertSee('Layanan AI sedang tidak terhubung.');
    }

    public function test_forecast_module_shows_low_confidence_badge_and_handles_offline_trigger_gracefully(): void
    {
        $ing = Ingredient::create([
            'sku' => 'ING-VNL-07',
            'name' => 'Sirup Vanilla',
            'unit' => 'ml',
            'current_stock' => 400,
            'reorder_point' => 1000,
            'unit_cost_idr' => 180,
            'category' => 'non_perishable',
            'is_active' => true,
        ]);

        $run = ForecastRun::create([
            'run_code' => 'FCR-TEST-001',
            'horizon_days' => 14,
            'model_used' => 'N-HiTS + LightGBM',
            'wape' => 0.1250,
            'mae' => 190000,
            'confidence_status' => 'high_confidence',
            'status' => 'completed',
            'run_at' => now(),
        ]);

        ForecastResult::create([
            'forecast_run_id' => $run->id,
            'target_type' => 'ingredient',
            'target_id' => $ing->id,
            'forecast_date' => now()->addDay()->toDateString(),
            'q10' => 120,
            'q50' => 150,
            'q90' => 210,
            'rop_suggested' => 1100,
            'confidence_status' => 'low_confidence',
        ]);

        $this->actingAs($this->manager)
            ->get(route('forecasts.index', ['horizon' => 7, 'target' => "ingredient:{$ing->id}"]))
            ->assertOk()
            ->assertSee('Keyakinan Rendah (Reliability Gate)')
            ->assertSee('Sirup Vanilla');

        // Simulate offline AI when clicking "Jalankan Peramalan Terbaru"
        $offlineAi = Mockery::mock(AiServiceInterface::class);
        $offlineAi->shouldReceive('healthCheck')->andReturn([
            'ai_connected' => false,
            'driver' => 'http',
            'status' => 'offline',
            'message' => 'Offline',
        ]);
        $offlineAi->shouldReceive('triggerForecast')->once()->andReturn([
            'ai_connected' => false,
            'driver' => 'http',
            'fallback_used' => true,
        ]);
        $this->app->instance(AiServiceInterface::class, $offlineAi);

        $this->actingAs($this->manager)
            ->post(route('forecasts.run'), ['horizon_days' => 7])
            ->assertRedirect(route('forecasts.index', ['horizon' => 7]))
            ->assertSessionHas('warning');

        // Now test successful Mock trigger creates a new forecast_runs record
        $onlineMock = Mockery::mock(AiServiceInterface::class);
        $onlineMock->shouldReceive('healthCheck')->andReturn([
            'ai_connected' => true,
            'driver' => 'mock',
            'status' => 'healthy',
            'message' => 'OK',
        ]);
        $onlineMock->shouldReceive('triggerForecast')->once()->andReturn([
            'ai_connected' => true,
            'driver' => 'mock',
            'fallback_used' => false,
            'model_used' => 'Mock N-HiTS',
            'wape' => 0.11,
            'mae' => 150000,
            'confidence_status' => 'high_confidence',
        ]);
        $this->app->instance(AiServiceInterface::class, $onlineMock);

        $this->actingAs($this->manager)
            ->post(route('forecasts.run'), ['horizon_days' => 14])
            ->assertRedirect(route('forecasts.index', ['horizon' => 14]))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('forecast_runs', 2);
    }

    public function test_master_data_crud_and_business_rule_rbac_policy(): void
    {
        // 1. Supplier CRUD
        $this->actingAs($this->manager)
            ->post(route('master.suppliers.store'), [
                'code' => 'SUP-01',
                'name' => 'Roastery Jember',
                'contact_name' => 'Andi',
                'phone' => '081234567890',
                'lead_time_days' => 2,
                'rating' => 4.8,
            ])
            ->assertRedirect();

        $supplier = Supplier::where('code', 'SUP-01')->firstOrFail();

        // 2. Ingredient CRUD & Stock Movement
        $this->actingAs($this->manager)
            ->post(route('master.ingredients.store'), [
                'sku' => 'ING-ARB-01',
                'name' => 'Biji Kopi Arabika',
                'unit' => 'gram',
                'current_stock' => 5000,
                'reorder_point' => 1500,
                'unit_cost_idr' => 250,
                'category' => 'non_perishable',
                'preferred_supplier_id' => $supplier->id,
            ])
            ->assertRedirect();

        $ingredient = Ingredient::where('sku', 'ING-ARB-01')->firstOrFail();

        $this->actingAs($this->manager)
            ->post(route('master.ingredients.movements.store', $ingredient), [
                'movement_type' => 'in',
                'quantity' => 1000,
                'notes' => 'Restok pagi',
            ])
            ->assertRedirect();

        $this->assertEquals(6000.0, (float) $ingredient->fresh()->current_stock);

        // 3. Menu & Recipe BOM -> auto COGS & Margin
        $this->actingAs($this->manager)
            ->post(route('master.menus.store'), [
                'sku' => 'MNU-ESP-01',
                'name' => 'Espresso Double',
                'category' => 'coffee',
                'price_idr' => 20000,
            ])
            ->assertRedirect();

        $menu = MenuItem::where('sku', 'MNU-ESP-01')->firstOrFail();

        $this->actingAs($this->manager)
            ->post(route('master.menus.bom.store', $menu), [
                'ingredient_id' => $ingredient->id,
                'quantity_required' => 18,
            ])
            ->assertRedirect();

        $menu->refresh();
        $this->assertSame(4500, $menu->cogs_idr);
        $this->assertEquals(77.5, (float) $menu->margin_pct);

        // 4. Daily Sales Transaction -> deducts BOM stock
        $this->actingAs($this->manager)
            ->post(route('master.sales.store'), [
                'menu_item_id' => $menu->id,
                'quantity' => 2,
                'payment_method' => 'qris',
            ])
            ->assertRedirect();

        $this->assertEquals(5964.0, (float) $ingredient->fresh()->current_stock);

        // 5. Business Rules RBAC: Store Manager is forbidden (403), Owner can update
        $rule = BusinessRule::create([
            'key' => 'plafon_po_idr',
            'label' => 'Plafon PO',
            'value' => ['amount' => 15000000],
            'value_type' => 'integer',
        ]);

        $this->actingAs($this->manager)
            ->put(route('master.business-rules.update', $rule), [
                'rule_value' => 20000000,
            ])
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->put(route('master.business-rules.update', $rule), [
                'rule_value' => 20000000,
            ])
            ->assertRedirect();

        $this->assertSame(['amount' => 20000000], $rule->fresh()->value);
    }
}
