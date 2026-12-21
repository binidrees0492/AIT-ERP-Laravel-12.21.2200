<?php

namespace App\Http\Controllers;

use App\Models\OrdOrder;
use App\Services\AuthorizationService;
use App\Services\TaskboardService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CostValidationController extends Controller
{
    public function __construct(
        protected TaskboardService $taskboardService
    ) {}

    /**
     * Display the Commercial Cost Validation & Quotation Verification workspace (USD $)
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'cost_validation')) {
            abort(403, 'Unauthorized module access.');
        }

        $search = $request->query('search');
        $stageFilter = $request->query('stage', 'Cost Validation');

        // 1. Telemetry metrics in USD ($)
        $costValidationStageId = 12;
        $planningStageId = 30;

        $totalOrders = DB::table('ord_orders')->where('is_deleted', 0)->count();

        $pendingValidationCount = DB::table('prod_order_state as pos')
            ->join('ord_orders as o', 'pos.pk_order_number', '=', 'o.pk_order_number')
            ->where('o.is_deleted', 0)
            ->where('pos.fk_current_stage_id', $costValidationStageId)
            ->count();

        $validatedCount = DB::table('prod_order_completed_stages')
            ->where('fk_stage_id', $costValidationStageId)
            ->distinct('fk_order_number')
            ->count('fk_order_number');

        // Total Quoted Pipeline Volume in USD ($)
        $totalQuotedValue = DB::table('ord_items as i')
            ->join('ord_orders as o', 'i.fk_order_number', '=', 'o.pk_order_number')
            ->where('o.is_deleted', 0)
            ->sum(DB::raw('COALESCE(i.total_cost, i.unit_cost * i.qty_ordered, 0)'));

        $telemetry = [
            'total_orders' => $totalOrders,
            'pending_validation' => $pendingValidationCount,
            'validated_orders' => $validatedCount,
            'total_quoted_pipeline' => round((float)$totalQuotedValue, 2),
        ];

        // 2. Orders query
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
            if ($stageFilter === 'Cost Validation') {
                $query->where(function ($q) use ($costValidationStageId) {
                    $q->where('pos.fk_current_stage_id', $costValidationStageId)
                      ->orWhereNull('pos.fk_current_stage_id');
                });
            } elseif ($stageFilter === 'Validated') {
                $query->where(function ($q) use ($costValidationStageId) {
                    $q->where('pos.fk_current_stage_id', '!=', $costValidationStageId)
                      ->orWhereExists(function ($sub) use ($costValidationStageId) {
                          $sub->select(DB::raw(1))
                              ->from('prod_order_completed_stages')
                              ->whereColumn('fk_order_number', 'o.pk_order_number')
                              ->where('fk_stage_id', $costValidationStageId);
                      });
                });
            } else {
                $query->where('ps.stage_name', $stageFilter);
            }
        }

        $orders = $query->orderBy('o.order_date', 'desc')
            ->limit(50)
            ->get()
            ->map(function ($o) use ($costValidationStageId) {
                $itemsCount = DB::table('ord_items')->where('fk_order_number', $o->pk_order_number)->count();

                // Quoted Price ($ USD)
                $quotedItemsTotal = DB::table('ord_items')
                    ->where('fk_order_number', $o->pk_order_number)
                    ->sum(DB::raw('COALESCE(total_cost, unit_cost * qty_ordered, 0)'));

                $shippingCost = (float)DB::table('ord_billing_details')
                    ->where('fk_order_number', $o->pk_order_number)
                    ->where('billing_type', 'shipping')
                    ->value('billing_value') ?? 0;

                $quotedPrice = (float)$quotedItemsTotal + $shippingCost;

                // Validated Cost ($ USD) from ord_costing_itemized
                $validatedItemsTotal = (float)DB::table('ord_costing_itemized')
                    ->where('fk_order_number', $o->pk_order_number)
                    ->sum('total_calculated_cost');

                // Additional overheads from ord_order_costs
                $validatedOverheads = (float)DB::table('ord_order_costs')
                    ->where('fk_order_number', $o->pk_order_number)
                    ->sum('cost_amount');

                $validatedCost = $validatedItemsTotal > 0 ? ($validatedItemsTotal + $validatedOverheads) : 0;

                // Finalized check
                $isValidated = DB::table('prod_order_completed_stages')
                    ->where('fk_order_number', $o->pk_order_number)
                    ->where('fk_stage_id', $costValidationStageId)
                    ->exists() || (int)$o->pk_stage_id > $costValidationStageId;

                $variance = $validatedCost > 0 ? round($quotedPrice - $validatedCost, 2) : null;

                return [
                    'order_number' => $o->pk_order_number,
                    'customer_name' => $o->customer_name ?: 'Customer',
                    'vendor_name' => $o->vendor_name ?: 'Direct',
                    'order_date' => $o->order_date ? date('Y-m-d', strtotime($o->order_date)) : null,
                    'due_date' => $o->due_date ? date('Y-m-d', strtotime($o->due_date)) : null,
                    'priority' => $o->shipping_priority ?: 'Standard',
                    'stage_id' => $o->pk_stage_id ?: $costValidationStageId,
                    'stage_name' => $o->stage_name ?: 'Cost Validation',
                    'stage_color' => $o->stage_color ?: '#d97706',
                    'stage_icon' => $o->stage_icon ?: 'fa-scale-balanced',
                    'items_count' => (int)$itemsCount,
                    'quoted_price' => round((float)$quotedPrice, 2),
                    'validated_cost' => round((float)$validatedCost, 2),
                    'variance' => $variance,
                    'is_validated' => (bool)$isValidated,
                ];
            });

        return Inertia::render('CostValidation/Index', [
            'telemetry' => $telemetry,
            'orders' => $orders,
            'filters' => [
                'search' => $search ?? '',
                'stage' => $stageFilter ?? 'Cost Validation',
            ],
            'can_edit' => AuthorizationService::canUser($user, 'cost_validation', 'edit'),
        ]);
    }

    /**
     * Show single order validation details for comparison modal
     */
    public function show(string $orderNumber, Request $request): JsonResponse
    {
        try {
            $data = $this->taskboardService->getOrderDetails($orderNumber, $request->user());
            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        }
    }
}
