<?php

namespace App\Services;

use App\Models\OrdOrder;
use App\Models\ProdAssignment;
use App\Models\ProdHistory;
use App\Models\ProdOrderState;
use App\Models\ProdStage;
use App\Models\SysDepartment;
use App\Models\User;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TaskboardService
{
    /**
     * Get aggregate statistics, distributions, and department breakdowns.
     */
    public function getStats(User $user, string $view = 'department', ?int $departmentId = null): array
    {
        $userDeptId = $user->fk_department_id;
        $isSuperAdmin = $user->isSuperAdmin() || $user->isAdmin();

        // Base query for orders
        $query = DB::table('ord_orders as o')
            ->join('prod_order_state as pos', 'o.pk_order_number', '=', 'pos.pk_order_number')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->where('o.is_deleted', 0)
            ->whereNotNull('o.order_date');

        if ($view === 'personal') {
            $query->whereExists(function ($q) use ($user) {
                $q->select(DB::raw(1))
                    ->from('prod_assignments as pa')
                    ->whereColumn('pa.fk_order_number', 'o.pk_order_number')
                    ->where('pa.fk_employee_id', $user->pk_employee_id)
                    ->where('pa.fk_status_id', '!=', 4);
            });
        } elseif ($departmentId) {
            $query->where(function ($q) use ($departmentId) {
                $q->where('ps.fk_department_id', $departmentId)
                    ->orWhereJsonContains('ps.department_ids', $departmentId);
            });
        } elseif (!$isSuperAdmin && $userDeptId) {
            $query->where(function ($q) use ($user, $userDeptId) {
                $q->where('ps.fk_department_id', $userDeptId)
                    ->orWhereJsonContains('ps.department_ids', $userDeptId)
                    ->orWhereExists(function ($sq) use ($user) {
                        $sq->select(DB::raw(1))
                            ->from('prod_assignments as pa')
                            ->whereColumn('pa.fk_order_number', 'o.pk_order_number')
                            ->where('pa.fk_employee_id', $user->pk_employee_id)
                            ->where('pa.fk_status_id', '!=', 4);
                    });
            });
        }

        $allOrders = (clone $query)->select(
            'o.pk_order_number',
            'o.order_status',
            'o.is_revised',
            'o.revision_of',
            'o.is_active',
            'o.due_date',
            'o.shipping_priority',
            'ps.stage_name',
            'ps.pk_stage_id',
            'ps.color_code',
            'ps.icon_class'
        )->get();

        $today = now()->format('Y-m-d');

        $totalAssigned = $allOrders->count();
        $activeOrders = $allOrders->where('is_active', 1)->filter(function ($o) {
            return !in_array($o->order_status, ['Shipped', 'Delivered', 'Cancelled']);
        })->count();

        $completedOrders = $allOrders->where('is_active', 1)->filter(function ($o) {
            return in_array($o->order_status, ['Shipped', 'Delivered']);
        })->count();

        $cancelledOrders = $allOrders->filter(function ($o) {
            return $o->is_active == 0 || $o->order_status === 'Cancelled';
        })->count();

        $overdueOrders = $allOrders->where('is_active', 1)->filter(function ($o) use ($today) {
            return !in_array($o->order_status, ['Shipped', 'Delivered', 'Cancelled'])
                && $o->due_date && $o->due_date < $today;
        })->count();

        $rushOrders = $allOrders->where('is_active', 1)->filter(function ($o) {
            return !in_array($o->order_status, ['Shipped', 'Delivered', 'Cancelled'])
                && $o->shipping_priority === 'Rush Order';
        })->count();

        // Stage breakdown
        $stageDistribution = $allOrders->where('is_active', 1)->groupBy('stage_name')->map(function ($group) {
            $first = $group->first();
            return [
                'stage_name' => $first->stage_name ?: 'Unknown',
                'color_code' => $first->color_code ?: '#64748b',
                'icon_class' => $first->icon_class ?: 'fa-circle',
                'count' => $group->count(),
            ];
        })->values()->toArray();

        // Department-wise KPIs
        $departmentKPIs = [];
        $departments = SysDepartment::where('is_active', 1)->orderBy('department_name')->get();

        foreach ($departments as $dept) {
            $deptOrders = DB::table('ord_orders as o')
                ->join('prod_order_state as pos', 'o.pk_order_number', '=', 'pos.pk_order_number')
                ->join('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
                ->where('o.is_deleted', 0)
                ->where(function ($q) use ($dept) {
                    $q->where('ps.fk_department_id', $dept->pk_department_id)
                        ->orWhereJsonContains('ps.department_ids', $dept->pk_department_id);
                })
                ->select('o.order_status', 'o.is_active', 'o.due_date')
                ->get();

            $departmentKPIs[] = [
                'id' => $dept->pk_department_id,
                'name' => $dept->department_name,
                'color_code' => $dept->color_code ?: '#6366f1',
                'total_assigned' => $deptOrders->count(),
                'active_orders' => $deptOrders->where('is_active', 1)->filter(fn($o) => !in_array($o->order_status, ['Shipped', 'Delivered', 'Cancelled']))->count(),
                'completed_orders' => $deptOrders->where('is_active', 1)->filter(fn($o) => in_array($o->order_status, ['Shipped', 'Delivered']))->count(),
                'overdue_orders' => $deptOrders->where('is_active', 1)->filter(fn($o) => !in_array($o->order_status, ['Shipped', 'Delivered', 'Cancelled']) && $o->due_date && $o->due_date < $today)->count(),
            ];
        }

        // Upcoming due dates (next 7 days)
        $upcomingDue = DB::table('ord_orders as o')
            ->join('prod_order_state as pos', 'o.pk_order_number', '=', 'pos.pk_order_number')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->where('o.is_deleted', 0)
            ->where('o.is_active', 1)
            ->whereNotIn('o.order_status', ['Shipped', 'Delivered', 'Cancelled'])
            ->whereNotNull('o.due_date')
            ->orderBy('o.due_date', 'asc')
            ->limit(8)
            ->select('o.pk_order_number', 'o.customer_name', 'o.due_date', 'o.shipping_priority', 'ps.stage_name', 'ps.color_code')
            ->get();

        // Recent activity feed
        $recentActivity = DB::table('prod_history as h')
            ->leftJoin('prod_stages as ps', 'h.fk_stage_id', '=', 'ps.pk_stage_id')
            ->leftJoin('sys_employees as e', 'h.fk_changed_by_employee_id', '=', 'e.pk_employee_id')
            ->orderBy('h.changed_at', 'desc')
            ->limit(10)
            ->select(
                'h.pk_history_id',
                'h.fk_order_number as order_number',
                'h.description',
                'h.changed_at',
                'ps.stage_name',
                'ps.color_code as stage_color',
                'e.full_name as user_name',
                'e.profile_image as user_image'
            )
            ->get();

        // Team members for filter snapshot
        $teamMembers = User::where('is_active', 1)
            ->with(['department', 'role'])
            ->get()
            ->map(function ($u) {
                return [
                    'id' => $u->pk_employee_id,
                    'name' => $u->full_name,
                    'email' => $u->email_address ?? '',
                    'role_name' => $u->role?->role_name ?? 'Staff',
                    'department_id' => $u->fk_department_id,
                    'department' => $u->department?->department_name ?? 'Unassigned',
                    'department_color' => $u->department?->color_code ?: '#6366f1',
                    'profile_image' => $u->profile_image ? '/' . ltrim($u->profile_image, '/') : null,
                    'active_tasks_count' => DB::table('prod_assignments')
                        ->where('fk_employee_id', $u->pk_employee_id)
                        ->where('fk_status_id', '!=', 4)
                        ->count(),
                ];
            });

        return [
            'stats' => [
                'totalAssigned' => $totalAssigned,
                'activeOrders' => $activeOrders,
                'completedOrders' => $completedOrders,
                'cancelledOrders' => $cancelledOrders,
                'overdueOrders' => $overdueOrders,
                'rushOrders' => $rushOrders,
            ],
            'stageDistribution' => $stageDistribution,
            'departmentKPIs' => $departmentKPIs,
            'upcomingDue' => $upcomingDue,
            'recentActivity' => $recentActivity,
            'teamMembers' => $teamMembers,
        ];
    }

    /**
     * Fetch orders list with assignees, stage data, item counts, formatted dates.
     */
    public function getOrders(User $user, array $filters = []): array
    {
        $userDeptId = $user->fk_department_id;
        $isSuperAdmin = $user->isSuperAdmin() || $user->isAdmin();
        $view = $filters['view'] ?? 'department';
        $status = $filters['status'] ?? 'all';
        $search = trim($filters['search'] ?? '');
        $stageId = !empty($filters['stage_id']) ? (int)$filters['stage_id'] : null;
        $targetEmployeeId = !empty($filters['employee_id']) ? (int)$filters['employee_id'] : null;
        $targetDeptId = !empty($filters['department_id']) ? (int)$filters['department_id'] : null;

        $query = DB::table('ord_orders as o')
            ->join('prod_order_state as pos', 'o.pk_order_number', '=', 'pos.pk_order_number')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->where('o.is_deleted', 0)
            ->whereNotNull('o.order_date');

        // View filtering
        if ($view === 'personal') {
            $query->whereExists(function ($q) use ($user) {
                $q->select(DB::raw(1))
                    ->from('prod_assignments as pa')
                    ->whereColumn('pa.fk_order_number', 'o.pk_order_number')
                    ->where('pa.fk_employee_id', $user->pk_employee_id)
                    ->where('pa.fk_status_id', '!=', 4);
            });
        } elseif ($targetEmployeeId) {
            $query->whereExists(function ($q) use ($targetEmployeeId) {
                $q->select(DB::raw(1))
                    ->from('prod_assignments as pa')
                    ->whereColumn('pa.fk_order_number', 'o.pk_order_number')
                    ->where('pa.fk_employee_id', $targetEmployeeId)
                    ->where('pa.fk_status_id', '!=', 4);
            });
        } elseif ($targetDeptId) {
            $query->where(function ($q) use ($targetDeptId) {
                $q->where('ps.fk_department_id', $targetDeptId)
                    ->orWhereJsonContains('ps.department_ids', $targetDeptId);
            });
        } elseif (!$isSuperAdmin && $userDeptId) {
            $query->where(function ($q) use ($user, $userDeptId) {
                $q->where('ps.fk_department_id', $userDeptId)
                    ->orWhereJsonContains('ps.department_ids', $userDeptId)
                    ->orWhereExists(function ($sq) use ($user) {
                        $sq->select(DB::raw(1))
                            ->from('prod_assignments as pa')
                            ->whereColumn('pa.fk_order_number', 'o.pk_order_number')
                            ->where('pa.fk_employee_id', $user->pk_employee_id)
                            ->where('pa.fk_status_id', '!=', 4);
                    });
            });
        }

        // Status filtering
        if ($status === 'active') {
            $query->where('o.is_active', 1)->whereNotIn('o.order_status', ['Shipped', 'Delivered', 'Cancelled']);
        } elseif ($status === 'completed') {
            $query->where('o.is_active', 1)->whereIn('o.order_status', ['Shipped', 'Delivered']);
        } elseif ($status === 'cancelled') {
            $query->where(function ($q) {
                $q->where('o.is_active', 0)->orWhere('o.order_status', 'Cancelled');
            });
        } elseif ($status === 'overdue') {
            $query->where('o.is_active', 1)
                ->whereNotIn('o.order_status', ['Shipped', 'Delivered', 'Cancelled'])
                ->where('o.due_date', '<', now()->format('Y-m-d'));
        } elseif ($status === 'rush') {
            $query->where('o.is_active', 1)
                ->whereNotIn('o.order_status', ['Shipped', 'Delivered', 'Cancelled'])
                ->where('o.shipping_priority', 'Rush Order');
        }

        // Specific stage
        if ($stageId) {
            $query->where('pos.fk_current_stage_id', $stageId);
        }

        // Search
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('o.pk_order_number', 'like', "%{$search}%")
                    ->orWhere('o.customer_name', 'like', "%{$search}%")
                    ->orWhere('o.vendor_name', 'like', "%{$search}%")
                    ->orWhereExists(function ($sq) use ($search) {
                        $sq->select(DB::raw(1))
                            ->from('ord_items as oi')
                            ->whereColumn('oi.fk_order_number', 'o.pk_order_number')
                            ->where(function ($ssq) use ($search) {
                                $ssq->where('oi.sku', 'like', "%{$search}%")
                                    ->orWhere('oi.product_name', 'like', "%{$search}%");
                            });
                    });
            });
        }

        $orders = $query->select(
            'o.pk_order_number',
            'o.customer_name',
            'o.customer_email',
            'o.order_date',
            'o.due_date',
            'o.shipping_priority',
            'o.order_status',
            'o.is_revised',
            'o.revision_of',
            'o.is_active',
            'o.tracking_number',
            'o.carrier',
            'o.fulfillment_status',
            'pos.fk_current_stage_id as current_stage_id',
            'pos.updated_at as stage_updated_at',
            'ps.stage_name as current_stage',
            'ps.color_code as current_stage_color',
            'ps.icon_class as current_stage_icon',
            'ps.stage_order',
            'ps.timeline_group',
            DB::raw('(SELECT COUNT(*) FROM ord_items WHERE fk_order_number = o.pk_order_number) as items_count'),
            DB::raw('(SELECT COUNT(*) FROM ord_images WHERE fk_order_number = o.pk_order_number) as images_count'),
            DB::raw('(SELECT COALESCE(SUM(total_cost), 0) FROM ord_items WHERE fk_order_number = o.pk_order_number) as total_amount')
        )
            ->orderBy('o.due_date', 'asc')
            ->orderBy('o.created_at', 'desc')
            ->get();

        if ($orders->isEmpty()) {
            return [];
        }

        $orderNumbers = $orders->pluck('pk_order_number')->toArray();

        // Batch fetch active assignments for these orders
        $assignments = DB::table('prod_assignments as pa')
            ->join('sys_employees as e', 'pa.fk_employee_id', '=', 'e.pk_employee_id')
            ->leftJoin('sys_departments as d', 'e.fk_department_id', '=', 'd.pk_department_id')
            ->whereIn('pa.fk_order_number', $orderNumbers)
            ->where('pa.fk_status_id', '!=', 4)
            ->select(
                'pa.fk_order_number',
                'pa.pk_assignment_id',
                'e.pk_employee_id as employee_id',
                'e.full_name',
                'e.profile_image',
                'd.department_name'
            )
            ->get()
            ->groupBy('fk_order_number');

        $today = now()->format('Y-m-d');
        $hideFin = !(
            AuthorizationService::canViewFinancials($user, 'activity_wall')
            || AuthorizationService::canViewFinancials($user, 'cost_validation')
            || AuthorizationService::canViewFinancials($user, 'materials')
        );

        return $orders->map(function ($order) use ($assignments, $today, $hideFin) {
            $isOverdue = (bool)($order->is_active
                && !in_array($order->order_status, ['Shipped', 'Delivered', 'Cancelled'])
                && $order->due_date && $order->due_date < $today);

            $orderAssignees = ($assignments[$order->pk_order_number] ?? collect())->unique('employee_id')->map(function ($a) {
                return [
                    'employee_id' => $a->employee_id,
                    'full_name' => $a->full_name,
                    'profile_image' => $a->profile_image ? '/' . ltrim($a->profile_image, '/') : null,
                    'department_name' => $a->department_name ?: 'General',
                ];
            })->values()->toArray();

            return [
                'order_number' => $order->pk_order_number,
                'customer_name' => $order->customer_name ?: 'Valued Customer',
                'customer_email' => $order->customer_email,
                'order_date' => $order->order_date,
                'due_date' => $order->due_date,
                'is_overdue' => $isOverdue,
                'shipping_priority' => $order->shipping_priority ?: 'Standard',
                'is_rush' => $order->shipping_priority === 'Rush Order',
                'order_status' => $order->order_status,
                'is_revised' => (bool)($order->is_revised ?? false),
                'revision_of' => $order->revision_of ?? null,
                'is_active' => (bool)$order->is_active,
                'fulfillment_status' => $order->fulfillment_status ?: 'Pending',
                'tracking_number' => $order->tracking_number,
                'carrier' => $order->carrier,
                'stage_id' => (int)$order->current_stage_id,
                'stage_name' => $order->current_stage ?: 'New Order',
                'stage_color' => $order->current_stage_color ?: '#64748b',
                'stage_icon' => $order->current_stage_icon ?: 'fa-circle',
                'stage_order' => (int)$order->stage_order,
                'timeline_group' => $order->timeline_group ?: 'Recent Order',
                'items_count' => (int)$order->items_count,
                'images_count' => (int)$order->images_count,
                'total_amount' => $hideFin ? null : (float)$order->total_amount,
                'assignees' => $orderAssignees,
            ];
        })->toArray();
    }

    /**
     * Get detailed order package for the comprehensive interactive modal.
     */
    public function getOrderDetails(string $orderNumber, User $user): array
    {
        $order = OrdOrder::with(['items', 'billingDetails', 'images'])->where('pk_order_number', $orderNumber)->firstOrFail();
        $state = ProdOrderState::with('stage')->where('pk_order_number', $orderNumber)->first();
        $currentStageId = (int)($state?->fk_current_stage_id ?: 10);

        // Stages list
        $stages = ProdStage::where('is_active', 1)->orderBy('stage_order', 'asc')->get();

        // Completed stages for this order
        $completedStageIds = DB::table('prod_order_completed_stages')
            ->where('fk_order_number', $orderNumber)
            ->pluck('fk_stage_id')
            ->map(fn($id) => (int)$id)
            ->toArray();

        // Active assignees
        $assignments = DB::table('prod_assignments as pa')
            ->join('sys_employees as e', 'pa.fk_employee_id', '=', 'e.pk_employee_id')
            ->leftJoin('sys_departments as d', 'e.fk_department_id', '=', 'd.pk_department_id')
            ->where('pa.fk_order_number', $orderNumber)
            ->where('pa.fk_status_id', '!=', 4)
            ->select(
                'pa.pk_assignment_id',
                'pa.fk_employee_id as employee_id',
                'e.full_name',
                'e.profile_image',
                'd.department_name',
                'pa.assigned_at',
                'pa.notes'
            )
            ->get();

        // All employees for assignment dropdown
        $allEmployees = User::where('is_active', 1)
            ->with('department')
            ->orderBy('full_name')
            ->get()
            ->map(fn($e) => [
                'employee_id' => $e->pk_employee_id,
                'full_name' => $e->full_name,
                'profile_image' => $e->profile_image ? '/' . ltrim($e->profile_image, '/') : null,
                'department_id' => $e->fk_department_id,
                'department_name' => $e->department?->department_name ?: 'General',
            ]);

        // History logs
        $history = DB::table('prod_history as h')
            ->leftJoin('prod_stages as ps', 'h.fk_stage_id', '=', 'ps.pk_stage_id')
            ->leftJoin('sys_employees as e', 'h.fk_changed_by_employee_id', '=', 'e.pk_employee_id')
            ->where('h.fk_order_number', $orderNumber)
            ->orderBy('h.changed_at', 'desc')
            ->select(
                'h.pk_history_id',
                'h.description',
                'h.changed_at',
                'h.attachments',
                'ps.stage_name',
                'ps.color_code as stage_color',
                'ps.icon_class as stage_icon',
                'e.full_name as changed_by_name',
                'e.profile_image as changed_by_image'
            )
            ->get()
            ->map(function ($h) {
                $att = [];
                $parentId = null;
                $replyTo = null;
                $transcript = null;
                if (!empty($h->attachments)) {
                    $dec = json_decode($h->attachments, true);
                    $att = $dec['attachments'] ?? [];
                    $parentId = $dec['parent_id'] ?? null;
                    $replyTo = $dec['reply_to'] ?? null;
                    $transcript = $dec['transcript'] ?? null;
                }
                return [
                    'id' => $h->pk_history_id,
                    'description' => $h->description,
                    'changed_at' => $h->changed_at,
                    'stage_name' => $h->stage_name ?: 'System',
                    'stage_color' => $h->stage_color ?: '#64748b',
                    'stage_icon' => $h->stage_icon ?: 'fa-circle',
                    'changed_by_name' => $h->changed_by_name ?: 'System Robot',
                    'changed_by_image' => $h->changed_by_image ? '/' . ltrim($h->changed_by_image, '/') : null,
                    'attachments' => $att,
                    'parent_id' => $parentId,
                    'reply_to' => $replyTo,
                    'transcript' => $transcript,
                ];
            });

        // Fetch reference catalog materials
        $referenceMaterials = DB::table('ref_materials')
            ->where('is_active', 1)
            ->select('pk_material_id', 'material_label', 'material_description', 'sku', 'item_type', 'uom', 'buying_cost_pkr', 'unit_cost_pkr', 'unit_cost', 'current_store_balance')
            ->orderBy('material_label', 'asc')
            ->get()
            ->map(function ($m) {
                $raw = (float)$m->unit_cost;
                $usd = $raw > 0 
                    ? ($raw < 0.1 ? round($raw * 144, 2) : $raw)
                    : ((float)$m->unit_cost_pkr > 0 
                        ? ((float)$m->unit_cost_pkr < 10 ? round(((float)$m->unit_cost_pkr / 289.8) * 144, 2) : round((float)$m->unit_cost_pkr / 289.8, 2))
                        : 1.20);
                $m->unit_cost = $usd;
                return $m;
            });

        $catalogItems = DB::table('cat_items_catalog')
            ->where('is_active', 1)
            ->select('pk_catalog_item_id as id', 'material_label', 'material_description', 'item_name', 'sku', 'unit_cost_pkr', 'unit_cost', 'uom')
            ->get();

        $savedItemCostings = DB::table('ord_costing_itemized')
            ->where('fk_order_number', $orderNumber)
            ->get()
            ->keyBy('item_index');

        $referenceAccessories = DB::table('ref_materials')
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->where('item_type', 'accessory')
                  ->orWhere('sku', 'like', 'ACC-%')
                  ->orWhere('sku', 'like', 'QTY-%');
            })
            ->select('pk_material_id as id', 'material_label', 'material_description', 'sku', 'unit_cost_pkr', 'buying_cost_pkr', 'unit_cost', 'uom', 'current_store_balance')
            ->orderBy('material_label', 'asc')
            ->get();

        if ($referenceAccessories->isEmpty()) {
            $referenceAccessories = DB::table('cat_items_catalog')
                ->where('is_active', 1)
                ->where(function ($q) {
                    $q->where('sku', 'like', 'ACC-%')
                      ->orWhere('sku', 'like', 'QTY-%');
                })
                ->select('pk_catalog_item_id as id', 'material_label', 'material_description', 'sku', 'unit_cost_pkr', 'unit_cost', 'uom')
                ->orderBy('material_label', 'asc')
                ->get();
        }

        $referenceAccessories = $referenceAccessories->map(function ($a) {
            $raw = (float)$a->unit_cost;
            $usd = $raw > 0 
                ? $raw 
                : ((float)($a->unit_cost_pkr ?? 0) > 0 
                    ? round((float)$a->unit_cost_pkr / 289.8, 2) 
                    : ((float)($a->buying_cost_pkr ?? 0) > 0 
                        ? round((float)$a->buying_cost_pkr / 289.8, 2) 
                        : 1.99));
            $a->unit_cost = $usd;
            return $a;
        });

        // Fetch standard shipping cost from materials library (ref_materials)
        $shipMat = DB::table('ref_materials')
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->where('sku', 'like', 'SHP%')
                  ->orWhere('material_label', 'like', '%Ship%');
            })
            ->first();
        $libraryShippingCost = $shipMat ? (float)$shipMat->unit_cost : 25.00;

        // Fetch saved order costs (shipping, labor, packaging, etc.)
        $savedOrderCosts = DB::table('ord_order_costs')
            ->where('fk_order_number', $orderNumber)
            ->get()
            ->map(fn($c) => [
                'id' => $c->pk_order_cost_id,
                'category' => $c->cost_category,
                'name' => $c->cost_name,
                'amount' => (float)$c->cost_amount,
                'is_finalized' => (bool)$c->is_finalized,
                'notes' => $c->notes,
            ])
            ->toArray();

        if (empty($savedOrderCosts)) {
            $savedOrderCosts = [];
            // Dynamically load shipping from order billing details if present, or fallback to library shipping
            $hasShipping = false;
            if ($order->billingDetails) {
                foreach ($order->billingDetails as $b) {
                    if (strcasecmp($b->billing_type, 'Shipping') === 0 && (float)$b->billing_value > 0) {
                        $savedOrderCosts[] = [
                            'category' => 'shipping',
                            'name' => 'Shipping & Freight',
                            'amount' => (float)$b->billing_value,
                            'notes' => 'Imported from Order Billing',
                        ];
                        $hasShipping = true;
                        break;
                    }
                }
            }
            if (!$hasShipping) {
                $savedOrderCosts[] = [
                    'category' => 'shipping',
                    'name' => 'Shipping & Freight',
                    'amount' => $libraryShippingCost,
                    'notes' => 'Materials Library Standard Shipping',
                ];
            }
        }

        $isCostingSaved = DB::table('ord_costing_itemized')->where('fk_order_number', $orderNumber)->exists()
            || DB::table('ord_costing_additional')->where('fk_order_number', $orderNumber)->exists();

        $isBomFinalized = DB::table('ord_order_costs')
            ->where('fk_order_number', $orderNumber)
            ->where('is_finalized', 1)
            ->exists()
            || DB::table('ord_costing_additional')
            ->where('fk_order_number', $orderNumber)
            ->where('is_finalized', 1)
            ->exists()
            || DB::table('ord_costing_itemized')
            ->where('fk_order_number', $orderNumber)
            ->whereNotNull('finalized_at')
            ->exists();

        // Fetch saved fabrication, stitching, and heat weld costs
        $savedFabCosts = DB::table('ord_fabrication_cost')
            ->where('fk_order_number', $orderNumber)
            ->get();

        // Collect all images across all items for lightbox preview
        $allOrderImages = [];
        $globalImageIdx = 0;

        $hideFin = !(
            AuthorizationService::canViewFinancials($user, 'activity_wall')
            || AuthorizationService::canViewFinancials($user, 'cost_validation')
            || AuthorizationService::canViewFinancials($user, 'materials')
        );

        // Items with attributes, dimensions, images, and saved production costs
        $items = $order->items->map(function ($item, $itemIdx) use ($orderNumber, $savedFabCosts, $catalogItems, $referenceMaterials, $savedItemCostings, &$allOrderImages, &$globalImageIdx, $hideFin) {
            $attrs = DB::table('ord_item_attributes')
                ->where('fk_item_id', $item->pk_item_id)
                ->orderBy('display_order')
                ->get();

            $catInfo = $this->categorizeItemAttributes($attrs);

            // Fetch item-specific images or order images
            $images = DB::table('ord_images')
                ->where(function ($q) use ($orderNumber, $item) {
                    $q->where('fk_item_id', $item->pk_item_id)
                      ->orWhere(function ($sq) use ($orderNumber, $item) {
                          $sq->where('fk_order_number', $orderNumber)
                             ->where('item_id', $item->pk_item_id);
                      });
                })
                ->orderBy('is_primary', 'desc')
                ->orderBy('image_index', 'asc')
                ->get()
                ->map(fn($img) => [
                    'id' => $img->pk_image_id,
                    'path' => $img->image_path ? '/' . ltrim(str_replace(' ', '%20', $img->image_path), '/') : null,
                    'is_primary' => (bool)$img->is_primary,
                ]);

            if ($images->isEmpty()) {
                $images = DB::table('ord_images')
                    ->where('fk_order_number', $orderNumber)
                    ->orderBy('is_primary', 'desc')
                    ->orderBy('image_index', 'asc')
                    ->get()
                    ->map(fn($img) => [
                        'id' => $img->pk_image_id,
                        'path' => $img->image_path ? '/' . ltrim(str_replace(' ', '%20', $img->image_path), '/') : null,
                        'is_primary' => (bool)$img->is_primary,
                    ]);
            }

            $itemImages = $images->values()->toArray();

            // Add to global lightbox collection
            foreach ($itemImages as $img) {
                if (!empty($img['path'])) {
                    $allOrderImages[] = [
                        'global_index' => $globalImageIdx++,
                        'item_index' => $itemIdx + 1,
                        'item_id' => $item->pk_item_id,
                        'item_name' => $item->product_name,
                        'path' => $img['path'],
                        'is_primary' => $img['is_primary'],
                    ];
                }
            }

            // Find saved costs for this item
            $stitchingCost = $savedFabCosts->first(function ($c) use ($item) {
                return $c->fk_item_id == $item->pk_item_id && str_contains(strtolower($c->cost_head), 'stitching');
            });

            $fabricationCost = $savedFabCosts->first(function ($c) use ($item) {
                return $c->fk_item_id == $item->pk_item_id && str_contains(strtolower($c->cost_head), 'fabrication');
            });

            $heatWeldCost = $savedFabCosts->first(function ($c) use ($item) {
                return $c->fk_item_id == $item->pk_item_id && str_contains(strtolower($c->cost_head), 'heat weld');
            });

            // Resolve item materials & accessories breakdown for Cost Validation (BOM)
            $materials = $this->resolveItemMaterialsAndAccessories($item, $itemIdx, $attrs, $orderNumber, $catInfo, $catalogItems, $referenceMaterials, $savedItemCostings);

            if ($hideFin) {
                $materials = array_map(function($m) {
                    $m['unit_cost'] = null;
                    $m['total_cost'] = null;
                    return $m;
                }, $materials);
            }

            $savedRow = $savedItemCostings->get($itemIdx) ?? $savedItemCostings->get($item->pk_item_id);

            return [
                'id' => $item->pk_item_id,
                'sku' => $item->sku,
                'product_name' => $item->product_name,
                'qty_ordered' => $item->qty_ordered,
                'unit_cost' => $hideFin ? null : (float)($item->unit_cost ?? 0),
                'total_cost' => $hideFin ? null : (float)($item->total_cost ?? 0),
                'source_unit_cost' => $hideFin ? null : (float)($item->unit_cost ?? 0),
                'source_total_cost' => $hideFin ? null : (float)($item->total_cost ?? 0),
                'materials' => $materials,
                'attributes' => $attrs,
                'attributes_map' => $attrs->pluck('attribute_value', 'attribute_name')->toArray(),
                'dimension_info' => $catInfo,
                'attributes_categorized' => $catInfo,
                'dimensions_data' => $catInfo['dimensions_data'] ?? [],
                'saved_costing' => $savedRow ? [
                    'shape_type' => $savedRow->shape_type,
                    'margin' => $hideFin ? null : (float)($savedRow->margin ?? 1.5),
                    'markers' => !empty($savedRow->markers) ? (function() use ($savedRow) {
                        $m = json_decode($savedRow->markers, true);
                        if (!is_array($m)) return null;
                        foreach ($m as $k => &$data) {
                            if (isset($data['dim_names']) && !isset($data['labels'])) {
                                $data['labels'] = $data['dim_names'];
                            }
                            if (isset($data['total']) && !isset($data['sum'])) {
                                $data['sum'] = $data['total'];
                            }
                        }
                        return $m;
                    })() : null,
                    'marker_sources' => !empty($savedRow->marker_sources) ? json_decode($savedRow->marker_sources, true) : null,
                    'custom_dimensions' => !empty($savedRow->custom_dimensions) ? json_decode($savedRow->custom_dimensions, true) : null,
                    'area_overridden' => (bool)$savedRow->area_overridden,
                    'changes_summary' => !empty($savedRow->changes_summary) ? json_decode($savedRow->changes_summary, true) : [],
                    'total_calculated_cost' => $hideFin ? null : (float)($savedRow->total_calculated_cost ?? 0),
                ] : null,
                'images' => $itemImages,
                'saved_stitching' => $stitchingCost ? [
                    'cover_type' => $stitchingCost->cover_type,
                    'cover_length' => (float)$stitchingCost->cover_length,
                    'cost_amount' => $hideFin ? null : (float)$stitchingCost->cost_amount,
                    'notes' => $stitchingCost->notes,
                ] : null,
                'saved_fabrication' => $fabricationCost ? [
                    'cover_type' => $fabricationCost->cover_type,
                    'cover_length' => (float)$fabricationCost->cover_length,
                    'cost_amount' => $hideFin ? null : (float)$fabricationCost->cost_amount,
                    'notes' => $fabricationCost->notes,
                ] : null,
                'saved_heatweld' => $heatWeldCost ? [
                    'weld_length' => (float)$heatWeldCost->cover_length,
                    'cost_amount' => $hideFin ? null : (float)$heatWeldCost->cost_amount,
                    'notes' => $heatWeldCost->notes,
                ] : null,
            ];
        });

        return [
            'order' => [
                'order_number' => $order->pk_order_number,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'order_date' => $order->order_date?->format('Y-m-d'),
                'due_date' => $order->due_date?->format('Y-m-d'),
                'shipping_priority' => $order->shipping_priority,
                'shipping_address' => $order->shipping_address,
                'billing_address' => $order->billing_address,
                'order_status' => $order->order_status,
                'is_revised' => (bool)($order->is_revised ?? false),
                'revision_of' => $order->revision_of ?? null,
                'fulfillment_status' => $order->fulfillment_status ?: 'Pending',
                'carrier' => $order->carrier,
                'tracking_number' => $order->tracking_number,
                'shipment_date' => $order->shipment_date?->format('Y-m-d'),
                'estimated_delivery' => $order->estimated_delivery?->format('Y-m-d'),
                'reconciliation_status' => $order->reconciliation_status ?: 'pending',
                'materialized_amount' => $hideFin ? null : $order->materialized_amount,
                'payment_received' => $hideFin ? null : $order->payment_received,
                'dispute_reason' => $order->dispute_reason,
                'current_stage_id' => $currentStageId,
                'current_stage_name' => $state?->stage?->stage_name ?: 'New Order',
                'current_stage_color' => $state?->stage?->color_code ?: '#ded702',
                'current_stage_icon' => $state?->stage?->icon_class ?: 'fa-certificate',
            ],
            'stages' => $stages->map(fn($s) => [
                'id' => $s->pk_stage_id,
                'name' => $s->stage_name,
                'color' => $s->color_code ?: '#64748b',
                'icon' => $s->icon_class ?: 'fa-circle',
                'stage_order' => $s->stage_order,
                'prev_stage' => $s->prev_stage ? (int)$s->prev_stage : null,
                'next_stage' => $s->next_stage ? (int)$s->next_stage : null,
                'timeline_group' => $s->timeline_group,
                'is_completed' => in_array($s->pk_stage_id, $completedStageIds),
                'is_current' => $s->pk_stage_id === $currentStageId,
                'default_employee_ids' => $s->getDefaultAssigneeIds(),
                'default_employee_ids_arr' => $s->getDefaultAssigneeIds(),
                'fk_default_employee_id' => $s->fk_default_employee_id,
            ]),
            'completed_stage_ids' => $completedStageIds,
            'assignees' => $assignments,
            'all_employees' => $allEmployees,
            'history' => $history,
            'items' => $items,
            'all_images' => $allOrderImages,
            'reference_materials' => $referenceMaterials,
            'reference_accessories' => $referenceAccessories,
            'order_costs' => $hideFin ? array_map(function($c) { $c['amount'] = null; return $c; }, $savedOrderCosts) : $savedOrderCosts,
            'library_shipping_cost' => $hideFin ? null : $libraryShippingCost,
            'is_costing_saved' => $isCostingSaved,
            'is_bom_finalized' => $isBomFinalized,
            'heatweld_rate' => $hideFin ? null : 12.00,
            'can_jump_stage' => AuthorizationService::canJumpStage($user, 'activity_wall'),
            'hide_financials' => $hideFin,
            'modal_permissions' => AuthorizationService::getAssignmentModalPermissions($user, 'activity_wall'),
        ];
    }

    /**
     * Advance, revert, or jump to a target stage.
     */
    public function updateStage(
        string $orderNumber,
        int $targetStageId,
        User $user,
        ?string $notes = null,
        bool $markCurrentCompleted = true,
        string $direction = 'advance',
        ?string $moduleKey = null,
        array $uploadedFiles = []
    ): array {
        $order = OrdOrder::where('pk_order_number', $orderNumber)->firstOrFail();
        $targetStage = ProdStage::where('pk_stage_id', $targetStageId)->where('is_active', 1)->firstOrFail();
        $currentState = ProdOrderState::where('pk_order_number', $orderNumber)->first();
        $currentStageId = (int)($currentState?->fk_current_stage_id ?: 10);

        if ($currentStageId === $targetStageId) {
            return ['success' => true, 'message' => 'Order is already in this stage.'];
        }

        $isSuper = AuthorizationService::isSuperAdmin($user);
        $module = $moduleKey ?: 'activity_wall';
        $currentStageObj = ProdStage::find($currentStageId);
        $currOrder = (int)($currentStageObj?->stage_order ?? 0);
        $targetOrder = (int)$targetStage->stage_order;

        // Check whether this transition is direct sequential progression using stage graph or stage order
        $isSequentialNext = ($currentStageObj?->next_stage && (int)$currentStageObj->next_stage === $targetStageId)
            || ($targetOrder === $currOrder + 1);
        $isSequentialPrev = ($currentStageObj?->prev_stage && (int)$currentStageObj->prev_stage === $targetStageId)
            || ($targetOrder === $currOrder - 1);

        if ($isSequentialNext) {
            $isJump = false;
            $effectiveDirection = 'advance';
        } elseif ($isSequentialPrev) {
            $isJump = false;
            $effectiveDirection = 'revert';
        } else {
            $isJump = ($direction === 'jump' || abs($targetOrder - $currOrder) > 1);
            $effectiveDirection = $isJump ? 'jump' : ($targetOrder < $currOrder ? 'revert' : 'advance');
        }

        // Strict Backend Validation using AuthorizationService::canPerformAction
        if ($isJump) {
            if (!AuthorizationService::canPerformAction($user, $module, 'btn_jump_stage')) {
                throw new Exception("Unauthorized: You do not have permission to jump stages. Stage progression must be sequential.");
            }
        } elseif ($effectiveDirection === 'revert' || $targetOrder < $currOrder) {
            if (!AuthorizationService::canPerformAction($user, $module, 'btn_revert_stage')) {
                throw new Exception("Unauthorized: You do not have permission to revert order stages.");
            }
        } else {
            // Advance
            if (!AuthorizationService::canPerformAction($user, $module, 'btn_advance_stage')) {
                throw new Exception("Unauthorized: You do not have permission to advance order stages.");
            }
        }

        // Strict Requirement: Moving to Planning Phase (or any subsequent stage) requires Cost Validation / BOM finalized
        $isAdvancingPastCosting = ($targetOrder >= 2 || (int)$targetStageId >= 30 || str_contains(strtolower($targetStage->stage_name), 'planning'));
        if ($isAdvancingPastCosting && !$isSuper) {
            $costingFinalized = DB::table('ord_order_costs')->where('fk_order_number', $orderNumber)->where('is_finalized', 1)->exists()
                || DB::table('ord_costing_additional')->where('fk_order_number', $orderNumber)->where('is_finalized', 1)->exists()
                || DB::table('ord_costing_itemized')->where('fk_order_number', $orderNumber)->whereNotNull('finalized_at')->exists();

            if (!$costingFinalized) {
                throw new Exception("Cannot advance to {$targetStage->stage_name}: Commercial Cost Validation and BOM must be validated & finalized before advancing.");
            }
        }

        DB::beginTransaction();
        try {
            // 1. Mark current stage completed if requested
            if ($markCurrentCompleted && $currentStageId > 0) {
                DB::table('prod_order_completed_stages')->updateOrInsert(
                    ['fk_order_number' => $orderNumber, 'fk_stage_id' => $currentStageId],
                    ['fk_completed_by_employee_id' => $user->pk_employee_id, 'completed_at' => now()]
                );

                // Complete assignments for this stage
                DB::table('prod_assignments')
                    ->where('fk_order_number', $orderNumber)
                    ->where('fk_stage_id', $currentStageId)
                    ->where('fk_status_id', '!=', 4)
                    ->update([
                        'fk_status_id' => 3, // completed
                        'completed_at' => now(),
                        'fk_completed_by_employee_id' => $user->pk_employee_id,
                    ]);
            }

            // 2. Update production state
            DB::table('prod_order_state')->updateOrInsert(
                ['pk_order_number' => $orderNumber],
                [
                    'fk_current_stage_id' => $targetStageId,
                    'fk_updated_by_employee_id' => $user->pk_employee_id,
                    'updated_at' => now(),
                ]
            );

            // 3. Update order status
            $order->order_status = $targetStage->stage_name;
            $order->updated_by_name = $user->full_name;
            $order->save();

            // 4. Check auto-assignments for the new stage (auto-add alongside existing ones)
            $defaultEmpIds = $targetStage->getDefaultAssigneeIds();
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
                        'fk_assigned_by_employee_id' => $user->pk_employee_id,
                        'fk_status_id' => 1,
                        'assigned_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // Process any stage transition attachments (voice notes, inspection photos)
            $attachments = [];
            if (!empty($uploadedFiles)) {
                $targetDir = public_path('uploads/Production Attachments');
                if (!file_exists($targetDir)) {
                    @mkdir($targetDir, 0777, true);
                }
                foreach ($uploadedFiles as $file) {
                    if ($file instanceof UploadedFile && $file->isValid()) {
                        $origName = $file->getClientOriginalName();
                        $ext = strtolower($file->getClientOriginalExtension());
                        $fileName = sprintf("%s-stage-%s-%s.%s", $orderNumber, date('YmdHis'), Str::random(6), $ext);
                        $file->move($targetDir, $fileName);
                        $attachments[] = [
                            'name' => $origName,
                            'path' => '/uploads/Production Attachments/' . $fileName,
                            'ext' => $ext,
                        ];
                    }
                }
            }

            // 5. Insert history entry
            $desc = "Stage transitioned to [{$targetStage->stage_name}] by {$user->full_name}.";
            if (!empty($notes)) {
                $desc .= " Note: " . $notes;
            }

            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 1, // STAGE_CHANGE
                'fk_stage_id' => $targetStageId,
                'fk_changed_by_employee_id' => $user->pk_employee_id,
                'description' => $desc,
                'attachments' => !empty($attachments) ? json_encode(['attachments' => $attachments]) : null,
                'changed_at' => now(),
            ]);

            DB::commit();

            return [
                'success' => true,
                'message' => "Order #{$orderNumber} successfully advanced to {$targetStage->stage_name}.",
                'current_stage_id' => $targetStageId,
                'current_stage_name' => $targetStage->stage_name,
                'current_stage_color' => $targetStage->color_code,
            ];
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update active assignees on an order.
     */
    public function updateAssignments(string $orderNumber, array $employeeIds, User $user, ?string $notes = null): array
    {
        if (!AuthorizationService::canPerformAction($user, 'activity_wall', 'btn_assign_employee')) {
            throw new Exception("Unauthorized: You do not have permission to allocate or reassign personnel.");
        }

        $order = OrdOrder::where('pk_order_number', $orderNumber)->firstOrFail();
        $state = ProdOrderState::where('pk_order_number', $orderNumber)->first();
        $stageId = (int)($state?->fk_current_stage_id ?: 10);

        $newIds = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));

        DB::beginTransaction();
        try {
            $curAssignments = DB::table('prod_assignments')
                ->where('fk_order_number', $orderNumber)
                ->where('fk_status_id', '!=', 4)
                ->pluck('fk_employee_id')
                ->toArray();

            $curIds = array_map('intval', $curAssignments);

            $toRemove = array_diff($curIds, $newIds);
            $toAdd = array_diff($newIds, $curIds);

            if (!empty($toRemove)) {
                DB::table('prod_assignments')
                    ->where('fk_order_number', $orderNumber)
                    ->whereIn('fk_employee_id', $toRemove)
                    ->where('fk_status_id', '!=', 4)
                    ->update([
                        'fk_status_id' => 4, // unassigned
                        'unassigned_at' => now(),
                        'fk_unassigned_by_employee_id' => $user->pk_employee_id,
                        'updated_at' => now(),
                    ]);
            }

            foreach ($toAdd as $empId) {
                DB::table('prod_assignments')->insert([
                    'fk_order_number' => $orderNumber,
                    'fk_employee_id' => $empId,
                    'fk_stage_id' => $stageId,
                    'fk_assigned_by_employee_id' => $user->pk_employee_id,
                    'fk_status_id' => 1,
                    'assigned_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $activeEmployees = User::whereIn('pk_employee_id', $newIds)->pluck('full_name')->toArray();
            $empNames = !empty($activeEmployees) ? implode(', ', $activeEmployees) : 'No team members';

            $desc = "Staff assignment updated to: {$empNames}.";
            if (!empty($notes)) {
                $desc .= " Note: " . $notes;
            }

            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 2, // ASSIGNMENT_CHANGE
                'fk_stage_id' => $stageId,
                'fk_changed_by_employee_id' => $user->pk_employee_id,
                'description' => $desc,
                'changed_at' => now(),
            ]);

            DB::commit();

            return [
                'success' => true,
                'message' => "Team assignments updated successfully for #{$orderNumber}.",
            ];
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update Shipping & Logistics details.
     */
    public function updateLogistics(string $orderNumber, array $data, User $user): array
    {
        if (!AuthorizationService::canPerformAction($user, 'activity_wall', 'btn_logistics')) {
            throw new Exception("Unauthorized: You do not have permission to update logistics and tracking information.");
        }

        $order = OrdOrder::where('pk_order_number', $orderNumber)->firstOrFail();
        $state = ProdOrderState::where('pk_order_number', $orderNumber)->first();
        $stageId = (int)($state?->fk_current_stage_id ?: 10);

        $order->carrier = $data['carrier'] ?? $order->carrier;
        $order->tracking_number = $data['tracking_number'] ?? $order->tracking_number;
        if (!empty($data['shipment_date'])) {
            $order->shipment_date = $data['shipment_date'];
        }
        if (!empty($data['estimated_delivery'])) {
            $order->estimated_delivery = $data['estimated_delivery'];
        }
        if (!empty($data['order_status'])) {
            $order->order_status = $data['order_status'];
        }
        $order->save();

        $desc = "Logistics information updated. Carrier: {$order->carrier}, Tracking: {$order->tracking_number}.";
        if (!empty($data['notes'])) {
            $desc .= " Note: " . $data['notes'];
        }

        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 8, // LOGISTICS_CHANGE
            'fk_stage_id' => $stageId,
            'fk_changed_by_employee_id' => $user->pk_employee_id,
            'description' => $desc,
            'changed_at' => now(),
        ]);

        return ['success' => true, 'message' => "Logistics updated for order #{$orderNumber}."];
    }

    /**
     * Update Financial Reconciliation details.
     */
    public function updateFinance(string $orderNumber, array $data, User $user): array
    {
        $order = OrdOrder::where('pk_order_number', $orderNumber)->firstOrFail();
        $state = ProdOrderState::where('pk_order_number', $orderNumber)->first();
        $stageId = (int)($state?->fk_current_stage_id ?: 10);

        if (AuthorizationService::canViewFinancials($user, 'activity_wall')) {
            if (isset($data['materialized_amount']) && is_numeric($data['materialized_amount'])) {
                $order->materialized_amount = (float)$data['materialized_amount'];
            }
            if (isset($data['payment_received']) && is_numeric($data['payment_received'])) {
                $order->payment_received = (float)$data['payment_received'];
            }
        }

        if (!empty($data['reconciliation_status'])) {
            $order->reconciliation_status = $data['reconciliation_status'];
        }
        if (isset($data['dispute_reason'])) {
            $order->dispute_reason = $data['dispute_reason'];
        }
        $order->save();

        $desc = "Financial reconciliation updated (Status: {$order->reconciliation_status}).";
        if (!empty($data['notes'])) {
            $desc .= " Note: " . $data['notes'];
        }

        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 9, // FINANCE_CHANGE
            'fk_stage_id' => $stageId,
            'fk_changed_by_employee_id' => $user->pk_employee_id,
            'description' => $desc,
            'changed_at' => now(),
        ]);

        return ['success' => true, 'message' => "Financial reconciliation updated for #{$orderNumber}."];
    }

    /**
     * Add timeline note and optional file attachments.
     */
    public function addNote(string $orderNumber, string $notes, User $user, array $uploadedFiles = [], ?int $parentId = null, ?string $replyTo = null, ?string $transcript = null): array
    {
        if (!AuthorizationService::canPerformAction($user, 'activity_wall', 'btn_save_activity')) {
            throw new Exception("Unauthorized: You do not have permission to post comments or instructions.");
        }

        $order = OrdOrder::where('pk_order_number', $orderNumber)->firstOrFail();
        $state = ProdOrderState::where('pk_order_number', $orderNumber)->first();
        $stageId = (int)($state?->fk_current_stage_id ?: 10);

        $attachments = [];
        $targetDir = public_path('uploads/Production Attachments');
        if (!file_exists($targetDir)) {
            @mkdir($targetDir, 0777, true);
        }

        foreach ($uploadedFiles as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $origName = $file->getClientOriginalName();
                $ext = strtolower($file->getClientOriginalExtension());
                $fileName = sprintf("%s-%s-%s.%s", $orderNumber, date('YmdHis'), Str::random(6), $ext);
                $file->move($targetDir, $fileName);
                $attachments[] = [
                    'name' => $origName,
                    'path' => '/uploads/Production Attachments/' . $fileName,
                    'ext' => $ext,
                ];
            }
        }

        $meta = ['attachments' => $attachments];
        if (!empty($parentId)) {
            $meta['parent_id'] = $parentId;
            $meta['reply_to'] = $replyTo;
        }
        if (!empty($transcript)) {
            $meta['transcript'] = trim($transcript);
        }
        $attJson = json_encode($meta);

        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => !empty($parentId) ? 6 : 5, // NOTE_UPDATE or REPLY
            'fk_stage_id' => $stageId,
            'fk_note_id' => $parentId,
            'fk_changed_by_employee_id' => $user->pk_employee_id,
            'description' => $notes,
            'attachments' => $attJson,
            'changed_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => !empty($parentId) ? "Reply posted successfully to thread." : "Note posted successfully to order timeline.",
            'attachments' => $attachments,
        ];
    }

    protected ?array $cachedCategoryRules = null;
    protected ?array $cachedFilterRules = null;
    protected ?array $cachedQuantityLookupRules = null;

    /**
     * Load active category mapping rules from cfg_category_rules joined with cfg_categories.
     */
    protected function loadCategoryRules(): array
    {
        if ($this->cachedCategoryRules !== null) {
            return $this->cachedCategoryRules;
        }
        $rules = [];
        try {
            $rows = DB::table('cfg_category_rules as cr')
                ->join('cfg_categories as c', 'c.pk_category_id', '=', 'cr.fk_category_id')
                ->where('cr.is_active', 1)
                ->orderBy('cr.priority', 'asc')
                ->orderBy('cr.pk_category_rule_id', 'asc')
                ->select('cr.match_type', 'cr.match_pattern', 'c.category_code as category')
                ->get();
            foreach ($rows as $row) {
                $rules[] = [
                    'category' => $row->category,
                    'match_type' => $row->match_type,
                    'match_pattern' => $row->match_pattern,
                ];
            }
        } catch (Exception $e) {
            $rules = [];
        }
        return $this->cachedCategoryRules = $rules;
    }

    /**
     * Load active exclusion filter rules from cfg_filter_rules.
     */
    protected function loadFilterRules(): array
    {
        if ($this->cachedFilterRules !== null) {
            return $this->cachedFilterRules;
        }
        try {
            $rows = DB::table('cfg_filter_rules')
                ->where('is_active', 1)
                ->select('filter_pattern', 'filter_type', 'filter_on')
                ->get()
                ->map(fn($r) => (array)$r)
                ->all();
        } catch (Exception $e) {
            $rows = [];
        }
        return $this->cachedFilterRules = $rows;
    }

    /**
     * Load active quantity lookup rules from cfg_quantity_lookup_rules.
     */
    protected function loadQuantityLookupRules(): array
    {
        if ($this->cachedQuantityLookupRules !== null) {
            return $this->cachedQuantityLookupRules;
        }
        try {
            $rows = DB::table('cfg_quantity_lookup_rules')
                ->where('is_active', 1)
                ->orderBy('priority', 'asc')
                ->select('target_pattern', 'source_pattern', 'source_type', 'fallback_value')
                ->get()
                ->map(fn($r) => (array)$r)
                ->all();
        } catch (Exception $e) {
            $rows = [];
        }
        return $this->cachedQuantityLookupRules = $rows;
    }

    /**
     * Test whether an attribute should be excluded according to cfg_filter_rules.
     */
    protected function shouldExcludeByFilterRules(string $key, string $value, array $filterRules): bool
    {
        foreach ($filterRules as $rule) {
            $pattern = $rule['filter_pattern'] ?? '';
            if ($pattern === '' || ($rule['filter_type'] ?? '') !== 'exclude') {
                continue;
            }
            $testStr = match ($rule['filter_on'] ?? 'value') {
                'key' => $key,
                'both' => $key . ' ' . $value,
                default => $value,
            };
            if (@preg_match('/' . $pattern . '/i', $testStr)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Test whether an attribute matches a single cfg_category_rules row.
     */
    protected function matchesCategoryRule(string $key, string $value, array $rule): bool
    {
        $pattern = $rule['match_pattern'] ?? '';
        if ($pattern === '') {
            return false;
        }
        return match ($rule['match_type'] ?? 'key') {
            'key' => (bool)@preg_match('/' . $pattern . '/i', $key),
            'value' => (bool)@preg_match('/' . $pattern . '/i', $value),
            'both' => (bool)(@preg_match('/' . $pattern . '/i', $key) || @preg_match('/' . $pattern . '/i', $value)),
            'any' => (bool)(@preg_match('/' . $pattern . '/i', $key) || @preg_match('/' . $pattern . '/i', $value) || @preg_match('/' . $pattern . '/i', $key . ' ' . $value)),
            default => false,
        };
    }

    /**
     * Categorize item attributes using database mapping rules (cfg_category_rules & cfg_filter_rules)
     * so only accessories/materials appear in the cost validation pricing table while notes, files,
     * dimensions, and other attributes are kept in their respective buckets.
     */
    public function categorizeItemAttributes($attrs): array
    {
        $categoryRules = $this->loadCategoryRules();
        $filterRules = $this->loadFilterRules();

        $dimMap = [
            'H' => null,
            'W' => null,
            'L' => null,
            'diameter' => null,
            'others' => [],
        ];
        $allNumericDims = [];
        $material = null;
        $color = null;
        $shape = null;
        $hardware = [];
        $instructions = [];
        $otherAttributes = [];
        $excludedAttributes = [];
        $uncategorized = [];
        $pills = [];
        $categoryGroups = [
            'qty_based_material' => [],
            'area_based_material' => [],
            'dimensions' => [],
            'attributes' => [],
            'instructions' => [],
            'options' => [],
            'pricing' => [],
            'shipping' => [],
        ];

        $dimensionsData = [];

        foreach ($attrs as $a) {
            $rawName = trim((string)$a->attribute_name);
            $cleanName = rtrim($rawName, ':');
            $lowerName = strtolower($cleanName);
            $rawVal = trim((string)$a->attribute_value);

            // 0. Check database exclusion filter rules (e.g., "No", "No + $0.00 Per Cover", "Bag Count")
            if ($this->shouldExcludeByFilterRules($cleanName, $rawVal, $filterRules)) {
                $excludedAttributes[] = ['name' => $cleanName, 'value' => $rawVal];
                continue;
            }

            // 0b. Evaluate database category mapping rules in priority order
            $matchedCategory = null;
            foreach ($categoryRules as $rule) {
                if ($this->matchesCategoryRule($rawName, $rawVal, $rule) || $this->matchesCategoryRule($cleanName, $rawVal, $rule)) {
                    $matchedCategory = $rule['category'];
                    break;
                }
            }

            if ($matchedCategory && isset($categoryGroups[$matchedCategory])) {
                $categoryGroups[$matchedCategory][] = ['name' => $cleanName, 'value' => $rawVal];
            }

            // 3. Route strictly based on the matched database category_code
            if ($matchedCategory === 'instructions') {
                $instructions[] = [
                    'name' => $cleanName,
                    'value' => $rawVal,
                ];
                $pills[] = [
                    'label' => $cleanName,
                    'value' => $rawVal,
                    'category' => 'instructions',
                    'icon' => str_contains($lowerName, 'file') ? 'fa-solid fa-paperclip' : 'fa-solid fa-note-sticky',
                    'bg_class' => 'bg-indigo-50',
                    'border_class' => 'border-indigo-200',
                    'text_class' => 'text-indigo-900',
                    'bold_text_class' => 'text-indigo-950 font-bold',
                ];
                continue;
            }

            // Route options / pricing / shipping metadata — NEVER in accessories pricing table
            if (in_array($matchedCategory, ['options', 'pricing', 'shipping'], true)) {
                $otherAttributes[] = [
                    'name' => $cleanName,
                    'value' => $rawVal,
                    'category' => $matchedCategory,
                ];
                $pills[] = [
                    'label' => $cleanName,
                    'value' => $rawVal,
                    'category' => $matchedCategory,
                    'icon' => 'fa-solid fa-tag',
                    'bg_class' => 'bg-slate-50',
                    'border_class' => 'border-slate-200',
                    'text_class' => 'text-slate-600',
                    'bold_text_class' => 'text-slate-800 font-semibold',
                ];
                continue;
            }

            // 1. Material / Fabric (area_based_material / materials DB rule)
            if ($matchedCategory === 'area_based_material' || $matchedCategory === 'materials') {
                $material = $rawVal;
                $pills[] = [
                    'label' => $cleanName,
                    'value' => $rawVal,
                    'category' => 'material',
                    'icon' => 'fa-solid fa-layer-group',
                    'bg_class' => 'bg-amber-50',
                    'border_class' => 'border-amber-200',
                    'text_class' => 'text-amber-900',
                    'bold_text_class' => 'text-amber-950 font-bold',
                ];
                continue;
            }

            // 2. Attributes (Color, Shape, Style — strictly via DB rule)
            if ($matchedCategory === 'attributes') {
                if (str_contains($lowerName, 'color') || str_contains($lowerName, 'colour')) {
                    $color = $rawVal;
                } elseif (str_contains($lowerName, 'shape')) {
                    $shape = $rawVal;
                }
                $otherAttributes[] = [
                    'name' => $cleanName,
                    'value' => $rawVal,
                    'category' => 'attributes',
                ];
                $pills[] = [
                    'label' => $cleanName,
                    'value' => $rawVal,
                    'category' => 'attributes',
                    'icon' => 'fa-solid fa-palette',
                    'bg_class' => 'bg-sky-50',
                    'border_class' => 'border-sky-200',
                    'text_class' => 'text-sky-900',
                    'bold_text_class' => 'text-sky-950 font-bold',
                ];
                continue;
            }

            // 3. Hardware / Accessories (strictly via qty_based_material DB rule)
            if ($matchedCategory === 'qty_based_material') {
                $icon = 'fa-solid fa-circle-dot';
                if (str_contains($lowerName, 'velcro')) $icon = 'fa-solid fa-lines-leaning';
                elseif (str_contains($lowerName, 'zipper')) $icon = 'fa-solid fa-barcode';
                elseif (str_contains($lowerName, 'strap') || str_contains($lowerName, 'tie down')) $icon = 'fa-solid fa-shield-halved';
                elseif (str_contains($lowerName, 'bag')) $icon = 'fa-solid fa-cubes';

                $hardware[] = [
                    'name' => $cleanName,
                    'value' => $rawVal,
                    'icon' => $icon,
                ];

                $pills[] = [
                    'label' => $cleanName,
                    'value' => $rawVal,
                    'category' => 'hardware',
                    'icon' => $icon,
                    'bg_class' => 'bg-slate-100',
                    'border_class' => 'border-slate-200',
                    'text_class' => 'text-slate-700',
                    'bold_text_class' => 'text-slate-900 font-bold',
                ];
                continue;
            }

            // 4. Dimension Attributes (strictly via dimensions DB rule)
            $isDimension = $matchedCategory === 'dimensions';

            if ($isDimension) {
                preg_match_all('/([0-9]+(?:\.[0-9]+)?)/', $rawVal, $dimMatches);
                $foundNums = !empty($dimMatches[1]) ? array_map('floatval', $dimMatches[1]) : [];

                if (count($foundNums) >= 2) {
                    $labels = count($foundNums) === 2 ? ['Width', 'Length'] : ['Height', 'Width', 'Length'];
                    foreach ($foundNums as $fIdx => $fNum) {
                        $fLabel = $labels[$fIdx] ?? ('Side ' . chr(65 + $fIdx));
                        $allNumericDims[] = $fNum;
                        $dimensionsData[$fLabel] = $fNum;
                        if ($fLabel === 'Height') $dimMap['H'] = $fNum;
                        elseif ($fLabel === 'Width') $dimMap['W'] = $fNum;
                        elseif ($fLabel === 'Length') $dimMap['L'] = $fNum;
                    }
                    continue;
                } elseif (count($foundNums) === 1) {
                    $num = $foundNums[0];
                    $allNumericDims[] = $num;
                    $dimensionsData[$cleanName] = $num;

                    if (str_contains($lowerName, 'height') || $lowerName === 'h' || str_contains($lowerName, 'side a') || str_contains($lowerName, 'depth')) {
                        if (!$dimMap['H']) $dimMap['H'] = $num;
                    } elseif (str_contains($lowerName, 'width') || $lowerName === 'w' || str_contains($lowerName, 'side b')) {
                        if (!$dimMap['W']) $dimMap['W'] = $num;
                    } elseif (str_contains($lowerName, 'length') || $lowerName === 'l' || str_contains($lowerName, 'side c')) {
                        if (!$dimMap['L']) $dimMap['L'] = $num;
                    } elseif (str_contains($lowerName, 'diameter') || str_contains($lowerName, 'dia')) {
                        if (!$dimMap['diameter']) $dimMap['diameter'] = $num;
                    } else {
                        $dimMap['others'][] = [
                            'name' => $cleanName,
                            'value' => $num,
                        ];
                    }
                    continue;
                }
            }

            // 5. Unmatched attributes (no database rule matched — NOT added to pricing table)
            $uncategorized[] = [
                'name' => $cleanName,
                'value' => $rawVal,
            ];
            $otherAttributes[] = [
                'name' => $cleanName,
                'value' => $rawVal,
                'category' => 'uncategorized',
            ];
            $pills[] = [
                'label' => $cleanName,
                'value' => $rawVal,
                'category' => 'uncategorized',
                'icon' => 'fa-solid fa-tag',
                'bg_class' => 'bg-slate-50',
                'border_class' => 'border-slate-200',
                'text_class' => 'text-slate-600',
                'bold_text_class' => 'text-slate-800 font-semibold',
            ];
        }

        // Populate dimensions from parsed map if none were directly pushed
        if (empty($dimensionsData)) {
            if ($dimMap['H']) $dimensionsData['Height'] = (float)$dimMap['H'];
            if ($dimMap['W']) $dimensionsData['Width'] = (float)$dimMap['W'];
            if ($dimMap['L']) $dimensionsData['Length'] = (float)$dimMap['L'];
            if ($dimMap['diameter']) $dimensionsData['Diameter'] = (float)$dimMap['diameter'];
        }

        $longest = !empty($allNumericDims) ? max($allNumericDims) : 0;
        $isOversized = $longest >= 72;

        $h = $dimMap['H'] ?? 0;
        $w = $dimMap['W'] ?? 0;
        $l = $dimMap['L'] ?? 0;
        $dia = $dimMap['diameter'] ?? 0;

        $estInches = 0;
        if ($dia > 0) {
            $estInches = (M_PI * $dia) + ($h > 0 ? (2 * $h) : 0);
        } elseif ($l > 0 && $w > 0) {
            $estInches = (2 * ($l + $w)) + ($h > 0 ? (2 * $h) : 0);
        } elseif ($h > 0 && $w > 0) {
            $estInches = 2 * ($h + $w);
        } else {
            $estInches = max($longest, 24);
        }
        $weldFt = round($estInches / 12, 2);

        $dimensionStrings = [];
        if ($dimMap['H']) $dimensionStrings[] = "{$dimMap['H']}\"";
        if ($dimMap['W']) $dimensionStrings[] = "{$dimMap['W']}\"";
        if ($dimMap['L']) $dimensionStrings[] = "{$dimMap['L']}\"";
        $combinedDimensions = !empty($dimensionStrings) ? implode(' × ', $dimensionStrings) : null;

        return [
            'dim_map' => $dimMap,
            'dimensions_data' => $dimensionsData,
            'longest_dimension' => $longest,
            'is_oversized' => $isOversized,
            'geometric_weld_length_ft' => $weldFt,
            'combined_dimensions' => $combinedDimensions,
            'material' => $material,
            'color' => $color,
            'shape' => $shape,
            'hardware' => $hardware,
            'instructions' => $instructions,
            'other_attributes' => $otherAttributes,
            'excluded_attributes' => $excludedAttributes,
            'uncategorized' => $uncategorized,
            'category_groups' => $categoryGroups,
            'pills' => $pills,
        ];
    }

    /**
     * Resolve item materials (fabric) and all accessories/hardware for cost validation
     */
    public function resolveItemMaterialsAndAccessories($item, int $itemIdx, $attrs, string $orderNumber, array $catInfo, $catalog, $refMaterials, $savedCostings): array
    {
        // 1. Check if saved in ord_costing_itemized
        $savedRow = $savedCostings->get($itemIdx) ?? $savedCostings->get($item->pk_item_id);
        if ($savedRow && !empty($savedRow->provided_items_meta)) {
            $meta = json_decode($savedRow->provided_items_meta, true);
            if (!empty($meta['materials']) && is_array($meta['materials'])) {
                // If saved materials are in PKR (e.g. fabric > 20 or accessory > 50), re-resolve in USD
                $isPkrStale = false;
                foreach ($meta['materials'] as $m) {
                    if (!empty($m['is_area_based']) && ($m['unit_cost'] ?? 0) > 20) {
                        $isPkrStale = true;
                        break;
                    }
                    if (empty($m['is_area_based']) && ($m['unit_cost'] ?? 0) > 50) {
                        $isPkrStale = true;
                        break;
                    }
                }
                if (!$isPkrStale) {
                    $savedMats = $meta['materials'];
                    foreach ($savedMats as &$m) {
                        if (!empty($m['is_area_based'])) {
                            $m['uom'] = 'sq in';
                            if (($m['unit_cost'] ?? 0) >= 0.1) {
                                $m['unit_cost'] = round($m['unit_cost'] / 144, 4);
                            }
                            if (empty($m['area_sq_in']) && !empty($m['area_sq_ft'])) {
                                $m['area_sq_in'] = round($m['area_sq_ft'] * 144, 2);
                                $m['qty'] = $m['area_sq_in'];
                            }
                        }
                    }
                    return $savedMats;
                }
            }
        }

        $materials = [];

        // 2. Resolve fabric / primary material (Area-Based)
        $fabricName = $catInfo['material'] ?? null;
        $h = (float)($catInfo['dim_map']['H'] ?? 0);
        $w = (float)($catInfo['dim_map']['W'] ?? 0);
        $l = (float)($catInfo['dim_map']['L'] ?? 0);
        $dia = (float)($catInfo['dim_map']['diameter'] ?? 0);

        $areaSqIn = 0;
        if ($dia > 0) {
            $r = ($dia + 1.5) / 2;
            $areaSqIn = (M_PI * pow($r, 2)) + ($h > 0 ? (M_PI * ($dia + 1.5) * ($h + 1.5)) : 0);
        } elseif ($l > 0 && $w > 0) {
            $areaSqIn = (2 * ($h + 1.5) * ($w + 1.5)) + (2 * ($h + 1.5) * ($l + 1.5)) + (($w + 1.5) * ($l + 1.5));
        } elseif ($h > 0 && $w > 0) {
            $areaSqIn = ($h + 1.5) * ($w + 1.5);
        } else {
            $longest = (float)($catInfo['longest_dimension'] ?? 24);
            $areaSqIn = pow($longest + 1.5, 2);
        }
        $areaSqFt = round($areaSqIn / 144, 2);
        if ($areaSqFt <= 0) $areaSqFt = 1.0;

        // Match fabric with catalog / refMaterials (All in US Dollars)
        $fabricSku = null;
        $fabricCost = 1.20; // Default $1.20 / sq ft in USD
        if ($fabricName) {
            $cMat = $catalog->first(function ($c) use ($fabricName) {
                return stripos($c->material_description, $fabricName) !== false || stripos($c->item_name, $fabricName) !== false;
            });
            if ($cMat) {
                $fabricSku = $cMat->sku;
                $raw = (float)$cMat->unit_cost;
                if ($raw > 0) {
                    $fabricCost = $raw < 0.1 ? round($raw * 144, 2) : $raw;
                } elseif ((float)$cMat->unit_cost_pkr > 0) {
                    $fabricCost = round(((float)$cMat->unit_cost_pkr / 289.8) * 144, 2);
                }
            } else {
                $rMat = $refMaterials->first(function ($r) use ($fabricName) {
                    return stripos($r->material_description, $fabricName) !== false || stripos($r->material_label, $fabricName) !== false;
                });
                if ($rMat) {
                    $fabricSku = $rMat->sku;
                    $raw = (float)$rMat->unit_cost;
                    if ($raw > 0) {
                        $fabricCost = $raw < 0.1 ? round($raw * 144, 2) : $raw;
                    } elseif ((float)$rMat->unit_cost_pkr > 0) {
                        $fabricCost = round((float)$rMat->unit_cost_pkr / 289.8, 2);
                    }
                }
            }
        }

        // Area-based material: sq in and 0.0083 rate
        $fabricPerSqIn = 0.0083; // Standard $0.0083 / sq in
        if ($fabricSku && $fabricCost > 0) {
            $fabricPerSqIn = $fabricCost < 0.1 ? $fabricCost : round($fabricCost / 144, 4);
        }
        $areaSqIn = (float)($catInfo['area'] ?? ($areaSqFt * 144));
        if ($areaSqIn <= 0) $areaSqIn = 3120; // Default

        $materials[] = [
            'type' => 'area_based_material',
            'is_area_based' => true,
            'name' => 'Choose Material',
            'value' => $fabricName ?: 'Standard Fabrication Vinyl',
            'sku' => $fabricSku ?: 'MAT-VIN-18OZ-PAK-0001',
            'area_sq_in' => $areaSqIn,
            'qty' => $areaSqIn,
            'uom' => 'sq in',
            'unit_cost' => $fabricPerSqIn,
            'total_cost' => round($areaSqIn * $fabricPerSqIn * (int)($item->qty_ordered ?? 1), 2),
            'in_library' => !empty($fabricSku),
        ];

        // 3. Resolve accessories & hardware ONLY (qty_based_material / hardware) in US Dollars.
        // Notes, files, style/attributes, and other non-accessory criteria are intentionally excluded from the pricing table.
        $candidateAccessories = $catInfo['hardware'] ?? [];
        $quantityLookupRules = $this->loadQuantityLookupRules();
        $itemQty = (int)($item->qty_ordered ?? 1);

        foreach ($candidateAccessories as $acc) {
            $name = trim($acc['name'] ?? '');
            $val = trim($acc['value'] ?? '');
            if (empty($name)) continue;

            // Find matching catalog or ref accessory
            $matchedSku = null;
            $unitCost = 0;

            // Search catalog
            $cItem = $catalog->first(function ($c) use ($name, $val) {
                return (stripos($c->material_label, $name) !== false && stripos($c->material_description, $val) !== false)
                    || (stripos($c->item_name, $name) !== false && stripos($c->item_name, $val) !== false);
            });
            if (!$cItem) {
                $cItem = $catalog->first(function ($c) use ($name, $val) {
                    return stripos($c->material_label, $name) !== false 
                        || stripos($c->material_description, $val) !== false
                        || stripos($c->item_name, $name) !== false;
                });
            }

            if ($cItem) {
                $matchedSku = $cItem->sku;
                $raw = (float)$cItem->unit_cost;
                if ($raw > 0) {
                    $unitCost = $raw;
                } elseif ((float)$cItem->unit_cost_pkr > 0) {
                    $unitCost = round((float)$cItem->unit_cost_pkr / 289.8, 2);
                }
            } else {
                // Search ref_materials
                $rItem = $refMaterials->first(function ($r) use ($name, $val) {
                    return (stripos($r->material_label, $name) !== false && stripos($r->material_description, $val) !== false)
                        || stripos($r->material_label, $name) !== false 
                        || stripos($r->material_description, $val) !== false;
                });
                if ($rItem) {
                    $matchedSku = $rItem->sku;
                    $raw = (float)$rItem->unit_cost;
                    if ($raw > 0) {
                        $unitCost = $raw;
                    } elseif ((float)$rItem->unit_cost_pkr > 0) {
                        $unitCost = round((float)$rItem->unit_cost_pkr / 289.8, 2);
                    } elseif ((float)$rItem->buying_cost_pkr > 0) {
                        $unitCost = round((float)$rItem->buying_cost_pkr / 289.8, 2);
                    }
                }
            }

            // Defaults in USD if cost is zero
            if ($unitCost <= 0) {
                if (stripos($name, 'air bag') !== false) {
                    $unitCost = stripos($val, '22') !== false ? 10.79 : 12.99;
                } elseif (stripos($name, 'zipper') !== false) {
                    $unitCost = 1.99;
                } elseif (stripos($name, 'velcro') !== false) {
                    $unitCost = 1.99;
                } elseif (stripos($name, 'grommet') !== false) {
                    $unitCost = 1.99;
                } elseif (stripos($name, 'tie down') !== false || stripos($name, 'strap') !== false) {
                    $unitCost = 1.99;
                } else {
                    $unitCost = 1.99;
                }
            }

            // Qty based materials default to item qty, or lookup source attribute via cfg_quantity_lookup_rules
            $accQty = $itemQty;
            $matchedLookup = false;
            foreach ($quantityLookupRules as $qRule) {
                $targetPattern = $qRule['target_pattern'] ?? '';
                $sourcePattern = $qRule['source_pattern'] ?? '';
                if ($targetPattern !== '' && $sourcePattern !== '' && @preg_match('/' . $targetPattern . '/i', $name)) {
                    foreach ($attrs as $rawAttr) {
                        $attrKey = trim((string)$rawAttr->attribute_name);
                        $attrVal = trim((string)$rawAttr->attribute_value);
                        if (@preg_match('/' . $sourcePattern . '/i', $attrKey) && preg_match('/(\d+)/', $attrVal, $lm)) {
                            $accQty = max(1, (int)$lm[1]) * $itemQty;
                            $matchedLookup = true;
                            break 2;
                        }
                    }
                    if (!$matchedLookup && isset($qRule['fallback_value']) && (int)$qRule['fallback_value'] > 0) {
                        $accQty = (int)$qRule['fallback_value'] * $itemQty;
                        $matchedLookup = true;
                    }
                }
            }
            if (!$matchedLookup) {
                if (preg_match('/pack\s*of\s*(\d+)/i', $name . ' ' . $val, $pm)) {
                    $accQty = $itemQty;
                } elseif (preg_match('/^\s*(\d+)\s*$/', $val, $qm)) {
                    $accQty = (int)$qm[1] * $itemQty;
                }
            }

            $materials[] = [
                'type' => 'qty_based_material',
                'is_area_based' => false,
                'name' => $name,
                'value' => $val,
                'sku' => $matchedSku ?: ('ACC-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 3)) . '-DEF'),
                'area_sq_in' => null,
                'qty' => $accQty,
                'uom' => 'each',
                'unit_cost' => $unitCost,
                'total_cost' => round($accQty * $unitCost, 2),
                'in_library' => !empty($matchedSku),
            ];
        }

        return $materials;
    }

    /**
     * Helper to extract numeric dimension map and longest dimension from attributes
     */
    protected function parseItemDimensions($attrs): array
    {
        return $this->categorizeItemAttributes($attrs);
    }

    /**
     * Save updated BOM costs
     */
    public function saveBom(string $orderNumber, array $items, array $costs, User $user, bool $finalize = false, ?string $conflictReason = null): array
    {
        $canManageCosts = AuthorizationService::canPerformAction($user, 'activity_wall', 'btn_manage_materials_costs')
            || AuthorizationService::canPerformAction($user, 'cost_validation', 'btn_manage_materials_costs')
            || AuthorizationService::canPerformAction($user, 'materials', 'btn_manage_materials_costs');

        if (!$canManageCosts) {
            throw new Exception("Unauthorized: Missing the 'Manage Materials & Costs' (btn_manage_materials_costs) permission in Modal RBAC.");
        }

        $conflictReason = $conflictReason !== null ? trim($conflictReason) : null;

        return DB::transaction(function () use ($orderNumber, $items, $costs, $user, $finalize, $conflictReason) {
            $totalBOM = 0;

            foreach ($items as $idx => $item) {
                if (isset($item['id'])) {
                    $uCost = (float)($item['unit_cost'] ?? 0);
                    $qty = (int)($item['qty'] ?? 1);
                    $tCost = (float)($item['total_cost'] ?? ($uCost * $qty));
                    $totalBOM += $tCost;

                    DB::table('ord_items')
                        ->where('pk_item_id', $item['id'])
                        ->where('fk_order_number', $orderNumber)
                        ->update([
                            'unit_cost' => $uCost,
                            'total_cost' => $tCost,
                            'updated_at' => now(),
                        ]);

                    // Save materials and accessories breakdown to ord_costing_itemized
                    $materialsData = $item['materials'] ?? [];
                    $providedMeta = [
                        'materials' => $materialsData,
                        'dimensions' => $item['dimensions'] ?? [],
                        'area' => $item['area_sq_in'] ?? null,
                        'area_sq_ft' => $item['area_sq_ft'] ?? null,
                        'shape_type' => $item['shape_type'] ?? null,
                        'margin' => $item['margin'] ?? null,
                    ];

                    DB::table('ord_costing_itemized')->updateOrInsert(
                        [
                            'fk_order_number' => $orderNumber,
                            'item_index' => $idx,
                        ],
                        [
                            'product_name' => $item['product_name'] ?? ('Item #' . ($idx + 1)),
                            'item_quantity' => $qty,
                            'provided_items_meta' => json_encode($providedMeta),
                            'shape_type' => $item['shape_type'] ?? 'rectangular_open_box',
                            'margin' => (float)($item['margin'] ?? 1.5),
                            'markers' => !empty($item['markers']) ? (is_string($item['markers']) ? $item['markers'] : json_encode($item['markers'])) : null,
                            'marker_sources' => !empty($item['marker_sources']) ? (is_string($item['marker_sources']) ? $item['marker_sources'] : json_encode($item['marker_sources'])) : null,
                            'custom_dimensions' => !empty($item['custom_dimensions']) ? (is_string($item['custom_dimensions']) ? $item['custom_dimensions'] : json_encode($item['custom_dimensions'])) : null,
                            'area_overridden' => !empty($item['area_overridden']) ? 1 : 0,
                            'changes_summary' => !empty($item['changes_summary']) ? (is_string($item['changes_summary']) ? $item['changes_summary'] : json_encode($item['changes_summary'])) : null,
                            'total_calculated_cost' => $tCost,
                            'saved_by_name' => $user->full_name,
                            'saved_at' => now(),
                            'updated_at' => now(),
                            'finalized_at' => $finalize ? now() : null,
                        ]
                    );
                }
            }

            // Sync additional overhead costs
            DB::table('ord_order_costs')->where('fk_order_number', $orderNumber)->delete();

            $overheadsTotal = 0;
            foreach ($costs as $cost) {
                $amount = (float)($cost['amount'] ?? 0);
                $overheadsTotal += $amount;
                if ($amount > 0 || !empty($cost['name'])) {
                    DB::table('ord_order_costs')->insert([
                        'fk_order_number' => $orderNumber,
                        'cost_category' => $cost['category'] ?? 'material',
                        'cost_name' => $cost['name'] ?? 'Additional Cost',
                        'cost_amount' => $amount,
                        'cost_type' => 'fixed',
                        'notes' => $cost['notes'] ?? null,
                        'is_finalized' => $finalize ? 1 : 0,
                        'created_by' => $user->pk_employee_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'finalized_by' => $finalize ? $user->pk_employee_id : null,
                        'finalized_at' => $finalize ? now() : null,
                    ]);
                }
            }

            // Sync ord_costing_additional
            DB::table('ord_costing_additional')->updateOrInsert(
                ['fk_order_number' => $orderNumber],
                [
                    'additional_costs' => json_encode($costs),
                    'total_material_cost' => $totalBOM,
                    'grand_total' => $totalBOM + $overheadsTotal,
                    'saved_by_name' => $user->full_name,
                    'saved_at' => now(),
                    'updated_at' => now(),
                    'is_finalized' => $finalize ? 1 : 0,
                    'finalized_by_name' => $finalize ? $user->full_name : null,
                    'finalized_at' => $finalize ? now() : null,
                ]
            );

            // Compute cost conflict against source/invoiced order total
            $calculatedTotal = $totalBOM + $overheadsTotal;
            $sourceTotal = (float)DB::table('ord_billing_details')
                ->where('fk_order_number', $orderNumber)
                ->whereRaw('LOWER(billing_type) = ?', ['total'])
                ->value('billing_value');

            if ($sourceTotal <= 0) {
                $ordRow = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first(['materialized_amount', 'total_amount']);
                $sourceTotal = (float)($ordRow?->materialized_amount ?: $ordRow?->total_amount ?: 0);
            }

            $costVariance = $sourceTotal > 0 ? round($calculatedTotal - $sourceTotal, 2) : 0.0;
            $hasCostConflict = $sourceTotal > 0 && abs($costVariance) > 0.01;

            if ($finalize && $hasCostConflict && empty($conflictReason)) {
                throw new Exception(
                    "Cost conflict detected (Calculated: $" . number_format($calculatedTotal, 2)
                    . " vs Order Total: $" . number_format($sourceTotal, 2)
                    . ", Variance: " . ($costVariance >= 0 ? '+' : '') . "$" . number_format($costVariance, 2)
                    . "). A reason is required to finalize a mismatching cost."
                );
            }

            $conflictSuffix = '';
            if ($finalize && $hasCostConflict && !empty($conflictReason)) {
                $sign = $costVariance >= 0 ? '+' : '';
                $conflictSuffix = " | COST CONFLICT (Order Total: $" . number_format($sourceTotal, 2)
                    . ", Variance: {$sign}$" . number_format($costVariance, 2)
                    . ") — Reason: {$conflictReason}";
            }

            // If finalized, advance order stage to Planning Phase if currently in Cost Validation
            if ($finalize) {
                $planningStage = DB::table('prod_stages')
                    ->where('stage_name', 'like', '%Planning%')
                    ->where('is_active', 1)
                    ->orderBy('stage_order', 'asc')
                    ->first();

                if ($planningStage) {
                    $this->updateStage(
                        orderNumber: $orderNumber,
                        targetStageId: $planningStage->pk_stage_id,
                        user: $user,
                        notes: 'BOM validation finalized. Automated progression to ' . $planningStage->stage_name . $conflictSuffix,
                        direction: 'advance'
                    );
                }
            }

            // Log history
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 9, // FINANCE_CHANGE
                'fk_stage_id' => DB::table('prod_order_state')->where('pk_order_number', $orderNumber)->value('fk_current_stage_id') ?? 10,
                'fk_changed_by_employee_id' => $user->pk_employee_id,
                'description' => $finalize
                    ? "Finalized BOM calculations (Total BOM: $" . number_format($calculatedTotal, 2) . ") by {$user->full_name}{$conflictSuffix}"
                    : "Updated BOM specification costs by {$user->full_name}",
                'changed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => $finalize
                    ? ($hasCostConflict ? 'BOM finalized with recorded conflict reason and routed forward!' : 'BOM finalized and order routed forward!')
                    : 'BOM costs saved successfully.',
            ];
        });
    }

    /**
     * Save costing for a single item.
     */
    public function saveSingleItemCosting(string $orderNumber, int $itemId, array $itemData, User $user): array
    {
        $uCost = (float)($itemData['unit_cost'] ?? 0);
        $tCost = (float)($itemData['total_cost'] ?? 0);
        $qty = (int)($itemData['qty'] ?? 1);

        DB::table('ord_items')
            ->where('pk_item_id', $itemId)
            ->where('fk_order_number', $orderNumber)
            ->update([
                'unit_cost' => $uCost,
                'total_cost' => $tCost,
                'updated_at' => now(),
            ]);

        $itemIndex = (int)($itemData['item_index'] ?? 0);
        $providedMeta = [
            'materials' => $itemData['materials'] ?? [],
            'dimensions' => $itemData['dimensions'] ?? [],
            'area' => $itemData['area_sq_in'] ?? null,
            'shape_type' => $itemData['shape_type'] ?? null,
            'margin' => $itemData['margin'] ?? null,
        ];

        DB::table('ord_costing_itemized')->updateOrInsert(
            [
                'fk_order_number' => $orderNumber,
                'item_index' => $itemIndex,
            ],
            [
                'product_name' => $itemData['product_name'] ?? ('Item #' . ($itemIndex + 1)),
                'item_quantity' => $qty,
                'provided_items_meta' => json_encode($providedMeta),
                'shape_type' => $itemData['shape_type'] ?? 'rectangular_open_box',
                'margin' => (float)($itemData['margin'] ?? 1.5),
                'markers' => !empty($itemData['markers']) ? (is_string($itemData['markers']) ? $itemData['markers'] : json_encode($itemData['markers'])) : null,
                'marker_sources' => !empty($itemData['marker_sources']) ? (is_string($itemData['marker_sources']) ? $itemData['marker_sources'] : json_encode($itemData['marker_sources'])) : null,
                'custom_dimensions' => !empty($itemData['custom_dimensions']) ? (is_string($itemData['custom_dimensions']) ? $itemData['custom_dimensions'] : json_encode($itemData['custom_dimensions'])) : null,
                'area_overridden' => !empty($itemData['area_overridden']) ? 1 : 0,
                'changes_summary' => !empty($itemData['changes_summary']) ? (is_string($itemData['changes_summary']) ? $itemData['changes_summary'] : json_encode($itemData['changes_summary'])) : null,
                'total_calculated_cost' => $tCost,
                'saved_by_name' => $user->full_name,
                'saved_at' => now(),
                'updated_at' => now(),
            ]
        );

        return [
            'success' => true,
            'message' => "Costing saved for " . ($itemData['product_name'] ?? 'item') . " ($" . number_format($tCost, 2) . ")",
        ];
    }

    /**
     * Unsave / Reset costing for a single item back to original defaults.
     */
    public function unsaveSingleItemCosting(string $orderNumber, int $itemId, User $user): array
    {
        $item = DB::table('ord_items')->where('pk_item_id', $itemId)->where('fk_order_number', $orderNumber)->first();
        if (!$item) {
            throw new Exception("Item not found");
        }

        $orderIndex = (int)($item->order_index ?? 0);

        DB::table('ord_costing_itemized')
            ->where('fk_order_number', $orderNumber)
            ->where(function ($q) use ($orderIndex) {
                $q->where('item_index', $orderIndex);
            })
            ->delete();

        return [
            'success' => true,
            'message' => "Item costing reset to original order defaults.",
        ];
    }

    /**
     * Quick-add a custom material or accessory into the reference library.
     */
    public function quickAddMaterial(array $data, User $user): array
    {
        $label = trim($data['material_label']);
        $sku = !empty($data['sku']) ? trim($data['sku']) : ('MAT-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $label), 0, 4)) . '-' . rand(1000, 9999));
        $uom = $data['uom'] ?? 'sq_in';
        $cost = (float)$data['unit_cost'];
        $costPkr = round($cost * 289.8, 2);
        $type = $data['item_type'] ?? 'material';

        $existing = null;
        if (!empty($data['pk_material_id'])) {
            $existing = DB::table('ref_materials')->where('pk_material_id', (int)$data['pk_material_id'])->first();
        }
        if (!$existing && !empty($data['sku'])) {
            $existing = DB::table('ref_materials')
                ->where('sku', trim($data['sku']))
                ->orWhere('material_code', trim($data['sku']))
                ->first();
        }

        if ($existing) {
            DB::table('ref_materials')->where('pk_material_id', $existing->pk_material_id)->update([
                'material_label' => $label,
                'material_description' => $data['material_description'] ?? $label,
                'full_description' => $data['material_description'] ?? $label,
                'unit_cost' => $cost,
                'unit_cost_pkr' => $costPkr,
                'uom' => $uom,
                'item_type' => $type,
                'updated_by_name' => $user->full_name,
                'updated_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => "Material '{$label}' updated in library successfully.",
                'material' => [
                    'pk_material_id' => $existing->pk_material_id,
                    'sku' => $existing->sku,
                    'material_label' => $label,
                    'material_description' => $data['material_description'] ?? $label,
                    'unit_cost' => $cost,
                    'uom' => $uom,
                    'item_type' => $type,
                ],
            ];
        }

        $id = DB::table('ref_materials')->insertGetId([
            'sku' => $sku,
            'material_code' => $sku,
            'material_label' => $label,
            'material_description' => $data['material_description'] ?? $label,
            'full_description' => $data['material_description'] ?? $label,
            'unit_cost' => $cost,
            'unit_cost_pkr' => $costPkr,
            'uom' => $uom,
            'item_type' => $type,
            'is_active' => 1,
            'created_by_name' => $user->full_name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => "Material '{$label}' saved to library successfully.",
            'material' => [
                'pk_material_id' => $id,
                'sku' => $sku,
                'material_label' => $label,
                'material_description' => $data['material_description'] ?? $label,
                'unit_cost' => $cost,
                'uom' => $uom,
                'item_type' => $type,
            ],
        ];
    }

    /**
     * Save Fabrication or Stitching costs
     */
    public function saveFabricationCosts(string $orderNumber, array $costs, string $costHead, User $user): array
    {
        if (!AuthorizationService::canPerformAction($user, 'activity_wall', 'btn_save_fabrication')) {
            throw new Exception("Unauthorized: You do not have permission to save fabrication specifications.");
        }

        return DB::transaction(function () use ($orderNumber, $costs, $costHead, $user) {
            DB::table('ord_fabrication_cost')
                ->where('fk_order_number', $orderNumber)
                ->where('cost_head', $costHead)
                ->delete();

            $totalAmount = 0;
            foreach ($costs as $c) {
                $itemId = (int)($c['item_id'] ?? 0);
                $coverType = in_array($c['cover_type'] ?? '', ['standard', 'oversized']) ? $c['cover_type'] : 'standard';
                $coverLength = (float)($c['cover_length'] ?? 0);
                $costAmount = (float)($c['cost_amount'] ?? 0);
                $notes = $c['notes'] ?? '';

                if ($itemId > 0) {
                    $totalAmount += $costAmount;
                    DB::table('ord_fabrication_cost')->insert([
                        'fk_order_number' => $orderNumber,
                        'fk_item_id' => $itemId,
                        'fk_employee_id' => $user->pk_employee_id,
                        'cost_head' => $costHead,
                        'cover_type' => $coverType,
                        'cover_length' => $coverLength,
                        'cost_amount' => $costAmount,
                        'notes' => $notes,
                        'created_by' => $user->pk_employee_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // Record in prod_history
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 9, // FINANCE_CHANGE
                'fk_stage_id' => DB::table('prod_order_state')->where('pk_order_number', $orderNumber)->value('fk_current_stage_id') ?? 10,
                'fk_changed_by_employee_id' => $user->pk_employee_id,
                'description' => "Saved {$costHead} (Total: PKR " . number_format($totalAmount, 2) . ") by {$user->full_name}",
                'changed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => "{$costHead} saved successfully.",
            ];
        });
    }

    /**
     * Save Heat Weld seam costs
     */
    public function saveHeatWeldCosts(string $orderNumber, array $costs, float $rate, User $user): array
    {
        if (!AuthorizationService::canPerformAction($user, 'activity_wall', 'btn_save_heatweld')) {
            throw new Exception("Unauthorized: You do not have permission to save heat weld specifications.");
        }

        return DB::transaction(function () use ($orderNumber, $costs, $rate, $user) {
            DB::table('ord_fabrication_cost')
                ->where('fk_order_number', $orderNumber)
                ->where('cost_head', 'Heat Weld Cost')
                ->delete();

            $totalAmount = 0;
            foreach ($costs as $c) {
                $itemId = (int)($c['item_id'] ?? 0);
                $weldLength = (float)($c['weld_length'] ?? 0);
                $costAmount = (float)($c['cost_amount'] ?? ($weldLength * $rate));
                $notes = $c['notes'] ?? '';

                if ($itemId > 0) {
                    $totalAmount += $costAmount;
                    DB::table('ord_fabrication_cost')->insert([
                        'fk_order_number' => $orderNumber,
                        'fk_item_id' => $itemId,
                        'fk_employee_id' => $user->pk_employee_id,
                        'cost_head' => 'Heat Weld Cost',
                        'cover_type' => 'standard',
                        'cover_length' => $weldLength,
                        'cost_amount' => $costAmount,
                        'notes' => $notes,
                        'created_by' => $user->pk_employee_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // Record in prod_history
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 9, // FINANCE_CHANGE
                'fk_stage_id' => DB::table('prod_order_state')->where('pk_order_number', $orderNumber)->value('fk_current_stage_id') ?? 10,
                'fk_changed_by_employee_id' => $user->pk_employee_id,
                'description' => "Saved Heat Weld seam costs (Total: PKR " . number_format($totalAmount, 2) . " @ PKR {$rate}/ft) by {$user->full_name}",
                'changed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => 'Heat Weld seam costs saved successfully.',
            ];
        });
    }
}
