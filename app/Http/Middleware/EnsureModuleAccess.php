<?php

namespace App\Http\Middleware;

use App\Services\AuthorizationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    /**
     * Map of route name patterns to module_key in sys_modules
     */
    protected array $routeToModule = [
        'imports.' => 'xl_imports',
        'taskboard.' => 'activity_wall',
        'production.planning' => 'planning',
        'production.drawing' => 'drawing',
        'production.fabrication' => 'fabrication',
        'production.heatweld' => 'heatweld',
        'production.stitching' => 'stitching',
        'production.inspection' => 'inspection',
        'production.shipments' => 'shipments',
        'production.index' => 'production',
        'cost_validation.' => 'cost_validation',
        'materials.' => 'materials',
        'catalog_rules.' => 'catalog_rules',
        'items_catalog.' => 'items_catalog',
        'order_deletion.' => 'order_deletion',
        'logistics.' => 'logistics_mod',
        'requisition_lifecycle.' => 'requisition_lifecycle',
        'accounts.' => 'ledger',
        'financials.' => 'ledger',
        'printables.po' => 'printables_po',
        'printables.ps' => 'printables_slip',
        'history.' => 'history',
        'events.' => 'events',
        'users.' => 'users',
        'settings.' => 'settings',
        'webmail.' => 'webmail',
    ];

    /**
     * Common user-utility and profile routes exempt from module blocking
     */
    protected array $exemptRoutes = [
        'profile.',
        'api.timezones',
        'api.user.preferences',
        'api.user.timezone',
        'api.notifications.',
        'logout',
        'login',
        'home',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        // Super Admin always bypasses all module and action checks
        if (AuthorizationService::isSuperAdmin($user)) {
            return $next($request);
        }

        $routeName = $request->route()?->getName() ?? '';

        // Check if route is universally exempt for authenticated users
        foreach ($this->exemptRoutes as $exempt) {
            if ($routeName === $exempt || str_starts_with($routeName, $exempt)) {
                return $next($request);
            }
        }

        $targetModule = null;
        if (!empty($routeName)) {
            foreach ($this->routeToModule as $pattern => $modKey) {
                if ($routeName === $pattern || str_starts_with($routeName, $pattern)) {
                    $targetModule = $modKey;
                    break;
                }
            }
        }

        if (!$targetModule) {
            $path = trim($request->path(), '/');
            $firstSegment = explode('/', $path)[0] ?? '';
            $pathToModule = [
                'users' => 'users',
                'taskboard' => 'activity_wall',
                'cost-validation' => 'cost_validation',
                'cost_validation' => 'cost_validation',
                'materials' => 'materials',
                'catalog-rules' => 'catalog_rules',
                'catalog_rules' => 'catalog_rules',
                'items-catalog' => 'items_catalog',
                'items_catalog' => 'items_catalog',
                'order-deletion' => 'order_deletion',
                'order_deletion' => 'order_deletion',
                'logistics' => 'logistics_mod',
                'requisition-lifecycle' => 'requisition_lifecycle',
                'requisition_lifecycle' => 'requisition_lifecycle',
                'accounts' => 'ledger',
                'financials' => 'ledger',
                'history' => 'history',
                'events' => 'events',
                'settings' => 'settings',
                'webmail' => 'webmail',
                'planning' => 'planning',
                'drawing' => 'drawing',
                'fabrication' => 'fabrication',
                'heatweld' => 'heatweld',
                'stitching' => 'stitching',
                'inspection' => 'inspection',
                'shipments' => 'shipments',
                'update-log' => 'update_log',
            ];
            if (isset($pathToModule[$firstSegment])) {
                $targetModule = $pathToModule[$firstSegment];
            }
        }

        if ($targetModule) {
            $method = strtoupper($request->method());
            $lowerRoute = strtolower($routeName);

            $action = match ($method) {
                'GET', 'HEAD' => 'view',
                'DELETE' => 'delete',
                'PUT', 'PATCH' => 'edit',
                'POST' => (str_contains($lowerRoute, 'delete') || str_contains($lowerRoute, 'destroy') || str_contains($lowerRoute, 'purge'))
                    ? 'delete'
                    : 'modify', // Allows if either can_create or can_edit is true
                default => 'view',
            };

            if (!AuthorizationService::canUser($user, $targetModule, $action)) {
                $readableAction = match($action) {
                    'delete' => 'deletion',
                    'edit' => 'editing',
                    'modify' => 'creation or editing',
                    'create' => 'creation',
                    default => 'viewing',
                };

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => "Unauthorized: You do not have {$readableAction} permissions for the '{$targetModule}' module.",
                    ], 403);
                }

                abort(403, "Access restricted: You do not have permission to perform {$readableAction} in the '{$targetModule}' module. Please contact your administrator.");
            }
        }

        return $next($request);
    }
}
