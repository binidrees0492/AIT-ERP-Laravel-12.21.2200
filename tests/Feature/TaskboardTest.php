<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrderImportService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskboardTest extends TestCase
{
    protected function getTestUser(): User
    {
        $user = User::where('email_address', 'john.doe@aitcovers.com')->first();
        if (!$user) {
            $user = User::first();
        }
        return $user;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/taskboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_can_view_taskboard(): void
    {
        $user = $this->getTestUser();

        $response = $this->actingAs($user)->get('/taskboard');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Taskboard/Index')
            ->has('orders')
            ->has('telemetry')
            ->has('stages')
            ->has('filters')
        );
    }

    public function test_can_fetch_order_details_json(): void
    {
        $user = $this->getTestUser();
        $importService = app(OrderImportService::class);
        $orderNumber = $importService->createSampleOrder($user);

        $response = $this->actingAs($user)->getJson("/taskboard/orders/{$orderNumber}");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'order' => [
                    'order_number' => $orderNumber,
                ],
            ],
        ]);
    }

    public function test_can_advance_order_stage(): void
    {
        $user = $this->getTestUser();
        $importService = app(OrderImportService::class);
        $orderNumber = $importService->createSampleOrder($user);

        // Advance to Cost Validation (Stage 12)
        $response = $this->actingAs($user)->postJson("/taskboard/orders/{$orderNumber}/stage", [
            'target_stage_id' => 12,
            'notes' => 'Testing stage transition from test suite',
            'mark_current_completed' => true,
            'direction' => 'advance',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'current_stage_id' => 12,
        ]);

        $this->assertDatabaseHas('prod_order_state', [
            'pk_order_number' => $orderNumber,
            'fk_current_stage_id' => 12,
        ]);

        $this->assertDatabaseHas('prod_history', [
            'fk_order_number' => $orderNumber,
            'fk_stage_id' => 12,
            'fk_action_id' => 1,
        ]);
    }

    public function test_can_update_order_assignments(): void
    {
        $user = $this->getTestUser();
        $importService = app(OrderImportService::class);
        $orderNumber = $importService->createSampleOrder($user);

        $response = $this->actingAs($user)->postJson("/taskboard/orders/{$orderNumber}/assignments", [
            'employee_ids' => [$user->pk_employee_id],
            'notes' => 'Assigned for quality assurance',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('prod_assignments', [
            'fk_order_number' => $orderNumber,
            'fk_employee_id' => $user->pk_employee_id,
            'fk_status_id' => 1,
        ]);

        $this->assertDatabaseHas('prod_history', [
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 2,
        ]);
    }

    public function test_can_update_logistics_information(): void
    {
        $user = $this->getTestUser();
        $importService = app(OrderImportService::class);
        $orderNumber = $importService->createSampleOrder($user);

        $response = $this->actingAs($user)->postJson("/taskboard/orders/{$orderNumber}/logistics", [
            'carrier' => 'FedEx Express',
            'tracking_number' => 'FX-99887766',
            'shipment_date' => now()->format('Y-m-d'),
            'estimated_delivery' => now()->addDays(3)->format('Y-m-d'),
            'order_status' => 'Shipped',
            'notes' => 'Picked up by carrier courier',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('ord_orders', [
            'pk_order_number' => $orderNumber,
            'carrier' => 'FedEx Express',
            'tracking_number' => 'FX-99887766',
            'order_status' => 'Shipped',
        ]);
    }

    public function test_can_update_financial_reconciliation(): void
    {
        $user = $this->getTestUser();
        $importService = app(OrderImportService::class);
        $orderNumber = $importService->createSampleOrder($user);

        $response = $this->actingAs($user)->postJson("/taskboard/orders/{$orderNumber}/finance", [
            'reconciliation_status' => 'reconciled',
            'materialized_amount' => 537.31,
            'payment_received' => 537.31,
            'dispute_reason' => null,
            'notes' => 'Full payment materialized via wire transfer',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('ord_orders', [
            'pk_order_number' => $orderNumber,
            'reconciliation_status' => 'reconciled',
        ]);
    }

    public function test_can_post_timeline_note(): void
    {
        $user = $this->getTestUser();
        $importService = app(OrderImportService::class);
        $orderNumber = $importService->createSampleOrder($user);

        $response = $this->actingAs($user)->postJson("/taskboard/orders/{$orderNumber}/note", [
            'notes' => 'Custom reinforced stitching verified by supervisor.',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('prod_history', [
            'fk_order_number' => $orderNumber,
            'description' => 'Custom reinforced stitching verified by supervisor.',
            'fk_action_id' => 5,
        ]);
    }
}
