<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ModuleStageService
{
    /**
     * Get all modules with their configured stages and scopes
     */
    public function getModuleConfigs(): array
    {
        $modules = DB::table('sys_modules')
            ->where('is_active', 1)
            ->orderBy('sort_order', 'asc')
            ->get();

        $allStages = DB::table('prod_stages')
            ->where('is_active', 1)
            ->orderBy('stage_order', 'asc')
            ->get();

        $stageMap = [];
        foreach ($allStages as $s) {
            $stageMap[$s->pk_stage_id] = $s;
        }

        $moduleStages = DB::table('sys_module_stages')->get();
        $stagesByModule = [];
        foreach ($moduleStages as $ms) {
            if (isset($stageMap[$ms->fk_stage_id])) {
                $stagesByModule[$ms->fk_module_id][] = [
                    'id' => $ms->fk_stage_id,
                    'name' => $stageMap[$ms->fk_stage_id]->stage_name,
                    'color' => $stageMap[$ms->fk_stage_id]->color_code,
                    'icon' => $stageMap[$ms->fk_stage_id]->icon_class,
                    'scope' => $ms->assignment_scope,
                ];
            }
        }

        $result = [];
        foreach ($modules as $m) {
            $result[] = [
                'id' => $m->pk_module_id,
                'key' => $m->module_key,
                'name' => $m->module_name,
                'group' => $m->module_group,
                'default_scope' => $m->default_stage_scope ?: 'all_orders',
                'stages' => $stagesByModule[$m->pk_module_id] ?? [],
            ];
        }

        return [
            'modules' => $result,
            'stages' => $allStages,
        ];
    }

    /**
     * Save configured stages and scope for a module
     */
    public function saveModuleConfig(int $moduleId, array $stageIds, string $scope = 'all_orders'): bool
    {
        return DB::transaction(function () use ($moduleId, $stageIds, $scope) {
            // Update default scope on sys_modules
            DB::table('sys_modules')
                ->where('pk_module_id', $moduleId)
                ->update([
                    'default_stage_scope' => $scope,
                    'updated_at' => now(),
                ]);

            // Clear old stage associations
            DB::table('sys_module_stages')->where('fk_module_id', $moduleId)->delete();

            // Insert new stage associations
            foreach ($stageIds as $stageId) {
                DB::table('sys_module_stages')->insert([
                    'fk_module_id' => $moduleId,
                    'fk_stage_id' => (int)$stageId,
                    'assignment_scope' => $scope,
                    'created_at' => now(),
                ]);
            }

            return true;
        });
    }
}
