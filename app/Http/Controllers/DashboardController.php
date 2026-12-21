<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Render the main ERP operational dashboard with live database telemetry.
     */
    public function index(Request $request): Response
    {
        // 1. Metric counters from ord_orders & production tables
        $totalOrders = DB::table('ord_orders')
            ->where(function ($q) {
                $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
            })
            ->count();

        $activeProductionOrders = DB::table('prod_order_state as pos')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->whereNotIn('ps.stage_name', ['Delivered', 'Cancelled', 'Closed'])
            ->count();

        $deliveredOrders = DB::table('prod_order_state as pos')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->whereIn('ps.stage_name', ['Delivered', 'Completed', 'Closed'])
            ->count();

        $rushOrders = DB::table('ord_orders')
            ->where(function ($q) {
                $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
            })
            ->where('shipping_priority', 'like', '%Rush%')
            ->count();

        $reconciliationOrders = DB::table('ord_orders')
            ->where(function ($q) {
                $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
            })
            ->where(function ($q) {
                $q->whereIn('reconciliation_status', ['conflict', 'dispute', 'reconciled', 'invoice_submitted'])
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('prod_order_state as pos')
                            ->join('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
                            ->whereColumn('pos.pk_order_number', 'ord_orders.pk_order_number')
                            ->whereIn('ps.stage_name', ['Reconciliation', 'Reconcile Dispute', 'Materialized']);
                    });
            })
            ->count();

        $totalCatalogItems = DB::table('cat_items_catalog')
            ->where('is_active', 1)
            ->count();

        $activeEmployees = DB::table('sys_employees')
            ->where('is_active', 1)
            ->count();

        // 2. Recent Orders (high density display)
        $recentOrders = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as pos', 'pos.pk_order_number', '=', 'o.pk_order_number')
            ->leftJoin('prod_stages as ps', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->select(
                'o.pk_order_number',
                'o.customer_name',
                'o.order_date',
                'o.due_date',
                'o.order_status',
                'o.shipping_priority',
                'ps.stage_name',
                'ps.color_code as stage_color'
            )
            ->where(function ($q) {
                $q->whereNull('o.is_deleted')->orWhere('o.is_deleted', 0);
            })
            ->orderBy('o.order_date', 'desc')
            ->limit(10)
            ->get();

        // 3. Stage counts directly mapped from prod_stages with exact colors & icons
        $stageCounts = DB::table('prod_stages as ps')
            ->leftJoin('prod_order_state as pos', 'pos.fk_current_stage_id', '=', 'ps.pk_stage_id')
            ->where('ps.is_active', 1)
            ->select(
                'ps.pk_stage_id',
                'ps.stage_name',
                'ps.color_code',
                'ps.icon_class',
                'ps.timeline_group',
                'ps.stage_order',
                DB::raw('COUNT(pos.pk_order_number) as count')
            )
            ->groupBy('ps.pk_stage_id', 'ps.stage_name', 'ps.color_code', 'ps.icon_class', 'ps.timeline_group', 'ps.stage_order')
            ->orderBy('ps.stage_order', 'asc')
            ->get();

        // 4. Recent Production Activity History
        $recentActivity = DB::table('prod_history as ph')
            ->leftJoin('ref_history_actions as rha', 'ph.fk_action_id', '=', 'rha.pk_history_action_id')
            ->leftJoin('sys_employees as se', 'ph.fk_changed_by_employee_id', '=', 'se.pk_employee_id')
            ->select(
                'ph.pk_history_id',
                'ph.fk_order_number',
                'rha.action_name',
                'se.full_name as employee_name',
                'ph.description',
                'ph.changed_at'
            )
            ->orderBy('ph.changed_at', 'desc')
            ->limit(10)
            ->get();

        return Inertia::render('Dashboard', [
            'metrics' => [
                'total_orders' => $totalOrders,
                'active_production' => $activeProductionOrders,
                'delivered_orders' => $deliveredOrders,
                'rush_orders' => $rushOrders,
                'reconciliation_orders' => $reconciliationOrders,
                'catalog_items' => $totalCatalogItems,
                'active_employees' => $activeEmployees,
            ],
            'recent_orders' => $recentOrders,
            'stage_counts' => $stageCounts,
            'recent_activity' => $recentActivity,
        ]);
    }
}
