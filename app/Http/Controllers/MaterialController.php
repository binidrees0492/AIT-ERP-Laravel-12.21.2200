<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\MaterialService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MaterialController extends Controller
{
    public function __construct(
        protected MaterialService $materialService
    ) {}

    /**
     * Display the Product Cost & Material BOM workspace (PKR Rs.)
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'materials')) {
            abort(403, 'Unauthorized module access.');
        }

        $search = $request->query('search');
        $stage = $request->query('stage', 'Planning & Costing');

        $telemetry = $this->materialService->getTelemetry();
        $orders = $this->materialService->getOrders($search, $stage);

        return Inertia::render('Materials/Index', [
            'telemetry' => $telemetry,
            'orders' => $orders,
            'filters' => [
                'search' => $search ?? '',
                'stage' => $stage ?? 'Planning & Costing',
            ],
            'can_edit' => AuthorizationService::canUser($user, 'materials', 'edit'),
        ]);
    }

    /**
     * Fetch single order Product Cost & Shop-Floor BOM details (PKR Rs.)
     */
    public function show(string $orderNumber): JsonResponse
    {
        $details = $this->materialService->getOrderBOMDetails($orderNumber);
        if (!$details) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found or no items available.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $details,
        ]);
    }

    /**
     * Save Shop-Floor Material Reconciliation (Wastage %, Scrap, Net PKR)
     */
    public function saveReconciliation(Request $request, string $orderNumber): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'materials', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        $rows = $request->input('reconciliation_rows', []);

        try {
            $this->materialService->saveReconciliation($orderNumber, $rows, $user);
            return response()->json([
                'success' => true,
                'message' => 'Shop-floor material reconciliation saved successfully in PKR.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Issue Store Requisition from Product Costing & Material BOM
     */
    public function createRequisition(Request $request, string $orderNumber): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'materials', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        $rawMaterials = $request->input('materials', []);
        $normalizedMaterials = [];
        foreach ($rawMaterials as $m) {
            $normalizedMaterials[] = [
                'material_id' => $m['material_id'] ?? null,
                'sku' => $m['sku'] ?? 'GEN-MAT',
                'item_name' => $m['item_name'] ?? ($m['label'] ?? ($m['name'] ?? 'Raw Material')),
                'name' => $m['name'] ?? null,
                'value' => $m['value'] ?? null,
                'item_type' => $m['item_type'] ?? 'accessory',
                'uom' => $m['uom'] ?? ($m['display_uom'] ?? 'each'),
                'qty_requested' => (float)($m['qty_requested'] ?? ($m['total_gross_qty'] ?? ($m['gross_qty'] ?? ($m['saved_qty'] ?? 1)))),
                'unit_cost_pkr' => (float)($m['unit_cost_pkr'] ?? 0),
                'warehouse_location' => $m['warehouse_location'] ?? 'Store Main',
            ];
        }

        try {
            $result = $this->materialService->issueStoreRequisition(
                orderNumber: $orderNumber,
                materials: $normalizedMaterials,
                user: $user,
                priority: $request->input('priority', 'Standard'),
                notes: $request->input('notes')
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
