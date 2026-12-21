<?php

namespace App\Services;

use App\Models\OrdOrder;
use App\Models\ProdAssignment;
use App\Models\ProdHistory;
use App\Models\ProdOrderState;
use App\Models\ProdStage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProductionDepartmentService
{
    /**
     * Department configuration mappings (default stage IDs if not in sys_module_stages)
     */
    protected static array $defaultStageMapping = [
        'planning'    => [30],       // Planning Phase
        'drawing'     => [13, 14, 15], // Drawing Section, Graphics Designing, Design Approval
        'fabrication' => [16, 29],   // Stitching, Heat Weld
        'heatweld'    => [29],       // Heat Weld
        'stitching'   => [16],       // Stitching
        'inspection'  => [17],       // Inspection & QC
        'shipments'   => [18, 25, 26], // Dispatched, Shipped, Delivered
        'production'  => [22, 23, 24], // Reconciliation, Materialized, Reconcile Dispute
    ];

    /**
     * Get department module metadata and stage configuration
     */
    public function getDepartmentConfig(string $deptKey): array
    {
        $defaultStages = self::$defaultStageMapping[$deptKey] ?? [];
        $modConfig = AuthorizationService::getModuleStageConfig($deptKey, $defaultStages);

        $moduleInfo = DB::table('sys_modules')->where('module_key', $deptKey)->first();

        // Department visual styling
        $deptInfo = null;
        if ($moduleInfo && $moduleInfo->module_group) {
            $deptInfo = DB::table('sys_departments')
                ->where('department_name', 'like', "%{$moduleInfo->module_group}%")
                ->first();
        }

        return [
            'key' => $deptKey,
            'name' => $moduleInfo->module_name ?? ucwords(str_replace('_', ' ', $deptKey)),
            'icon' => $moduleInfo->icon_class ?? 'fa-solid fa-industry',
            'group' => $moduleInfo->module_group ?? 'Production',
            'color' => $deptInfo?->color_code ?: '#6366f1',
            'stage_ids' => $modConfig['stage_ids'],
            'stage_names' => $modConfig['stage_names'],
            'assignment_scope' => $modConfig['assignment_scope'],
        ];
    }

    /**
     * Get KPI telemetry for the department
     */
    public function getTelemetry(string $deptKey, ?User $user): array
    {
        $deptConfig = $this->getDepartmentConfig($deptKey);
        $stageIds = $deptConfig['stage_ids'];

        $baseQuery = DB::table('ord_orders')
            ->leftJoin('prod_order_state', 'prod_order_state.pk_order_number', '=', 'ord_orders.pk_order_number');

        if (!empty($stageIds)) {
            $baseQuery->whereIn('prod_order_state.fk_current_stage_id', $stageIds);
        }

        // Apply ABAC
        AuthorizationService::applyAbacFilter($baseQuery, $user, $deptKey, $stageIds);

        $totalActive = (clone $baseQuery)->count();

        $rushCount = (clone $baseQuery)
            ->where(function ($q) {
                $q->where('ord_orders.shipping_priority', 'Rush')
                  ->orWhere('ord_orders.shipping_priority', 'Urgent');
            })
            ->count();

        $assignedToMeCount = 0;
        if ($user) {
            $assignedToMeCount = (clone $baseQuery)
                ->whereExists(function ($q) use ($user) {
                    $q->select(DB::raw(1))
                        ->from('prod_assignments')
                        ->whereColumn('prod_assignments.fk_order_number', 'ord_orders.pk_order_number')
                        ->where('prod_assignments.fk_employee_id', $user->pk_employee_id)
                        ->where('prod_assignments.fk_status_id', '!=', 4);
                })
                ->count();
        }

        $overdueCount = (clone $baseQuery)
            ->whereNotNull('ord_orders.due_date')
            ->where('ord_orders.due_date', '<', now()->toDateString())
            ->count();

        return [
            'total_active' => $totalActive,
            'rush_count' => $rushCount,
            'assigned_to_me' => $assignedToMeCount,
            'overdue_count' => $overdueCount,
        ];
    }

    /**
     * Get orders for the department
     */
    public function getOrders(string $deptKey, ?User $user, ?string $search = null, ?string $kpiFilter = null, int $limit = 50): array
    {
        $deptConfig = $this->getDepartmentConfig($deptKey);
        $stageIds = $deptConfig['stage_ids'];

        $query = DB::table('ord_orders')
            ->leftJoin('prod_order_state', 'prod_order_state.pk_order_number', '=', 'ord_orders.pk_order_number')
            ->leftJoin('prod_stages', 'prod_stages.pk_stage_id', '=', 'prod_order_state.fk_current_stage_id')
            ->select(
                'ord_orders.pk_order_number',
                'ord_orders.customer_name',
                'ord_orders.vendor_name',
                'ord_orders.order_date',
                'ord_orders.due_date',
                'ord_orders.shipping_priority',
                'ord_orders.order_status',
                'ord_orders.order_notes',
                'prod_stages.pk_stage_id as stage_id',
                'prod_stages.stage_name',
                'prod_stages.color_code as stage_color',
                'prod_stages.icon_class as stage_icon',
                'prod_order_state.updated_at as stage_entered_at'
            );

        if (!empty($stageIds)) {
            $query->whereIn('prod_order_state.fk_current_stage_id', $stageIds);
        }

        // Apply ABAC
        AuthorizationService::applyAbacFilter($query, $user, $deptKey, $stageIds);

        // Filters
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('ord_orders.pk_order_number', 'like', "%{$search}%")
                  ->orWhere('ord_orders.customer_name', 'like', "%{$search}%")
                  ->orWhere('ord_orders.vendor_name', 'like', "%{$search}%");
            });
        }

        if ($kpiFilter === 'rush') {
            $query->whereIn('ord_orders.shipping_priority', ['Rush', 'Urgent']);
        } elseif ($kpiFilter === 'assigned_to_me' && $user) {
            $query->whereExists(function ($q) use ($user) {
                $q->select(DB::raw(1))
                    ->from('prod_assignments')
                    ->whereColumn('prod_assignments.fk_order_number', 'ord_orders.pk_order_number')
                    ->where('prod_assignments.fk_employee_id', $user->pk_employee_id)
                    ->where('prod_assignments.fk_status_id', '!=', 4);
            });
        } elseif ($kpiFilter === 'overdue') {
            $query->whereNotNull('ord_orders.due_date')->where('ord_orders.due_date', '<', now()->toDateString());
        }

        $orders = $query->orderBy('ord_orders.order_date', 'desc')
            ->limit($limit)
            ->get();

        return $orders->map(function ($o) {
            $itemsCount = DB::table('ord_items')->where('fk_order_number', $o->pk_order_number)->count();
            
            // Get assignees
            $assignees = DB::table('prod_assignments')
                ->join('sys_employees', 'sys_employees.pk_employee_id', '=', 'prod_assignments.fk_employee_id')
                ->where('prod_assignments.fk_order_number', $o->pk_order_number)
                ->where('prod_assignments.fk_status_id', '!=', 4)
                ->select('sys_employees.pk_employee_id', 'sys_employees.full_name', 'sys_employees.profile_image')
                ->get()
                ->toArray();

            return [
                'order_number' => $o->pk_order_number,
                'customer_name' => $o->customer_name ?: 'Custom Customer',
                'vendor_name' => $o->vendor_name ?: 'Direct',
                'order_date' => $o->order_date ? date('Y-m-d', strtotime($o->order_date)) : null,
                'due_date' => $o->due_date ? date('Y-m-d', strtotime($o->due_date)) : null,
                'is_overdue' => $o->due_date && strtotime($o->due_date) < time(),
                'shipping_priority' => $o->shipping_priority ?: 'Standard',
                'stage_id' => (int)($o->stage_id ?? 0),
                'stage_name' => $o->stage_name ?: 'Active',
                'stage_color' => $o->stage_color ?: '#64748b',
                'stage_icon' => $o->stage_icon ?: 'fa-circle',
                'items_count' => (int)$itemsCount,
                'notes' => $o->order_notes ?: '',
                'assignees' => $assignees,
            ];
        })->toArray();
    }

    /**
     * Advance / Transition order stage
     */
    public function transitionStage(string $orderNumber, int $targetStageId, ?string $notes, ?User $user): bool
    {
        return DB::transaction(function () use ($orderNumber, $targetStageId, $notes, $user) {
            $stage = ProdStage::find($targetStageId);
            if (!$stage) return false;

            DB::table('prod_order_state')->updateOrInsert(
                ['pk_order_number' => $orderNumber],
                [
                    'fk_current_stage_id' => $targetStageId,
                    'updated_at' => now(),
                ]
            );

            // Auto-assign default stage assignees alongside existing ones
            $defaultEmpIds = $stage->getDefaultAssigneeIds();
            foreach ($defaultEmpIds as $defEmpId) {
                $alreadyAssigned = DB::table('prod_assignments')
                    ->where('fk_order_number', $orderNumber)
                    ->where('fk_employee_id', $defEmpId)
                    ->where('fk_status_id', '!=', 4)
                    ->exists();

                if (!$alreadyAssigned) {
                    DB::table('prod_assignments')->insert([
                        'fk_order_number' => $orderNumber,
                        'fk_employee_id' => $defEmpId,
                        'fk_stage_id' => $targetStageId,
                        'fk_assigned_by_employee_id' => $user?->pk_employee_id ?? 1,
                        'fk_status_id' => 1,
                        'assigned_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // Audit history
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 1, // STAGE_CHANGE
                'fk_stage_id' => $targetStageId,
                'fk_changed_by_employee_id' => $user?->pk_employee_id ?? 1,
                'description' => $notes ?: "Order transitioned to stage: {$stage->stage_name}",
                'changed_at' => now(),
            ]);

            return true;
        });
    }

    /**
     * Update order assignments
     */
    public function updateAssignments(string $orderNumber, array $employeeIds, ?User $user): bool
    {
        return DB::transaction(function () use ($orderNumber, $employeeIds, $user) {
            $state = DB::table('prod_order_state')->where('pk_order_number', $orderNumber)->first();
            $stageId = $state?->fk_current_stage_id ?? 1;

            // Remove existing assignments
            DB::table('prod_assignments')->where('fk_order_number', $orderNumber)->delete();

            foreach ($employeeIds as $empId) {
                DB::table('prod_assignments')->insert([
                    'fk_order_number' => $orderNumber,
                    'fk_employee_id' => $empId,
                    'fk_stage_id' => $stageId,
                    'fk_status_id' => 1, // active
                    'fk_assigned_by_employee_id' => $user?->pk_employee_id ?? 1,
                    'assigned_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 2, // ASSIGN
                'fk_changed_by_employee_id' => $user?->pk_employee_id ?? 1,
                'description' => 'Updated staff assignments. Assigned ' . count($employeeIds) . ' employee(s).',
                'changed_at' => now(),
            ]);

            return true;
        });
    }

    /**
     * Get available employees for assignments
     */
    public function getAssignableEmployees(): array
    {
        return DB::table('sys_employees')
            ->join('sys_roles', 'sys_roles.pk_role_id', '=', 'sys_employees.fk_role_id')
            ->leftJoin('sys_departments', 'sys_departments.pk_department_id', '=', 'sys_employees.fk_department_id')
            ->where('sys_employees.is_active', 1)
            ->select(
                'sys_employees.pk_employee_id as id',
                'sys_employees.full_name as name',
                'sys_roles.role_name',
                'sys_departments.department_name'
            )
            ->orderBy('sys_employees.full_name', 'asc')
            ->get()
            ->toArray();
    }
}
