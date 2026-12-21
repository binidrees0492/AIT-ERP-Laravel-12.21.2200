<?php

namespace App\Http\Controllers;

use App\Services\ModuleStageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModuleStageController extends Controller
{
    public function __construct(
        protected ModuleStageService $service
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!$user?->isAdmin() && !$user?->isSuperAdmin()) {
            abort(403, 'Unauthorized: Administrator privileges required.');
        }

        $data = $this->service->getModuleConfigs();

        return Inertia::render('Stages/ModuleStages', [
            'modules' => $data['modules'],
            'stages' => $data['stages'],
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user?->isAdmin() && !$user?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'module_id' => 'required|integer',
            'stage_ids' => 'present|array',
            'scope' => 'required|string|in:all_orders,assigned_to_me,assigned_to_dept,assigned_to_team',
        ]);

        $this->service->saveModuleConfig(
            $validated['module_id'],
            $validated['stage_ids'],
            $validated['scope']
        );

        return response()->json([
            'success' => true,
            'message' => 'Module stages and order depiction scope updated successfully.',
        ]);
    }
}
