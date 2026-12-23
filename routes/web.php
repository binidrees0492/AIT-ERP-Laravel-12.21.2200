<?php

use App\Http\Controllers\AccountsController;
use App\Http\Controllers\AuditHistoryController;
use App\Http\Controllers\CatalogRulesController;
use App\Http\Controllers\CostValidationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiagnosticsController;
use App\Http\Controllers\FinancialsController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ItemsCatalogController;
use App\Http\Controllers\LogisticsController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ModuleStageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderDeletionController;
use App\Http\Controllers\OrderPurgeController;
use App\Http\Controllers\PrintablesController;
use App\Http\Controllers\ProductionDepartmentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RequisitionLifecycleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TaskboardController;
use App\Http\Controllers\TeamAccessController;
use App\Http\Controllers\UpdateLogController;
use App\Http\Controllers\UserPreferenceController;
use App\Http\Controllers\WebmailController;
use App\Http\Controllers\WorkflowStageController;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Root route redirects directly to Dashboard (if authenticated) or Login
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

// Authenticated ERP Workspace
Route::middleware(['auth'])->group(function () {
    // 📋 Control Center / Activity Board (Default landing page — Personal Taskboard)
    Route::get('/dashboard', [TaskboardController::class, 'index'])->name('dashboard');

    // 📧 Outlook Webmail Suite & Email Alert Center
    Route::prefix('webmail')->name('webmail.')->group(function () {
        Route::get('/', [WebmailController::class, 'index'])->name('index');
        Route::get('/emails', [WebmailController::class, 'apiEmails'])->name('emails');
        Route::get('/emails/{id}', [WebmailController::class, 'apiEmail'])->name('email');
        Route::post('/send', [WebmailController::class, 'apiSend'])->name('send');
        Route::post('/emails/{id}/read', [WebmailController::class, 'apiToggleRead'])->name('read');
        Route::post('/emails/{id}/flag', [WebmailController::class, 'apiToggleFlag'])->name('flag');
        Route::post('/emails/{id}/move', [WebmailController::class, 'apiMoveFolder'])->name('move');
        Route::post('/emails/{id}/tags', [WebmailController::class, 'apiSaveTags'])->name('tags');
        Route::post('/tags', [WebmailController::class, 'apiSaveTag'])->name('tags.save');
        Route::get('/dashboard', [WebmailController::class, 'apiDashboard'])->name('dashboard');
    });

    // 📥 Order Importer & Manual Entry Suite (Active Module 1)
    Route::prefix('imports')->name('imports.')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::post('/upload', [ImportController::class, 'upload'])->name('upload');
        Route::post('/sample', [ImportController::class, 'sample'])->name('sample');
        Route::post('/manual-order', [ImportController::class, 'saveManualOrder'])->name('manual.save');
        Route::get('/manual-order/{orderNumber}', [ImportController::class, 'getOrderForEdit'])->name('manual.show');
        Route::get('/{orderNumber}', [ImportController::class, 'show'])->name('show');
        Route::post('/{orderNumber}/stage', [ImportController::class, 'updateStage'])->name('updateStage');
        Route::delete('/{orderNumber}', [ImportController::class, 'destroy'])->name('destroy');
    });

    // 📋 Activity Board / Taskboard (Module 2)
    Route::prefix('taskboard')->name('taskboard.')->group(function () {
        Route::get('/', [TaskboardController::class, 'index'])->name('index');
        Route::get('/orders/{orderNumber}', [TaskboardController::class, 'details'])->name('details');
        Route::post('/orders/{orderNumber}/stage', [TaskboardController::class, 'updateStage'])->name('updateStage');
        Route::post('/orders/{orderNumber}/assignments', [TaskboardController::class, 'updateAssignments'])->name('updateAssignments');
        Route::post('/orders/{orderNumber}/logistics', [TaskboardController::class, 'updateLogistics'])->name('updateLogistics');
        Route::post('/orders/{orderNumber}/finance', [TaskboardController::class, 'updateFinance'])->name('updateFinance');
        Route::post('/orders/{orderNumber}/note', [TaskboardController::class, 'addNote'])->name('addNote');
        Route::post('/orders/{orderNumber}/bom', [TaskboardController::class, 'saveBom'])->name('saveBom');
        Route::post('/orders/{orderNumber}/items/{itemId}/save', [TaskboardController::class, 'saveItemCosting'])->name('saveItemCosting');
        Route::post('/orders/{orderNumber}/items/{itemId}/unsave', [TaskboardController::class, 'unsaveItemCosting'])->name('unsaveItemCosting');
        Route::post('/materials/quick-add', [TaskboardController::class, 'quickAddMaterial'])->name('quickAddMaterial');
        Route::post('/orders/{orderNumber}/fabrication-costs', [TaskboardController::class, 'saveFabricationCosts'])->name('saveFabricationCosts');
        Route::post('/orders/{orderNumber}/heatweld-costs', [TaskboardController::class, 'saveHeatWeldCosts'])->name('saveHeatWeldCosts');
    });

    // 🏭 Production Workstations (Unified Department Engine)
    Route::get('/planning', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'planning'))->name('production.planning');
    Route::get('/drawing', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'drawing'))->name('production.drawing');
    Route::get('/fabrication', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'fabrication'))->name('production.fabrication');
    Route::get('/heatweld', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'heatweld'))->name('production.heatweld');
    Route::get('/stitching', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'stitching'))->name('production.stitching');
    Route::get('/inspection', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'inspection'))->name('production.inspection');
    Route::get('/shipments', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'shipments'))->name('production.shipments');
    Route::get('/production', fn(Request $r, ProductionDepartmentController $c) => $c->showDepartment($r, 'production'))->name('production.index');

    Route::prefix('production')->name('production.')->group(function () {
        Route::post('/orders/{orderNumber}/stage', [ProductionDepartmentController::class, 'transitionStage'])->name('stage');
        Route::post('/orders/{orderNumber}/assignments', [ProductionDepartmentController::class, 'updateAssignments'])->name('assignments');
    });

    // ⚖️ Commercial Cost Validation (Stage 12 / USD Quotation Verification)
    Route::prefix('cost-validation')->name('cost_validation.')->group(function () {
        Route::get('/', [CostValidationController::class, 'index'])->name('index');
        Route::get('/orders/{orderNumber}', [CostValidationController::class, 'show'])->name('show');
    });

    // 🧱 Product Cost & Material BOM (Stage 31 / Factory Shop-Floor in PKR)
    Route::prefix('materials')->name('materials.')->group(function () {
        Route::get('/', [MaterialController::class, 'index'])->name('index');
        Route::get('/orders/{orderNumber}', [MaterialController::class, 'show'])->name('show');
        Route::post('/orders/{orderNumber}/reconcile', [MaterialController::class, 'saveReconciliation'])->name('reconcile');
        Route::post('/orders/{orderNumber}/requisition', [MaterialController::class, 'createRequisition'])->name('requisition');
    });

    // 🎛️ Catalog & Rules Manager Module
    Route::prefix('catalog-rules')->name('catalog_rules.')->group(function () {
        Route::get('/', [CatalogRulesController::class, 'index'])->name('index');
    });

    // 📦 Items Catalog & SKU Engine
    Route::prefix('items-catalog')->name('items_catalog.')->group(function () {
        Route::get('/', [ItemsCatalogController::class, 'index'])->name('index');
    });

    // 🗑️ Order Deletion & Purge Engine
    Route::prefix('order-deletion')->name('order_deletion.')->group(function () {
        Route::get('/', [OrderDeletionController::class, 'index'])->name('index');
    });

    // 🚚 Logistics & Store 2.0 Command Center
    Route::prefix('logistics')->name('logistics.')->group(function () {
        Route::get('/', [LogisticsController::class, 'index'])->name('index');
        Route::post('/adjust-stock', [LogisticsController::class, 'adjustStock'])->name('adjustStock');
        Route::post('/requisitions/{id}/issue', [LogisticsController::class, 'issueRequisition'])->name('issueRequisition');
        Route::post('/purchase-orders', [LogisticsController::class, 'createPurchaseOrder'])->name('createPo');
    });
    Route::get('/logistics_mod', fn() => redirect()->route('logistics.index'));

    // 🔄 Requisition & Fulfillment Lifecycle (9-Step State Machine)
    Route::prefix('requisition_lifecycle')->name('requisition_lifecycle.')->group(function () {
        Route::get('/', [RequisitionLifecycleController::class, 'index'])->name('index');
    });

    // 💰 Financial Ledger & Reconciliation
    Route::prefix('accounts')->name('accounts.')->group(function () {
        Route::get('/', [AccountsController::class, 'index'])->name('index');
    });
    Route::post('/api/accounts/reconcile', [AccountsController::class, 'quickReconcile'])->name('api.accounts.reconcile');
    Route::post('/api/accounts/dispute', [AccountsController::class, 'quickDispute'])->name('api.accounts.dispute');
    Route::post('/api/accounts/invoice', [AccountsController::class, 'saveInvoice'])->name('api.accounts.invoice');
    Route::post('/api/accounts/update', [AccountsController::class, 'updateLedger'])->name('api.accounts.update');

    // 💵 Production Cost Master Data
    Route::prefix('financials')->name('financials.')->group(function () {
        Route::get('/', [FinancialsController::class, 'index'])->name('index');
    });
    Route::post('/api/financials/categories/save', [FinancialsController::class, 'saveCategory'])->name('api.financials.categories.save');
    Route::delete('/api/financials/categories/{id}', [FinancialsController::class, 'deleteCategory'])->name('api.financials.categories.delete');
    Route::post('/api/financials/costs/save', [FinancialsController::class, 'saveCost'])->name('api.financials.costs.save');
    Route::delete('/api/financials/costs/{id}', [FinancialsController::class, 'deleteCost'])->name('api.financials.costs.delete');

    // 🖨️ Printable Documents (Purchase Orders & Package Slips)
    Route::get('/purchase-order/{orderNumber?}', [PrintablesController::class, 'purchaseOrder'])->name('printables.po');
    Route::get('/printables/po/{orderNumber?}', [PrintablesController::class, 'purchaseOrder'])->name('printables.po.alt');
    Route::get('/package-slip/{orderNumber?}', [PrintablesController::class, 'packageSlip'])->name('printables.ps');
    Route::get('/printables/ps/{orderNumber?}', [PrintablesController::class, 'packageSlip'])->name('printables.ps.alt');
    Route::get('/api/order-data/{orderNumber}', [PrintablesController::class, 'getOrderData'])->name('api.order_data');

    // 🩺 System Diagnostics & Route Checker
    Route::get('/diagnostics', [DiagnosticsController::class, 'index'])->name('diagnostics.index');
    Route::get('/route-checker', [DiagnosticsController::class, 'index'])->name('diagnostics.checker');
    Route::get('/api/diagnostics/ping', [DiagnosticsController::class, 'ping'])->name('api.diagnostics.ping');

    // 📜 Audit History & Financial Ledger
    Route::prefix('history')->name('history.')->group(function () {
        Route::get('/', [AuditHistoryController::class, 'history'])->name('index');
        Route::get('/orders/{orderNumber}/packing-slip', [AuditHistoryController::class, 'printablePackingSlip'])->name('packingSlip');
    });

    // 🔴 Live Audit Events Stream
    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/', [AuditHistoryController::class, 'events'])->name('index');
    });
    Route::get('/audit-stream', fn() => redirect()->route('events.index'));

    // 🔔 Notifications & Subscribed Events Center
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
    });

    // 👥 Team & RBAC / ABAC Permissions
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [TeamAccessController::class, 'index'])->name('index');
        Route::post('/save', [TeamAccessController::class, 'saveEmployee'])->name('save');
        Route::get('/{id}/grants', [TeamAccessController::class, 'getUserGrants'])->name('grants');
        Route::post('/{id}/grants', [TeamAccessController::class, 'saveUserModuleGrant'])->name('grants.save');
        Route::post('/{id}/batch-save', [TeamAccessController::class, 'saveUserBatchGrants'])->name('batch_save');
        Route::post('/{id}/apply-role-preset', [TeamAccessController::class, 'applyRolePresetToUser'])->name('apply_role_preset');
        Route::post('/{id}/grants/{moduleId}/reset', [TeamAccessController::class, 'resetUserModuleGrant'])->name('grants.reset');
        Route::post('/{id}/toggle-jump', [TeamAccessController::class, 'toggleJumpStage'])->name('toggle_jump');
        Route::post('/{id}/toggle-financials', [TeamAccessController::class, 'toggleFinancials'])->name('toggle_financials');
        Route::post('/{id}/copy-grants', [TeamAccessController::class, 'copyGrants'])->name('copy_grants');
        Route::post('/{id}/reset-all-grants', [TeamAccessController::class, 'resetAllGrants'])->name('reset_all_grants');
        Route::post('/{id}/workstation-components', [TeamAccessController::class, 'saveUserWorkstationComponents'])->name('workstation_components.save');
        Route::delete('/{id}', [TeamAccessController::class, 'deleteUser'])->name('delete');
        Route::post('/bulk-delete', [TeamAccessController::class, 'bulkDeleteUsers'])->name('bulk_delete');

        // Role-based permissions & configuration routes
        Route::get('/roles/{id}/grants', [TeamAccessController::class, 'getRoleGrants'])->name('roles.grants');
        Route::post('/roles/{id}/grants', [TeamAccessController::class, 'saveRoleModuleGrant'])->name('roles.grants.save');
        Route::post('/roles/{id}/settings', [TeamAccessController::class, 'saveRoleSettings'])->name('roles.settings.save');
        Route::post('/roles/{id}/batch-save', [TeamAccessController::class, 'saveRoleBatchGrants'])->name('roles.batch_save');
        Route::post('/roles/{id}/workstation-components', [TeamAccessController::class, 'saveRoleWorkstationComponents'])->name('roles.workstation_components.save');
    });

    // ⚙️ Stage & Workflow Pipeline Management (Separate Module)
    Route::prefix('stages')->name('stages.')->group(function () {
        Route::get('/', [WorkflowStageController::class, 'index'])->name('index');
        Route::post('/save', [WorkflowStageController::class, 'saveStage'])->name('save');
    });

    // 🔀 Module Stages & Depiction Scope Configuration (Separate Module)
    Route::prefix('module-stages')->name('module_stages.')->group(function () {
        Route::get('/', [ModuleStageController::class, 'index'])->name('index');
    });

    // 🧩 Modules Registry & Navbar Visibility Management (Separate CRUD Module)
    Route::prefix('modules')->name('modules.')->group(function () {
        Route::get('/', [ModuleController::class, 'index'])->name('index');
        Route::post('/save', [ModuleController::class, 'save'])->name('save');
        Route::post('/{id}/toggle', [ModuleController::class, 'toggleFlag'])->name('toggle');
        Route::delete('/{id}', [ModuleController::class, 'destroy'])->name('destroy');
    });

    // 👤 Standalone Admin/Super Admin RBAC & Employee Modules
    Route::get('/employees', [TeamAccessController::class, 'employees'])->name('employees.index');
    Route::get('/access/roles', [TeamAccessController::class, 'roles'])->name('access.roles');
    Route::get('/access/workstation-tools', [TeamAccessController::class, 'workstationTools'])->name('access.tools');

    // 🕒 Prompt-by-Prompt Update Log & Chronological Changelog
    Route::prefix('update-log')->name('update_log.')->group(function () {
        Route::get('/', [UpdateLogController::class, 'index'])->name('index');
    });

    // 🛠️ Company & Global ERP Settings
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::post('/update', [SettingsController::class, 'update'])->name('update');
    });

    // 🗑️ Super Admin Order Purge & Full Wipe Suite
    Route::prefix('system')->name('system.')->group(function () {
        Route::delete('/orders/{orderNumber}/hard-delete', [OrderPurgeController::class, 'hardDelete'])->name('orders.hardDelete');
        Route::delete('/orders/{orderNumber}/hard-delete-alias', [OrderPurgeController::class, 'hardDelete'])->name('orders.hard-delete');
        Route::post('/orders/full-wipe', [OrderPurgeController::class, 'fullWipe'])->name('orders.fullWipe');
        Route::post('/orders/full-wipe-alias', [OrderPurgeController::class, 'fullWipe'])->name('orders.full-wipe');
    });

    // 👤 Profile Settings
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // 🌐 AJAX API Endpoints for Customizers, Notifications, and Modals
    Route::prefix('api')->name('api.')->group(function () {
        // Theme & Timezone Preferences
        Route::get('/timezones', [UserPreferenceController::class, 'getTimezones'])->name('timezones');
        Route::post('/user/preferences', [UserPreferenceController::class, 'updatePreferences'])->name('user.preferences');
        Route::post('/user/timezone', [UserPreferenceController::class, 'updateTimezone'])->name('user.timezone');

        // Top Navbar Notifications Popover
        Route::get('/notifications/feed', [UserPreferenceController::class, 'getNotificationFeed'])->name('notifications.feed');
        Route::post('/notifications/mark-read', [UserPreferenceController::class, 'markNotificationRead'])->name('notifications.mark_read');
        Route::post('/notifications/archive', [UserPreferenceController::class, 'archiveNotifications'])->name('notifications.archive');

        // Catalog & Rules APIs
        Route::prefix('catalog-rules')->name('catalog_rules.')->group(function () {
            Route::get('/materials', [CatalogRulesController::class, 'apiMaterials'])->name('materials');
            Route::get('/category-rules', [CatalogRulesController::class, 'apiCategoryRules'])->name('category_rules');
            Route::post('/category-rules', [CatalogRulesController::class, 'apiSaveCategoryRule'])->name('category_rules.save');
            Route::delete('/category-rules/{id}', [CatalogRulesController::class, 'apiDeleteCategoryRule'])->name('category_rules.delete');
            Route::get('/cost-rules', [CatalogRulesController::class, 'apiCostRules'])->name('cost_rules');
            Route::post('/cost-rules', [CatalogRulesController::class, 'apiSaveCostRule'])->name('cost_rules.save');
            Route::delete('/cost-rules/{id}', [CatalogRulesController::class, 'apiDeleteCostRule'])->name('cost_rules.delete');
            Route::get('/lookup-rules', [CatalogRulesController::class, 'apiLookupRules'])->name('lookup_rules');
            Route::post('/lookup-rules', [CatalogRulesController::class, 'apiSaveLookupRule'])->name('lookup_rules.save');
            Route::delete('/lookup-rules/{id}', [CatalogRulesController::class, 'apiDeleteLookupRule'])->name('lookup_rules.delete');
            Route::get('/filter-rules', [CatalogRulesController::class, 'apiFilterRules'])->name('filter_rules');
            Route::post('/filter-rules', [CatalogRulesController::class, 'apiSaveFilterRule'])->name('filter_rules.save');
            Route::delete('/filter-rules/{id}', [CatalogRulesController::class, 'apiDeleteFilterRule'])->name('filter_rules.delete');
            Route::post('/categories', [CatalogRulesController::class, 'apiSaveCategory'])->name('categories.save');
            Route::delete('/categories/{id}', [CatalogRulesController::class, 'apiDeleteCategory'])->name('categories.delete');
        });

        // Items Catalog APIs
        Route::prefix('items-catalog')->name('items_catalog.')->group(function () {
            Route::post('/save', [ItemsCatalogController::class, 'save'])->name('save');
            Route::post('/{id}/default', [ItemsCatalogController::class, 'setDefault'])->name('set_default');
            Route::delete('/{id}', [ItemsCatalogController::class, 'delete'])->name('delete');
        });

        // Order Deletion APIs
        Route::prefix('order-deletion')->name('order_deletion.')->group(function () {
            Route::post('/analyze', [OrderDeletionController::class, 'analyze'])->name('analyze');
            Route::post('/purge', [OrderDeletionController::class, 'purge'])->name('purge');
            Route::post('/clean-orphans', [OrderDeletionController::class, 'cleanOrphans'])->name('clean_orphans');
            Route::get('/audit', [OrderDeletionController::class, 'auditHistory'])->name('audit');
        });

        // Requisition Lifecycle APIs
        Route::prefix('requisition-lifecycle')->name('requisition_lifecycle.')->group(function () {
            Route::post('/create', [RequisitionLifecycleController::class, 'create'])->name('create');
            Route::post('/{id}/authorize', [RequisitionLifecycleController::class, 'authorizeRequest'])->name('authorize');
            Route::post('/{id}/start-picking', [RequisitionLifecycleController::class, 'startPicking'])->name('start_picking');
            Route::post('/items/{id}/pick', [RequisitionLifecycleController::class, 'pickItem'])->name('pick_item');
            Route::post('/{id}/fulfill', [RequisitionLifecycleController::class, 'completeFulfillment'])->name('complete_fulfillment');
        });

        // Module Stages APIs
        Route::prefix('module-stages')->name('module_stages.')->group(function () {
            Route::post('/save', [ModuleStageController::class, 'save'])->name('save');
        });

        // Update Log APIs
        Route::prefix('update-log')->name('update_log.')->group(function () {
            Route::post('/create', [UpdateLogController::class, 'create'])->name('create');
        });
    });
});

require __DIR__.'/auth.php';
