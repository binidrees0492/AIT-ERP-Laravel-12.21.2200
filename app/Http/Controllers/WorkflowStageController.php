<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\TeamAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkflowStageController extends Controller
{
    protected TeamAccessService $teamService;

    public function __construct(TeamAccessService $teamService)
    {
        $this->teamService = $teamService;
    }

    /**
     * Stage & Pipeline Management
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user)) {
            abort(403, 'Unauthorized module access.');
        }

        $stages = $this->teamService->getStages();

        return Inertia::render('Stages/Index', [
            'stages' => $stages,
            'can_manage' => AuthorizationService::isSuperAdmin($user),
        ]);
    }

    /**
     * Save / Update Stage
     */
    public function saveStage(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isSuperAdmin($user)) {
            return response()->json(['success' => false, 'message' => 'Super Admin permission required.'], 403);
        }

        $data = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:100',
            'color' => 'required|string|max:20',
            'icon' => 'required|string|max:50',
            'order' => 'required|integer',
            'group' => 'required|string|max:100',
            'default_employee_ids' => 'nullable|array',
            'default_employee_ids.*' => 'integer',
            'fk_default_employee_id' => 'nullable|integer',
        ]);

        $stageId = $data['id'] ?? null;
        $success = $this->teamService->saveStage($data, $stageId);

        return response()->json([
            'success' => $success,
            'message' => $stageId ? 'Stage updated successfully.' : 'New stage registered.',
        ]);
    }
}
