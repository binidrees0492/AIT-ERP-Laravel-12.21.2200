<?php

namespace App\Services;

use App\Models\ProdStage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TeamAccessService
{
    /**
     * Get employees list with roles and departments
     */
    public function getEmployees(?string $search = null, ?int $deptId = null, ?int $roleId = null, int $limit = 500): array
    {
        $query = DB::table('sys_employees')
            ->leftJoin('sys_roles', 'sys_roles.pk_role_id', '=', 'sys_employees.fk_role_id')
            ->leftJoin('sys_departments', 'sys_departments.pk_department_id', '=', 'sys_employees.fk_department_id')
            ->leftJoin('sys_designations', 'sys_designations.pk_designation_id', '=', 'sys_employees.fk_designation_id')
            ->select(
                'sys_employees.pk_employee_id as id',
                'sys_employees.full_name as name',
                'sys_employees.email_address as email',
                'sys_employees.employee_code',
                'sys_employees.phone_number',
                'sys_employees.is_active',
                'sys_employees.hide_financials',
                'sys_employees.can_jump_stage',
                'sys_employees.assignment_modal_permissions',
                'sys_employees.profile_image',
                'sys_roles.pk_role_id as role_id',
                'sys_roles.role_name',
                'sys_roles.role_key',
                'sys_roles.hierarchy_level',
                'sys_departments.pk_department_id as department_id',
                'sys_departments.department_name',
                'sys_departments.color_code as department_color',
                'sys_designations.designation_name'
            );


        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('sys_employees.full_name', 'like', "%{$search}%")
                  ->orWhere('sys_employees.email_address', 'like', "%{$search}%")
                  ->orWhere('sys_employees.employee_code', 'like', "%{$search}%");
            });
        }

        if ($deptId) {
            $query->where('sys_employees.fk_department_id', $deptId);
        }

        if ($roleId) {
            $query->where('sys_employees.fk_role_id', $roleId);
        }

        return $query->orderBy('sys_roles.hierarchy_level', 'desc')
            ->orderBy('sys_employees.full_name', 'asc')
            ->limit($limit)
            ->get()
            ->map(function ($e) {
                $modalPerms = [];
                if (!empty($e->assignment_modal_permissions)) {
                    $decoded = is_string($e->assignment_modal_permissions) ? json_decode($e->assignment_modal_permissions, true) : $e->assignment_modal_permissions;
                    $modalPerms = is_array($decoded) ? $decoded : [];
                }

                return [
                    'id' => (int)$e->id,
                    'name' => $e->name,
                    'email' => $e->email,
                    'employee_code' => $e->employee_code ?: ('EMP-' . $e->id),
                    'phone' => $e->phone_number ?: '',
                    'is_active' => (bool)$e->is_active,
                    'hide_financials' => (bool)$e->hide_financials,
                    'can_jump_stage' => (bool)$e->can_jump_stage,
                    'assignment_modal_permissions' => $modalPerms,
                    'profile_image' => $e->profile_image,
                    'role_id' => $e->role_id,
                    'role_name' => $e->role_name ?: 'Staff',
                    'role_key' => $e->role_key ?: 'staff',
                    'hierarchy_level' => (int)($e->hierarchy_level ?? 50),
                    'department_id' => $e->department_id,
                    'department_name' => $e->department_name ?: 'Operations',
                    'department_color' => $e->department_color ?: '#6366f1',
                    'designation_name' => $e->designation_name ?: 'Associate',
                ];
            })
            ->toArray();
    }

    /**
     * Save / Update Employee
     */
    public function saveEmployee(array $data, ?int $empId = null, ?User $actor = null): bool
    {
        $roleId = $data['role_id'] ?? 6;
        $role = DB::table('sys_roles')->where('pk_role_id', $roleId)->first();

        $payload = [
            'full_name' => $data['name'],
            'email_address' => $data['email'],
            'employee_code' => $data['employee_code'] ?? null,
            'fk_department_id' => $data['department_id'] ?? null,
            'fk_role_id' => $roleId,
            'hide_financials' => $role ? (int)($role->hide_financials ?? 0) : 0,
            'can_jump_stage' => $role ? (int)($role->can_jump_stage ?? 0) : 0,
            'is_active' => isset($data['is_active']) ? (int)$data['is_active'] : 1,
            'updated_at' => now(),
        ];

        if (array_key_exists('assignment_modal_permissions', $data)) {
            $modalPerms = $data['assignment_modal_permissions'];
            $payload['assignment_modal_permissions'] = is_array($modalPerms) ? json_encode(array_values($modalPerms)) : $modalPerms;
        }

        if (!empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
        }

        if ($empId) {
            DB::table('sys_employees')->where('pk_employee_id', $empId)->update($payload);
        } else {
            $payload['created_at'] = now();
            if (empty($payload['password'])) {
                $payload['password'] = Hash::make('password123');
            }
            DB::table('sys_employees')->insert($payload);
        }

        return true;
    }

    /**
     * Toggle stage jumping permission for an employee
     */
    public function toggleUserJumpStage(int $employeeId, ?bool $val = null): bool
    {
        $user = DB::table('sys_employees')->where('pk_employee_id', $employeeId)->first();
        if (!$user) return false;

        $newVal = $val !== null ? ($val ? 1 : 0) : ($user->can_jump_stage ? 0 : 1);

        $perms = !empty($user->assignment_modal_permissions) ? json_decode($user->assignment_modal_permissions, true) : [];
        if (!is_array($perms)) $perms = [];
        if ($newVal) {
            if (!in_array('btn_jump_stage', $perms)) $perms[] = 'btn_jump_stage';
        } else {
            $perms = array_values(array_filter($perms, fn($p) => $p !== 'btn_jump_stage'));
        }
        $encoded = json_encode($perms);

        DB::table('sys_employees')->where('pk_employee_id', $employeeId)->update([
            'can_jump_stage' => $newVal,
            'assignment_modal_permissions' => $encoded,
            'updated_at' => now(),
        ]);

        DB::table('sys_employee_modules')
            ->where('fk_employee_id', $employeeId)
            ->whereIn('fk_module_id', [1, 25])
            ->update([
                'assignment_modal_permissions' => $encoded,
                'updated_at' => now(),
            ]);

        return (bool)$newVal;
    }

    /**
     * Toggle financials masking for an employee
     */
    public function toggleUserFinancials(int $employeeId, ?bool $val = null): bool
    {
        $user = DB::table('sys_employees')->where('pk_employee_id', $employeeId)->first();
        if (!$user) return false;

        $newVal = $val !== null ? ($val ? 1 : 0) : ($user->hide_financials ? 0 : 1);
        DB::table('sys_employees')->where('pk_employee_id', $employeeId)->update([
            'hide_financials' => $newVal,
            'updated_at' => now(),
        ]);

        DB::table('sys_employee_modules')
            ->where('fk_employee_id', $employeeId)
            ->whereIn('fk_module_id', [1, 25])
            ->update([
                'hide_financials' => $newVal,
                'updated_at' => now(),
            ]);

        return (bool)$newVal;
    }

    /**
     * Get user-specific module access grants, role baseline, and custom overrides
     */
    public function getUserGrants(int $employeeId): array
    {
        $employee = DB::table('sys_employees')->where('pk_employee_id', $employeeId)->first();
        if (!$employee) return [];

        $roleId = (int)($employee->fk_role_id ?? 6);

        $modules = DB::table('sys_modules as m')
            ->leftJoin('sys_role_modules as rm', function ($join) use ($roleId) {
                $join->on('rm.fk_module_id', '=', 'm.pk_module_id')
                    ->where('rm.fk_role_id', '=', $roleId);
            })
            ->leftJoin('sys_employee_modules as em', function ($join) use ($employeeId) {
                $join->on('em.fk_module_id', '=', 'm.pk_module_id')
                    ->where('em.fk_employee_id', '=', $employeeId);
            })
            ->where('m.is_active', 1)
            ->select(
                'm.pk_module_id as module_id',
                'm.module_key',
                'm.module_name',
                'm.module_group',
                'm.icon_class',
                'em.pk_employee_module_id',
                'em.can_view as user_can_view',
                'em.can_create as user_can_create',
                'em.can_edit as user_can_edit',
                'em.can_delete as user_can_delete',
                'em.hide_financials as user_hide_financials',
                'em.assignment_modal_permissions as user_modal_perms',
                'rm.can_view as role_can_view',
                'rm.can_create as role_can_create',
                'rm.can_edit as role_can_edit',
                'rm.can_delete as role_can_delete',
                'rm.hide_financials as role_hide_financials',
                'rm.assignment_modal_permissions as role_modal_perms'
            )
            ->orderBy('m.sort_order', 'asc')
            ->orderBy('m.module_name', 'asc')
            ->get();

        return $modules->map(function ($m) {
            $hasCustom = $m->pk_employee_module_id !== null;

            // Zero-trust default: If no explicit user grant exists, all permissions default to false (403)
            $canView = $hasCustom ? (bool)$m->user_can_view : false;
            $canCreate = $hasCustom ? (bool)$m->user_can_create : false;
            $canEdit = $hasCustom ? (bool)$m->user_can_edit : false;
            $canDelete = $hasCustom ? (bool)$m->user_can_delete : false;
            $hideFinancials = $hasCustom && $m->user_hide_financials !== null ? (bool)$m->user_hide_financials : (bool)($m->role_hide_financials ?? false);

            $rawModal = ($hasCustom && $m->user_modal_perms !== null) ? $m->user_modal_perms : $m->role_modal_perms;
            $modalPerms = [];
            if (!empty($rawModal)) {
                $decoded = is_string($rawModal) ? json_decode($rawModal, true) : $rawModal;
                $modalPerms = is_array($decoded) ? $decoded : [];
            }

            return [
                'module_id' => (int)$m->module_id,
                'module_key' => $m->module_key,
                'module_name' => $m->module_name,
                'module_group' => $m->module_group ?: 'General',
                'icon_class' => $m->icon_class ?: 'fa-circle',
                'has_custom_grant' => $hasCustom,
                'can_view' => $canView,
                'can_create' => $canCreate,
                'can_edit' => $canEdit,
                'can_delete' => $canDelete,
                'hide_financials' => $hideFinancials,
                'assignment_modal_permissions' => $modalPerms,
                'role_baseline' => [
                    'can_view' => (bool)($m->role_can_view ?? false),
                    'can_create' => (bool)($m->role_can_create ?? false),
                    'can_edit' => (bool)($m->role_can_edit ?? false),
                    'can_delete' => (bool)($m->role_can_delete ?? false),
                    'hide_financials' => (bool)($m->role_hide_financials ?? false),
                ],
            ];
        })->toArray();
    }

    /**
     * Save single module grant for employee
     */
    public function saveUserModuleGrant(int $employeeId, int $moduleId, array $data): bool
    {
        $payload = [
            'fk_employee_id' => $employeeId,
            'fk_module_id' => $moduleId,
            'can_view' => !empty($data['can_view']) ? 1 : 0,
            'can_create' => !empty($data['can_create']) ? 1 : 0,
            'can_edit' => !empty($data['can_edit']) ? 1 : 0,
            'can_delete' => !empty($data['can_delete']) ? 1 : 0,
            'hide_financials' => !empty($data['hide_financials']) ? 1 : 0,
            'updated_at' => now(),
        ];

        if (array_key_exists('assignment_modal_permissions', $data)) {
            $perms = $data['assignment_modal_permissions'];
            $encodedPerms = is_array($perms) ? json_encode(array_values($perms)) : $perms;
            $payload['assignment_modal_permissions'] = $encodedPerms;

            // Synchronize with sys_employees.assignment_modal_permissions as baseline for primary Taskboard
            if ((int)$moduleId === 25 || (int)$moduleId === 1) {
                DB::table('sys_employees')
                    ->where('pk_employee_id', $employeeId)
                    ->update([
                        'assignment_modal_permissions' => $encodedPerms,
                        'hide_financials' => !empty($data['hide_financials']) ? 1 : 0,
                    ]);

                // Keep both taskboard modules (1 and 25) in sync
                $altModuleId = ((int)$moduleId === 25) ? 1 : 25;
                $altPayload = $payload;
                $altPayload['fk_module_id'] = $altModuleId;
                DB::table('sys_employee_modules')->updateOrInsert(
                    ['fk_employee_id' => $employeeId, 'fk_module_id' => $altModuleId],
                    $altPayload
                );
            }
        }

        DB::table('sys_employee_modules')->updateOrInsert(
            ['fk_employee_id' => $employeeId, 'fk_module_id' => $moduleId],
            $payload
        );

        AuthorizationService::clearUserCache($employeeId);

        return true;
    }

    /**
     * Save all module grants for an employee in a batch transaction
     */
    public function saveUserBatchGrants(int $employeeId, array $grants): bool
    {
        return DB::transaction(function () use ($employeeId, $grants) {
            foreach ($grants as $g) {
                $moduleId = $g['module_id'] ?? $g['fk_module_id'] ?? null;
                if (!$moduleId) continue;

                $payload = [
                    'fk_employee_id' => $employeeId,
                    'fk_module_id' => (int)$moduleId,
                    'can_view' => !empty($g['can_view']) ? 1 : 0,
                    'can_create' => !empty($g['can_create']) ? 1 : 0,
                    'can_edit' => !empty($g['can_edit']) ? 1 : 0,
                    'can_delete' => !empty($g['can_delete']) ? 1 : 0,
                    'hide_financials' => !empty($g['hide_financials']) ? 1 : 0,
                    'updated_at' => now(),
                ];

                if (isset($g['assignment_modal_permissions'])) {
                    $perms = $g['assignment_modal_permissions'];
                    $payload['assignment_modal_permissions'] = is_array($perms) ? json_encode(array_values($perms)) : $perms;
                }

                DB::table('sys_employee_modules')->updateOrInsert(
                    ['fk_employee_id' => $employeeId, 'fk_module_id' => (int)$moduleId],
                    $payload
                );
            }

            AuthorizationService::clearUserCache($employeeId);
            return true;
        });
    }

    /**
     * Apply a role template baseline to an individual user as their active grants
     */
    public function applyRolePresetToUser(int $employeeId, ?int $roleId = null): array
    {
        $employee = DB::table('sys_employees')->where('pk_employee_id', $employeeId)->first();
        if (!$employee) return [];

        $targetRoleId = $roleId ?: (int)($employee->fk_role_id ?? 6);
        $roleGrants = DB::table('sys_role_modules')->where('fk_role_id', $targetRoleId)->get();

        DB::transaction(function () use ($employeeId, $roleGrants) {
            DB::table('sys_employee_modules')->where('fk_employee_id', $employeeId)->delete();

            foreach ($roleGrants as $rg) {
                DB::table('sys_employee_modules')->insert([
                    'fk_employee_id' => $employeeId,
                    'fk_module_id' => $rg->fk_module_id,
                    'can_view' => $rg->can_view,
                    'can_create' => $rg->can_create,
                    'can_edit' => $rg->can_edit,
                    'can_delete' => $rg->can_delete,
                    'hide_financials' => $rg->hide_financials,
                    'assignment_modal_permissions' => $rg->assignment_modal_permissions,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AuthorizationService::clearUserCache($employeeId);
        });

        return $this->getUserGrants($employeeId);
    }

    /**
     * Reset employee module grant back to restricted (403 default)
     */
    public function resetUserModuleGrant(int $employeeId, int $moduleId): bool
    {
        DB::table('sys_employee_modules')
            ->where('fk_employee_id', $employeeId)
            ->where('fk_module_id', $moduleId)
            ->delete();

        AuthorizationService::clearUserCache($employeeId);
        return true;
    }

    /**
     * Reset all custom module grants for employee back to default 403
     */
    public function resetAllUserGrants(int $employeeId): bool
    {
        DB::table('sys_employee_modules')
            ->where('fk_employee_id', $employeeId)
            ->delete();

        AuthorizationService::clearUserCache($employeeId);
        return true;
    }

    /**
     * Clone all grants and permissions from source employee to target employee
     */
    public function copyUserGrants(int $sourceEmpId, int $targetEmpId): bool
    {
        return DB::transaction(function () use ($sourceEmpId, $targetEmpId) {
            $srcUser = DB::table('sys_employees')->where('pk_employee_id', $sourceEmpId)->first();
            if (!$srcUser) return false;

            // Copy user-level settings
            DB::table('sys_employees')->where('pk_employee_id', $targetEmpId)->update([
                'hide_financials' => $srcUser->hide_financials,
                'can_jump_stage' => $srcUser->can_jump_stage,
                'assignment_modal_permissions' => $srcUser->assignment_modal_permissions,
                'updated_at' => now(),
            ]);

            // Clear target custom module grants
            DB::table('sys_employee_modules')->where('fk_employee_id', $targetEmpId)->delete();

            // Copy source custom module grants
            $srcModules = DB::table('sys_employee_modules')->where('fk_employee_id', $sourceEmpId)->get();
            foreach ($srcModules as $m) {
                DB::table('sys_employee_modules')->insert([
                    'fk_employee_id' => $targetEmpId,
                    'fk_module_id' => $m->fk_module_id,
                    'can_view' => $m->can_view,
                    'can_create' => $m->can_create,
                    'can_edit' => $m->can_edit,
                    'can_delete' => $m->can_delete,
                    'hide_financials' => $m->hide_financials,
                    'assignment_modal_permissions' => $m->assignment_modal_permissions,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return true;
        });
    }

    /**
     * Save authorized workstation modal components & action buttons for an individual user
     */
    public function saveUserWorkstationComponents(int $employeeId, array $componentKeys): array
    {
        $allValid = AuthorizationService::ALL_MODAL_PERMISSIONS;
        $filtered = array_values(array_unique(array_intersect($componentKeys, $allValid)));
        $encoded = json_encode($filtered);

        DB::table('sys_employees')->where('pk_employee_id', $employeeId)->update([
            'assignment_modal_permissions' => $encoded,
            'updated_at' => now(),
        ]);

        DB::table('sys_employee_modules')
            ->where('fk_employee_id', $employeeId)
            ->update([
                'assignment_modal_permissions' => $encoded,
                'updated_at' => now(),
            ]);

        AuthorizationService::clearUserCache($employeeId);

        return $filtered;
    }

    /**
     * Save authorized workstation modal components & action buttons for a Role template
     */
    public function saveRoleWorkstationComponents(int $roleId, array $componentKeys): array
    {
        $allValid = AuthorizationService::ALL_MODAL_PERMISSIONS;
        $filtered = array_values(array_unique(array_intersect($componentKeys, $allValid)));
        $encoded = json_encode($filtered);

        DB::table('sys_roles')->where('pk_role_id', $roleId)->update([
            'assignment_modal_permissions' => $encoded,
            'updated_at' => now(),
        ]);

        DB::table('sys_role_modules')
            ->where('fk_role_id', $roleId)
            ->update([
                'assignment_modal_permissions' => $encoded,
                'updated_at' => now(),
            ]);

        $empIds = DB::table('sys_employees')->where('fk_role_id', $roleId)->pluck('pk_employee_id');
        foreach ($empIds as $eId) {
            AuthorizationService::clearUserCache($eId);
        }

        return $filtered;
    }

    /**
     * Get production stages for configuration with default assignees
     */
    public function getStages(): array
    {
        $stages = ProdStage::orderBy('stage_order', 'asc')
            ->orderBy('pk_stage_id', 'asc')
            ->get();

        // Preload active employees for fast lookup
        $employeesMap = DB::table('sys_employees')
            ->leftJoin('sys_departments', 'sys_employees.fk_department_id', '=', 'sys_departments.pk_department_id')
            ->where('sys_employees.is_active', 1)
            ->get([
                'sys_employees.pk_employee_id as id',
                'sys_employees.full_name as name',
                'sys_employees.profile_image',
                'sys_departments.department_name',
            ])
            ->keyBy('id');

        return $stages->map(function ($s) use ($employeesMap) {
            $defIds = $s->getDefaultAssigneeIds();
            $defaultEmployees = [];
            foreach ($defIds as $eId) {
                if (isset($employeesMap[$eId])) {
                    $emp = $employeesMap[$eId];
                    $defaultEmployees[] = [
                        'id' => (int)$emp->id,
                        'name' => $emp->name,
                        'profile_image' => $emp->profile_image,
                        'department_name' => $emp->department_name ?: 'General',
                    ];
                }
            }

            return [
                'id' => (int)$s->pk_stage_id,
                'name' => $s->stage_name,
                'color' => $s->color_code ?: '#64748b',
                'icon' => $s->icon_class ?: 'fa-solid fa-circle',
                'order' => (int)$s->stage_order,
                'group' => $s->timeline_group ?: 'Operations',
                'is_active' => (bool)$s->is_active,
                'default_employee_ids' => $defIds,
                'default_employee_ids_arr' => $defIds,
                'fk_default_employee_id' => $s->fk_default_employee_id,
                'default_employees' => $defaultEmployees,
            ];
        })->toArray();
    }

    /**
     * Update / Save production stage with default employee assignees
     */
    public function saveStage(array $data, ?int $stageId = null): bool
    {
        $payload = [
            'stage_name' => $data['name'],
            'color_code' => $data['color'] ?? '#64748b',
            'icon_class' => $data['icon'] ?? 'fa-solid fa-circle',
            'stage_order' => (int)($data['order'] ?? 0),
            'timeline_group' => $data['group'] ?? 'Operations',
            'updated_at' => now(),
        ];

        if (array_key_exists('default_employee_ids', $data)) {
            $raw = $data['default_employee_ids'];
            if (is_array($raw)) {
                $cleaned = array_values(array_unique(array_filter(array_map('intval', $raw), fn($id) => $id > 0)));
                $payload['default_employee_ids'] = !empty($cleaned) ? json_encode($cleaned) : null;
                $payload['fk_default_employee_id'] = !empty($cleaned) ? $cleaned[0] : null;
            } elseif (is_string($raw) && !empty(trim($raw))) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $cleaned = array_values(array_unique(array_filter(array_map('intval', $decoded), fn($id) => $id > 0)));
                    $payload['default_employee_ids'] = !empty($cleaned) ? json_encode($cleaned) : null;
                    $payload['fk_default_employee_id'] = !empty($cleaned) ? $cleaned[0] : null;
                } else {
                    $payload['default_employee_ids'] = trim($raw);
                }
            } else {
                $payload['default_employee_ids'] = null;
                $payload['fk_default_employee_id'] = null;
            }
        } elseif (array_key_exists('fk_default_employee_id', $data)) {
            $defId = (int)$data['fk_default_employee_id'];
            $payload['fk_default_employee_id'] = $defId > 0 ? $defId : null;
            $payload['default_employee_ids'] = $defId > 0 ? json_encode([$defId]) : null;
        }

        if ($stageId) {
            DB::table('prod_stages')->where('pk_stage_id', $stageId)->update($payload);
        } else {
            $payload['created_at'] = now();
            $payload['is_active'] = 1;
            DB::table('prod_stages')->insert($payload);
        }

        StageVisualService::clearCache();

        return true;
    }

    /**
     * Get all active employees for selection in stage modals and dropdowns
     */
    public function getAllActiveEmployees(): array
    {
        return DB::table('sys_employees')
            ->leftJoin('sys_departments', 'sys_employees.fk_department_id', '=', 'sys_departments.pk_department_id')
            ->where('sys_employees.is_active', 1)
            ->orderBy('sys_employees.full_name', 'asc')
            ->get([
                'sys_employees.pk_employee_id as id',
                'sys_employees.full_name as name',
                'sys_employees.email_address as email',
                'sys_employees.profile_image',
                'sys_departments.pk_department_id as department_id',
                'sys_departments.department_name',
                'sys_departments.color_code as department_color',
            ])
            ->map(fn($e) => [
                'id' => (int)$e->id,
                'name' => $e->name,
                'email' => $e->email,
                'profile_image' => $e->profile_image,
                'department_id' => $e->department_id,
                'department_name' => $e->department_name ?: 'General',
                'department_color' => $e->department_color ?: '#6366f1',
            ])
            ->toArray();
    }

    /**
     * Delete a single user safely, preventing deletion of Super Admin or active session
     */
    public function deleteUser(int $id, User $actor): bool
    {
        $actorId = (int)$actor->pk_employee_id;
        if ($id === $actorId) {
            throw new \Exception("Your current active session user cannot be deleted.");
        }

        $target = DB::table('sys_employees')->where('pk_employee_id', $id)->first();
        if (!$target) {
            throw new \Exception("User not found.");
        }

        if (strtolower($target->email_address) === 'ishtiaque.meyo@gmail.com' || (int)$target->fk_role_id === 1) {
            throw new \Exception("The Super Admin account cannot be deleted.");
        }

        DB::transaction(function () use ($id) {
            // Delete dependent records
            DB::table('sys_employee_modules')->where('fk_employee_id', $id)->delete();
            DB::table('sys_employee_departments')->where('fk_employee_id', $id)->delete();
            DB::table('sys_employee_taskboard_config')->where('fk_employee_id', $id)->delete();
            DB::table('sys_notifications')->where('fk_employee_id', $id)->delete();
            DB::table('sys_user_archived_events')->where('fk_employee_id', $id)->delete();
            DB::table('sys_user_read_events')->where('fk_employee_id', $id)->delete();
            DB::table('prod_assignments')->where('fk_employee_id', $id)->delete();

            // Clear default assignee references in stages
            DB::table('prod_stages')->where('fk_default_employee_id', $id)->update(['fk_default_employee_id' => null]);
            $stages = DB::table('prod_stages')->whereNotNull('default_employee_ids')->get();
            foreach ($stages as $s) {
                $decoded = json_decode($s->default_employee_ids, true);
                if (is_array($decoded) && in_array($id, $decoded)) {
                    $cleaned = array_values(array_filter($decoded, fn($x) => (int)$x !== $id));
                    DB::table('prod_stages')->where('pk_stage_id', $s->pk_stage_id)->update([
                        'default_employee_ids' => !empty($cleaned) ? json_encode($cleaned) : null,
                    ]);
                }
            }

            // Delete the employee
            DB::table('sys_employees')->where('pk_employee_id', $id)->delete();
        });

        return true;
    }

    /**
     * Bulk delete users safely, strictly protecting Super Admin and active session
     */
    public function bulkDeleteUsers(array $ids, User $actor): array
    {
        $actorId = (int)$actor->pk_employee_id;

        // Exclude Super Admin and current logged in user
        $protectedUsers = DB::table('sys_employees')
            ->where('email_address', 'ishtiaque.meyo@gmail.com')
            ->orWhere('pk_employee_id', $actorId)
            ->orWhere('fk_role_id', 1)
            ->pluck('pk_employee_id')
            ->toArray();
        $protectedUsers[] = $actorId;

        $targetIds = array_values(array_diff(array_unique(array_filter(array_map('intval', $ids))), $protectedUsers));

        if (empty($targetIds)) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'No eligible users to delete. Super Admin and your current account are strictly protected.',
            ];
        }

        DB::transaction(function () use ($targetIds) {
            DB::table('sys_employee_modules')->whereIn('fk_employee_id', $targetIds)->delete();
            DB::table('sys_employee_departments')->whereIn('fk_employee_id', $targetIds)->delete();
            DB::table('sys_employee_taskboard_config')->whereIn('fk_employee_id', $targetIds)->delete();
            DB::table('sys_notifications')->whereIn('fk_employee_id', $targetIds)->delete();
            DB::table('sys_user_archived_events')->whereIn('fk_employee_id', $targetIds)->delete();
            DB::table('sys_user_read_events')->whereIn('fk_employee_id', $targetIds)->delete();
            DB::table('prod_assignments')->whereIn('fk_employee_id', $targetIds)->delete();

            // Clear default stage assignees
            DB::table('prod_stages')->whereIn('fk_default_employee_id', $targetIds)->update(['fk_default_employee_id' => null]);
            $stages = DB::table('prod_stages')->whereNotNull('default_employee_ids')->get();
            foreach ($stages as $s) {
                $decoded = json_decode($s->default_employee_ids, true);
                if (is_array($decoded)) {
                    $cleaned = array_values(array_filter($decoded, fn($x) => !in_array((int)$x, $targetIds, true)));
                    DB::table('prod_stages')->where('pk_stage_id', $s->pk_stage_id)->update([
                        'default_employee_ids' => !empty($cleaned) ? json_encode($cleaned) : null,
                    ]);
                }
            }

            DB::table('sys_employees')->whereIn('pk_employee_id', $targetIds)->delete();
        });

        return [
            'success' => true,
            'count' => count($targetIds),
            'message' => "Successfully removed " . count($targetIds) . " redundant user(s).",
        ];
    }

    /**
     * Get lookup roles and departments
     */
    public function getLookups(): array
    {
        $roles = DB::table('sys_roles')
            ->where('is_active', 1)
            ->orderBy('hierarchy_level', 'desc')
            ->get(['pk_role_id as id', 'role_name as name', 'hierarchy_level', 'can_jump_stage', 'hide_financials'])
            ->toArray();

        $departments = DB::table('sys_departments')
            ->where('is_active', 1)
            ->orderBy('department_name', 'asc')
            ->get(['pk_department_id as id', 'department_name as name', 'color_code'])
            ->toArray();

        return [
            'roles' => $roles,
            'departments' => $departments,
            'workstation_components' => array_values(AuthorizationService::WORKSTATION_COMPONENTS),
        ];
    }

    /**
     * Get module access grants and settings for a Role
     */
    /**
     * Get module access grants and settings for a Role.
     * Focuses purely on authorized module access.
     */
    public function getRoleGrants(int $roleId): array
    {
        $role = DB::table('sys_roles')->where('pk_role_id', $roleId)->first();
        if (!$role) return ['role' => null, 'grants' => []];

        $modules = DB::table('sys_modules as m')
            ->leftJoin('sys_role_modules as rm', function ($join) use ($roleId) {
                $join->on('rm.fk_module_id', '=', 'm.pk_module_id')
                    ->where('rm.fk_role_id', '=', $roleId);
            })
            ->where('m.is_active', 1)
            ->select(
                'm.pk_module_id as module_id',
                'm.module_key',
                'm.module_name',
                'm.module_group',
                'm.icon_class',
                'rm.pk_role_module_id',
                'rm.can_view'
            )
            ->orderBy('m.sort_order', 'asc')
            ->orderBy('m.module_name', 'asc')
            ->get();

        $grants = $modules->map(function ($m) use ($roleId, $role) {
            $isSuper = ($roleId === 1 || $role->role_key === 'super_admin');
            $isAdmin = ($roleId === 2 || $role->role_key === 'admin');

            $isAuthorized = $m->pk_role_module_id !== null ? (bool)$m->can_view : ($isSuper || $isAdmin);

            return [
                'module_id' => (int)$m->module_id,
                'module_key' => $m->module_key,
                'module_name' => $m->module_name,
                'module_group' => $m->module_group ?: 'General',
                'icon_class' => $m->icon_class ?: 'fa-circle',
                'can_view' => $isAuthorized,
                'can_create' => $isAuthorized,
                'can_edit' => $isAuthorized,
                'can_delete' => $isAuthorized,
                'is_authorized' => $isAuthorized,
            ];
        })->toArray();

        return [
            'role' => [
                'id' => (int)$role->pk_role_id,
                'name' => $role->role_name,
                'role_key' => $role->role_key,
                'hierarchy_level' => (int)$role->hierarchy_level,
            ],
            'grants' => $grants,
        ];
    }

    /**
     * Save single module authorization for a role
     */
    public function saveRoleModuleGrant(int $roleId, int $moduleId, array $data): bool
    {
        $isAuthorized = !empty($data['can_view']) || !empty($data['is_authorized']) ? 1 : 0;

        $payload = [
            'fk_role_id' => $roleId,
            'fk_module_id' => $moduleId,
            'can_view' => $isAuthorized,
            'can_create' => $isAuthorized,
            'can_edit' => $isAuthorized,
            'can_delete' => $isAuthorized,
            'hide_financials' => 0,
            'assignment_modal_permissions' => null,
            'updated_at' => now(),
        ];

        // Sync paired taskboard modules (1 and 25)
        if ((int)$moduleId === 25 || (int)$moduleId === 1) {
            $altModuleId = ((int)$moduleId === 25) ? 1 : 25;
            $altPayload = $payload;
            $altPayload['fk_module_id'] = $altModuleId;
            DB::table('sys_role_modules')->updateOrInsert(
                ['fk_role_id' => $roleId, 'fk_module_id' => $altModuleId],
                $altPayload
            );
        }

        DB::table('sys_role_modules')->updateOrInsert(
            ['fk_role_id' => $roleId, 'fk_module_id' => $moduleId],
            $payload
        );

        return true;
    }

    /**
     * Save role-level settings (can_jump_stage, hide_financials) and sync employees
     */
    public function saveRoleSettings(int $roleId, array $data): bool
    {
        $canJump = !empty($data['can_jump_stage']) ? 1 : 0;
        $hideFin = !empty($data['hide_financials']) ? 1 : 0;

        DB::table('sys_roles')->where('pk_role_id', $roleId)->update([
            'can_jump_stage' => $canJump,
            'hide_financials' => $hideFin,
            'updated_at' => now(),
        ]);

        // Sync all employees with this role
        DB::table('sys_employees')->where('fk_role_id', $roleId)->update([
            'can_jump_stage' => $canJump,
            'hide_financials' => $hideFin,
            'updated_at' => now(),
        ]);

        return true;
    }

    /**
     * Batch save role grants and settings
     */
    public function batchSaveRoleGrants(int $roleId, array $grants, array $roleSettings = []): bool
    {
        return DB::transaction(function () use ($roleId, $grants, $roleSettings) {
            if (!empty($roleSettings)) {
                $this->saveRoleSettings($roleId, $roleSettings);
            }

            foreach ($grants as $grant) {
                if (isset($grant['module_id'])) {
                    $this->saveRoleModuleGrant($roleId, (int)$grant['module_id'], $grant);
                }
            }

            return true;
        });
    }
}
