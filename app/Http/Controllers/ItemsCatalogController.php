<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\ItemsCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ItemsCatalogController extends Controller
{
    public function __construct(
        protected ItemsCatalogService $service
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'items_catalog')) {
            abort(403, 'Unauthorized module access.');
        }

        $kpis = $this->service->getSummaryKpis();
        $items = $this->service->getItems($request);
        $categories = DB::table('cfg_categories')->orderBy('category_name')->get();

        return Inertia::render('ItemsCatalog/Index', [
            'kpis' => $kpis,
            'items' => $items,
            'categories' => $categories,
            'filters' => $request->only(['search', 'category_id', 'is_default']),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'material_label' => 'required|string',
            'material_description' => 'nullable|string',
            'vendor_name' => 'nullable|string',
            'vendor_sku' => 'nullable|string',
            'lot_number' => 'nullable|string',
            'unit_cost' => 'nullable|numeric',
            'unit_cost_pkr' => 'nullable|numeric',
            'calc_type' => 'nullable|string',
            'uom' => 'nullable|string',
            'item_type' => 'nullable|string',
            'fk_category_id' => 'nullable|integer',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'stock_quantity' => 'nullable|numeric',
            'reorder_level' => 'nullable|numeric',
            'warehouse_location' => 'nullable|string',
            'notes' => 'nullable|string',
            'id' => 'nullable|integer',
        ]);

        $userName = $request->user()?->name ?? 'User';
        $id = $this->service->saveItem($validated, $validated['id'] ?? null, $userName);

        return response()->json([
            'success' => true,
            'message' => 'Catalog item saved successfully.',
            'id' => $id,
        ]);
    }

    public function setDefault(int $id): JsonResponse
    {
        $success = $this->service->setDefaultSku($id);
        return response()->json([
            'success' => $success,
            'message' => $success ? 'Item marked as default SKU for cost validation.' : 'Item not found.',
        ]);
    }

    public function delete(int $id): JsonResponse
    {
        $success = $this->service->deleteItem($id);
        return response()->json([
            'success' => $success,
            'message' => $success ? 'Item removed from catalog.' : 'Failed to delete item.',
        ]);
    }
}
