<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderDeletionService
{
    /**
     * Complete registry of all order-dependent tables and their foreign key column to ord_orders.pk_order_number.
     */
    protected array $dependentTables = [
        'prod_notes' => ['via' => 'prod_assignments', 'parent_pk' => 'pk_assignment_id', 'fk' => 'fk_assignment_id'],
        'prod_attachments' => ['via' => 'prod_assignments', 'parent_pk' => 'pk_assignment_id', 'fk' => 'fk_assignment_id'],
        'ord_item_attributes' => ['via' => 'ord_items', 'parent_pk' => 'pk_item_id', 'fk' => 'fk_item_id'],
        'inv_issue_request_items' => ['via' => 'inv_issue_requests', 'parent_pk' => 'pk_request_id', 'fk' => 'fk_request_id'],
        'inv_issue_requests' => 'fk_order_number',
        'inv_stock_transactions' => 'fk_order_number',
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
        'prod_order_completed_stages' => 'fk_order_number',
        'prod_stage_attachments' => 'fk_order_number',
        'prod_material_reconciliation' => 'fk_order_number',
        'prod_history' => 'fk_order_number',
        'prod_assignments' => 'fk_order_number',
        'prod_order_state' => 'pk_order_number',
        'ord_orders' => 'pk_order_number',
    ];

    /**
     * Analyze comprehensive impact of purging order(s) across all 26 tables.
     */
    public function analyzeImpact(array $orderNumbers): array
    {
        if (empty($orderNumbers)) {
            return [
                'orders_found' => 0,
                'items_count' => 0,
                'attributes_count' => 0,
                'requisitions_count' => 0,
                'requisition_items_count' => 0,
                'history_count' => 0,
                'assignments_count' => 0,
                'costing_count' => 0,
                'total_impact' => 0,
                'details' => [],
            ];
        }

        $orderNumbers = array_values(array_unique(array_filter(array_map('trim', $orderNumbers))));
        $details = [];
        $totalImpact = 0;

        // 1. Direct and grandchild IDs
        $ordersCount = DB::table('ord_orders')->whereIn('pk_order_number', $orderNumbers)->count();
        $details['ord_orders'] = $ordersCount;
        $totalImpact += $ordersCount;

        // Items & attributes
        $itemIds = DB::table('ord_items')->whereIn('fk_order_number', $orderNumbers)->pluck('pk_item_id')->toArray();
        $itemsCount = count($itemIds);
        $details['ord_items'] = $itemsCount;
        $totalImpact += $itemsCount;

        $attrCount = !empty($itemIds) ? DB::table('ord_item_attributes')->whereIn('fk_item_id', $itemIds)->count() : 0;
        $details['ord_item_attributes'] = $attrCount;
        $totalImpact += $attrCount;

        // Store Requisitions & Items
        $reqIds = DB::table('inv_issue_requests')->whereIn('fk_order_number', $orderNumbers)->pluck('pk_request_id')->toArray();
        $reqCount = count($reqIds);
        $details['inv_issue_requests'] = $reqCount;
        $totalImpact += $reqCount;

        $reqItemsCount = !empty($reqIds) ? DB::table('inv_issue_request_items')->whereIn('fk_request_id', $reqIds)->count() : 0;
        $details['inv_issue_request_items'] = $reqItemsCount;
        $totalImpact += $reqItemsCount;

        // Assignments, notes, attachments
        $assignmentIds = DB::table('prod_assignments')->whereIn('fk_order_number', $orderNumbers)->pluck('pk_assignment_id')->toArray();
        $assignCount = count($assignmentIds);
        $details['prod_assignments'] = $assignCount;
        $totalImpact += $assignCount;

        $notesCount = !empty($assignmentIds) ? DB::table('prod_notes')->whereIn('fk_assignment_id', $assignmentIds)->count() : 0;
        $details['prod_notes'] = $notesCount;
        $totalImpact += $notesCount;

        $attachCount = !empty($assignmentIds) ? DB::table('prod_attachments')->whereIn('fk_assignment_id', $assignmentIds)->count() : 0;
        $details['prod_attachments'] = $attachCount;
        $totalImpact += $attachCount;

        // Costing tables
        $costingCount = 0;
        foreach (['ord_costing_itemized', 'ord_costing_additional', 'ord_costing_finalized', 'ord_order_costs', 'ord_fabrication', 'ord_fabrication_cost'] as $cTbl) {
            if (Schema::hasTable($cTbl)) {
                $c = DB::table($cTbl)->whereIn('fk_order_number', $orderNumbers)->count();
                $details[$cTbl] = $c;
                $costingCount += $c;
                $totalImpact += $c;
            }
        }

        // Remaining direct tables
        $directTables = [
            'prod_order_state' => 'pk_order_number',
            'prod_history' => 'fk_order_number',
            'prod_order_completed_stages' => 'fk_order_number',
            'prod_stage_attachments' => 'fk_order_number',
            'prod_material_reconciliation' => 'fk_order_number',
            'ord_billing_details' => 'fk_order_number',
            'ord_materials_usage' => 'fk_order_number',
            'ord_financial_history' => 'fk_order_number',
            'ord_images' => 'fk_order_number',
            'ord_invoices' => 'fk_order_number',
            'ord_shipment_tracking_a' => 'fk_order_number',
            'ord_integration_log' => 'fk_order_number',
            'inv_stock_transactions' => 'fk_order_number',
        ];

        $historyCount = 0;
        foreach ($directTables as $tbl => $col) {
            if (Schema::hasTable($tbl)) {
                $c = DB::table($tbl)->whereIn($col, $orderNumbers)->count();
                $details[$tbl] = $c;
                $totalImpact += $c;
                if (str_contains($tbl, 'history') || str_contains($tbl, 'stages') || str_contains($tbl, 'state')) {
                    $historyCount += $c;
                }
            }
        }

        return [
            'orders_found' => $ordersCount,
            'items_count' => $itemsCount,
            'attributes_count' => $attrCount,
            'requisitions_count' => $reqCount,
            'requisition_items_count' => $reqItemsCount,
            'history_count' => $historyCount,
            'assignments_count' => $assignCount,
            'costing_count' => $costingCount,
            'total_impact' => $totalImpact,
            'details' => $details,
        ];
    }

    /**
     * Execute permanent cascade purge across all 26 tables.
     */
    public function executePurge(array $orderNumbers, int $employeeId, string $employeeName, ?string $ip = null): array
    {
        $impact = $this->analyzeImpact($orderNumbers);
        $orderNumbers = array_values(array_unique(array_filter(array_map('trim', $orderNumbers))));

        if (empty($orderNumbers)) {
            return ['success' => false, 'message' => 'No valid order numbers provided for purge.'];
        }

        $driver = DB::connection()->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb']);

        DB::beginTransaction();
        if ($isMysql) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        } else {
            DB::statement('PRAGMA foreign_keys = OFF;');
        }

        try {
            // Level 3: prod_notes & prod_attachments via prod_assignments
            if (Schema::hasTable('prod_assignments')) {
                $assignmentIds = DB::table('prod_assignments')->whereIn('fk_order_number', $orderNumbers)->pluck('pk_assignment_id')->toArray();
                if (!empty($assignmentIds)) {
                    if (Schema::hasTable('prod_notes')) {
                        DB::table('prod_notes')->whereIn('fk_assignment_id', $assignmentIds)->delete();
                    }
                    if (Schema::hasTable('prod_attachments')) {
                        DB::table('prod_attachments')->whereIn('fk_assignment_id', $assignmentIds)->delete();
                    }
                }
            }

            // Level 2: ord_item_attributes via ord_items
            if (Schema::hasTable('ord_items')) {
                $itemIds = DB::table('ord_items')->whereIn('fk_order_number', $orderNumbers)->pluck('pk_item_id')->toArray();
                if (!empty($itemIds) && Schema::hasTable('ord_item_attributes')) {
                    DB::table('ord_item_attributes')->whereIn('fk_item_id', $itemIds)->delete();
                }
            }

            // Level 2: inv_issue_request_items via inv_issue_requests
            if (Schema::hasTable('inv_issue_requests')) {
                $reqIds = DB::table('inv_issue_requests')->whereIn('fk_order_number', $orderNumbers)->pluck('pk_request_id')->toArray();
                if (!empty($reqIds) && Schema::hasTable('inv_issue_request_items')) {
                    DB::table('inv_issue_request_items')->whereIn('fk_request_id', $reqIds)->delete();
                }
            }

            // Level 1: Direct order tables
            $directTables = [
                'inv_issue_requests' => 'fk_order_number',
                'inv_stock_transactions' => 'fk_order_number',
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
                'prod_order_completed_stages' => 'fk_order_number',
                'prod_stage_attachments' => 'fk_order_number',
                'prod_material_reconciliation' => 'fk_order_number',
                'prod_history' => 'fk_order_number',
                'prod_assignments' => 'fk_order_number',
                'prod_order_state' => 'pk_order_number',
            ];

            foreach ($directTables as $tbl => $col) {
                if (Schema::hasTable($tbl)) {
                    DB::table($tbl)->whereIn($col, $orderNumbers)->delete();
                }
            }

            // Level 0: Root Order
            if (Schema::hasTable('ord_orders')) {
                DB::table('ord_orders')->whereIn('pk_order_number', $orderNumbers)->delete();
            }

            // Immutable Audit Log
            if (Schema::hasTable('ord_deletion_audit_log')) {
                DB::table('ord_deletion_audit_log')->insert([
                    'order_numbers' => implode(', ', $orderNumbers),
                    'orders_count' => count($orderNumbers),
                    'fk_deleted_by_employee_id' => $employeeId,
                    'deleted_by_name' => $employeeName,
                    'records_purged_summary' => json_encode($impact),
                    'total_records_purged' => $impact['total_impact'],
                    'files_deleted_count' => 0,
                    'ip_address' => $ip,
                    'created_at' => now(),
                ]);
            }

            DB::commit();

            return [
                'success' => true,
                'message' => "Successfully purged " . count($orderNumbers) . " order(s) and {$impact['total_impact']} cascading records across all production tables.",
                'impact' => $impact,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            if ($isMysql) {
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            } else {
                DB::statement('PRAGMA foreign_keys = ON;');
            }
        }
    }

    /**
     * Detect all orphaned records across the entire database where parent ord_orders record does not exist.
     */
    public function getOrphanedSummary(): array
    {
        $existingOrderNumbers = DB::table('ord_orders')->pluck('pk_order_number')->toArray();
        $orphans = [];
        $totalOrphans = 0;

        // Check inv_issue_requests
        if (Schema::hasTable('inv_issue_requests')) {
            $orphanedReqIds = DB::table('inv_issue_requests')
                ->whereNotNull('fk_order_number')
                ->whereNotIn('fk_order_number', $existingOrderNumbers)
                ->pluck('pk_request_id')
                ->toArray();
            
            $reqCount = count($orphanedReqIds);
            if ($reqCount > 0) {
                $orphans['inv_issue_requests'] = $reqCount;
                $totalOrphans += $reqCount;

                if (Schema::hasTable('inv_issue_request_items')) {
                    $reqItemCount = DB::table('inv_issue_request_items')->whereIn('fk_request_id', $orphanedReqIds)->count();
                    if ($reqItemCount > 0) {
                        $orphans['inv_issue_request_items'] = $reqItemCount;
                        $totalOrphans += $reqItemCount;
                    }
                }
            }
        }

        // Check other direct tables
        $tables = [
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
            'prod_order_completed_stages' => 'fk_order_number',
            'prod_stage_attachments' => 'fk_order_number',
            'prod_material_reconciliation' => 'fk_order_number',
            'prod_history' => 'fk_order_number',
            'prod_assignments' => 'fk_order_number',
            'prod_order_state' => 'pk_order_number',
            'inv_stock_transactions' => 'fk_order_number',
        ];

        foreach ($tables as $tbl => $col) {
            if (Schema::hasTable($tbl)) {
                $cnt = DB::table($tbl)
                    ->whereNotNull($col)
                    ->whereNotIn($col, $existingOrderNumbers)
                    ->count();
                if ($cnt > 0) {
                    $orphans[$tbl] = $cnt;
                    $totalOrphans += $cnt;
                }
            }
        }

        return [
            'total_orphans' => $totalOrphans,
            'tables' => $orphans,
        ];
    }

    /**
     * Purge all orphaned records to restore 100% database cardinality and referential integrity.
     */
    public function purgeOrphanedRecords(int $employeeId, string $employeeName, ?string $ip = null): array
    {
        $summary = $this->getOrphanedSummary();
        if ($summary['total_orphans'] === 0) {
            return [
                'success' => true,
                'message' => 'Database is already clean. No orphaned records found.',
                'records_purged' => 0,
            ];
        }

        $existingOrderNumbers = DB::table('ord_orders')->pluck('pk_order_number')->toArray();
        $driver = DB::connection()->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb']);

        DB::beginTransaction();
        if ($isMysql) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        } else {
            DB::statement('PRAGMA foreign_keys = OFF;');
        }

        try {
            $purgedCount = 0;

            // 1. Clean orphaned requisitions & items
            if (Schema::hasTable('inv_issue_requests')) {
                $orphanedReqIds = DB::table('inv_issue_requests')
                    ->whereNotNull('fk_order_number')
                    ->whereNotIn('fk_order_number', $existingOrderNumbers)
                    ->pluck('pk_request_id')
                    ->toArray();

                if (!empty($orphanedReqIds)) {
                    if (Schema::hasTable('inv_issue_request_items')) {
                        $purgedCount += DB::table('inv_issue_request_items')->whereIn('fk_request_id', $orphanedReqIds)->delete();
                    }
                    $purgedCount += DB::table('inv_issue_requests')->whereIn('pk_request_id', $orphanedReqIds)->delete();
                }
            }

            // 2. Clean orphaned item attributes & items
            if (Schema::hasTable('ord_items')) {
                $orphanedItemIds = DB::table('ord_items')
                    ->whereNotNull('fk_order_number')
                    ->whereNotIn('fk_order_number', $existingOrderNumbers)
                    ->pluck('pk_item_id')
                    ->toArray();

                if (!empty($orphanedItemIds)) {
                    if (Schema::hasTable('ord_item_attributes')) {
                        $purgedCount += DB::table('ord_item_attributes')->whereIn('fk_item_id', $orphanedItemIds)->delete();
                    }
                    $purgedCount += DB::table('ord_items')->whereIn('pk_item_id', $orphanedItemIds)->delete();
                }
            }

            // 3. Clean orphaned assignments, notes, attachments
            if (Schema::hasTable('prod_assignments')) {
                $orphanedAssignIds = DB::table('prod_assignments')
                    ->whereNotNull('fk_order_number')
                    ->whereNotIn('fk_order_number', $existingOrderNumbers)
                    ->pluck('pk_assignment_id')
                    ->toArray();

                if (!empty($orphanedAssignIds)) {
                    if (Schema::hasTable('prod_notes')) {
                        $purgedCount += DB::table('prod_notes')->whereIn('fk_assignment_id', $orphanedAssignIds)->delete();
                    }
                    if (Schema::hasTable('prod_attachments')) {
                        $purgedCount += DB::table('prod_attachments')->whereIn('fk_assignment_id', $orphanedAssignIds)->delete();
                    }
                    $purgedCount += DB::table('prod_assignments')->whereIn('pk_assignment_id', $orphanedAssignIds)->delete();
                }
            }

            // 4. Clean all other direct order tables
            $tables = [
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
                'prod_order_completed_stages' => 'fk_order_number',
                'prod_stage_attachments' => 'fk_order_number',
                'prod_material_reconciliation' => 'fk_order_number',
                'prod_history' => 'fk_order_number',
                'prod_order_state' => 'pk_order_number',
                'inv_stock_transactions' => 'fk_order_number',
            ];

            foreach ($tables as $tbl => $col) {
                if (Schema::hasTable($tbl)) {
                    $cnt = DB::table($tbl)
                        ->whereNotNull($col)
                        ->whereNotIn($col, $existingOrderNumbers)
                        ->delete();
                    $purgedCount += $cnt;
                }
            }

            // Audit log
            if (Schema::hasTable('ord_deletion_audit_log')) {
                DB::table('ord_deletion_audit_log')->insert([
                    'order_numbers' => 'ORPHAN_CLEANUP_ALL',
                    'orders_count' => 0,
                    'fk_deleted_by_employee_id' => $employeeId,
                    'deleted_by_name' => $employeeName,
                    'records_purged_summary' => json_encode($summary['tables']),
                    'total_records_purged' => $purgedCount,
                    'files_deleted_count' => 0,
                    'ip_address' => $ip,
                    'created_at' => now(),
                ]);
            }

            DB::commit();

            return [
                'success' => true,
                'message' => "Successfully cleaned {$purgedCount} orphaned record(s). Database cardinality restored.",
                'records_purged' => $purgedCount,
                'details' => $summary['tables'],
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            if ($isMysql) {
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            } else {
                DB::statement('PRAGMA foreign_keys = ON;');
            }
        }
    }

    /**
     * Get audit history log
     */
    public function getAuditLog(int $limit = 50): array
    {
        return DB::table('ord_deletion_audit_log')
            ->orderBy('created_at', 'desc')
            ->take($limit)
            ->get()
            ->toArray();
    }
}
