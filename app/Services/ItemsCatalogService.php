<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ItemsCatalogService
{
    /**
     * Get KPI Summary
     */
    public function getSummaryKpis(): array
    {
        $total = DB::table('cat_items_catalog')->count();
        $active = DB::table('cat_items_catalog')->where('is_active', 1)->count();
        $defaults = DB::table('cat_items_catalog')->where('is_default', 1)->count();
        $vendors = DB::table('cat_items_catalog')->whereNotNull('vendor_name')->where('vendor_name', '!=', '')->distinct('vendor_name')->count('vendor_name');

        return [
            'total_skus' => $total,
            'active_skus' => $active,
            'default_skus' => $defaults,
            'vendor_count' => $vendors,
        ];
    }

    /**
     * Get paginated catalog items
     */
    public function getItems(Request $request): LengthAwarePaginator
    {
        $query = DB::table('cat_items_catalog as i')
            ->leftJoin('cfg_categories as c', 'i.fk_category_id', '=', 'c.pk_category_id')
            ->select('i.*', 'c.category_name', 'c.category_code');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('i.sku', 'like', "%{$search}%")
                  ->orWhere('i.material_label', 'like', "%{$search}%")
                  ->orWhere('i.material_description', 'like', "%{$search}%")
                  ->orWhere('i.vendor_name', 'like', "%{$search}%")
                  ->orWhere('i.vendor_sku', 'like', "%{$search}%")
                  ->orWhere('i.lot_number', 'like', "%{$search}%");
            });
        }

        if ($catId = $request->input('category_id')) {
            $query->where('i.fk_category_id', $catId);
        }

        if ($request->has('is_default') && $request->input('is_default') !== '') {
            $query->where('i.is_default', (int)$request->input('is_default'));
        }

        return $query->orderBy('i.is_default', 'desc')
                     ->orderBy('i.pk_catalog_item_id', 'desc')
                     ->paginate($request->input('per_page', 25));
    }

    /**
     * Save catalog item
     */
    public function saveItem(array $data, ?int $id = null, ?string $userName = null): int
    {
        $payload = [
            'sku' => strtoupper(trim($data['sku'])),
            'material_label' => trim($data['material_label']),
            'material_description' => $data['material_description'] ?? null,
            'full_description' => $data['full_description'] ?? $data['material_description'] ?? null,
            'item_name' => $data['item_name'] ?? $data['material_label'],
            'vendor_name' => $data['vendor_name'] ?? null,
            'vendor_sku' => $data['vendor_sku'] ?? null,
            'lot_number' => $data['lot_number'] ?? null,
            'unit_cost' => (float)($data['unit_cost'] ?? 0),
            'unit_cost_pkr' => (float)($data['unit_cost_pkr'] ?? 0),
            'calc_type' => $data['calc_type'] ?? 'fixed',
            'uom' => $data['uom'] ?? 'ea',
            'item_type' => $data['item_type'] ?? 'Raw Material',
            'fk_category_id' => $data['fk_category_id'] ?? null,
            'is_default' => isset($data['is_default']) ? (int)$data['is_default'] : 0,
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'stock_quantity' => (float)($data['stock_quantity'] ?? 0),
            'reorder_level' => (float)($data['reorder_level'] ?? 0),
            'warehouse_location' => $data['warehouse_location'] ?? null,
            'notes' => $data['notes'] ?? null,
            'updated_by_name' => $userName,
            'updated_at' => now(),
        ];

        // If marked as default, unset other defaults for same material_label
        if (!empty($payload['is_default']) && !empty($payload['material_label'])) {
            DB::table('cat_items_catalog')
                ->where('material_label', $payload['material_label'])
                ->update(['is_default' => 0]);
        }

        if ($id) {
            DB::table('cat_items_catalog')->where('pk_catalog_item_id', $id)->update($payload);
            return $id;
        }

        $payload['created_by_name'] = $userName;
        $payload['created_at'] = now();
        return DB::table('cat_items_catalog')->insertGetId($payload);
    }

    /**
     * Set Item as Default SKU for its label
     */
    public function setDefaultSku(int $id): bool
    {
        $item = DB::table('cat_items_catalog')->where('pk_catalog_item_id', $id)->first();
        if (!$item) return false;

        DB::table('cat_items_catalog')
            ->where('material_label', $item->material_label)
            ->update(['is_default' => 0]);

        DB::table('cat_items_catalog')
            ->where('pk_catalog_item_id', $id)
            ->update(['is_default' => 1, 'updated_at' => now()]);

        return true;
    }

    /**
     * Delete Item
     */
    public function deleteItem(int $id): bool
    {
        return (bool)DB::table('cat_items_catalog')->where('pk_catalog_item_id', $id)->delete();
    }
}
