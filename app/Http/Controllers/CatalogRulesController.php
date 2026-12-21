<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\CatalogRulesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CatalogRulesController extends Controller
{
    public function __construct(
        protected CatalogRulesService $service
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'catalog_rules')) {
            abort(403, 'Unauthorized module access.');
        }

        $stats = $this->service->getOverviewStats();
        $categories = $this->service->getCategories();
        $prodCosts = DB::table('ref_production_costs')->orderBy('cost_name')->get();
        $materials = $this->service->getMaterials($request);

        return Inertia::render('CatalogRules/Index', [
            'stats' => $stats,
            'categories' => $categories,
            'production_costs' => $prodCosts,
            'materials' => $materials,
            'filters' => $request->only(['search', 'category_id', 'type', 'tab']),
        ]);
    }

    public function apiMaterials(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'materials' => $this->service->getMaterials($request),
        ]);
    }

    public function apiCategoryRules(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'rules' => $this->service->getCategoryRules($request),
        ]);
    }

    public function apiSaveCategoryRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fk_category_id' => 'required|integer',
            'match_type' => 'required|string',
            'match_pattern' => 'required|string',
            'priority' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
            'id' => 'nullable|integer',
        ]);

        $id = $this->service->saveCategoryRule($validated, $validated['id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Category classification rule saved successfully.',
            'id' => $id,
        ]);
    }

    public function apiDeleteCategoryRule(int $id): JsonResponse
    {
        DB::table('cfg_category_rules')->where('pk_category_rule_id', $id)->delete();
        return response()->json(['success' => true, 'message' => 'Rule removed.']);
    }

    public function apiCostRules(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'rules' => $this->service->getCostRules($request),
        ]);
    }

    public function apiSaveCostRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fk_production_cost_id' => 'required|integer',
            'match_type' => 'required|string',
            'match_pattern' => 'required|string',
            'match_field' => 'nullable|string',
            'priority' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
            'id' => 'nullable|integer',
        ]);

        $id = $this->service->saveCostRule($validated, $validated['id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Cost mapping rule saved successfully.',
            'id' => $id,
        ]);
    }

    public function apiDeleteCostRule(int $id): JsonResponse
    {
        DB::table('ref_cost_mapping_rules')->where('pk_rule_id', $id)->delete();
        return response()->json(['success' => true, 'message' => 'Rule removed.']);
    }

    public function apiLookupRules(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'rules' => $this->service->getLookupRules($request),
        ]);
    }

    public function apiSaveLookupRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_pattern' => 'required|string',
            'source_pattern' => 'required|string',
            'source_type' => 'nullable|string',
            'fallback_value' => 'nullable|numeric',
            'priority' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
            'id' => 'nullable|integer',
        ]);

        $id = $this->service->saveLookupRule($validated, $validated['id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Quantity lookup rule saved successfully.',
            'id' => $id,
        ]);
    }

    public function apiDeleteLookupRule(int $id): JsonResponse
    {
        DB::table('cfg_quantity_lookup_rules')->where('pk_quantity_lookup_rule_id', $id)->delete();
        return response()->json(['success' => true, 'message' => 'Rule removed.']);
    }

    public function apiFilterRules(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'rules' => $this->service->getFilterRules($request),
        ]);
    }

    public function apiSaveFilterRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filter_pattern' => 'required|string',
            'filter_type' => 'nullable|string',
            'filter_on' => 'nullable|string',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
            'id' => 'nullable|integer',
        ]);

        $id = $this->service->saveFilterRule($validated, $validated['id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Exclusion filter rule saved successfully.',
            'id' => $id,
        ]);
    }

    public function apiDeleteFilterRule(int $id): JsonResponse
    {
        DB::table('cfg_filter_rules')->where('pk_filter_rule_id', $id)->delete();
        return response()->json(['success' => true, 'message' => 'Rule removed.']);
    }

    public function apiSaveCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_code' => 'required|string',
            'category_name' => 'required|string',
            'category_description' => 'nullable|string',
            'display_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'id' => 'nullable|integer',
        ]);

        $id = $this->service->saveCategory($validated, $validated['id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Category master saved successfully.',
            'id' => $id,
        ]);
    }

    public function apiDeleteCategory(int $id): JsonResponse
    {
        DB::table('cfg_categories')->where('pk_category_id', $id)->delete();
        return response()->json(['success' => true, 'message' => 'Category removed.']);
    }
}
