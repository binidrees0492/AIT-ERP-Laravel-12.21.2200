<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\LogisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LogisticsController extends Controller
{
    protected LogisticsService $logisticsService;

    public function __construct(LogisticsService $logisticsService)
    {
        $this->logisticsService = $logisticsService;
    }

    /**
     * Display Logistics & Store 2.0 Command Center
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'logistics_mod') && !AuthorizationService::canAccessModule($user, 'logistics')) {
            abort(403, 'Unauthorized module access.');
        }

        $activeTab = $request->query('tab', 'overview');
        $search = $request->query('search');

        $overview = $this->logisticsService->getOverview();
        $inventory = $this->logisticsService->getWarehouseInventory($search);
        $requisitions = $this->logisticsService->getRequisitions();
        $purchaseOrders = $this->logisticsService->getPurchaseOrders();
        $transactions = $this->logisticsService->getTransactions();
        $suppliers = $this->logisticsService->getSuppliers();

        return Inertia::render('Logistics/Index', [
            'overview' => $overview,
            'inventory' => $inventory,
            'requisitions' => $requisitions,
            'purchase_orders' => $purchaseOrders,
            'transactions' => $transactions,
            'suppliers' => $suppliers,
            'active_tab' => $activeTab,
            'can_edit' => AuthorizationService::canUser($user, 'logistics', 'edit'),
        ]);
    }

    /**
     * Adjust material stock
     */
    public function adjustStock(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'logistics', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized action.'], 403);
        }

        $materialId = (int)$request->input('material_id');
        $deltaQty = (float)$request->input('quantity', 0);
        $type = $request->input('type', 'adjustment');
        $reason = $request->input('reason', 'Manual Inventory Stock Count');

        $success = $this->logisticsService->adjustStock($materialId, $deltaQty, $type, $reason, $user);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Stock balance adjusted successfully.' : 'Failed to adjust stock balance.',
        ]);
    }

    /**
     * Issue requisition materials
     */
    public function issueRequisition(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'logistics', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized action.'], 403);
        }

        $success = $this->logisticsService->issueRequisition($id, $user);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Materials issued to production and stock deducted.' : 'Failed to issue materials.',
        ]);
    }

    /**
     * Create purchase order
     */
    public function createPurchaseOrder(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'logistics', 'create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized action.'], 403);
        }

        $data = $request->validate([
            'supplier_id' => 'required|integer',
            'expected_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'items' => 'required|array',
        ]);

        $success = $this->logisticsService->createPurchaseOrder($data, $user);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Purchase Order created and dispatched to supplier!' : 'Failed to create PO.',
        ]);
    }
}
