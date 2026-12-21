<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AuthorizationService
{
    /**
     * All recognized workstation modal sub-components for authorization
     */
    public const WORKSTATION_COMPONENTS = [
        'comp_user_assignments' => [
            'key' => 'comp_user_assignments',
            'name' => 'User Assignments & Allocation',
            'description' => 'Staff allocation to workstation, assign/unassign personnel grouped by department.',
            'icon' => 'fa-users',
        ],
        'comp_history' => [
            'key' => 'comp_history',
            'name' => 'History & Activity Feed',
            'description' => 'Guidance, handover logs, operational history, and stage timeline.',
            'icon' => 'fa-clock-rotate-left',
        ],
        'comp_comments' => [
            'key' => 'comp_comments',
            'name' => 'Comments & Design Instructions',
            'description' => 'Design guidance, comments composer, audio voice notes, and file attachments.',
            'icon' => 'fa-comments',
        ],
        'comp_item_details' => [
            'key' => 'comp_item_details',
            'name' => 'Item Details & Specs',
            'description' => 'Product specifications, dimensions breakdown, attributes, and photos lightbox.',
            'icon' => 'fa-box-open',
        ],
        'comp_financial_info' => [
            'key' => 'comp_financial_info',
            'name' => 'Financial Info of the Order',
            'description' => 'Financial reconciliation, materialized amounts, payments, customer billing, and margin.',
            'icon' => 'fa-file-invoice-dollar',
        ],
        'comp_heat_welding' => [
            'key' => 'comp_heat_welding',
            'name' => 'Heat Welding Operations',
            'description' => 'Heat weld seams, weld length, rate calculations, and sealing specifications.',
            'icon' => 'fa-fire-burner',
        ],
        'comp_fabrication' => [
            'key' => 'comp_fabrication',
            'name' => 'Fabrication & Stitching',
            'description' => 'Stitching rates, cover lengths, materials BOM breakdown, and fabrication costs.',
            'icon' => 'fa-scissors',
        ],
        'comp_shipment_info' => [
            'key' => 'comp_shipment_info',
            'name' => 'Shipment & Logistics Info',
            'description' => 'Carrier tracking, shipment date, estimated delivery, and delivery status.',
            'icon' => 'fa-truck-fast',
        ],
        'comp_audit_info' => [
            'key' => 'comp_audit_info',
            'name' => 'Audit Information & System Trail',
            'description' => 'Complete audit log trail, transition logs, actor details, and timestamps.',
            'icon' => 'fa-shield-halved',
        ],
    ];

    /**
     * All recognized assignment modal action button & component keys
     */
    public const ALL_MODAL_PERMISSIONS = [
        'btn_advance_stage',
        'btn_revert_stage',
        'btn_jump_stage',
        'btn_assign_employee',
        'btn_save_activity',
        'btn_logistics',
        'btn_finance',
        'btn_details',
        'btn_manage_materials_costs',
        'btn_save_fabrication',
        'btn_save_heatweld',
        'override_stage_tab_visibility',
        // Component-level authorizations
        'comp_user_assignments',
        'comp_history',
        'comp_comments',
        'comp_item_details',
        'comp_financial_info',
        'comp_heat_welding',
        'comp_fabrication',
        'comp_shipment_info',
        'comp_audit_info',
    ];

    /**
     * In-memory request caches
     */
    protected static array $userGrantsCache = [];
    protected static ?array $allModulesCache = null;

    /**
     * Role hierarchy weights
     */
    protected static array $hierarchyMap = [
        'super_admin' => 100,
        'admin'       => 90,
        'executive'   => 80,
        'manager'     => 70,
        'incharge'    => 60,
        'supervisor'  => 55,
        'staff'       => 50,
        'viewer'      => 10,
    ];

    /**
     * Clear memoized permissions cache
     */
    public static function clearUserCache(?int $userId = null): void
    {
        if ($userId) {
            unset(self::$userGrantsCache[$userId]);
        } else {
            self::$userGrantsCache = [];
            self::$allModulesCache = null;
        }
    }

    /**
     * Get numeric hierarchy level for role key or role ID
     */
    public static function getHierarchyLevel(?string $roleKey = null, ?int $roleId = null): int
    {
        if ($roleKey && isset(self::$hierarchyMap[strtolower($roleKey)])) {
            return self::$hierarchyMap[strtolower($roleKey)];
        }

        if ($roleId) {
            $role = DB::table('sys_roles')->where('pk_role_id', $roleId)->first();
            if ($role && isset($role->hierarchy_level)) {
                return (int)$role->hierarchy_level;
            }
        }

        return 50;
    }

    /**
     * Module alias mapping between route/feature keys and sys_modules.module_key
     */
    protected static array $moduleAliasMap = [
        'imports' => 'xl_imports',
        'xl_imports' => 'xl_imports',
        'accounts' => 'ledger',
        'ledger' => 'ledger',
        'financials' => 'ledger',
        'printables.po' => 'printables_po',
        'printables.ps' => 'printables_slip',
        'printables_po' => 'printables_po',
        'printables_slip' => 'printables_slip',
        'logistics' => 'logistics_mod',
        'logistics_mod' => 'logistics_mod',
        'requisition_lifecycle' => 'requisition_lifecycle',
        'materials' => 'materials',
        'cost_validation' => 'cost_validation',
        'catalog_rules' => 'catalog_rules',
        'items_catalog' => 'items_catalog',
        'order_deletion' => 'order_deletion',
        'planning' => 'planning',
        'drawing' => 'drawing',
        'fabrication' => 'fabrication',
        'heatweld' => 'heatweld',
        'stitching' => 'stitching',
        'inspection' => 'inspection',
        'shipments' => 'shipments',
        'production' => 'production',
        'production.planning' => 'planning',
        'production.drawing' => 'drawing',
        'production.fabrication' => 'fabrication',
        'production.heatweld' => 'heatweld',
        'production.stitching' => 'stitching',
        'production.inspection' => 'inspection',
        'production.shipments' => 'shipments',
        'production.index' => 'production',
        'users' => 'users',
        'stages' => 'stages_manager',
        'stages_manager' => 'stages_manager',
        'module_stages' => 'module_stages',
        'events' => 'events',
        'history' => 'history',
        'settings' => 'settings',
        'dashboard' => 'activity_wall',
        'taskboard' => 'activity_wall',
        'activity_wall' => 'activity_wall',
        'webmail' => 'webmail',
        'update_log' => 'update_log',
    ];

    /**
     * Normalize incoming module or route key to sys_modules.module_key
     */
    public static function normalizeModuleKey(string $key): string
    {
        $k = strtolower(trim($key));
        return self::$moduleAliasMap[$k] ?? $k;
    }

    /**
     * Check if user is Super Admin (Only role ID 1 or super_admin role_key or designated email has full bypass)
     */
    public static function isSuperAdmin(?User $user): bool
    {
        if (!$user) return false;
        if (strtolower($user->email_address ?? '') === 'ishtiaque.meyo@gmail.com') {
            return true;
        }
        if ((int)$user->fk_role_id === 1) return true;
        if ($user->role_key === 'super_admin') return true;
        return false;
    }

    /**
     * Check if user is at least Admin (for UI labels and non-permission helpers)
     */
    public static function isAdmin(?User $user): bool
    {
        if (!$user) return false;
        return self::isSuperAdmin($user) || (int)$user->fk_role_id === 2 || $user->role_key === 'admin' || self::getHierarchyLevel($user->role_key, (int)$user->fk_role_id) >= 90;
    }

    /**
     * Check if user is at least Manager
     */
    public static function isManager(?User $user): bool
    {
        if (!$user) return false;
        return self::isAdmin($user) || self::getHierarchyLevel($user->role_key, (int)$user->fk_role_id) >= 70;
    }

    /**
     * Load all active system modules from database (memoized)
     */
    protected static function getAllActiveModules(): array
    {
        if (self::$allModulesCache === null) {
            self::$allModulesCache = DB::table('sys_modules')
                ->where('is_active', 1)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->keyBy('module_key')
                ->toArray();
        }
        return self::$allModulesCache;
    }

    /**
     * Load and resolve user grants map:
     * - Super Admin: unrestricted access (all true).
     * - All other users: ZERO TRUST DEFAULT (403).
     *   Permissions must be explicitly defined in sys_employee_modules.
     */
    public static function getUserGrantsMap(?User $user): array
    {
        if (!$user) return [];

        $userId = (int)$user->pk_employee_id;
        if (isset(self::$userGrantsCache[$userId])) {
            return self::$userGrantsCache[$userId];
        }

        $isSuper = self::isSuperAdmin($user);
        $modules = self::getAllActiveModules();
        $map = [];

        if ($isSuper) {
            // Super Admin has unrestricted access to all modules and all actions
            foreach ($modules as $mKey => $m) {
                $map[$mKey] = [
                    'module_id' => (int)$m->pk_module_id,
                    'module_key' => $mKey,
                    'module_name' => $m->module_name,
                    'can_view' => true,
                    'can_create' => true,
                    'can_edit' => true,
                    'can_delete' => true,
                    'hide_financials' => false,
                    'assignment_modal_permissions' => self::ALL_MODAL_PERMISSIONS,
                ];
            }
        } else {
            // ZERO TRUST DEFAULT (403): All modules start strictly locked (false)
            foreach ($modules as $mKey => $m) {
                $map[$mKey] = [
                    'module_id' => (int)$m->pk_module_id,
                    'module_key' => $mKey,
                    'module_name' => $m->module_name,
                    'can_view' => false,
                    'can_create' => false,
                    'can_edit' => false,
                    'can_delete' => false,
                    'hide_financials' => (bool)$user->hide_financials,
                    'assignment_modal_permissions' => [],
                ];
            }

            // Query user-specific grants from sys_employee_modules
            $userRows = DB::table('sys_employee_modules')
                ->where('fk_employee_id', $userId)
                ->get()
                ->keyBy('fk_module_id');

            // Map module IDs to module keys
            $idToKey = [];
            foreach ($modules as $k => $m) {
                $idToKey[$m->pk_module_id] = $k;
            }

            foreach ($userRows as $mId => $row) {
                $mKey = $idToKey[$mId] ?? null;
                if ($mKey && isset($map[$mKey])) {
                    $modalPerms = [];
                    if (!empty($row->assignment_modal_permissions)) {
                        $decoded = is_string($row->assignment_modal_permissions)
                            ? json_decode($row->assignment_modal_permissions, true)
                            : $row->assignment_modal_permissions;
                        $modalPerms = is_array($decoded) ? $decoded : [];
                    }

                    $map[$mKey] = [
                        'module_id' => (int)$mId,
                        'module_key' => $mKey,
                        'module_name' => $map[$mKey]['module_name'],
                        'can_view' => (bool)$row->can_view,
                        'can_create' => (bool)$row->can_create,
                        'can_edit' => (bool)$row->can_edit,
                        'can_delete' => (bool)$row->can_delete,
                        'hide_financials' => $row->hide_financials !== null ? (bool)$row->hide_financials : false,
                        'assignment_modal_permissions' => $modalPerms,
                    ];
                }
            }
        }

        self::$userGrantsCache[$userId] = $map;
        return $map;
    }

    /**
     * Check granular permission for a module: view, create, edit, delete.
     * ZERO-TRUST: Returns false unless Super Admin or explicitly granted in sys_employee_modules.
     */
    public static function canUser(?User $user, string $moduleKey, string $action = 'view'): bool
    {
        if (!$user) return false;
        if (self::isSuperAdmin($user)) return true;

        $normalized = self::normalizeModuleKey($moduleKey);
        $grants = self::getUserGrantsMap($user);

        if (!isset($grants[$normalized])) {
            return false; // Zero trust: Unrecognized or ungranted module is strictly 403
        }

        $mod = $grants[$normalized];

        // Without view permission, any action is forbidden
        if (!$mod['can_view']) {
            return false;
        }

        return match (strtolower($action)) {
            'view', 'read' => (bool)$mod['can_view'],
            'create', 'add' => (bool)$mod['can_create'],
            'edit', 'update' => (bool)$mod['can_edit'],
            'delete', 'destroy', 'purge' => (bool)$mod['can_delete'],
            'modify', 'write' => ((bool)$mod['can_create'] || (bool)$mod['can_edit']),
            default => false,
        };
    }

    /**
     * Check if user can access / view a module
     */
    public static function canAccessModule(?User $user, string $moduleKey): bool
    {
        return self::canUser($user, $moduleKey, 'view');
    }

    /**
     * Get computed module permissions dictionary for frontend/Inertia sharing.
     * Strictly based on sys_employee_modules grants with default 403.
     */
    public static function getUserModulePermissions(?User $user): array
    {
        if (!$user) return [];

        $grants = self::getUserGrantsMap($user);
        $permissions = [];

        foreach ($grants as $mKey => $g) {
            $permissions[$mKey] = [
                'can_view' => (bool)$g['can_view'],
                'can_create' => (bool)$g['can_create'],
                'can_edit' => (bool)$g['can_edit'],
                'can_delete' => (bool)$g['can_delete'],
                'hide_financials' => (bool)$g['hide_financials'],
            ];
        }

        // Map canonical aliases so frontend can check route names directly
        foreach (self::$moduleAliasMap as $alias => $target) {
            if (isset($permissions[$target]) && !isset($permissions[$alias])) {
                $permissions[$alias] = $permissions[$target];
            }
        }

        return $permissions;
    }

    /**
     * Check if user can view financials.
     * Strictly module-dependent; defaults to allowed (hide_financials = 0).
     */
    public static function canViewFinancials(?User $user, ?string $moduleKey = null): bool
    {
        if (!$user) return false;
        if (self::isSuperAdmin($user)) return true;

        // Module-specific financial visibility check
        if ($moduleKey) {
            $norm = self::normalizeModuleKey($moduleKey);
            $grants = self::getUserGrantsMap($user);
            if (!isset($grants[$norm]) || !$grants[$norm]['can_view']) {
                return false; // No view access to the module -> no financials
            }
            if (!empty($grants[$norm]['hide_financials'])) {
                return false; // Explicitly hidden for this module
            }
        }

        return true;
    }

    /**
     * Validates whether an employee is authorized to perform an action within a given module.
     */
    public static function canPerformAction(User|int|null $user, ?string $moduleOrAction = null, ?string $actionKey = null): bool
    {
        if (!$user) return false;

        if (is_numeric($user)) {
            $user = User::where('pk_employee_id', (int)$user)->first();
            if (!$user) return false;
        }

        if (self::isSuperAdmin($user)) return true;

        // Stage jumping is strictly protected
        if ($actionKey === 'btn_jump_stage' || $moduleOrAction === 'btn_jump_stage') {
            return self::canJumpStage($user);
        }

        $module = ($actionKey !== null) ? $moduleOrAction : 'activity_wall';
        $action = ($actionKey !== null) ? $actionKey : $moduleOrAction;

        // First check if user can view the module
        if (!self::canAccessModule($user, $module)) {
            return false;
        }

        $modalPerms = self::getAssignmentModalPermissions($user, $module);
        return !empty($modalPerms[$action]);
    }

    /**
     * Check if user is authorized to perform non-sequential stage jumping
     */
    public static function canJumpStage(User|int|null $user): bool
    {
        if (!$user) return false;

        if (is_numeric($user)) {
            $user = User::where('pk_employee_id', (int)$user)->first();
            if (!$user) return false;
        }

        if (self::isSuperAdmin($user)) return true;
        return (bool)$user->can_jump_stage;
    }

    /**
     * Get assignment modal action buttons and sub-components permissions dictionary.
     * Evaluates module-specific grant, user-level, and role-level assignment_modal_permissions.
     *
     * @param User|int|null $user
     * @param string|null $moduleKey
     * @return array<string, bool>
     */
    public static function getAssignmentModalPermissions(User|int|null $user, ?string $moduleKey = null): array
    {
        $allKnown = self::ALL_MODAL_PERMISSIONS;

        if (!$user) {
            return array_fill_keys($allKnown, false);
        }

        if (is_numeric($user)) {
            $user = User::where('pk_employee_id', (int)$user)->first();
            if (!$user) return array_fill_keys($allKnown, false);
        }

        if (self::isSuperAdmin($user)) {
            return array_fill_keys($allKnown, true);
        }

        if ($moduleKey && !self::canAccessModule($user, $moduleKey)) {
            return array_fill_keys($allKnown, false);
        }

        $allowed = null;
        if ($moduleKey) {
            $norm = self::normalizeModuleKey($moduleKey);
            $grants = self::getUserGrantsMap($user);
            if (isset($grants[$norm]['assignment_modal_permissions']) && is_array($grants[$norm]['assignment_modal_permissions'])) {
                $allowed = $grants[$norm]['assignment_modal_permissions'];
            }
        }

        if ($allowed === null && !empty($user->assignment_modal_permissions)) {
            $decoded = is_string($user->assignment_modal_permissions)
                ? json_decode($user->assignment_modal_permissions, true)
                : $user->assignment_modal_permissions;
            if (is_array($decoded)) {
                $allowed = $decoded;
            }
        }

        if ($allowed === null && $user->fk_role_id) {
            $rolePerms = DB::table('sys_roles')->where('pk_role_id', $user->fk_role_id)->value('assignment_modal_permissions');
            if (!empty($rolePerms)) {
                $decoded = is_string($rolePerms) ? json_decode($rolePerms, true) : $rolePerms;
                if (is_array($decoded)) {
                    $allowed = $decoded;
                }
            }
        }

        // If no explicit modal matrix is configured yet, allow all standard keys; otherwise enforce strictly
        $perms = $allowed === null
            ? array_fill_keys($allKnown, true)
            : array_combine($allKnown, array_map(fn($k) => in_array($k, $allowed, true), $allKnown));

        // btn_jump_stage is additionally constrained by can_jump_stage flag
        if (empty($user->can_jump_stage)) {
            $perms['btn_jump_stage'] = false;
        }

        // Financials masking enforcement
        if (!empty($user->hide_financials)) {
            $perms['comp_financial_info'] = false;
            $perms['btn_finance'] = false;
        }

        return $perms;
    }

    /**
     * Get module stages config and assignment scope
     */
    public static function getModuleStageConfig(string $moduleKey, array $defaultStageIds = []): array
    {
        $module = DB::table('sys_modules')->where('module_key', $moduleKey)->first();
        if (!$module) {
            return [
                'stage_ids' => $defaultStageIds,
                'stage_names' => [],
                'assignment_scope' => 'all_orders',
            ];
        }

        $records = DB::table('sys_module_stages')
            ->join('prod_stages', 'prod_stages.pk_stage_id', '=', 'sys_module_stages.fk_stage_id')
            ->where('sys_module_stages.fk_module_id', $module->pk_module_id)
            ->select('prod_stages.pk_stage_id', 'prod_stages.stage_name', 'sys_module_stages.assignment_scope')
            ->get();

        if ($records->isEmpty()) {
            $stageNames = [];
            if (!empty($defaultStageIds)) {
                $stageNames = DB::table('prod_stages')
                    ->whereIn('pk_stage_id', $defaultStageIds)
                    ->pluck('stage_name')
                    ->toArray();
            }
            return [
                'stage_ids' => $defaultStageIds,
                'stage_names' => $stageNames,
                'assignment_scope' => $module->default_stage_scope ?? 'all_orders',
            ];
        }

        $stageIds = $records->pluck('pk_stage_id')->map(fn($id) => (int)$id)->toArray();
        $stageNames = $records->pluck('stage_name')->toArray();
        $scopes = $records->pluck('assignment_scope')->filter()->unique()->toArray();
        $scope = !empty($scopes) ? implode(',', $scopes) : ($module->default_stage_scope ?? 'all_orders');

        return [
            'stage_ids' => $stageIds,
            'stage_names' => $stageNames,
            'assignment_scope' => $scope,
        ];
    }

    /**
     * Apply Stage filtering to an Eloquent or Query Builder query
     */
    public static function applyAbacFilter(Builder|\Illuminate\Database\Query\Builder $query, ?User $user, string $moduleKey, array $defaultStageIds = [], string $stageCol = 'prod_order_state.fk_current_stage_id', string $orderCol = 'ord_orders.pk_order_number')
    {
        $config = self::getModuleStageConfig($moduleKey, $defaultStageIds);
        $stageIds = $config['stage_ids'];

        // Stage restriction
        if (!empty($stageIds)) {
            $query->whereIn($stageCol, $stageIds);
        }

        return $query;
    }
}
