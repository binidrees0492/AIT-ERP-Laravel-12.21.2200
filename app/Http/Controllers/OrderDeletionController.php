<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\OrderDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrderDeletionController extends Controller
{
    public function __construct(
        protected OrderDeletionService $service
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'order_deletion') || (!$user?->isAdmin() && !$user?->isSuperAdmin())) {
            abort(403, 'Unauthorized: Order Deletion & Cascade Purge requires Administrator authority.');
        }

        $totalOrders = DB::table('ord_orders')->count();
        $totalItems = DB::table('ord_items')->count();
        $totalAudit = DB::table('ord_deletion_audit_log')->count();
        $recentAudit = $this->service->getAuditLog(10);
        $orphansSummary = $this->service->getOrphanedSummary();

        // Searchable order list for quick selection
        $orders = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as s', 'o.pk_order_number', '=', 's.pk_order_number')
            ->leftJoin('prod_stages as st', 's.fk_current_stage_id', '=', 'st.pk_stage_id')
            ->select('o.pk_order_number as order_number', 'o.customer_name', 'o.order_status', 'o.order_date', 'st.stage_name', 'st.color_code')
            ->orderBy('o.order_date', 'desc')
            ->take(20)
            ->get();

        return Inertia::render('OrderDeletion/Index', [
            'total_orders' => $totalOrders,
            'total_items' => $totalItems,
            'total_audit' => $totalAudit,
            'recent_audit' => $recentAudit,
            'sample_orders' => $orders,
            'orphans_summary' => $orphansSummary,
        ]);
    }

    public function analyze(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_numbers' => 'required|array',
        ]);

        $impact = $this->service->analyzeImpact($validated['order_numbers']);

        return response()->json([
            'success' => true,
            'impact' => $impact,
        ]);
    }

    public function purge(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user?->isAdmin() && !$user?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'order_numbers' => 'required|array',
            'confirm_code' => 'required|string',
        ]);

        if (strtoupper(trim($validated['confirm_code'])) !== 'DELETE-ORDERS') {
            return response()->json([
                'success' => false,
                'message' => 'Invalid confirmation code. You must type "DELETE-ORDERS" exactly to confirm cascade eradication.',
            ], 422);
        }

        try {
            $result = $this->service->executePurge(
                $validated['order_numbers'],
                $user->pk_employee_id ?? 1,
                $user->full_name ?? $user->name,
                $request->ip()
            );

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Purge failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function cleanOrphans(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user?->isAdmin() && !$user?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        try {
            $result = $this->service->purgeOrphanedRecords(
                $user->pk_employee_id ?? 1,
                $user->full_name ?? $user->name,
                $request->ip()
            );

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Orphan cleanup failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function auditHistory(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'audit_log' => $this->service->getAuditLog(100),
        ]);
    }
}
