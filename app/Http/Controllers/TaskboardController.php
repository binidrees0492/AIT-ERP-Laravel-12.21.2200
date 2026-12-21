<?php

namespace App\Http\Controllers;

use App\Models\ProdStage;
use App\Services\TaskboardService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TaskboardController extends Controller
{
    public function __construct(
        protected TaskboardService $taskboardService
    ) {}

    /**
     * Display the Activity Board / Taskboard (Merged Dashboard + Personal Taskboard default).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $view = $request->query('view', 'personal');
        $status = $request->query('status', 'all');
        $stageId = $request->query('stage_id');
        $employeeId = $request->query('employee_id');
        $departmentId = $request->query('department_id');
        $search = $request->query('search', '');
        $viewMode = $request->query('mode', 'table'); // table view default

        $filters = [
            'view' => $view,
            'status' => $status,
            'stage_id' => $stageId,
            'employee_id' => $employeeId,
            'department_id' => $departmentId,
            'search' => $search,
        ];

        $orders = $this->taskboardService->getOrders($user, $filters);
        $telemetry = $this->taskboardService->getStats($user, $view, $departmentId ? (int)$departmentId : null);

        $stages = ProdStage::where('is_active', 1)
            ->orderBy('stage_order', 'asc')
            ->get(['pk_stage_id as id', 'stage_name as name', 'color_code as color', 'icon_class as icon', 'stage_order', 'timeline_group']);

        // Merged Dashboard telemetry (stage counts + global quick metrics)
        $stageCounts = DB::table('prod_stages as ps')
            ->leftJoin('prod_order_state as pos', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->where('ps.is_active', 1)
            ->select(
                'ps.pk_stage_id',
                'ps.stage_name',
                'ps.color_code',
                'ps.icon_class',
                'ps.timeline_group',
                'ps.stage_order',
                DB::raw('COUNT(pos.pk_order_number) as count')
            )
            ->groupBy('ps.pk_stage_id', 'ps.stage_name', 'ps.color_code', 'ps.icon_class', 'ps.timeline_group', 'ps.stage_order')
            ->orderBy('ps.stage_order', 'asc')
            ->get();

        $dashboardMetrics = [
            'catalog_items' => DB::table('cat_items_catalog')->where('is_active', 1)->count(),
            'active_employees' => DB::table('sys_employees')->where('is_active', 1)->count(),
            'reconciliation_orders' => DB::table('ord_orders')
                ->where(function ($q) {
                    $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
                })
                ->where(function ($q) {
                    $q->whereIn('reconciliation_status', ['conflict', 'dispute', 'reconciled', 'invoice_submitted'])
                        ->orWhereExists(function ($sub) {
                            $sub->select(DB::raw(1))
                                ->from('prod_order_state as pos')
                                ->join('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
                                ->whereColumn('pos.pk_order_number', 'ord_orders.pk_order_number')
                                ->whereIn('ps.stage_name', ['Reconciliation', 'Reconcile Dispute', 'Materialized']);
                        });
                })
                ->count(),
        ];

        return Inertia::render('Taskboard/Index', [
            'orders' => $orders,
            'telemetry' => $telemetry,
            'stages' => $stages,
            'stage_counts' => $stageCounts,
            'dashboard_metrics' => $dashboardMetrics,
            'filters' => [
                'view' => $view,
                'status' => $status,
                'stage_id' => $stageId ? (int)$stageId : null,
                'employee_id' => $employeeId ? (int)$employeeId : null,
                'department_id' => $departmentId ? (int)$departmentId : null,
                'search' => $search,
                'mode' => $viewMode,
            ],
        ]);
    }

    /**
     * Fetch complete details of an order for interactive modal inspection.
     */
    public function details(string $orderNumber, Request $request): JsonResponse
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

    /**
     * Transition stage of an order (Advance, Revert, Jump).
     */
    public function updateStage(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_stage_id' => 'required|integer',
            'notes' => 'nullable|string',
            'mark_current_completed' => 'nullable|boolean',
            'direction' => 'nullable|string|in:advance,revert,jump',
            'module_key' => 'nullable|string',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:20480',
        ]);

        try {
            $result = $this->taskboardService->updateStage(
                orderNumber: $orderNumber,
                targetStageId: (int)$validated['target_stage_id'],
                user: $request->user(),
                notes: $validated['notes'] ?? null,
                markCurrentCompleted: $request->boolean('mark_current_completed', true),
                direction: $validated['direction'] ?? 'advance',
                moduleKey: $validated['module_key'] ?? $request->header('X-Current-Module') ?? 'activity_wall',
                uploadedFiles: $request->file('attachments', [])
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Assign / Unassign team members.
     */
    public function updateAssignments(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_ids' => 'present|array',
            'employee_ids.*' => 'integer',
            'notes' => 'nullable|string',
        ]);

        try {
            $result = $this->taskboardService->updateAssignments(
                orderNumber: $orderNumber,
                employeeIds: $validated['employee_ids'],
                user: $request->user(),
                notes: $validated['notes'] ?? null
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Update Logistics and Tracking info.
     */
    public function updateLogistics(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'carrier' => 'nullable|string|max:50',
            'tracking_number' => 'nullable|string|max:100',
            'shipment_date' => 'nullable|date',
            'estimated_delivery' => 'nullable|date',
            'order_status' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        try {
            $result = $this->taskboardService->updateLogistics(
                orderNumber: $orderNumber,
                data: $validated,
                user: $request->user()
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Update Financial reconciliation.
     */
    public function updateFinance(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reconciliation_status' => 'nullable|string|in:pending,in_progress,reconciled,conflict,dispute,invoice_submitted,rejected',
            'materialized_amount' => 'nullable|numeric',
            'payment_received' => 'nullable|numeric',
            'dispute_reason' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        try {
            $result = $this->taskboardService->updateFinance(
                orderNumber: $orderNumber,
                data: $validated,
                user: $request->user()
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Add timeline note and attachments.
     */
    public function addNote(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:2000',
            'transcript' => 'nullable|string|max:10000',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:20480', // 20MB max
            'parent_id' => 'nullable|integer',
            'reply_to' => 'nullable|string|max:100',
        ]);

        $noteText = trim($validated['notes'] ?? '');
        $transcript = isset($validated['transcript']) ? trim($validated['transcript']) : null;
        $files = $request->file('attachments', []);
        if (empty($noteText) && empty($files)) {
            return response()->json(['success' => false, 'message' => 'Please provide a comment or attachment.'], 422);
        }
        if (empty($noteText)) {
            $noteText = !empty($transcript) ? $transcript : '[Voice Note / Media Attachment]';
        }

        try {
            $result = $this->taskboardService->addNote(
                orderNumber: $orderNumber,
                notes: $noteText,
                user: $request->user(),
                uploadedFiles: $files,
                parentId: !empty($validated['parent_id']) ? (int)$validated['parent_id'] : null,
                replyTo: $validated['reply_to'] ?? null,
                transcript: $transcript
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save BOM specification costs and items.
     */
    public function saveBom(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array',
            'costs' => 'nullable|array',
            'finalize' => 'nullable|boolean',
            'conflict_reason' => 'nullable|string|max:1000',
        ]);

        try {
            $result = $this->taskboardService->saveBom(
                orderNumber: $orderNumber,
                items: $validated['items'],
                costs: $validated['costs'] ?? [],
                user: $request->user(),
                finalize: $request->boolean('finalize', false),
                conflictReason: $validated['conflict_reason'] ?? null
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save costing for a single item.
     */
    public function saveItemCosting(string $orderNumber, int $itemId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'item' => 'required|array',
        ]);

        try {
            $result = $this->taskboardService->saveSingleItemCosting(
                orderNumber: $orderNumber,
                itemId: $itemId,
                itemData: $validated['item'],
                user: $request->user()
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Unsave / Reset costing for a single item.
     */
    public function unsaveItemCosting(string $orderNumber, int $itemId, Request $request): JsonResponse
    {
        try {
            $result = $this->taskboardService->unsaveSingleItemCosting(
                orderNumber: $orderNumber,
                itemId: $itemId,
                user: $request->user()
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Quick-add a custom material or accessory to the pricing reference library.
     */
    public function quickAddMaterial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'material_label' => 'required|string|max:255',
            'material_description' => 'nullable|string|max:500',
            'sku' => 'nullable|string|max:100',
            'unit_cost' => 'required|numeric|min:0',
            'uom' => 'nullable|string|max:50',
            'item_type' => 'nullable|string|max:50',
        ]);

        try {
            $result = $this->taskboardService->quickAddMaterial($validated, $request->user());
            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save Fabrication or Stitching costs.
     */
    public function saveFabricationCosts(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'costs' => 'required|array',
            'cost_head' => 'required|string|in:Fabrication Cost,Stitching Cost',
        ]);

        try {
            $result = $this->taskboardService->saveFabricationCosts(
                orderNumber: $orderNumber,
                costs: $validated['costs'],
                costHead: $validated['cost_head'],
                user: $request->user()
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save Heat Weld seam costs.
     */
    public function saveHeatWeldCosts(string $orderNumber, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'costs' => 'required|array',
            'rate' => 'nullable|numeric',
        ]);

        try {
            $result = $this->taskboardService->saveHeatWeldCosts(
                orderNumber: $orderNumber,
                costs: $validated['costs'],
                rate: (float)($validated['rate'] ?? 12.0),
                user: $request->user()
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
