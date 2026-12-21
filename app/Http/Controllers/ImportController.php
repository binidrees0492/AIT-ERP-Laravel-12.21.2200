<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\OrderImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ImportController extends Controller
{
    /**
     * Display the Order Importer workspace with live order grid and KPI metrics.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'xl_imports')) {
            abort(403, 'Unauthorized: Access to Order Import & Operations is restricted.');
        }

        $search = $request->input('search', '');
        $statusFilter = $request->input('status', 'active'); // active, rush, completed, deleted, all
        $stageFilter = $request->input('stage', '');

        // 1. Executive KPIs
        $totalActive = DB::table('ord_orders')
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->count();

        $pipelineValue = DB::table('ord_orders as o')
            ->join('ord_billing_details as b', function ($join) {
                $join->on('o.pk_order_number', '=', 'b.fk_order_number')
                    ->where('b.billing_type', '=', 'Total');
            })
            ->where('o.is_active', 1)
            ->where('o.is_deleted', 0)
            ->sum('b.billing_value');

        $rushCount = DB::table('ord_orders')
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->where('shipping_priority', 'Rush Order')
            ->count();

        $overdueCount = DB::table('ord_orders')
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->whereNotNull('due_date')
            ->where('due_date', '<', now()->toDateString())
            ->whereNotIn('order_status', ['Shipped', 'Delivered', 'Cancelled'])
            ->count();

        $kpis = [
            'total_active' => $totalActive,
            'pipeline_value' => round((float)$pipelineValue, 2),
            'rush_count' => $rushCount,
            'overdue_count' => $overdueCount,
        ];

        // 2. Production Stages for filtering
        $stages = DB::table('prod_stages')
            ->where('is_active', 1)
            ->orderBy('stage_order', 'asc')
            ->select('pk_stage_id', 'stage_name', 'color_code')
            ->get();

        // 3. Orders Query with joins
        $query = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as pos', 'o.pk_order_number', '=', 'pos.pk_order_number')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->leftJoin('ord_billing_details as bd', function ($join) {
                $join->on('o.pk_order_number', '=', 'bd.fk_order_number')
                    ->where('bd.billing_type', '=', 'Total');
            })
            ->select(
                'o.pk_order_number',
                'o.customer_name',
                'o.customer_email',
                'o.customer_phone',
                'o.shipping_address',
                'o.order_date',
                'o.due_date',
                'o.shipping_priority',
                'o.order_status',
                'o.is_revised',
                'o.revision_of',
                'o.is_active',
                'o.is_deleted',
                'o.source_filename',
                'o.created_at',
                'ps.pk_stage_id as current_stage_id',
                'ps.stage_name',
                'ps.color_code as stage_color',
                'bd.billing_value as total_amount'
            );

        // Apply Status Filter
        switch ($statusFilter) {
            case 'rush':
                $query->where('o.is_deleted', 0)->where('o.shipping_priority', 'Rush Order');
                break;
            case 'completed':
                $query->where('o.is_deleted', 0)->whereIn('o.order_status', ['Shipped', 'Delivered']);
                break;
            case 'deleted':
                $query->where('o.is_deleted', 1);
                break;
            case 'all':
                break;
            case 'active':
            default:
                $query->where('o.is_deleted', 0)->where('o.is_active', 1);
                break;
        }

        // Apply Stage Filter
        if (!empty($stageFilter)) {
            $query->where('pos.fk_current_stage_id', (int)$stageFilter);
        }

        // Apply Search
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('o.pk_order_number', 'like', "%{$search}%")
                    ->orWhere('o.customer_name', 'like', "%{$search}%")
                    ->orWhere('o.customer_email', 'like', "%{$search}%")
                    ->orWhere('o.shipping_address', 'like', "%{$search}%")
                    ->orWhere('o.source_filename', 'like', "%{$search}%");
            });
        }

        $orders = $query->orderBy('o.order_date', 'desc')
            ->orderBy('o.created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        // Attach item count and images to each order
        $orderNumbers = collect($orders->items())->pluck('pk_order_number');
        $itemCounts = DB::table('ord_items')
            ->whereIn('fk_order_number', $orderNumbers)
            ->groupBy('fk_order_number')
            ->select('fk_order_number', DB::raw('count(*) as count'), DB::raw('sum(qty_ordered) as total_qty'))
            ->get()
            ->keyBy('fk_order_number');

        $orderImages = DB::table('ord_images')
            ->whereIn('fk_order_number', $orderNumbers)
            ->orderBy('is_primary', 'desc')
            ->orderBy('pk_image_id', 'asc')
            ->get()
            ->groupBy('fk_order_number');

        $orders->through(function ($order) use ($itemCounts, $orderImages) {
            $stats = $itemCounts->get($order->pk_order_number);
            $order->items_count = $stats ? (int)$stats->count : 0;
            $order->total_qty = $stats ? (int)$stats->total_qty : 0;
            $order->is_revised = (bool)($order->is_revised ?? false);
            $imgs = $orderImages->get($order->pk_order_number, collect());
            $order->images_count = $imgs->count();
            $primary = $imgs->first();
            $order->primary_image = $primary && $primary->image_path
                ? '/' . ltrim(str_replace(' ', '%20', $primary->image_path), '/')
                : null;
            return $order;
        });

        return Inertia::render('Imports/Index', [
            'orders' => $orders,
            'kpis' => $kpis,
            'stages' => $stages,
            'all_stages' => DB::table('prod_stages')->where('is_active', 1)->orderBy('stage_order')->get(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'stage' => $stageFilter,
            ],
            'can_create' => AuthorizationService::canUser($user, 'xl_imports', 'create'),
            'can_edit' => AuthorizationService::canUser($user, 'xl_imports', 'edit'),
        ]);
    }

    /**
     * Handle multi-file spreadsheet ingestion.
     */
    public function upload(Request $request, OrderImportService $service): RedirectResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'file', 'max:51200'], // 50MB max per file
        ]);

        $results = $service->importUploadedFiles($request->file('files'), $request->user());

        $importedCount = count($results['imported_orders']);
        $skippedCount = count($results['skipped_orders']);
        $errorsCount = count($results['errors']);

        if ($importedCount > 0) {
            $msg = "Successfully imported {$importedCount} order(s).";
            if ($skippedCount > 0) $msg .= " ({$skippedCount} skipped as duplicates)";
            return redirect()->back()->with('success', $msg);
        }

        if ($skippedCount > 0) {
            return redirect()->back()->with('error', "All {$skippedCount} order(s) already exist in database.");
        }

        $errDetail = !empty($results['errors']) ? $results['errors'][0]['message'] : 'Import failed';
        return redirect()->back()->with('error', "Import error: {$errDetail}");
    }

    /**
     * Generate and ingest a live realistic sample order for instantaneous testing.
     */
    public function sample(Request $request, OrderImportService $service): RedirectResponse
    {
        try {
            $orderNumber = $service->createSampleOrder($request->user());
            return redirect()->back()->with('success', "Sample order {$orderNumber} successfully generated and imported into the active pipeline!");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', "Failed to create sample order: " . $e->getMessage());
        }
    }

    /**
     * Fetch complete order details (header, line items, item attributes, billing) for modal inspection.
     */
    public function show(string $orderNumber): JsonResponse
    {
        $order = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as pos', 'o.pk_order_number', '=', 'pos.pk_order_number')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->select(
                'o.*',
                'ps.pk_stage_id as current_stage_id',
                'ps.stage_name',
                'ps.color_code as stage_color'
            )
            ->where('o.pk_order_number', $orderNumber)
            ->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
        }

        // Line Items
        $items = DB::table('ord_items')
            ->where('fk_order_number', $orderNumber)
            ->orderBy('order_index', 'asc')
            ->get();

        // Item Attributes
        $itemIds = $items->pluck('pk_item_id');
        $attributes = DB::table('ord_item_attributes')
            ->whereIn('fk_item_id', $itemIds)
            ->orderBy('display_order', 'asc')
            ->get()
            ->groupBy('fk_item_id');

        // Order & item images
        $allImages = DB::table('ord_images')
            ->where('fk_order_number', $orderNumber)
            ->orderBy('is_primary', 'desc')
            ->orderBy('pk_image_id', 'asc')
            ->get()
            ->map(function ($img) {
                $img->path = $img->image_path ? '/' . ltrim(str_replace(' ', '%20', $img->image_path), '/') : null;
                $img->is_primary = (bool)$img->is_primary;
                return $img;
            });

        $imagesByItem = $allImages->groupBy('fk_item_id');

        $itemsWithAttributes = $items->map(function ($item) use ($attributes, $imagesByItem) {
            $item->attributes = $attributes->get($item->pk_item_id, []);
            $item->images = $imagesByItem->get($item->pk_item_id, collect())->values()->all();
            return $item;
        });

        // Billing Summary
        $billing = DB::table('ord_billing_details')
            ->where('fk_order_number', $orderNumber)
            ->pluck('billing_value', 'billing_type');

        // History
        $history = DB::table('prod_history as ph')
            ->leftJoin('ref_history_actions as rha', 'ph.fk_action_id', '=', 'rha.pk_history_action_id')
            ->leftJoin('sys_employees as se', 'ph.fk_changed_by_employee_id', '=', 'se.pk_employee_id')
            ->select(
                'ph.pk_history_id',
                'rha.action_name',
                'ph.description',
                'ph.changed_at',
                'se.full_name as changed_by'
            )
            ->where('ph.fk_order_number', $orderNumber)
            ->orderBy('ph.changed_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'order' => $order,
            'items' => $itemsWithAttributes,
            'images' => $allImages->values()->all(),
            'billing' => $billing,
            'history' => $history,
        ]);
    }

    /**
     * Soft delete or restore an order.
     */
    public function destroy(string $orderNumber): RedirectResponse
    {
        $order = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();

        if (!$order) {
            return redirect()->back()->with('error', 'Order not found.');
        }

        $newDeletedState = $order->is_deleted ? 0 : 1;
        DB::table('ord_orders')->where('pk_order_number', $orderNumber)->update([
            'is_deleted' => $newDeletedState,
            'updated_at' => now(),
        ]);

        $statusText = $newDeletedState ? 'archived' : 'restored';
        return redirect()->back()->with('success', "Order {$orderNumber} successfully {$statusText}.");
    }

    /**
     * Advance or transition order to another production stage.
     */
    public function updateStage(Request $request, string $orderNumber): JsonResponse
    {
        $request->validate([
            'stage_id' => ['required', 'integer', 'exists:prod_stages,pk_stage_id'],
        ]);

        $stageId = (int)$request->input('stage_id');
        $stageName = DB::table('prod_stages')->where('pk_stage_id', $stageId)->value('stage_name');
        $user = $request->user();

        DB::table('prod_order_state')->updateOrInsert(
            ['pk_order_number' => $orderNumber],
            [
                'fk_current_stage_id' => $stageId,
                'fk_updated_by_employee_id' => $user?->pk_employee_id ?? 2,
                'updated_at' => now(),
            ]
        );

        // Record History
        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 1, // STAGE_CHANGE
            'fk_stage_id' => $stageId,
            'fk_changed_by_employee_id' => $user?->pk_employee_id ?? 2,
            'description' => "Stage transitioned to '{$stageName}' via Order Importer workspace.",
            'changed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Order {$orderNumber} transitioned to {$stageName}.",
            'stage_name' => $stageName,
        ]);
    }

    /**
     * Fetch order data for direct manual editing.
     */
    public function getOrderForEdit(Request $request, string $orderNumber): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'xl_imports')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $order = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();
        if (!$order) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        $state = DB::table('prod_order_state')->where('pk_order_number', $orderNumber)->first();
        $items = DB::table('ord_items')->where('fk_order_number', $orderNumber)->orderBy('order_index')->get();

        return response()->json([
            'success' => true,
            'order' => [
                'order_number' => $order->pk_order_number,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'vendor_name' => $order->vendor_name,
                'vendor_email' => $order->vendor_email,
                'order_date' => $order->order_date ? substr($order->order_date, 0, 10) : '',
                'due_date' => $order->due_date ? substr($order->due_date, 0, 10) : '',
                'shipping_priority' => $order->shipping_priority ?: 'Standard',
                'order_status' => $order->order_status ?: 'In Production',
                'shipping_address' => $order->shipping_address ?: '',
                'billing_address' => $order->billing_address ?: '',
                'shipping_method' => $order->shipping_method ?: '',
                'carrier' => $order->carrier ?: '',
                'tracking_number' => $order->tracking_number ?: '',
                'order_notes' => $order->order_notes ?: '',
                'current_stage_id' => $state?->fk_current_stage_id ?? 1,
                'items' => $items->map(fn($it) => [
                    'id' => $it->pk_item_id,
                    'sku' => $it->sku,
                    'product_name' => $it->product_name,
                    'product_option' => $it->product_option,
                    'qty_ordered' => (int)($it->qty_ordered ?? 1),
                    'unit_cost' => (float)($it->unit_cost ?? 0),
                    'total_cost' => (float)($it->total_cost ?? 0),
                ])->toArray(),
            ]
        ]);
    }

    /**
     * Direct manual order entry and update CRUD fallback.
     */
    public function saveManualOrder(Request $request): JsonResponse
    {
        $user = $request->user();
        $isEdit = !empty($request->input('is_edit'));
        $action = $isEdit ? 'edit' : 'create';

        if (!AuthorizationService::canUser($user, 'xl_imports', $action)) {
            return response()->json(['error' => 'Permission denied to ' . $action . ' orders.'], 403);
        }

        $validated = $request->validate([
            'order_number' => 'required|string|max:50',
            'customer_name' => 'required|string|max:150',
            'customer_email' => 'nullable|email|max:150',
            'customer_phone' => 'nullable|string|max:50',
            'vendor_name' => 'nullable|string|max:150',
            'vendor_email' => 'nullable|email|max:150',
            'order_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'shipping_priority' => 'nullable|string|max:50',
            'order_status' => 'nullable|string|max:50',
            'shipping_address' => 'nullable|string',
            'billing_address' => 'nullable|string',
            'shipping_method' => 'nullable|string|max:100',
            'carrier' => 'nullable|string|max:100',
            'tracking_number' => 'nullable|string|max:100',
            'order_notes' => 'nullable|string',
            'current_stage_id' => 'required|integer|exists:prod_stages,pk_stage_id',
            'items' => 'nullable|array',
            'items.*.sku' => 'nullable|string|max:100',
            'items.*.product_name' => 'nullable|string|max:200',
            'items.*.product_option' => 'nullable|string|max:200',
            'items.*.qty_ordered' => 'nullable|numeric|min:1',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        $orderNumber = trim($validated['order_number']);
        $stageId = (int)$validated['current_stage_id'];
        $empId = $user?->pk_employee_id ?? 1;

        DB::beginTransaction();
        try {
            $itemsList = $validated['items'] ?? [];
            $totalAmount = 0;
            foreach ($itemsList as $it) {
                $qty = (float)($it['qty_ordered'] ?? 1);
                $unit = (float)($it['unit_cost'] ?? 0);
                $totalAmount += ($qty * $unit);
            }

            $orderPayload = [
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'vendor_name' => $validated['vendor_name'] ?? 'AIT Direct Entry',
                'vendor_email' => $validated['vendor_email'] ?? null,
                'order_date' => !empty($validated['order_date']) ? $validated['order_date'] : now()->toDateString(),
                'due_date' => !empty($validated['due_date']) ? $validated['due_date'] : now()->addDays(7)->toDateString(),
                'shipping_priority' => $validated['shipping_priority'] ?? 'Standard',
                'order_status' => $validated['order_status'] ?? 'In Production',
                'shipping_address' => $validated['shipping_address'] ?? null,
                'billing_address' => $validated['billing_address'] ?? null,
                'shipping_method' => $validated['shipping_method'] ?? null,
                'carrier' => $validated['carrier'] ?? null,
                'tracking_number' => $validated['tracking_number'] ?? null,
                'order_notes' => $validated['order_notes'] ?? null,
                'is_active' => 1,
                'is_deleted' => 0,
                'materialized_amount' => $totalAmount,
                'updated_at' => now(),
                'updated_by_name' => $user?->name ?: 'Direct Entry',
            ];

            $existingOrder = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();

            if ($existingOrder) {
                DB::table('ord_orders')->where('pk_order_number', $orderNumber)->update($orderPayload);
            } else {
                $orderPayload['pk_order_number'] = $orderNumber;
                $orderPayload['order_number'] = $orderNumber;
                $orderPayload['source_filename'] = 'Direct Manual Entry';
                $orderPayload['created_at'] = now();
                $orderPayload['created_by_name'] = $user?->name ?: 'Direct Entry';
                DB::table('ord_orders')->insert($orderPayload);
            }

            // Update Device / Stage State
            DB::table('prod_order_state')->updateOrInsert(
                ['pk_order_number' => $orderNumber],
                [
                    'fk_current_stage_id' => $stageId,
                    'current_stage_id' => $stageId,
                    'fk_updated_by_employee_id' => $empId,
                    'updated_at' => now(),
                ]
            );

            // Reconcile Items (preserve existing pk_item_id so attributes, notes & images are never wiped)
            if (!empty($itemsList)) {
                $existingItems = DB::table('ord_items')
                    ->where('fk_order_number', $orderNumber)
                    ->orderBy('order_index', 'asc')
                    ->get()
                    ->keyBy('order_index');

                foreach ($itemsList as $idx => $it) {
                    $orderIndex = $idx + 1;
                    $qty = (int)($it['qty_ordered'] ?? 1);
                    $unit = (float)($it['unit_cost'] ?? 0);
                    $match = null;

                    if (!empty($it['pk_item_id'])) {
                        $match = DB::table('ord_items')
                            ->where('fk_order_number', $orderNumber)
                            ->where('pk_item_id', $it['pk_item_id'])
                            ->first();
                    }
                    if (!$match) {
                        $match = $existingItems->get($orderIndex);
                    }

                    $itemPayload = [
                        'order_index' => $orderIndex,
                        'sku' => $it['sku'] ?? ($match->sku ?? ('SKU-' . str_pad($orderIndex, 3, '0', STR_PAD_LEFT))),
                        'product_name' => $it['product_name'] ?? ($match->product_name ?? 'Custom Industrial Cover'),
                        'product_option' => array_key_exists('product_option', $it) ? $it['product_option'] : ($match->product_option ?? null),
                        'qty_ordered' => $qty,
                        'unit_cost' => $unit,
                        'total_cost' => $qty * $unit,
                        'updated_at' => now(),
                    ];

                    if ($match) {
                        DB::table('ord_items')
                            ->where('pk_item_id', $match->pk_item_id)
                            ->update($itemPayload);
                    } else {
                        $itemPayload['fk_order_number'] = $orderNumber;
                        $itemPayload['order_number'] = $orderNumber;
                        $itemPayload['created_at'] = now();
                        DB::table('ord_items')->insert($itemPayload);
                    }
                }
            }

            // Audit Log
            $stageName = DB::table('prod_stages')->where('pk_stage_id', $stageId)->value('stage_name');
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => $existingOrder ? 2 : 1,
                'fk_stage_id' => $stageId,
                'fk_changed_by_employee_id' => $empId,
                'description' => $existingOrder 
                    ? "Order & device state manually updated. Stage set to '{$stageName}' by {$user?->name}."
                    : "Direct order entry created manually. Initial stage set to '{$stageName}' by {$user?->name}.",
                'changed_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $existingOrder 
                    ? "Order {$orderNumber} and device state successfully updated." 
                    : "Direct order {$orderNumber} created successfully.",
                'order_number' => $orderNumber,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to save direct order entry: ' . $e->getMessage(),
            ], 500);
        }
    }
}
