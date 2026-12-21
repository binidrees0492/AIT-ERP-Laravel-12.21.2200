<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\UpdateLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UpdateLogController extends Controller
{
    public function __construct(
        protected UpdateLogService $service
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'update_log')) {
            abort(403, 'Unauthorized: Access to System Update Log is restricted on your account.');
        }

        $kpis = $this->service->getKpiSummary();
        $logs = $this->service->getLogs($request);

        return Inertia::render('UpdateLog/Index', [
            'kpis' => $kpis,
            'logs' => $logs,
            'filters' => $request->only(['search', 'category']),
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user?->isAdmin() && !$user?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string',
            'category' => 'required|string',
            'summary' => 'required|string',
            'details' => 'nullable|string',
            'files_modified' => 'nullable|string',
            'version_tag' => 'nullable|string',
        ]);

        $id = $this->service->createLog($validated, $user->name);

        return response()->json([
            'success' => true,
            'message' => 'Update log entry saved successfully.',
            'id' => $id,
        ]);
    }
}
