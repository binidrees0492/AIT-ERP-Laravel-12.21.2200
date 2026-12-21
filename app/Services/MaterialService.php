<?php

namespace App\Services;

use App\Models\OrdItem;
use App\Models\OrdOrder;
use App\Models\ProdHistory;
use App\Models\ProdOrderState;
use App\Models\ProdStage;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;

class MaterialService
{
    /**
     * Get KPI telemetry for Product Cost & Material BOM Module (in PKR Rs.)
     */
    public function getTelemetry(): array
    {
        $totalOrders = DB::table('ord_orders')->where('is_deleted', 0)->count();

        // Stage 30 = Planning Phase, Stage 31 = Material Costing
        $planningOrdersCount = DB::table('prod_order_state as pos')
            ->join('ord_orders as o', 'pos.pk_order_number', '=', 'o.pk_order_number')
            ->where('o.is_deleted', 0)
            ->whereIn('pos.fk_current_stage_id', [30, 31])
            ->count();

        // Total Reusable & Salvaged Material Scrap Value in PKR
        $scrapValuation = DB::table('ref_materials')
            ->where('is_active', 1)
            ->selectRaw('SUM((COALESCE(reusable_balance, 0) + COALESCE(salvaged_balance, 0)) * COALESCE(unit_cost_pkr, buying_cost_pkr, 0)) as scrap_pkr')
            ->value('scrap_pkr') ?? 0;

        // Total Store Requisitions Created
        $requisitionsCount = DB::table('inv_issue_requests')
            ->whereNotNull('fk_order_number')
            ->count();

        // Total Orders with saved Cost Validation
        $savedCostingOrdersCount = DB::table('ord_costing_itemized')
            ->distinct('fk_order_number')
            ->count('fk_order_number');

        // Total Factory BOM Valuation in PKR
        $allRefMaterials = DB::table('ref_materials')->where('is_active', 1)->get()->keyBy('sku');
        $allCostingRows = DB::table('ord_costing_itemized')->get();
        $totalFactoryCostPkr = 0;

        foreach ($allCostingRows as $cRow) {
            $meta = json_decode($cRow->provided_items_meta, true);
            if (!empty($meta['materials'])) {
                foreach ($meta['materials'] as $m) {
                    $sku = $m['sku'] ?? null;
                    $ref = $allRefMaterials->get($sku);
                    $pkrRate = (float)($ref?->unit_cost_pkr ?: ($ref?->buying_cost_pkr ?: ((float)($m['unit_cost'] ?? 0) * 280)));
                    $qty = (float)($m['qty'] ?? 0);
                    $isArea = !empty($m['is_area_based']);
                    if ($isArea && ($m['uom'] === 'sq in' || $m['uom'] === 'sq_in')) {
                        $qty = round($qty / 144, 2);
                    }
                    $grossQty = $isArea ? round($qty * 1.08, 2) : $qty;
                    $totalFactoryCostPkr += ($grossQty * $pkrRate);
                }
            }
        }

        return [
            'total_orders' => $totalOrders,
            'planning_orders' => $planningOrdersCount,
            'saved_costing_orders' => $savedCostingOrdersCount,
            'reusable_scrap_pkr' => round((float)$scrapValuation, 2),
            'requisitions_count' => (int)$requisitionsCount,
            'total_factory_cost_pkr' => round((float)$totalFactoryCostPkr, 2),
        ];
    }

    /**
     * Get orders list for Factory Shop-Floor Product Cost & BOM
     */
    public function getOrders(?string $search = null, ?string $stageFilter = null, int $limit = 50): array
    {
        $query = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as pos', 'pos.pk_order_number', '=', 'o.pk_order_number')
            ->leftJoin('prod_stages as ps', 'ps.pk_stage_id', '=', 'pos.fk_current_stage_id')
            ->where('o.is_deleted', 0)
            ->select(
                'o.pk_order_number',
                'o.customer_name',
                'o.vendor_name',
                'o.order_date',
                'o.due_date',
                'o.shipping_priority',
                'o.order_status',
                'ps.pk_stage_id',
                'ps.stage_name',
                'ps.color_code as stage_color',
                'ps.icon_class as stage_icon'
            );

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('o.pk_order_number', 'like', "%{$search}%")
                  ->orWhere('o.customer_name', 'like', "%{$search}%")
                  ->orWhere('o.vendor_name', 'like', "%{$search}%");
            });
        }

        if ($stageFilter && $stageFilter !== 'all') {
            if ($stageFilter === 'Planning & Costing') {
                $query->whereIn('ps.stage_name', ['Planning Phase', 'Material Costing']);
            } elseif ($stageFilter === 'Costing Saved') {
                $query->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('ord_costing_itemized')
                        ->whereColumn('fk_order_number', 'o.pk_order_number');
                });
            } elseif ($stageFilter === 'Requisitioned') {
                $query->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('inv_issue_requests')
                        ->whereColumn('fk_order_number', 'o.pk_order_number');
                });
            } else {
                $query->where('ps.stage_name', $stageFilter);
            }
        }

        $allRefMaterials = DB::table('ref_materials')->where('is_active', 1)->get()->keyBy('sku');

        $orders = $query->orderBy('o.order_date', 'desc')
            ->limit($limit)
            ->get();

        return $orders->map(function ($o) use ($allRefMaterials) {
            $itemsCount = DB::table('ord_items')->where('fk_order_number', $o->pk_order_number)->count();

            // Check if store requisition exists
            $requisition = DB::table('inv_issue_requests')
                ->where('fk_order_number', $o->pk_order_number)
                ->orderBy('created_at', 'desc')
                ->first();

            // Check if costing has been saved in ord_costing_itemized
            $costingRows = DB::table('ord_costing_itemized')
                ->where('fk_order_number', $o->pk_order_number)
                ->get();

            $isCostingSaved = $costingRows->isNotEmpty();
            $factoryCostPkr = 0;
            $totalSavedMaterialsCount = 0;

            if ($isCostingSaved) {
                foreach ($costingRows as $cRow) {
                    $meta = json_decode($cRow->provided_items_meta, true);
                    if (!empty($meta['materials'])) {
                        foreach ($meta['materials'] as $m) {
                            $totalSavedMaterialsCount++;
                            $sku = $m['sku'] ?? null;
                            $ref = $allRefMaterials->get($sku);
                            $pkrRate = (float)($ref?->unit_cost_pkr ?: ($ref?->buying_cost_pkr ?: ((float)($m['unit_cost'] ?? 0) * 280)));
                            $qty = (float)($m['qty'] ?? 0);
                            $isArea = !empty($m['is_area_based']);
                            if ($isArea && ($m['uom'] === 'sq in' || $m['uom'] === 'sq_in')) {
                                $qty = round($qty / 144, 2);
                            }
                            $grossQty = $isArea ? round($qty * 1.08, 2) : $qty;
                            $factoryCostPkr += ($grossQty * $pkrRate);
                        }
                    }
                }
            }

            return [
                'order_number' => $o->pk_order_number,
                'customer_name' => $o->customer_name ?: 'Customer',
                'vendor_name' => $o->vendor_name ?: 'Direct',
                'order_date' => $o->order_date ? date('Y-m-d', strtotime($o->order_date)) : null,
                'due_date' => $o->due_date ? date('Y-m-d', strtotime($o->due_date)) : null,
                'shipping_priority' => $o->shipping_priority ?: 'Standard',
                'order_status' => $o->order_status ?: 'Active',
                'stage_id' => $o->pk_stage_id ?: 30,
                'stage_name' => $o->stage_name ?: 'Planning Phase',
                'stage_color' => $o->stage_color ?: '#6366f1',
                'stage_icon' => $o->stage_icon ?: 'fa-industry',
                'items_count' => (int)$itemsCount,
                'is_costing_saved' => $isCostingSaved,
                'saved_materials_count' => $totalSavedMaterialsCount,
                'factory_cost_pkr' => $isCostingSaved ? round((float)$factoryCostPkr, 2) : null,
                'has_requisition' => (bool)$requisition,
                'requisition_no' => $requisition?->request_no ?? null,
                'requisition_status' => $requisition?->status ?? 'Not Issued',
            ];
        })->toArray();
    }

    /**
     * Get complete Product Cost & Shop-Floor BOM details in PKR (Rs.)
     * Derived STRICTLY from ord_costing_itemized with exact saved quantities.
     */
    public function getOrderBOMDetails(string $orderNumber): ?array
    {
        $order = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as pos', 'pos.pk_order_number', '=', 'o.pk_order_number')
            ->leftJoin('prod_stages as ps', 'ps.pk_stage_id', '=', 'pos.fk_current_stage_id')
            ->where('o.pk_order_number', $orderNumber)
            ->select(
                'o.*',
                'ps.pk_stage_id',
                'ps.stage_name',
                'ps.color_code as stage_color',
                'ps.icon_class as stage_icon'
            )
            ->first();

        if (!$order) return null;

        $orderInfo = [
            'order_number' => $order->pk_order_number,
            'customer_name' => $order->customer_name ?: 'Customer',
            'vendor_name' => $order->vendor_name ?: 'Direct',
            'order_date' => $order->order_date ? date('Y-m-d', strtotime($order->order_date)) : null,
            'due_date' => $order->due_date ? date('Y-m-d', strtotime($order->due_date)) : null,
            'priority' => $order->shipping_priority ?: 'Standard',
            'stage_name' => $order->stage_name ?: 'Planning Phase',
            'stage_color' => $order->stage_color ?: '#6366f1',
            'stage_icon' => $order->stage_icon ?: 'fa-industry',
        ];

        // 1. Fetch saved costing rows from ord_costing_itemized
        $costingRows = DB::table('ord_costing_itemized')
            ->where('fk_order_number', $orderNumber)
            ->orderBy('item_index', 'asc')
            ->get();

        // Existing Store Requisitions for this order
        $requisitions = DB::table('inv_issue_requests')
            ->where('fk_order_number', $orderNumber)
            ->orderBy('pk_request_id', 'desc')
            ->get()
            ->map(function ($r) {
                $r->items = DB::table('inv_issue_request_items')
                    ->where('fk_request_id', $r->pk_request_id)
                    ->get();
                return $r;
            });

        // GUARD: If Costing is NOT saved, return explicit guard payload
        if ($costingRows->isEmpty()) {
            return [
                'order' => $orderInfo,
                'is_costing_saved' => false,
                'message' => "Order #{$orderNumber} has not been saved in Cost Validation yet. Quantities and material specifications must first be audited and saved in the Cost Validation module before Shop-Floor BOM can be calculated and requisitioned.",
                'items' => [],
                'aggregated_materials' => [],
                'requisitions' => $requisitions->toArray(),
                'total_factory_cost_pkr' => 0,
            ];
        }

        // 2. Fetch catalog reference materials in PKR
        $allRefMaterials = DB::table('ref_materials')
            ->where('is_active', 1)
            ->get()
            ->keyBy('sku');

        $itemsData = [];
        $aggregated = [];
        $grandTotalFactoryCostPkr = 0;

        foreach ($costingRows as $cRow) {
            $meta = json_decode($cRow->provided_items_meta, true);
            $materialsList = [];

            if (!empty($meta['materials']) && is_array($meta['materials'])) {
                foreach ($meta['materials'] as $m) {
                    $sku = $m['sku'] ?? 'GEN-MAT';
                    $ref = $allRefMaterials->get($sku);

                    $isArea = !empty($m['is_area_based']);
                    $savedQty = (float)($m['qty'] ?? 1);
                    $uom = $m['uom'] ?? 'each';

                    $unitCostPkr = (float)($ref?->unit_cost_pkr ?: ($ref?->buying_cost_pkr ?: 0));
                    if ($unitCostPkr <= 0 && !empty($m['unit_cost'])) {
                        $unitCostPkr = round((float)$m['unit_cost'] * 280, 2);
                    }

                    if ($isArea) {
                        // Area based material (Fabric)
                        $sqFt = ($uom === 'sq in' || $uom === 'sq_in') ? round($savedQty / 144, 2) : $savedQty;
                        $wastagePct = 8.0; // 8% shop floor cutting wastage
                        $grossQty = round($sqFt * (1 + ($wastagePct / 100)), 2);
                        $costPkr = round($grossQty * $unitCostPkr, 2);
                        $displayUom = 'sq ft';
                        $displayQty = $sqFt;
                    } else {
                        // Piece based material (Tie Downs, Grommets, Velcro, Zipper, Buckles)
                        $sqFt = 0;
                        $wastagePct = 0;
                        $grossQty = $savedQty;
                        $costPkr = round($savedQty * $unitCostPkr, 2);
                        $displayUom = $uom;
                        $displayQty = $savedQty;
                    }

                    $storeBal = (float)($ref?->current_store_balance ?? 0);
                    $reusableBal = (float)($ref?->reusable_balance ?? 0);
                    $salvagedBal = (float)($ref?->salvaged_balance ?? 0);

                    $matEntry = [
                        'material_id' => $ref?->pk_material_id,
                        'sku' => $sku,
                        'name' => $m['name'] ?? 'Material',
                        'value' => $m['value'] ?? '',
                        'label' => $ref?->material_label ?? ($m['name'] . ': ' . ($m['value'] ?: '')),
                        'item_type' => $isArea ? 'fabric' : ($ref?->item_type ?? 'accessory'),
                        'is_area_based' => $isArea,
                        'saved_qty' => $savedQty,
                        'display_qty' => $displayQty,
                        'display_uom' => $displayUom,
                        'wastage_pct' => $wastagePct,
                        'gross_qty' => $grossQty,
                        'unit_cost_pkr' => $unitCostPkr,
                        'total_cost_pkr' => $costPkr,
                        'store_balance' => $storeBal,
                        'reusable_balance' => $reusableBal,
                        'salvaged_balance' => $salvagedBal,
                        'warehouse_location' => $ref?->warehouse_location ?? 'Store Main',
                        'in_stock' => $storeBal >= $grossQty,
                        'stock_deficit' => max(0, round($grossQty - $storeBal, 2)),
                    ];

                    $materialsList[] = $matEntry;
                    $grandTotalFactoryCostPkr += $costPkr;

                    // Aggregate order-wide across identical SKUs
                    if (!isset($aggregated[$sku])) {
                        $aggregated[$sku] = [
                            'material_id' => $ref?->pk_material_id,
                            'sku' => $sku,
                            'name' => $matEntry['name'],
                            'value' => $matEntry['value'],
                            'label' => $matEntry['label'],
                            'item_type' => $matEntry['item_type'],
                            'is_area_based' => $isArea,
                            'total_saved_qty' => 0,
                            'total_gross_qty' => 0,
                            'uom' => $displayUom,
                            'unit_cost_pkr' => $unitCostPkr,
                            'total_cost_pkr' => 0,
                            'store_balance' => $storeBal,
                            'reusable_balance' => $reusableBal,
                            'warehouse_location' => $matEntry['warehouse_location'],
                        ];
                    }
                    $aggregated[$sku]['total_saved_qty'] += $displayQty;
                    $aggregated[$sku]['total_gross_qty'] += $grossQty;
                    $aggregated[$sku]['total_cost_pkr'] += $costPkr;
                }
            }

            $itemsData[] = [
                'item_index' => (int)$cRow->item_index,
                'product_name' => $cRow->product_name ?: 'Custom Product',
                'item_quantity' => (int)($cRow->item_quantity ?? 1),
                'materials' => $materialsList,
            ];
        }

        // Add in_stock and stock_deficit to aggregated list
        foreach ($aggregated as &$agg) {
            $agg['total_saved_qty'] = round($agg['total_saved_qty'], 2);
            $agg['total_gross_qty'] = round($agg['total_gross_qty'], 2);
            $agg['total_cost_pkr'] = round($agg['total_cost_pkr'], 2);
            $agg['in_stock'] = $agg['store_balance'] >= $agg['total_gross_qty'];
            $agg['stock_deficit'] = max(0, round($agg['total_gross_qty'] - $agg['store_balance'], 2));
        }

        return [
            'order' => $orderInfo,
            'is_costing_saved' => true,
            'items' => $itemsData,
            'aggregated_materials' => array_values($aggregated),
            'requisitions' => $requisitions->toArray(),
            'total_factory_cost_pkr' => round($grandTotalFactoryCostPkr, 2),
        ];
    }

    /**
     * Save/Update Shop-Floor Material Reconciliation (Wastage, Scrap, Net PKR)
     */
    public function saveReconciliation(string $orderNumber, array $reconciliationRows, ?User $user): bool
    {
        return DB::transaction(function () use ($orderNumber, $reconciliationRows, $user) {
            foreach ($reconciliationRows as $row) {
                $matName = $row['material_name'] ?? 'Raw Material';
                $unitCostPkr = (float)($row['unit_cost_pkr'] ?? 0);
                $stockUtilized = (float)($row['stock_utilized'] ?? 0);
                $stockRecyclable = (float)($row['stock_recyclable'] ?? 0);
                $stockSalvaged = (float)($row['stock_salvaged'] ?? 0);
                $netCostPkr = (float)($row['net_cost_pkr'] ?? ($stockUtilized * $unitCostPkr));

                DB::table('prod_material_reconciliation')->updateOrInsert(
                    [
                        'fk_order_number' => $orderNumber,
                        'material_name' => $matName,
                    ],
                    [
                        'fk_material_id' => $row['fk_material_id'] ?? null,
                        'item_type' => $row['item_type'] ?? 'fabric',
                        'uom' => $row['uom'] ?? 'sq_ft',
                        'stock_issued' => (float)($row['stock_issued'] ?? 0),
                        'stock_utilized' => $stockUtilized,
                        'stock_returned' => (float)($row['stock_returned'] ?? 0),
                        'stock_recyclable' => $stockRecyclable,
                        'stock_salvaged' => $stockSalvaged,
                        'floor_balance' => (float)($row['floor_balance'] ?? 0),
                        'unit_cost_pkr' => $unitCostPkr,
                        'cost_utilized_pkr' => round($stockUtilized * $unitCostPkr, 2),
                        'cost_recyclable_pkr' => round($stockRecyclable * $unitCostPkr * 0.4, 2),
                        'cost_salvaged_pkr' => round($stockSalvaged * $unitCostPkr * 0.2, 2),
                        'net_cost_pkr' => $netCostPkr,
                        'status' => 'reconciled',
                        'notes' => $row['notes'] ?? null,
                        'created_by' => $user?->full_name ?? 'System',
                        'updated_at' => now(),
                    ]
                );
            }

            return true;
        });
    }

    /**
     * Issue Store Requisition from Product Costing & Material BOM (inv_issue_requests)
     * Requisitions every individual material SKU with the exact validated quantity.
     */
    public function issueStoreRequisition(string $orderNumber, array $materials, ?User $user, string $priority = 'Standard', ?string $notes = null): array
    {
        return DB::transaction(function () use ($orderNumber, $materials, $user, $priority, $notes) {
            // Guard against duplicate requisitions if one is already active/in-progress
            $existingActive = DB::table('inv_issue_requests')
                ->where('fk_order_number', $orderNumber)
                ->whereIn('status', ['Submitted', 'Pending', 'pending', 'PENDING_APPROVAL', 'Approved', 'approved', 'APPROVED', 'Picking', 'picking', 'PICKING'])
                ->first();

            if ($existingActive) {
                return [
                    'success' => false,
                    'already_exists' => true,
                    'message' => "Order #{$orderNumber} already has an active Requisition ({$existingActive->request_no}) in status '{$existingActive->status}'. Fulfillment is in progress at Warehouse. Duplicate submission prevented.",
                    'request_id' => $existingActive->pk_request_id,
                    'request_no' => $existingActive->request_no,
                ];
            }

            $reqCount = DB::table('inv_issue_requests')->count() + 1;
            $reqNo = 'REQ-' . date('Ymd') . '-' . str_pad($reqCount, 4, '0', STR_PAD_LEFT);

            $requestId = DB::table('inv_issue_requests')->insertGetId([
                'request_no' => $reqNo,
                'fk_order_number' => $orderNumber,
                'requested_by' => $user?->pk_employee_id ?? 1,
                'requested_by_name' => $user?->full_name ?? 'Planning Department',
                'department' => 'Production & Planning',
                'required_date' => now()->addDays(2),
                'priority' => $priority,
                'status' => 'Submitted',
                'notes' => $notes ?: "Generated from Shop-Floor BOM for Order #{$orderNumber}",
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($materials as $m) {
                DB::table('inv_issue_request_items')->insert([
                    'fk_request_id' => $requestId,
                    'fk_material_id' => $m['material_id'] ?? null,
                    'sku' => $m['sku'] ?? 'MAT-GEN',
                    'item_name' => $m['label'] ?? ($m['item_name'] ?? 'Material'),
                    'attribute_name' => $m['name'] ?? null,
                    'attribute_value' => $m['value'] ?? null,
                    'item_type' => (!empty($m['is_area_based']) || ($m['item_type'] ?? '') === 'fabric' || ($m['item_type'] ?? '') === 'raw_material') ? 'raw_material' : 'accessory',
                    'uom' => $m['uom'] ?? 'each',
                    'qty_requested' => (float)($m['qty_requested'] ?? ($m['gross_qty'] ?? ($m['total_gross_qty'] ?? 1))),
                    'unit_cost_pkr' => (float)($m['unit_cost_pkr'] ?? 0),
                    'bin_location' => $m['warehouse_location'] ?? ($m['bin_location'] ?? 'Store Main'),
                    'status' => 'Pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Log history
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 12,
                'fk_changed_by_employee_id' => $user?->pk_employee_id ?? 1,
                'description' => "Material Store Requisition {$reqNo} issued to Warehouse & Store with " . count($materials) . " line items.",
                'changed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => "Store Requisition {$reqNo} successfully issued with " . count($materials) . " material line items.",
                'request_id' => $requestId,
                'request_no' => $reqNo,
            ];
        });
    }
}
