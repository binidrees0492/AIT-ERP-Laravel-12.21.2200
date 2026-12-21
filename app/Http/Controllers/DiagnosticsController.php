<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DiagnosticsController extends Controller
{
    /**
     * Enterprise System Diagnostics & Route Checker
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'settings') || (!AuthorizationService::isAdmin($user) && $user?->fk_role_id != 1)) {
            abort(403, 'Unauthorized: Diagnostics requires Administrator authority.');
        }

        $coreTables = [
            'ord_orders',
            'ord_items',
            'ord_item_attributes',
            'ord_billing_details',
            'ord_costing_itemized',
            'ord_deletion_audit_log',
            'ord_invoices',
            'prod_order_state',
            'prod_stages',
            'prod_assignments',
            'prod_history',
            'sys_employees',
            'sys_roles',
            'sys_departments',
            'sys_designations',
            'sys_module_stages',
            'sys_timezones',
            'sys_update_logs',
            'sys_company_settings',
            'ref_materials',
            'ref_categories',
            'ref_cost_categories',
            'ref_production_costs',
            'ref_cost_mapping_rules',
            'cat_items_catalog',
            'cfg_category_rules',
            'cfg_quantity_lookup_rules',
            'cfg_filter_rules',
            'inv_issue_requests',
            'inv_issue_request_items',
        ];

        $tableStatuses = [];
        $startTime = microtime(true);
        $dbConnected = false;
        $dbError = null;

        try {
            DB::connection()->getPdo();
            $dbConnected = true;
            $dbLatencyMs = round((microtime(true) - $startTime) * 1000, 2);

            foreach ($coreTables as $tbl) {
                $exists = Schema::hasTable($tbl);
                $count = $exists ? DB::table($tbl)->count() : 0;
                $tableStatuses[] = [
                    'table_name' => $tbl,
                    'exists' => $exists,
                    'row_count' => $count,
                ];
            }
        } catch (\Throwable $e) {
            $dbError = $e->getMessage();
            $dbLatencyMs = 0;
        }

        // Directories check
        $directories = [
            'storage/framework/cache' => is_writable(storage_path('framework/cache')),
            'storage/framework/sessions' => is_writable(storage_path('framework/sessions')),
            'storage/framework/views' => is_writable(storage_path('framework/views')),
            'storage/logs' => is_writable(storage_path('logs')),
        ];

        // PHP Environment
        $extensions = ['pdo_mysql', 'mbstring', 'openssl', 'json', 'gd', 'bcmath', 'curl'];
        $extStatuses = [];
        foreach ($extensions as $ext) {
            $extStatuses[$ext] = extension_loaded($ext);
        }

        // Routes count
        $routeCount = count(Route::getRoutes()->getRoutes());

        return Inertia::render('Diagnostics/Index', [
            'db_connected' => $dbConnected,
            'db_latency_ms' => $dbLatencyMs ?? 0,
            'db_name' => config('database.connections.mysql.database'),
            'db_error' => $dbError,
            'tables' => $tableStatuses,
            'directories' => $directories,
            'php_version' => PHP_VERSION,
            'extensions' => $extStatuses,
            'routes_count' => $routeCount,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'PHP CLI / Built-in',
        ]);
    }

    /**
     * Quick Ping API
     */
    public function ping(): JsonResponse
    {
        $start = microtime(true);
        $count = DB::table('ord_orders')->count();
        $ms = round((microtime(true) - $start) * 1000, 2);

        return response()->json([
            'success' => true,
            'orders_count' => $count,
            'latency_ms' => $ms,
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
