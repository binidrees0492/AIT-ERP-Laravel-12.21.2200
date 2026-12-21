<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\PrintablesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrintablesController extends Controller
{
    public function __construct(
        protected PrintablesService $service
    ) {}

    /**
     * Purchase Order Printable View
     */
    public function purchaseOrder(Request $request, ?string $orderNumber = null): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'printables_po')) {
            abort(403, 'Unauthorized: Access to Purchase Order print view is restricted on your account.');
        }

        $ordersList = $this->service->getOrderList();
        $targetOrderNumber = $orderNumber ?: $request->query('order_number') ?: ($ordersList[0]->order_number ?? '');

        $orderData = $targetOrderNumber ? $this->service->getOrderPrintData($targetOrderNumber) : null;

        return Inertia::render('Printables/PurchaseOrder', [
            'order' => $orderData,
            'orders_list' => $ordersList,
            'selected_order_number' => $targetOrderNumber,
        ]);
    }

    /**
     * Package Slip Printable View
     */
    public function packageSlip(Request $request, ?string $orderNumber = null): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'printables_slip')) {
            abort(403, 'Unauthorized: Access to Packing Slip print view is restricted on your account.');
        }

        $ordersList = $this->service->getOrderList();
        $targetOrderNumber = $orderNumber ?: $request->query('order_number') ?: ($ordersList[0]->order_number ?? '');

        $orderData = $targetOrderNumber ? $this->service->getOrderPrintData($targetOrderNumber) : null;

        return Inertia::render('Printables/PackageSlip', [
            'order' => $orderData,
            'orders_list' => $ordersList,
            'selected_order_number' => $targetOrderNumber,
        ]);
    }

    /**
     * Order Print Data API
     */
    public function getOrderData(string $orderNumber): JsonResponse
    {
        $data = $this->service->getOrderPrintData($orderNumber);
        if (!$data) {
            return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
