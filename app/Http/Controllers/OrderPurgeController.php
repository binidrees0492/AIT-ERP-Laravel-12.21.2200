<?php

namespace App\Http\Controllers;

use App\Services\OrderPurgeService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderPurgeController extends Controller
{
    public function __construct(
        protected OrderPurgeService $purgeService
    ) {}

    /**
     * Super Admin hard delete of a single order.
     */
    public function hardDelete(string $orderNumber, Request $request)
    {
        try {
            $result = $this->purgeService->hardDeleteOrder(
                orderNumber: $orderNumber,
                user: $request->user(),
                clientIp: $request->ip()
            );

            if ($request->header('X-Inertia')) {
                return redirect()->back()->with('success', $result['message']);
            }

            return response()->json($result);
        } catch (Exception $e) {
            if ($request->header('X-Inertia')) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Super Admin full system wipe of all order and production records.
     */
    public function fullWipe(Request $request)
    {
        $confirmText = $request->input('confirm_text') ?? $request->input('confirmation_code');
        $request->merge(['confirm_text' => $confirmText]);

        $validated = $request->validate([
            'confirm_text' => 'required|string',
        ]);

        try {
            $result = $this->purgeService->fullWipeAllOrders(
                user: $request->user(),
                confirmText: $validated['confirm_text'],
                clientIp: $request->ip()
            );

            if ($request->header('X-Inertia')) {
                return redirect()->route('imports.index')->with('success', $result['message']);
            }

            return response()->json($result);
        } catch (Exception $e) {
            if ($request->header('X-Inertia')) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
