<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CatalogRulesService
{
    /**
     * Get overview metric summary for all catalog tabs
     */
    public function getOverviewStats(): array
    {
        $totalMaterials = DB::table('cat_items_catalog')->count();
        $activeMaterials = DB::table('cat_items_catalog')->where('is_active', 1)->count();
        $rawMaterials = DB::table('cat_items_catalog')->where('item_type', 'like', '%raw%')->count();
        $accMaterials = DB::table('cat_items_catalog')->where(function ($q) {
            $q->where('item_type', 'like', '%acc%')
              ->orWhere('item_type', 'like', '%hardware%');
        })->count();

        $totalCatRules = DB::table('cfg_category_rules')->count();
        $activeCatRules = DB::table('cfg_category_rules')->where('is_active', 1)->count();

        $totalCostRules = DB::table('ref_cost_mapping_rules')->count();
        $totalLookupRules = DB::table('cfg_quantity_lookup_rules')->count();
        $totalFilterRules = DB::table('cfg_filter_rules')->count();
        $totalCategories = DB::table('cfg_categories')->count();

        return [
            'total_materials' => $totalMaterials,
            'active_materials' => $activeMaterials,
            'raw_materials' => $rawMaterials,
            'acc_materials' => $accMaterials,
            'total_cat_rules' => $totalCatRules,
            'active_cat_rules' => $activeCatRules,
            'total_cost_rules' => $totalCostRules,
            'total_lookup_rules' => $totalLookupRules,
            'total_filter_rules' => $totalFilterRules,
            'total_categories' => $totalCategories,
        ];
    }

    /**
     * Get paginated materials
     */
    public function getMaterials(Request $request): LengthAwarePaginator
    {
        $query = DB::table('cat_items_catalog as c')
            ->leftJoin('cfg_categories as cat', 'c.fk_category_id', '=', 'cat.pk_category_id')
            ->select('c.*', 'cat.category_name');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('c.sku', 'like', "%{$search}%")
                  ->orWhere('c.material_label', 'like', "%{$search}%")
                  ->orWhere('c.material_description', 'like', "%{$search}%")
                  ->orWhere('c.vendor_name', 'like', "%{$search}%");
            });
        }

        if ($catId = $request->input('category_id')) {
            $query->where('c.fk_category_id', $catId);
        }

        if ($type = $request->input('type')) {
            $query->where('c.item_type', $type);
        }

        return $query->orderBy('c.pk_catalog_item_id', 'desc')->paginate($request->input('per_page', 25));
    }

    /**
     * Get Category Rules
     */
    public function getCategoryRules(Request $request): array
    {
        $query = DB::table('cfg_category_rules as r')
            ->leftJoin('cfg_categories as c', 'r.fk_category_id', '=', 'c.pk_category_id')
            ->select('r.*', 'c.category_name', 'c.category_code');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('r.match_pattern', 'like', "%{$search}%")
                  ->orWhere('r.description', 'like', "%{$search}%")
                  ->orWhere('c.category_name', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('r.priority', 'asc')->orderBy('r.pk_category_rule_id', 'desc')->get()->toArray();
    }

    /**
     * Get Cost Mapping Rules
     */
    public function getCostRules(Request $request): array
    {
        $query = DB::table('ref_cost_mapping_rules as r')
            ->leftJoin('ref_production_costs as c', 'r.fk_production_cost_id', '=', 'c.pk_production_cost_id')
            ->select('r.*', 'c.cost_name', 'c.cost_code');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('r.match_pattern', 'like', "%{$search}%")
                  ->orWhere('r.match_field', 'like', "%{$search}%")
                  ->orWhere('r.description', 'like', "%{$search}%")
                  ->orWhere('c.cost_name', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('r.priority', 'asc')->orderBy('r.pk_rule_id', 'desc')->get()->toArray();
    }

    /**
     * Get Quantity Lookup Rules
     */
    public function getLookupRules(Request $request): array
    {
        $query = DB::table('cfg_quantity_lookup_rules');
        if ($search = $request->input('search')) {
            $query->where('target_pattern', 'like', "%{$search}%")
                  ->orWhere('source_pattern', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
        }
        return $query->orderBy('priority', 'asc')->orderBy('pk_quantity_lookup_rule_id', 'desc')->get()->toArray();
    }

    /**
     * Get Filter Exclusion Rules
     */
    public function getFilterRules(Request $request): array
    {
        $query = DB::table('cfg_filter_rules');
        if ($search = $request->input('search')) {
            $query->where('filter_pattern', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
        }
        return $query->orderBy('pk_filter_rule_id', 'desc')->get()->toArray();
    }

    /**
     * Get Categories
     */
    public function getCategories(): array
    {
        return DB::table('cfg_categories')
            ->orderBy('display_order', 'asc')
            ->orderBy('category_name', 'asc')
            ->get()
            ->toArray();
    }

    /**
     * Save Category Rule
     */
    public function saveCategoryRule(array $data, ?int $id = null): int
    {
        $payload = [
            'fk_category_id' => $data['fk_category_id'],
            'match_type' => $data['match_type'] ?? 'key',
            'match_pattern' => trim($data['match_pattern']),
            'priority' => (int)($data['priority'] ?? 10),
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'description' => $data['description'] ?? null,
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('cfg_category_rules')->where('pk_category_rule_id', $id)->update($payload);
            return $id;
        }

        $payload['created_at'] = now();
        return DB::table('cfg_category_rules')->insertGetId($payload);
    }

    /**
     * Save Cost Mapping Rule
     */
    public function saveCostRule(array $data, ?int $id = null): int
    {
        $payload = [
            'fk_production_cost_id' => $data['fk_production_cost_id'],
            'match_type' => $data['match_type'] ?? 'regex',
            'match_pattern' => trim($data['match_pattern']),
            'match_field' => $data['match_field'] ?? 'attribute_name',
            'priority' => (int)($data['priority'] ?? 10),
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'description' => $data['description'] ?? null,
        ];

        if ($id) {
            DB::table('ref_cost_mapping_rules')->where('pk_rule_id', $id)->update($payload);
            return $id;
        }

        $payload['created_at'] = now();
        return DB::table('ref_cost_mapping_rules')->insertGetId($payload);
    }

    /**
     * Save Quantity Lookup Rule
     */
    public function saveLookupRule(array $data, ?int $id = null): int
    {
        $payload = [
            'target_pattern' => trim($data['target_pattern']),
            'source_pattern' => trim($data['source_pattern']),
            'source_type' => $data['source_type'] ?? 'dimension',
            'fallback_value' => $data['fallback_value'] ?? 1.0,
            'priority' => (int)($data['priority'] ?? 10),
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'description' => $data['description'] ?? null,
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('cfg_quantity_lookup_rules')->where('pk_quantity_lookup_rule_id', $id)->update($payload);
            return $id;
        }

        $payload['created_at'] = now();
        return DB::table('cfg_quantity_lookup_rules')->insertGetId($payload);
    }

    /**
     * Save Filter Exclusion Rule
     */
    public function saveFilterRule(array $data, ?int $id = null): int
    {
        $payload = [
            'filter_pattern' => trim($data['filter_pattern']),
            'filter_type' => $data['filter_type'] ?? 'exclude',
            'filter_on' => $data['filter_on'] ?? 'value',
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'description' => $data['description'] ?? null,
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('cfg_filter_rules')->where('pk_filter_rule_id', $id)->update($payload);
            return $id;
        }

        $payload['created_at'] = now();
        return DB::table('cfg_filter_rules')->insertGetId($payload);
    }

    /**
     * Save Category
     */
    public function saveCategory(array $data, ?int $id = null): int
    {
        $payload = [
            'category_code' => strtolower(trim($data['category_code'])),
            'category_name' => trim($data['category_name']),
            'category_description' => $data['category_description'] ?? null,
            'display_order' => (int)($data['display_order'] ?? 0),
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('cfg_categories')->where('pk_category_id', $id)->update($payload);
            return $id;
        }

        $payload['created_at'] = now();
        return DB::table('cfg_categories')->insertGetId($payload);
    }
}
