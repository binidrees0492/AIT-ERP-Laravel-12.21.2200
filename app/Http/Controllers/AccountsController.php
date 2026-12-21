<?php

namespace App\Http\Controllers;

use App\Services\AccountsService;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountsController extends Controller
{
    public function __construct(
        protected AccountsService $service
    ) {}

    /**
     * Financial Ledger & Reconciliation Dashboard
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'ledger')) {
            abort(403, 'Unauthorized: Access to Financial Ledger is restricted on your account.');
        }

        $filters = [
            'search' => $request->query('search', ''),
            'status' => $request->query('status', 'all'),
            'stage' => $request->query('stage', 'all'),
            'page' => $request->query('page', 1),
            'per_page' => $request->query('per_page', 25),
        ];

        $data = $this->service->getLedgerOrders($filters);

        return Inertia::render('Accounts/Index', [
            'orders' => $data['orders'],
            'stats' => $data['stats'],
            'pagination' => $data['pagination'],
            'filters' => $filters,
            'can_manage' => AuthorizationService::isAdmin($user) || $user?->fk_role_id == 1,
        ]);
    }

    /**
     * Quick Reconcile action
     */
    public function quickReconcile(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'ledger', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: Insufficient permissions to modify financial ledger.'], 403);
        }
        $validated = $request->validate([
            'order_number' => 'required|string',
            'amount' => 'required|numeric|min:0',
        ]);

        $this->service->quickReconcile(
            $validated['order_number'],
            (float)$validated['amount'],
            $user->pk_employee_id,
            $user->name
        );

        return response()->json([
            'success' => true,
            'message' => "Order #{$validated['order_number']} successfully reconciled.",
        ]);
    }

    /**
     * Quick Dispute action
     */
    public function quickDispute(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'ledger', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: Insufficient permissions to dispute orders.'], 403);
        }
        $validated = $request->validate([
            'order_number' => 'required|string',
            'reason' => 'required|string|max:500',
        ]);

        $this->service->quickDispute(
            $validated['order_number'],
            $validated['reason'],
            $user->pk_employee_id,
            $user->name
        );

        return response()->json([
            'success' => true,
            'message' => "Order #{$validated['order_number']} flagged with reconciliation dispute.",
        ]);
    }

    /**
     * Save Invoice action
     */
    public function saveInvoice(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'ledger', 'create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: Insufficient permissions to attach invoices.'], 403);
        }
        $validated = $request->validate([
            'order_number' => 'required|string',
            'invoice_number' => 'required|string|max:100',
            'amount' => 'required|numeric|min:0',
            'due_date' => 'nullable|date',
        ]);

        $invId = $this->service->saveInvoice(
            $validated['order_number'],
            $validated['invoice_number'],
            (float)$validated['amount'],
            $validated['due_date'] ?? null,
            $user->pk_employee_id
        );

        return response()->json([
            'success' => true,
            'invoice_id' => $invId,
            'message' => "Invoice {$validated['invoice_number']} attached successfully.",
        ]);
    }

    /**
     * Update full ledger details
     */
    public function updateLedger(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'ledger', 'edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: Insufficient permissions to update ledger details.'], 403);
        }
        $validated = $request->validate([
            'order_number' => 'required|string',
            'materialized_amount' => 'nullable|numeric|min:0',
            'payment_received' => 'nullable|numeric|min:0',
            'reconciliation_status' => 'required|string',
            'dispute_reason' => 'nullable|string|max:500',
            'reconciliation_notes' => 'nullable|string|max:1000',
        ]);

        $this->service->updateLedger(
            $validated['order_number'],
            $validated,
            $user->pk_employee_id,
            $user->name
        );

        return response()->json([
            'success' => true,
            'message' => "Ledger data for #{$validated['order_number']} updated successfully.",
        ]);
    }
}
