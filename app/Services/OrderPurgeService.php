<?php

namespace App\Services;

use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class OrderPurgeService
{
    /**
     * Dependent order tables to clean during hard delete.
     */
    protected array $dependentTables = [
        'prod_order_completed_stages' => 'fk_order_number',
        'prod_stage_attachments' => 'fk_order_number',
        'prod_material_reconciliation' => 'fk_order_number',
        'prod_history' => 'fk_order_number',
        'prod_assignments' => 'fk_order_number',
        'prod_order_state' => 'pk_order_number',
        'ord_item_attributes' => 'fk_item_id_subquery',
        'ord_items' => 'fk_order_number',
        'ord_billing_details' => 'fk_order_number',
        'ord_costing_itemized' => 'fk_order_number',
        'ord_costing_additional' => 'fk_order_number',
        'ord_costing_finalized' => 'fk_order_number',
        'ord_order_costs' => 'fk_order_number',
        'ord_fabrication' => 'fk_order_number',
        'ord_fabrication_cost' => 'fk_order_number',
        'ord_materials_usage' => 'fk_order_number',
        'ord_financial_history' => 'fk_order_number',
        'ord_images' => 'fk_order_number',
        'ord_invoices' => 'fk_order_number',
        'ord_shipment_tracking_a' => 'fk_order_number',
        'ord_integration_log' => 'fk_order_number',
        'inv_issue_request_items' => 'fk_request_id_subquery',
        'inv_issue_requests' => 'fk_order_number',
        'inv_stock_transactions' => 'fk_order_number',
        'ord_orders' => 'pk_order_number',
    ];

    /**
     * Hard-delete a single order and its complete dependent graph.
     */
    public function hardDeleteOrder(string $orderNumber, User $user, ?string $clientIp = '127.0.0.1'): array
    {
        if (!$user->isSuperAdmin()) {
            throw new Exception("Unauthorized. Only Super Administrators can permanently hard-delete order records.");
        }

        $orderNumber = trim($orderNumber);
        $order = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();
        if (!$order) {
            throw new Exception("Order #{$orderNumber} not found.");
        }

        DB::beginTransaction();
        Schema::disableForeignKeyConstraints();
        $recordsDeletedCount = 0;
        $summary = [];

        try {
            // Delete dependent records
            // 1. prod_notes & prod_attachments
            try {
                $assignmentIds = DB::table('prod_assignments')->where('fk_order_number', $orderNumber)->pluck('pk_assignment_id')->toArray();
                if (!empty($assignmentIds)) {
                    $summary['prod_notes'] = DB::table('prod_notes')->whereIn('fk_assignment_id', $assignmentIds)->delete();
                    $summary['prod_attachments'] = DB::table('prod_attachments')->whereIn('fk_assignment_id', $assignmentIds)->delete();
                    $recordsDeletedCount += ($summary['prod_notes'] + $summary['prod_attachments']);
                }
            } catch (\Throwable $e) {}

            // 2. ord_item_attributes via ord_items
            try {
                $itemIds = DB::table('ord_items')->where('fk_order_number', $orderNumber)->pluck('pk_item_id')->toArray();
                if (!empty($itemIds)) {
                    $summary['ord_item_attributes'] = DB::table('ord_item_attributes')->whereIn('fk_item_id', $itemIds)->delete();
                    $recordsDeletedCount += $summary['ord_item_attributes'];
                }
            } catch (\Throwable $e) {}

            // 3. inv_issue_request_items via inv_issue_requests
            try {
                $reqIds = DB::table('inv_issue_requests')->where('fk_order_number', $orderNumber)->pluck('pk_request_id')->toArray();
                if (!empty($reqIds)) {
                    $summary['inv_issue_request_items'] = DB::table('inv_issue_request_items')->whereIn('fk_request_id', $reqIds)->delete();
                    $recordsDeletedCount += $summary['inv_issue_request_items'];
                }
            } catch (\Throwable $e) {}

            // 4. Other tables directly with fk_order_number / pk_order_number
            $directTables = [
                'prod_order_completed_stages' => 'fk_order_number',
                'prod_stage_attachments' => 'fk_order_number',
                'prod_material_reconciliation' => 'fk_order_number',
                'prod_history' => 'fk_order_number',
                'prod_assignments' => 'fk_order_number',
                'prod_order_state' => 'pk_order_number',
                'ord_billing_details' => 'fk_order_number',
                'ord_costing_itemized' => 'fk_order_number',
                'ord_costing_additional' => 'fk_order_number',
                'ord_costing_finalized' => 'fk_order_number',
                'ord_order_costs' => 'fk_order_number',
                'ord_fabrication' => 'fk_order_number',
                'ord_fabrication_cost' => 'fk_order_number',
                'ord_materials_usage' => 'fk_order_number',
                'ord_financial_history' => 'fk_order_number',
                'ord_images' => 'fk_order_number',
                'ord_invoices' => 'fk_order_number',
                'ord_shipment_tracking_a' => 'fk_order_number',
                'ord_integration_log' => 'fk_order_number',
                'inv_issue_requests' => 'fk_order_number',
                'inv_stock_transactions' => 'fk_order_number',
                'ord_items' => 'fk_order_number',
                'ord_orders' => 'pk_order_number',
            ];

            foreach ($directTables as $tbl => $col) {
                try {
                    $cnt = DB::table($tbl)->where($col, $orderNumber)->delete();
                    $summary[$tbl] = $cnt;
                    $recordsDeletedCount += $cnt;
                } catch (\Throwable $e) {
                    $summary[$tbl] = 0;
                }
            }

            // Record in audit log
            try {
                DB::table('ord_deletion_audit_log')->insert([
                    'order_numbers' => json_encode([$orderNumber]),
                    'orders_count' => 1,
                    'fk_deleted_by_employee_id' => $user->pk_employee_id,
                    'deleted_by_name' => $user->full_name,
                    'records_purged_summary' => json_encode($summary),
                    'total_records_purged' => $recordsDeletedCount,
                    'files_deleted_count' => 0,
                    'ip_address' => $clientIp,
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {}

            DB::commit();

            return [
                'success' => true,
                'message' => "Order #{$orderNumber} permanently purged from system ({$recordsDeletedCount} records deleted).",
                'records_deleted' => $recordsDeletedCount,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * Full Wipe: Permanently truncates / deletes all transactional order & production data.
     * ZERO loss of reference, catalog, or user data.
     */
    public function fullWipeAllOrders(User $user, string $confirmText, ?string $clientIp = '127.0.0.1'): array
    {
        if (!$user->isSuperAdmin()) {
            throw new Exception("Unauthorized. Only Super Administrators are permitted to execute a full system purge.");
        }

        $cleanConfirm = strtoupper(trim($confirmText));
        if ($cleanConfirm !== 'WIPE_ALL_ORDERS' && $cleanConfirm !== 'CONFIRM_FULL_WIPE') {
            throw new Exception("Security verification code mismatch. You must type 'WIPE_ALL_ORDERS' to execute an irreversible full system wipe.");
        }

        $tablesToTruncate = [
            'ord_item_attributes',
            'ord_items',
            'ord_billing_details',
            'ord_costing_itemized',
            'ord_costing_additional',
            'ord_costing_finalized',
            'ord_order_costs',
            'ord_fabrication',
            'ord_fabrication_cost',
            'ord_materials_usage',
            'ord_financial_history',
            'ord_images',
            'ord_invoices',
            'ord_shipment_tracking_a',
            'ord_integration_log',
            'prod_order_state',
            'prod_notes',
            'prod_attachments',
            'prod_assignments',
            'prod_history',
            'prod_order_completed_stages',
            'prod_stage_attachments',
            'prod_material_reconciliation',
            'inv_issue_request_items',
            'inv_issue_requests',
            'inv_stock_transactions',
            'ord_orders',
        ];

        Schema::disableForeignKeyConstraints();
        $totalPurged = 0;
        $summary = [];

        try {
            foreach ($tablesToTruncate as $tbl) {
                try {
                    $cnt = DB::table($tbl)->count();
                    DB::table($tbl)->truncate();
                    $summary[$tbl] = $cnt;
                    $totalPurged += $cnt;
                } catch (\Throwable $e) {
                    $summary[$tbl] = 0;
                }
            }

            Schema::enableForeignKeyConstraints();

            // Log full wipe event
            if (Schema::hasTable('ord_deletion_audit_log')) {
                try {
                    DB::table('ord_deletion_audit_log')->insert([
                        'order_numbers' => json_encode(['*ALL_ORDERS_FULL_WIPE*']),
                        'orders_count' => $summary['ord_orders'] ?? 0,
                        'fk_deleted_by_employee_id' => $user->pk_employee_id,
                        'deleted_by_name' => $user->full_name,
                        'records_purged_summary' => json_encode($summary),
                        'total_records_purged' => $totalPurged,
                        'files_deleted_count' => 0,
                        'ip_address' => $clientIp,
                        'created_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    // Audit log failure should not mask a completed purge
                }
            }

            return [
                'success' => true,
                'message' => "System Full Wipe complete. " . ($summary['ord_orders'] ?? 0) . " orders and {$totalPurged} related production records permanently wiped. System and reference catalogs remain intact.",
                'total_records_purged' => $totalPurged,
                'summary' => $summary,
            ];
        } catch (\Throwable $e) {
            Schema::enableForeignKeyConstraints();
            throw $e;
        }
    }
}
