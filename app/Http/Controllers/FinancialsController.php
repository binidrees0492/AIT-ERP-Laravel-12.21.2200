<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\FinancialsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinancialsController extends Controller
{
    public function __construct(
        protected FinancialsService $service
    ) {}

    /**
     * Production Cost Master Data
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'ledger')) {
            abort(403, 'Unauthorized: Access to Financial Master Data is restricted.');
        }

        $categories = $this->service->getCategories();
        $costs = $this->service->getProductionCosts();

        return Inertia::render('Financials/Index', [
            'categories' => $categories,
            'costs' => $costs,
            'can_manage' => AuthorizationService::isAdmin($user) || $user?->fk_role_id == 1,
        ]);
    }

    /**
     * Save Cost Category
     */
    public function saveCategory(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user) && $user?->fk_role_id != 1) {
            return response()->json(['success' => false, 'message' => 'Admin authorization required.'], 403);
        }

        $validated = $request->validate([
            'pk_category_id' => 'nullable|integer',
            'category_code' => 'required|string|max:50',
            'category_name' => 'required|string|max:100',
            'cost_type' => 'required|in:item,order',
            'is_active' => 'nullable|integer|in:0,1',
            'display_order' => 'nullable|integer',
            'description' => 'nullable|string|max:500',
        ]);

        $id = $this->service->saveCategory($validated);

        return response()->json([
            'success' => true,
            'category_id' => $id,
            'message' => 'Cost Category saved successfully.',
        ]);
    }

    /**
     * Delete Cost Category
     */
    public function deleteCategory(int $id, Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user) && $user?->fk_role_id != 1) {
            return response()->json(['success' => false, 'message' => 'Admin authorization required.'], 403);
        }

        $this->service->deleteCategory($id);

        return response()->json([
            'success' => true,
            'message' => 'Cost Category deleted.',
        ]);
    }

    /**
     * Save Production Cost Item
     */
    public function saveCost(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user) && $user?->fk_role_id != 1) {
            return response()->json(['success' => false, 'message' => 'Admin authorization required.'], 403);
        }

        $validated = $request->validate([
            'pk_production_cost_id' => 'nullable|integer',
            'fk_cost_category_id' => 'required|integer',
            'cost_code' => 'required|string|max:50',
            'cost_name' => 'required|string|max:255',
            'cost_type' => 'required|in:item,order',
            'cost_behavior' => 'required|in:fixed,variable,percentage',
            'unit_cost' => 'required|numeric|min:0',
            'uom' => 'nullable|string|max:20',
            'is_active' => 'nullable|integer|in:0,1',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $id = $this->service->saveProductionCost($validated);

        return response()->json([
            'success' => true,
            'production_cost_id' => $id,
            'message' => 'Production Cost Item saved successfully.',
        ]);
    }

    /**
     * Delete Production Cost Item
     */
    public function deleteCost(int $id, Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user) && $user?->fk_role_id != 1) {
            return response()->json(['success' => false, 'message' => 'Admin authorization required.'], 403);
        }

        $this->service->deleteProductionCost($id);

        return response()->json([
            'success' => true,
            'message' => 'Production Cost Item deleted.',
        ]);
    }
}
