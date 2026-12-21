<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\RequisitionLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RequisitionLifecycleController extends Controller
{
    public function __construct(
        protected RequisitionLifecycleService $service
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'requisition_lifecycle')) {
            abort(403, 'Unauthorized: Access to Requisition Lifecycle is restricted on your account.');
        }
        $data = $this->service->getDashboardData($request);
        $catalogItems = DB::table('cat_items_catalog')
            ->where('is_active', 1)
            ->select('pk_catalog_item_id', 'sku', 'material_label', 'uom', 'warehouse_location', 'unit_cost')
            ->take(50)
            ->get();

        return Inertia::render('Logistics/RequisitionLifecycle', [
            'kpis' => $data['kpis'],
            'requests' => $data['requests'],
            'catalog_items' => $catalogItems,
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => 'nullable|string',
            'department' => 'nullable|string',
            'required_date' => 'nullable|date',
            'priority' => 'nullable|string|in:Standard,High,AOG Critical',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.sku' => 'required|string',
            'items.*.item_name' => 'required|string',
            'items.*.qty_requested' => 'required|numeric|min:0.01',
            'items.*.uom' => 'nullable|string',
            'items.*.bin_location' => 'nullable|string',
        ]);

        $reqId = $this->service->createRequisition($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Material requisition initiated successfully.',
            'request_id' => $reqId,
        ]);
    }

    public function authorizeRequest(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => 'required|string|in:approve,reject',
            'reason' => 'nullable|string',
        ]);

        $success = $this->service->authorizeRequisition($id, $validated['decision'], $validated['reason'] ?? null, $request->user());

        return response()->json([
            'success' => $success,
            'message' => $validated['decision'] === 'approve' ? 'Requisition authorized. Picklist unlocked.' : 'Requisition rejected.',
        ]);
    }

    public function startPicking(Request $request, int $id): JsonResponse
    {
        $success = $this->service->startPicking($id, $request->user());

        return response()->json([
            'success' => $success,
            'message' => 'Picking process started. Physical checklist active.',
        ]);
    }

    public function pickItem(int $itemId): JsonResponse
    {
        $success = $this->service->completeItemPick($itemId);

        return response()->json([
            'success' => $success,
            'message' => 'Item marked as picked.',
        ]);
    }

    public function completeFulfillment(Request $request, int $id): JsonResponse
    {
        $success = $this->service->completeFulfillment($id, $request->user());

        return response()->json([
            'success' => $success,
            'message' => 'Requisition fulfilled. Inventory deducted from active ledger.',
        ]);
    }
}
