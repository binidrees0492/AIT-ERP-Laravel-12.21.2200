<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\ProductionDepartmentService;
use App\Services\StageVisualService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductionDepartmentController extends Controller
{
    protected ProductionDepartmentService $deptService;

    public function __construct(ProductionDepartmentService $deptService)
    {
        $this->deptService = $deptService;
    }

    /**
     * Unified handler for any production department workspace
     */
    public function showDepartment(Request $request, string $deptKey): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, $deptKey)) {
            abort(403, 'Unauthorized module access.');
        }

        $search = $request->query('search');
        $kpi = $request->query('kpi');

        $deptConfig = $this->deptService->getDepartmentConfig($deptKey);
        $telemetry = $this->deptService->getTelemetry($deptKey, $user);
        $orders = $this->deptService->getOrders($deptKey, $user, $search, $kpi);
        $assignableEmployees = $this->deptService->getAssignableEmployees();
        $allStages = StageVisualService::getStages();

        return Inertia::render('Production/DepartmentIndex', [
            'department' => $deptConfig,
            'telemetry' => $telemetry,
            'orders' => $orders,
            'assignable_employees' => $assignableEmployees,
            'all_stages' => array_values($allStages),
            'filters' => [
                'search' => $search ?? '',
                'kpi' => $kpi ?? '',
            ],
            'can_edit' => AuthorizationService::canUser($user, $deptKey, 'edit'),
        ]);
    }

    /**
     * Transition order stage
     */
    public function transitionStage(Request $request, string $orderNumber): JsonResponse
    {
        $user = $request->user();
        $targetStageId = (int)$request->input('target_stage_id');
        $notes = $request->input('notes');

        $success = $this->deptService->transitionStage($orderNumber, $targetStageId, $notes, $user);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Order stage updated successfully.' : 'Failed to update order stage.',
        ]);
    }

    /**
     * Update assignees
     */
    public function updateAssignments(Request $request, string $orderNumber): JsonResponse
    {
        $user = $request->user();
        $employeeIds = $request->input('employee_ids', []);

        $success = $this->deptService->updateAssignments($orderNumber, $employeeIds, $user);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Assignments updated successfully.' : 'Failed to update assignments.',
        ]);
    }
}
