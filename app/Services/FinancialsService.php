<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class FinancialsService
{
    /**
     * Get all cost categories with linked cost counts
     */
    public function getCategories(): array
    {
        return DB::table('ref_cost_categories as c')
            ->leftJoin('ref_production_costs as p', 'p.fk_cost_category_id', '=', 'c.pk_category_id')
            ->select([
                'c.pk_category_id',
                'c.category_code',
                'c.category_name',
                'c.cost_type',
                'c.is_active',
                'c.display_order',
                'c.description',
                DB::raw('COUNT(p.pk_production_cost_id) as cost_items_count'),
            ])
            ->groupBy([
                'c.pk_category_id',
                'c.category_code',
                'c.category_name',
                'c.cost_type',
                'c.is_active',
                'c.display_order',
                'c.description',
            ])
            ->orderBy('c.display_order')
            ->orderBy('c.category_name')
            ->get()
            ->toArray();
    }

    /**
     * Save (insert/update) cost category
     */
    public function saveCategory(array $data): int
    {
        $id = !empty($data['pk_category_id']) ? (int)$data['pk_category_id'] : null;

        $record = [
            'category_code' => strtoupper(trim($data['category_code'])),
            'category_name' => trim($data['category_name']),
            'cost_type' => in_array($data['cost_type'] ?? '', ['item', 'order']) ? $data['cost_type'] : 'item',
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'display_order' => (int)($data['display_order'] ?? 0),
            'description' => $data['description'] ?? null,
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('ref_cost_categories')->where('pk_category_id', $id)->update($record);
            return $id;
        }

        $record['created_at'] = now();
        return DB::table('ref_cost_categories')->insertGetId($record);
    }

    /**
     * Delete cost category
     */
    public function deleteCategory(int $id): bool
    {
        return DB::table('ref_cost_categories')->where('pk_category_id', $id)->delete() > 0;
    }

    /**
     * Get all production costs master list
     */
    public function getProductionCosts(): array
    {
        $rows = DB::table('ref_production_costs as p')
            ->leftJoin('ref_cost_categories as c', 'c.pk_category_id', '=', 'p.fk_cost_category_id')
            ->select([
                'p.pk_production_cost_id',
                'p.fk_cost_category_id',
                'p.cost_code',
                'p.cost_name',
                'p.cost_type',
                'p.cost_behavior',
                'p.cost_structure',
                'p.applicability',
                'p.is_active',
                'p.is_default',
                'p.notes',
                'c.category_code',
                'c.category_name',
            ])
            ->orderBy('c.display_order')
            ->orderBy('p.cost_name')
            ->get();

        return $rows->map(function ($row) {
            $struct = is_string($row->cost_structure) ? json_decode($row->cost_structure, true) : $row->cost_structure;
            $row->cost_structure = is_array($struct) ? $struct : [];
            $row->unit_cost = $row->cost_structure['unit_cost'] ?? $row->cost_structure['percentage_rate'] ?? 0;
            $row->uom = $row->cost_structure['uom'] ?? ($row->cost_behavior === 'percentage' ? '%' : 'each');
            return $row;
        })->toArray();
    }

    /**
     * Save (insert/update) production cost item
     */
    public function saveProductionCost(array $data): int
    {
        $id = !empty($data['pk_production_cost_id']) ? (int)$data['pk_production_cost_id'] : null;

        $costStructure = [
            'unit_cost' => (float)($data['unit_cost'] ?? 0),
            'uom' => $data['uom'] ?? 'each',
        ];
        if (($data['cost_behavior'] ?? '') === 'percentage') {
            $costStructure['percentage_rate'] = (float)($data['unit_cost'] ?? 0);
        }

        $record = [
            'fk_cost_category_id' => (int)$data['fk_cost_category_id'],
            'cost_code' => strtoupper(trim($data['cost_code'])),
            'cost_name' => trim($data['cost_name']),
            'cost_type' => in_array($data['cost_type'] ?? '', ['item', 'order']) ? $data['cost_type'] : 'item',
            'cost_behavior' => in_array($data['cost_behavior'] ?? '', ['fixed', 'variable', 'percentage']) ? $data['cost_behavior'] : 'fixed',
            'cost_structure' => json_encode($costStructure),
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'is_default' => !empty($data['is_default']) ? 1 : 0,
            'notes' => $data['notes'] ?? null,
            'updated_at' => now(),
        ];

        if ($id) {
            DB::table('ref_production_costs')->where('pk_production_cost_id', $id)->update($record);
            return $id;
        }

        $record['created_at'] = now();
        return DB::table('ref_production_costs')->insertGetId($record);
    }

    /**
     * Delete production cost
     */
    public function deleteProductionCost(int $id): bool
    {
        return DB::table('ref_production_costs')->where('pk_production_cost_id', $id)->delete() > 0;
    }
}
