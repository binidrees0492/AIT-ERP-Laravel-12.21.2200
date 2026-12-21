<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class StageVisualService
{
    /**
     * Get all active stages with their database color_code, icon_class, and metadata
     */
    public static function getStages(): array
    {
        return Cache::remember('erp_prod_stages_visuals', 60, function () {
            return DB::table('prod_stages')
                ->where('is_active', 1)
                ->orderBy('stage_order', 'asc')
                ->orderBy('pk_stage_id', 'asc')
                ->get()
                ->keyBy('pk_stage_id')
                ->map(function ($s) {
                    return [
                        'id' => (int)$s->pk_stage_id,
                        'name' => $s->stage_name,
                        'color' => $s->color_code ?: '#64748b',
                        'icon' => $s->icon_class ?: 'fa-solid fa-circle',
                        'order' => (int)$s->stage_order,
                        'prev_stage' => $s->prev_stage ? (int)$s->prev_stage : null,
                        'next_stage' => $s->next_stage ? (int)$s->next_stage : null,
                        'group' => $s->timeline_group ?: 'Operations',
                    ];
                })
                ->toArray();
        });
    }

    /**
     * Get all departments with their database color_code
     */
    public static function getDepartments(): array
    {
        return Cache::remember('erp_sys_departments_visuals', 60, function () {
            return DB::table('sys_departments')
                ->where('is_active', 1)
                ->orderBy('department_name', 'asc')
                ->get()
                ->keyBy('pk_department_id')
                ->map(function ($d) {
                    return [
                        'id' => (int)$d->pk_department_id,
                        'name' => $d->department_name,
                        'code' => $d->department_code,
                        'color' => $d->color_code ?: '#6366f1',
                    ];
                })
                ->toArray();
        });
    }

    /**
     * Get all modules with their group and icon
     */
    public static function getModules(): array
    {
        return Cache::remember('erp_sys_modules_visuals', 60, function () {
            return DB::table('sys_modules')
                ->where('is_active', 1)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->keyBy('module_key')
                ->map(function ($m) {
                    return [
                        'id' => (int)$m->pk_module_id,
                        'key' => $m->module_key,
                        'name' => $m->module_name,
                        'group' => $m->module_group,
                        'icon' => $m->icon_class ?: 'fa-solid fa-folder',
                        'url' => $m->nav_url,
                        'show_in_nav' => (bool)$m->show_in_nav,
                    ];
                })
                ->toArray();
        });
    }

    /**
     * Clear visual caches
     */
    public static function clearCache(): void
    {
        Cache::forget('erp_prod_stages_visuals');
        Cache::forget('erp_sys_departments_visuals');
        Cache::forget('erp_sys_modules_visuals');
    }
}
