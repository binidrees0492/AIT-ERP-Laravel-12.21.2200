<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function __construct(
        protected NotificationService $service
    ) {}

    public function index(Request $request): Response
    {
        $userId = $request->user()?->pk_employee_id;
        $kpis = $this->service->getKpiSummary($userId);
        $notifications = $this->service->getNotifications($request, $userId);

        return Inertia::render('Notifications/Index', [
            'kpis' => $kpis,
            'notifications' => $notifications,
            'filters' => $request->only(['filter_type', 'search']),
        ]);
    }

    public function apiFeed(Request $request): JsonResponse
    {
        $userId = $request->user()?->pk_employee_id;
        $kpis = $this->service->getKpiSummary($userId);
        $notifications = $this->service->getNotifications($request, $userId);

        return response()->json([
            'success' => true,
            'kpis' => $kpis,
            'notifications' => $notifications->items(),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }
}
