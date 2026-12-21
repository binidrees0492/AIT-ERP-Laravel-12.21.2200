<?php

namespace Tests\Feature;

use App\Models\SysRole;
use App\Models\User;
use App\Services\OrderImportService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderPurgeTest extends TestCase
{
    /**
     * Get or create a super admin user for testing.
     */
    protected function getSuperAdmin(): User
    {
        $user = User::where('email_address', 'john.doe@aitcovers.com')->first();
        if (!$user) {
            $user = User::whereHas('role', fn ($q) => $q->where('role_key', 'super_admin'))->first();
        }
        if (!$user) {
            $role = SysRole::where('role_key', 'super_admin')->first();
            $user = User::first();
            if ($user && $role) {
                $user->fk_role_id = $role->pk_role_id;
                $user->save();
            }
        }
        return $user;
    }

    /**
     * Get or create a non-super-admin user for authorization checks.
     */
    protected function getRegularUser(): User
    {
        $superAdmin = $this->getSuperAdmin();
        $user = User::where('pk_employee_id', '!=', $superAdmin->pk_employee_id)
            ->whereNotIn('fk_role_id', [1, 2])
            ->first();

        if (!$user) {
            $user = User::where('pk_employee_id', '!=', $superAdmin->pk_employee_id)->first();
            if ($user) {
                $nonAdminRole = SysRole::whereNotIn('role_key', ['super_admin', 'admin'])->first();
                if ($nonAdminRole) {
                    $user->fk_role_id = $nonAdminRole->pk_role_id;
                    $user->save();
                }
            }
        }

        return $user;
    }

    public function test_guest_cannot_access_hard_delete_or_full_wipe(): void
    {
        $resDelete = $this->deleteJson('/system/orders/ORD-SAMPLE/hard-delete');
        $this->assertTrue(in_array($resDelete->status(), [401, 302], true));

        $resWipe = $this->postJson('/system/orders/full-wipe', ['confirm_text' => 'WIPE_ALL_ORDERS']);
        $this->assertTrue(in_array($resWipe->status(), [401, 302], true));
    }

    public function test_non_super_admin_cannot_hard_delete_order(): void
    {
        $regularUser = $this->getRegularUser();
        if (!$regularUser) {
            $this->markTestSkipped('No secondary non-admin user available.');
        }

        $response = $this->actingAs($regularUser)->deleteJson('/system/orders/ORD-DUMMY/hard-delete');

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
        $this->assertStringContainsString('Only Super Administrators', $response->json('message'));
    }

    public function test_non_super_admin_cannot_full_wipe(): void
    {
        $regularUser = $this->getRegularUser();
        if (!$regularUser) {
            $this->markTestSkipped('No secondary non-admin user available.');
        }

        $response = $this->actingAs($regularUser)->postJson('/system/orders/full-wipe', [
            'confirm_text' => 'WIPE_ALL_ORDERS',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
        $this->assertStringContainsString('Only Super Administrators', $response->json('message'));
    }

    public function test_full_wipe_rejects_invalid_confirmation_code(): void
    {
        $superAdmin = $this->getSuperAdmin();

        $response = $this->actingAs($superAdmin)->postJson('/system/orders/full-wipe', [
            'confirm_text' => 'INCORRECT_TEXT_123',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
        $this->assertStringContainsString('verification code mismatch', $response->json('message'));
    }

    public function test_super_admin_can_hard_delete_single_order_with_cascade(): void
    {
        $superAdmin = $this->getSuperAdmin();
        $importService = app(OrderImportService::class);

        // Generate a sample order with dependent items, billing, state
        $orderNumber = $importService->createSampleOrder($superAdmin);

        // Verify order and dependent records exist
        $this->assertDatabaseHas('ord_orders', ['pk_order_number' => $orderNumber]);
        $this->assertDatabaseHas('prod_order_state', ['pk_order_number' => $orderNumber]);
        $this->assertDatabaseHas('ord_items', ['fk_order_number' => $orderNumber]);

        // Execute hard delete as super admin
        $response = $this->actingAs($superAdmin)->deleteJson("/system/orders/{$orderNumber}/hard-delete");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
        $this->assertStringContainsString('permanently purged', $response->json('message'));

        // Verify cascade deletion across tables
        $this->assertDatabaseMissing('ord_orders', ['pk_order_number' => $orderNumber]);
        $this->assertDatabaseMissing('prod_order_state', ['pk_order_number' => $orderNumber]);
        $this->assertDatabaseMissing('ord_items', ['fk_order_number' => $orderNumber]);

        // Verify audit log has the purge record
        $audit = DB::table('ord_deletion_audit_log')
            ->where('fk_deleted_by_employee_id', $superAdmin->pk_employee_id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringContainsString($orderNumber, $audit->order_numbers);
    }

    public function test_super_admin_can_execute_full_wipe_preserving_reference_catalogs(): void
    {
        $superAdmin = $this->getSuperAdmin();
        $importService = app(OrderImportService::class);

        // Ensure at least one order exists
        $orderNumber = $importService->createSampleOrder($superAdmin);
        $this->assertDatabaseHas('ord_orders', ['pk_order_number' => $orderNumber]);

        // Check reference catalog counts before full wipe
        $stagesCountBefore = DB::table('prod_stages')->count();
        $departmentsCountBefore = DB::table('sys_departments')->count();
        $rolesCountBefore = DB::table('sys_roles')->count();
        $employeesCountBefore = DB::table('sys_employees')->count();

        $this->assertGreaterThan(0, $stagesCountBefore);
        $this->assertGreaterThan(0, $departmentsCountBefore);
        $this->assertGreaterThan(0, $rolesCountBefore);

        // Execute full wipe
        $response = $this->actingAs($superAdmin)->postJson('/system/orders/full-wipe', [
            'confirm_text' => 'WIPE_ALL_ORDERS',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
        $this->assertStringContainsString('System Full Wipe complete', $response->json('message'));

        // Verify order tables are completely clean (0 orders)
        $this->assertEquals(0, DB::table('ord_orders')->count());
        $this->assertEquals(0, DB::table('ord_items')->count());
        $this->assertEquals(0, DB::table('prod_order_state')->count());

        // CRITICAL CHECK: Reference and System catalog tables are 100% PRESERVED
        $this->assertEquals($stagesCountBefore, DB::table('prod_stages')->count(), 'prod_stages must never be purged');
        $this->assertEquals($departmentsCountBefore, DB::table('sys_departments')->count(), 'sys_departments must never be purged');
        $this->assertEquals($rolesCountBefore, DB::table('sys_roles')->count(), 'sys_roles must never be purged');
        $this->assertEquals($employeesCountBefore, DB::table('sys_employees')->count(), 'sys_employees must never be purged');

        // Audit log records full wipe
        $wipeAudit = DB::table('ord_deletion_audit_log')
            ->where('order_numbers', 'like', '%ALL_ORDERS_FULL_WIPE%')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($wipeAudit);
    }
}
