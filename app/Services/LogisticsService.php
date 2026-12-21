<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class LogisticsService
{
    /**
     * Get Command Center overview valuation & telemetry metrics
     */
    public function getOverview(): array
    {
        $valuation = DB::table('ref_materials')
            ->where('is_active', 1)
            ->selectRaw("
                COALESCE(SUM(current_store_balance * buying_cost_pkr), 0) as total_valuation,
                COALESCE(SUM(CASE WHEN item_type = 'raw_material' THEN (current_store_balance * buying_cost_pkr) ELSE 0 END), 0) as raw_mat_val,
                COALESCE(SUM(CASE WHEN item_type = 'accessory' THEN (current_store_balance * buying_cost_pkr) ELSE 0 END), 0) as acc_val,
                COALESCE(SUM(reusable_balance * buying_cost_pkr), 0) as reusable_val,
                COALESCE(SUM(current_store_balance), 0) as total_units,
                COALESCE(SUM(reusable_balance), 0) as total_reusable_units,
                COALESCE(SUM(CASE WHEN current_store_balance <= reorder_level THEN 1 ELSE 0 END), 0) as low_stock_count,
                COALESCE(SUM(CASE WHEN current_store_balance <= 0 THEN 1 ELSE 0 END), 0) as zero_stock_count,
                COUNT(*) as total_items
            ")
            ->first();

        $pendingRequisitionsCount = DB::table('inv_issue_requests')
            ->whereIn('status', ['pending', 'Submitted', 'Pending', 'PENDING_APPROVAL', 'approved', 'APPROVED', 'partially_issued', 'Picking', 'PICKING'])
            ->count();

        $activePOsCount = DB::table('inv_purchase_orders')
            ->whereIn('status', ['draft', 'ordered', 'partially_received'])
            ->count();

        return [
            'valuation' => [
                'total_valuation' => round((float)($valuation->total_valuation ?? 0), 2),
                'raw_mat_val' => round((float)($valuation->raw_mat_val ?? 0), 2),
                'acc_val' => round((float)($valuation->acc_val ?? 0), 2),
                'reusable_val' => round((float)($valuation->reusable_val ?? 0), 2),
                'total_units' => round((float)($valuation->total_units ?? 0), 2),
                'total_reusable_units' => round((float)($valuation->total_reusable_units ?? 0), 2),
                'low_stock_count' => (int)($valuation->low_stock_count ?? 0),
                'zero_stock_count' => (int)($valuation->zero_stock_count ?? 0),
                'total_items' => (int)($valuation->total_items ?? 0),
            ],
            'pending_requisitions_count' => $pendingRequisitionsCount,
            'active_pos_count' => $activePOsCount,
        ];
    }

    /**
     * Get warehouse inventory stock catalog
     */
    public function getWarehouseInventory(?string $search = null, ?string $itemType = null, int $limit = 50): array
    {
        $query = DB::table('ref_materials')
            ->where('is_active', 1);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('material_label', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('warehouse_location', 'like', "%{$search}%");
            });
        }

        if ($itemType && $itemType !== 'all') {
            $query->where('item_type', $itemType);
        }

        return $query->orderBy('material_label', 'asc')
            ->limit($limit)
            ->get()
            ->map(fn($m) => [
                'id' => (int)$m->pk_material_id,
                'name' => $m->material_label,
                'sku' => $m->sku ?: 'N/A',
                'type' => $m->item_type ?: 'raw_material',
                'uom' => $m->uom ?: 'Units',
                'balance' => (float)$m->current_store_balance,
                'reusable_balance' => (float)$m->reusable_balance,
                'reorder_level' => (float)$m->reorder_level,
                'buying_cost' => (float)$m->buying_cost_pkr,
                'location' => $m->warehouse_location ?: 'Main Warehouse',
                'is_low' => (float)$m->current_store_balance <= (float)$m->reorder_level,
            ])
            ->toArray();
    }

    /**
     * Get pending and recent material issue requisitions
     */
    public function getRequisitions(?string $status = null, int $limit = 30): array
    {
        $query = DB::table('inv_issue_requests')
            ->leftJoin('ord_orders', 'ord_orders.pk_order_number', '=', 'inv_issue_requests.fk_order_number')
            ->select('inv_issue_requests.*', 'ord_orders.customer_name');

        if ($status && $status !== 'all') {
            $query->where('inv_issue_requests.status', $status);
        }

        return $query->orderBy('inv_issue_requests.pk_request_id', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($r) {
                $items = DB::table('inv_issue_request_items')
                    ->leftJoin('ref_materials', 'ref_materials.pk_material_id', '=', 'inv_issue_request_items.fk_material_id')
                    ->where('inv_issue_request_items.fk_request_id', $r->pk_request_id)
                    ->select('inv_issue_request_items.*', 'ref_materials.material_label', 'ref_materials.uom as ref_uom')
                    ->get();

                return [
                    'id' => (int)$r->pk_request_id,
                    'request_no' => $r->request_no,
                    'order_number' => $r->fk_order_number,
                    'customer_name' => $r->customer_name ?: 'Custom Order',
                    'requested_by_name' => $r->requested_by_name ?: 'Staff',
                    'department' => $r->department ?: 'Production',
                    'priority' => $r->priority ?: 'Normal',
                    'status' => $r->status ?: 'pending',
                    'required_date' => $r->required_date ? date('Y-m-d', strtotime($r->required_date)) : null,
                    'created_at' => $r->created_at ? date('Y-m-d H:i', strtotime($r->created_at)) : null,
                    'items' => $items->map(fn($i) => [
                        'item_id' => $i->pk_req_item_id,
                        'material_name' => $i->item_name ?: ($i->material_label ?: 'Material'),
                        'qty_requested' => (float)($i->qty_requested ?? 0),
                        'qty_issued' => (float)($i->qty_issued ?? 0),
                        'uom' => $i->uom ?: ($i->ref_uom ?: 'each'),
                    ])->toArray(),
                ];
            })
            ->toArray();
    }

    /**
     * Get active procurement purchase orders
     */
    public function getPurchaseOrders(?string $status = null, int $limit = 30): array
    {
        $query = DB::table('inv_purchase_orders')
            ->leftJoin('inv_suppliers', 'inv_suppliers.pk_supplier_id', '=', 'inv_purchase_orders.fk_supplier_id')
            ->select('inv_purchase_orders.*', 'inv_suppliers.supplier_name', 'inv_suppliers.phone');

        if ($status && $status !== 'all') {
            $query->where('inv_purchase_orders.status', $status);
        }

        return $query->orderBy('inv_purchase_orders.pk_po_id', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn($po) => [
                'id' => (int)$po->pk_po_id,
                'po_number' => $po->po_number,
                'supplier_name' => $po->supplier_name ?: 'Vendor Direct',
                'supplier_phone' => $po->phone ?? '',
                'total_amount' => (float)$po->total_amount,
                'status' => $po->status ?: 'draft',
                'order_date' => $po->order_date ? date('Y-m-d', strtotime($po->order_date)) : null,
                'expected_delivery' => $po->expected_delivery_date ? date('Y-m-d', strtotime($po->expected_delivery_date)) : null,
            ])
            ->toArray();
    }

    /**
     * Get stock movement transactions log
     */
    public function getTransactions(int $limit = 40): array
    {
        return DB::table('inv_stock_transactions')
            ->leftJoin('ref_materials', 'ref_materials.pk_material_id', '=', 'inv_stock_transactions.fk_material_id')
            ->leftJoin('sys_employees', 'sys_employees.pk_employee_id', '=', 'inv_stock_transactions.created_by')
            ->select(
                'inv_stock_transactions.*',
                'ref_materials.material_label',
                'ref_materials.sku',
                'ref_materials.uom',
                'sys_employees.full_name as created_by_name'
            )
            ->orderBy('inv_stock_transactions.pk_trans_id', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn($t) => [
                'id' => (int)$t->pk_trans_id,
                'type' => $t->transaction_type,
                'material_name' => $t->material_label ?: 'Item',
                'sku' => $t->sku ?: '',
                'quantity' => (float)$t->quantity,
                'uom' => $t->uom ?: 'Units',
                'reference_doc' => $t->reference_no ?: '',
                'notes' => $t->notes ?: '',
                'created_by' => $t->created_by_name ?: 'System',
                'date' => $t->created_at ? date('Y-m-d H:i', strtotime($t->created_at)) : null,
            ])
            ->toArray();
    }

    /**
     * Adjust material inventory stock balance
     */
    public function adjustStock(int $materialId, float $deltaQty, string $type, string $reason, ?User $user): bool
    {
        return DB::transaction(function () use ($materialId, $deltaQty, $type, $reason, $user) {
            $material = DB::table('ref_materials')->where('pk_material_id', $materialId)->first();
            if (!$material) return false;

            $balanceBefore = (float)$material->current_store_balance;
            $newBalance = max(0, $balanceBefore + $deltaQty);

            DB::table('ref_materials')->where('pk_material_id', $materialId)->update([
                'current_store_balance' => $newBalance,
                'updated_at' => now(),
            ]);

            $transType = in_array($type, ['receipt', 'adjustment', 'salvage']) ? $type : ($deltaQty >= 0 ? 'receipt' : 'adjustment');

            DB::table('inv_stock_transactions')->insert([
                'fk_material_id' => $materialId,
                'transaction_type' => $transType,
                'quantity' => abs($deltaQty),
                'balance_before' => $balanceBefore,
                'balance_after' => $newBalance,
                'reference_no' => 'MANUAL_ADJUSTMENT',
                'notes' => $reason,
                'created_by' => $user?->pk_employee_id,
                'created_at' => now(),
            ]);

            return true;
        });
    }

    /**
     * Issue requisition materials to production
     */
    public function issueRequisition(int $requestId, ?User $user): bool
    {
        return DB::transaction(function () use ($requestId, $user) {
            $req = DB::table('inv_issue_requests')->where('pk_request_id', $requestId)->first();
            if (!$req) return false;

            $items = DB::table('inv_issue_request_items')->where('fk_request_id', $requestId)->get();

            foreach ($items as $item) {
                $mat = null;
                if ($item->fk_material_id) {
                    $mat = DB::table('ref_materials')->where('pk_material_id', $item->fk_material_id)->first();
                }
                if (!$mat && !empty($item->sku)) {
                    $mat = DB::table('ref_materials')->where('sku', $item->sku)->first();
                }

                $qtyToIssue = (float)($item->qty_requested ?? 0);

                if ($mat) {
                    $balanceBefore = (float)$mat->current_store_balance;
                    $newBalance = max(0, $balanceBefore - $qtyToIssue);

                    DB::table('ref_materials')->where('pk_material_id', $mat->pk_material_id)->update([
                        'current_store_balance' => $newBalance,
                        'updated_at' => now(),
                    ]);

                    DB::table('inv_stock_transactions')->insert([
                        'fk_material_id' => $mat->pk_material_id,
                        'transaction_type' => 'issue_production',
                        'quantity' => $qtyToIssue,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $newBalance,
                        'reference_no' => $req->request_no,
                        'notes' => 'Issued for Order ' . ($req->fk_order_number ?: 'Internal'),
                        'created_by' => $user?->pk_employee_id,
                        'created_at' => now(),
                    ]);
                }

                DB::table('inv_issue_request_items')
                    ->where('pk_req_item_id', $item->pk_req_item_id)
                    ->update([
                        'qty_issued' => $qtyToIssue,
                        'qty_picked' => $qtyToIssue,
                        'is_picked' => 1,
                        'status' => 'ISSUED',
                        'issued_at' => now(),
                        'issued_by' => $user?->name ?? 'Storekeeper',
                        'updated_at' => now(),
                    ]);
            }

            DB::table('inv_issue_requests')->where('pk_request_id', $requestId)->update([
                'status' => 'COMPLETED',
                'completed_at' => now(),
                'picking_completed_at' => now(),
                'assigned_storeman_id' => $user?->pk_employee_id,
                'assigned_storeman_name' => $user?->name ?? 'Storekeeper',
                'updated_at' => now(),
            ]);

            if (!empty($req->fk_order_number)) {
                DB::table('prod_history')->insert([
                    'fk_order_number' => $req->fk_order_number,
                    'fk_action_id' => 13,
                    'fk_changed_by_employee_id' => $user?->pk_employee_id ?? 1,
                    'description' => "Store Requisition {$req->request_no} issued & released from warehouse stock to production floor.",
                    'changed_at' => now(),
                ]);
            }

            return true;
        });
    }

    /**
     * Create a new purchase order
     */
    public function createPurchaseOrder(array $data, ?User $user): bool
    {
        return DB::transaction(function () use ($data, $user) {
            $poNumber = 'PO-' . date('ymd') . '-' . rand(1000, 9999);
            $totalAmount = 0;

            $poId = DB::table('inv_purchase_orders')->insertGetId([
                'po_number' => $poNumber,
                'fk_supplier_id' => $data['supplier_id'] ?? null,
                'total_amount' => 0,
                'status' => 'ordered',
                'order_date' => now(),
                'expected_delivery_date' => $data['expected_date'] ?? now()->addDays(7),
                'notes' => $data['notes'] ?? 'Standard Procurement',
                'created_by' => $user?->pk_employee_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (!empty($data['items'])) {
                foreach ($data['items'] as $it) {
                    $uCost = (float)($it['cost'] ?? 0);
                    $qty = (float)($it['qty'] ?? 1);
                    $sub = $uCost * $qty;
                    $totalAmount += $sub;

                    DB::table('inv_po_items')->insert([
                        'fk_po_id' => $poId,
                        'fk_material_id' => $it['material_id'] ?? null,
                        'quantity_ordered' => $qty,
                        'unit_price' => $uCost,
                        'total_price' => $sub,
                        'status' => 'ordered',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('inv_purchase_orders')->where('pk_po_id', $poId)->update([
                'total_amount' => $totalAmount,
            ]);

            return true;
        });
    }

    /**
     * Get suppliers list
     */
    public function getSuppliers(): array
    {
        return DB::table('inv_suppliers')
            ->where('is_active', 1)
            ->orderBy('supplier_name', 'asc')
            ->get()
            ->map(fn($s) => [
                'id' => (int)$s->pk_supplier_id,
                'name' => $s->supplier_name,
                'contact' => $s->contact_person ?? '',
                'phone' => $s->phone ?? '',
                'email' => $s->email ?? '',
                'address' => $s->address ?? '',
            ])
            ->toArray();
    }
}
