<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnterpriseModulesTest extends TestCase
{
    protected function getAdminUser(): User
    {
        return User::where('fk_role_id', 1)->first() ?? User::first();
    }

    /**
     * Test all workstation and module page renders for an authorized user.
     */
    public function test_all_enterprise_modules_render_successfully(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $routes = [
            '/materials',
            '/catalog-rules',
            '/items-catalog',
            '/order-deletion',
            '/logistics',
            '/requisition_lifecycle',
            '/planning',
            '/drawing',
            '/fabrication',
            '/heatweld',
            '/stitching',
            '/inspection',
            '/shipments',
            '/production',
            '/history',
            '/accounts',
            '/financials',
            '/purchase-order',
            '/package-slip',
            '/diagnostics',
            '/events',
            '/notifications',
            '/users',
            '/stages',
            '/module-stages',
            '/update-log',
            '/settings',
        ];

        foreach ($routes as $route) {
            $response = $this->get($route);
            $response->assertStatus(200, "Failed asserting that route [{$route}] returns 200 OK.");
        }
    }

    /**
     * Test User Appearance & Timezone Customizer APIs.
     */
    public function test_user_appearance_and_timezone_apis(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        // 1. Timezones List
        $tzListRes = $this->getJson('/api/timezones');
        $tzListRes->assertStatus(200)
            ->assertJson(['success' => true]);

        // 2. Update Theme & Font
        $prefRes = $this->postJson('/api/user/preferences', [
            'theme' => 'teal',
            'font' => 'plus-jakarta',
            'scope' => 'temporary',
        ]);
        $prefRes->assertStatus(200)
            ->assertJson(['success' => true, 'theme' => 'teal', 'font' => 'plus-jakarta']);

        // 3. Update Timezone Standard
        $tzRes = $this->postJson('/api/user/timezone', [
            'timezone' => 'Asia/Karachi',
            'mode' => 'temporary',
        ]);
        $tzRes->assertStatus(200)
            ->assertJson(['success' => true, 'timezone' => 'Asia/Karachi']);

        // 4. Notifications Feed
        $feedRes = $this->getJson('/api/notifications/feed');
        $feedRes->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * Test Order Deletion Impact Analysis API.
     */
    public function test_order_deletion_impact_analysis(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $response = $this->postJson('/api/order-deletion/analyze', [
            'order_numbers' => ['NON-EXISTENT-ORDER-999999'],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * Test Materials & BOM endpoints.
     */
    public function test_materials_bom_endpoints(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        // Get an existing order
        $order = DB::table('ord_orders')->first();
        if (!$order) {
            $this->post('/imports/sample');
            $order = DB::table('ord_orders')->first();
        }

        $orderNumber = $order->order_number ?? $order->pk_order_number;

        // Fetch order BOM
        $showResponse = $this->getJson("/materials/orders/{$orderNumber}");
        $showResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        // Save BOM costs
        $saveResponse = $this->postJson("/materials/orders/{$orderNumber}", [
            'items' => [
                [
                    'sku' => 'TEST-SKU',
                    'unit_cost' => 1500,
                    'qty' => 1,
                    'fabric_type' => 'WeatherMax',
                    'color' => 'Navy',
                ]
            ],
            'costs' => [
                [
                    'category' => 'shipping',
                    'name' => 'DHL Express',
                    'amount' => 450,
                    'notes' => 'Expedited freight',
                ]
            ],
            'finalize' => false,
        ]);

        $saveResponse->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * Test Logistics Stock Adjustment.
     */
    public function test_logistics_stock_adjustment(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $material = DB::table('ref_materials')->first();
        if (!$material) {
            $this->markTestSkipped('No reference materials in database.');
        }

        $matId = $material->pk_material_id;

        $response = $this->postJson('/logistics/adjust-stock', [
            'material_id' => $matId,
            'quantity' => 10,
            'type' => 'in',
            'reason' => 'Automated test restocking',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * Test Production Stage Transition and Assignments.
     */
    public function test_production_workstation_actions(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $order = DB::table('ord_orders')->first();
        if (!$order) {
            $this->post('/imports/sample');
            $order = DB::table('ord_orders')->first();
        }

        $stage = DB::table('prod_stages')->orderBy('stage_order')->first();
        $orderNumber = $order->order_number ?? $order->pk_order_number;

        // Transition stage
        $transitionResponse = $this->postJson("/production/orders/{$orderNumber}/stage", [
            'target_stage_id' => $stage->pk_stage_id,
            'notes' => 'Advanced via automated test',
        ]);

        $transitionResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        // Update assignments
        $assignResponse = $this->postJson("/production/orders/{$orderNumber}/assignments", [
            'employee_ids' => [$user->pk_employee_id],
        ]);

        $assignResponse->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    /**
     * Test Company Settings Persistence.
     */
    public function test_company_settings_update(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $response = $this->post('/settings/update', [
            'company_name' => 'AITCovers Enterprise Test',
            'app_name' => 'AIT ERP v12.19.1504',
            'default_theme' => 'teal',
            'default_font' => 'plus-jakarta',
        ]);

        $response->assertRedirect('/settings');
    }

    /**
     * Test Financial Ledger & Reconciliation API.
     */
    public function test_financial_ledger_and_reconciliation_api(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $order = DB::table('ord_orders')->first();
        if ($order) {
            $orderNum = $order->order_number ?? $order->pk_order_number;
            $res = $this->postJson('/api/accounts/reconcile', [
                'order_number' => $orderNum,
                'amount' => 500,
            ]);
            $res->assertStatus(200)->assertJson(['success' => true]);
        }
    }

    /**
     * Test Production Cost Master Data API.
     */
    public function test_production_cost_master_api(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $res = $this->postJson('/api/financials/categories/save', [
            'category_code' => 'TEST_CAT_' . rand(100, 999),
            'category_name' => 'Test Automated Category',
            'cost_type' => 'item',
            'is_active' => 1,
            'display_order' => 99,
        ]);

        $res->assertStatus(200)->assertJson(['success' => true]);
    }

    /**
     * Test Diagnostics Health Ping API.
     */
    public function test_diagnostics_ping_api(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $res = $this->getJson('/api/diagnostics/ping');
        $res->assertStatus(200)->assertJson(['success' => true]);
    }

    /**
     * Test Printables Order Data API.
     */
    public function test_printables_order_data_api(): void
    {
        $user = $this->getAdminUser();
        $this->actingAs($user);

        $order = DB::table('ord_orders')->first();
        if ($order) {
            $orderNum = $order->order_number ?? $order->pk_order_number;
            $res = $this->getJson("/api/order-data/{$orderNum}");
            $res->assertStatus(200)->assertJson(['success' => true]);
        }
    }
}
