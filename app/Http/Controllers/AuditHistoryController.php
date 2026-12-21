<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\AuditHistoryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditHistoryController extends Controller
{
    protected AuditHistoryService $auditService;

    public function __construct(AuditHistoryService $auditService)
    {
        $this->auditService = $auditService;
    }

    /**
     * Financial Ledger & Order History
     */
    public function history(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'history')) {
            abort(403, 'Unauthorized module access.');
        }

        $search = $request->query('search');
        $status = $request->query('status');

        $telemetry = $this->auditService->getHistoryTelemetry($user);
        $orders = $this->auditService->getHistoryOrders($user, $search, $status);

        return Inertia::render('History/Index', [
            'telemetry' => $telemetry,
            'orders' => $orders,
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? '',
            ],
        ]);
    }

    /**
     * Live Event Stream & Audit Log
     */
    public function events(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'events')) {
            abort(403, 'Unauthorized module access.');
        }

        $search = $request->query('search');
        $type = $request->query('type', 'all');
        $events = $this->auditService->getEventStream($search, $type);

        return Inertia::render('Events/Index', [
            'events' => $events,
            'filters' => [
                'search' => $search ?? '',
                'type' => $type ?? 'all',
            ],
        ]);
    }

    /**
     * Printable Packing Slip
     */
    public function printablePackingSlip(Request $request, string $orderNumber)
    {
        $data = $this->auditService->getPackingSlip($orderNumber);
        if (!$data) abort(404, 'Order not found.');

        return view('printables.package_slip', $data);
    }
}
