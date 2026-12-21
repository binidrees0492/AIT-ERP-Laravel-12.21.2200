<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuditHistoryService
{
    /**
     * Get financial order history and ledger metrics
     */
    public function getHistoryTelemetry(?User $user): array
    {
        $canView = AuthorizationService::canViewFinancials($user);

        $totalRevenue = DB::table('ord_billing_details')
            ->where('billing_type', 'Total')
            ->sum('billing_value');

        $totalPaymentReceived = DB::table('ord_orders')
            ->sum('payment_received');

        $disputedOrdersCount = DB::table('ord_orders')
            ->where('reconciliation_status', 'Disputed')
            ->count();

        $reconciledOrdersCount = DB::table('ord_orders')
            ->where('reconciliation_status', 'Reconciled')
            ->count();

        return [
            'total_revenue' => $canView ? round((float)$totalRevenue, 2) : 0,
            'payment_received' => $canView ? round((float)$totalPaymentReceived, 2) : 0,
            'disputed_count' => $disputedOrdersCount,
            'reconciled_count' => $reconciledOrdersCount,
            'can_view_amounts' => $canView,
        ];
    }

    /**
     * Get financial order list
     */
    public function getHistoryOrders(?User $user, ?string $search = null, ?string $statusFilter = null, int $limit = 50): array
    {
        $canView = AuthorizationService::canViewFinancials($user);

        $query = DB::table('ord_orders')
            ->leftJoin('prod_order_state', 'prod_order_state.pk_order_number', '=', 'ord_orders.pk_order_number')
            ->leftJoin('prod_stages', 'prod_stages.pk_stage_id', '=', 'prod_order_state.fk_current_stage_id')
            ->select(
                'ord_orders.pk_order_number',
                'ord_orders.customer_name',
                'ord_orders.vendor_name',
                'ord_orders.shipping_priority',
                'ord_orders.order_date',
                'ord_orders.order_status',
                'ord_orders.reconciliation_status',
                'ord_orders.materialized_amount',
                'ord_orders.payment_received',
                'ord_orders.dispute_reason',
                'prod_stages.pk_stage_id as stage_id',
                'prod_stages.stage_name',
                'prod_stages.color_code as stage_color',
                'prod_stages.icon_class as stage_icon'
            );

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('ord_orders.pk_order_number', 'like', "%{$search}%")
                  ->orWhere('ord_orders.customer_name', 'like', "%{$search}%");
            });
        }

        if ($statusFilter) {
            $query->where('ord_orders.reconciliation_status', $statusFilter);
        }

        return $query->orderBy('ord_orders.order_date', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($o) use ($canView) {
                $totalVal = DB::table('ord_billing_details')
                    ->where('fk_order_number', $o->pk_order_number)
                    ->where('billing_type', 'Total')
                    ->value('billing_value') ?? 0;

                $itemsCount = DB::table('ord_items')->where('fk_order_number', $o->pk_order_number)->count();

                return [
                    'order_number' => $o->pk_order_number,
                    'customer_name' => $o->customer_name ?: 'Customer',
                    'vendor_name' => $o->vendor_name ?: 'Direct',
                    'order_date' => $o->order_date ? date('Y-m-d', strtotime($o->order_date)) : null,
                    'stage_name' => $o->stage_name ?: 'Reconciliation',
                    'stage_color' => $o->stage_color ?: '#7c3aed',
                    'stage_icon' => $o->stage_icon ?: 'fa-scale-balanced',
                    'items_count' => (int)$itemsCount,
                    'reconciliation_status' => $o->reconciliation_status ?: 'Pending',
                    'total_amount' => $canView ? round((float)$totalVal, 2) : 0,
                    'payment_received' => $canView ? round((float)$o->payment_received, 2) : 0,
                    'dispute_reason' => $o->dispute_reason ?? '',
                ];
            })
            ->toArray();
    }

    /**
     * Get combined chronological event stream (Production History, Auth Logs, and App User Activity)
     */
    public function getEventStream(?string $search = null, ?string $type = null, int $limit = 100): array
    {
        $events = [];
        $includeAll = !$type || $type === 'all';

        // 1. Production History
        if ($includeAll || $type === 'history') {
            $histQuery = DB::table('prod_history')
                ->leftJoin('ref_history_actions', 'ref_history_actions.pk_history_action_id', '=', 'prod_history.fk_action_id')
                ->leftJoin('prod_stages', 'prod_stages.pk_stage_id', '=', 'prod_history.fk_stage_id')
                ->leftJoin('sys_employees', 'sys_employees.pk_employee_id', '=', 'prod_history.fk_changed_by_employee_id')
                ->select(
                    'prod_history.pk_history_id as id',
                    'prod_history.fk_order_number as reference',
                    DB::raw("COALESCE(ref_history_actions.action_name, 'Action') as event_title"),
                    DB::raw("COALESCE(prod_stages.stage_name, 'Operations') as context"),
                    DB::raw("COALESCE(sys_employees.full_name, 'System') as user"),
                    'prod_history.description as details',
                    'prod_history.changed_at as timestamp',
                    DB::raw("'history' as source")
                );

            if ($search) {
                $histQuery->where(function ($q) use ($search) {
                    $q->where('prod_history.fk_order_number', 'like', "%{$search}%")
                      ->orWhere('ref_history_actions.action_name', 'like', "%{$search}%")
                      ->orWhere('prod_history.description', 'like', "%{$search}%")
                      ->orWhere('sys_employees.full_name', 'like', "%{$search}%");
                });
            }

            foreach ($histQuery->orderBy('prod_history.changed_at', 'desc')->limit($limit)->get() as $h) {
                $events[] = (array)$h;
            }
        }

        // 2. Auth Logs (logins, logouts)
        if ($includeAll || $type === 'auth') {
            $authQuery = DB::table('sys_auth_logs')
                ->select(
                    'pk_auth_log_id as id',
                    'email_address as reference',
                    'action_type as event_title',
                    'role_name as context',
                    'full_name as user',
                    'details',
                    'ip_address',
                    'user_agent',
                    'created_at as timestamp',
                    DB::raw("'auth' as source")
                );

            if ($search) {
                $authQuery->where(function ($q) use ($search) {
                    $q->where('email_address', 'like', "%{$search}%")
                      ->orWhere('action_type', 'like', "%{$search}%")
                      ->orWhere('full_name', 'like', "%{$search}%")
                      ->orWhere('ip_address', 'like', "%{$search}%");
                });
            }

            foreach ($authQuery->orderBy('created_at', 'desc')->limit($limit)->get() as $a) {
                $events[] = (array)$a;
            }
        }

        // 3. App Activity Logs (all user visits, actions, IPs, locations, browsers, 403 denials)
        if ($includeAll || $type === 'app_activity' || $type === 'security_403') {
            $actQuery = DB::table('sys_app_activity_logs')
                ->select(
                    'pk_activity_id as id',
                    'module_key as reference',
                    'event_type as event_title',
                    'role_name as context',
                    'employee_name as user',
                    'email_address',
                    'http_method',
                    'route_name',
                    'url',
                    'status_code',
                    'ip_address',
                    'location',
                    'browser',
                    'platform',
                    'device_type',
                    'description as details',
                    'metadata',
                    'created_at as timestamp',
                    DB::raw("CASE WHEN event_type = 'security_403' THEN 'security_403' ELSE 'app_activity' END as source")
                );

            if ($type === 'security_403') {
                $actQuery->where('event_type', 'security_403');
            }

            if ($search) {
                $actQuery->where(function ($q) use ($search) {
                    $q->where('employee_name', 'like', "%{$search}%")
                      ->orWhere('email_address', 'like', "%{$search}%")
                      ->orWhere('ip_address', 'like', "%{$search}%")
                      ->orWhere('location', 'like', "%{$search}%")
                      ->orWhere('module_key', 'like', "%{$search}%")
                      ->orWhere('url', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            foreach ($actQuery->orderBy('created_at', 'desc')->limit($limit)->get() as $act) {
                $row = (array)$act;
                if (!empty($row['metadata']) && is_string($row['metadata'])) {
                    $row['metadata'] = json_decode($row['metadata'], true);
                }
                $events[] = $row;
            }
        }

        // Sort descending by timestamp
        usort($events, function ($x, $y) {
            return strtotime($y['timestamp'] ?? 'now') - strtotime($x['timestamp'] ?? 'now');
        });

        return array_slice($events, 0, $limit);
    }

    /**
     * Get Printable Packing Slip data
     */
    public function getPackingSlip(string $orderNumber): ?array
    {
        $order = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();
        if (!$order) return null;

        $items = DB::table('ord_items')->where('fk_order_number', $orderNumber)->get();

        return [
            'order' => (array)$order,
            'items' => $items->map(fn($i) => (array)$i)->toArray(),
        ];
    }
}
