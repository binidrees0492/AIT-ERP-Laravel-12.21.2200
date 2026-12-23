<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\ModuleStageService;
use App\Services\TeamAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamAccessController extends Controller
{
    protected TeamAccessService $teamService;
    protected ModuleStageService $moduleStageService;

    public function __construct(TeamAccessService $teamService, ModuleStageService $moduleStageService)
    {
        $this->teamService = $teamService;
        $this->moduleStageService = $moduleStageService;
    }

    /**
     * Individual User Authorizations (RBAC) — Standalone Module
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'users')) {
            abort(403, 'Unauthorized module access.');
        }

        $lookups = $this->teamService->getLookups();
        $allEmployees = $this->teamService->getAllActiveEmployees();

        return Inertia::render('Users/Index', [
            'all_employees' => $allEmployees,
            'roles' => $lookups['roles'],
            'initial_employee_id' => $request->query('employee') ? (int) $request->query('employee') : null,
            'can_manage' => AuthorizationService::isAdmin($user),
        ]);
    }

    /**
     * Role Templates & Presets — Standalone Module
     */
    public function roles(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'users')) {
            abort(403, 'Unauthorized module access.');
        }

        $lookups = $this->teamService->getLookups();
        $employees = $this->teamService->getEmployees(null, null, null);

        return Inertia::render('Access/Roles', [
            'roles' => $lookups['roles'],
            'employees' => $employees,
            'initial_role_id' => $request->query('role') ? (int) $request->query('role') : null,
            'can_manage' => AuthorizationService::isAdmin($user),
        ]);
    }

    /**
     * Modal Tools & Action Buttons RBAC — Standalone Module
     */
    public function workstationTools(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'users')) {
            abort(403, 'Unauthorized module access.');
        }

        $lookups = $this->teamService->getLookups();

        return Inertia::render('Access/WorkstationTools', [
            'all_employees' => $this->teamService->getAllActiveEmployees(),
            'roles' => $lookups['roles'],
            'workstation_components' => $lookups['workstation_components'] ?? [],
            'initial_type' => in_array($request->query('type'), ['user', 'role'], true) ? $request->query('type') : 'user',
            'initial_id' => $request->query('id') ? (int) $request->query('id') : null,
            'can_manage' => AuthorizationService::isAdmin($user),
        ]);
    }

    /**
     * Employee Directory & Account Management — Standalone Module
     */
    public function employees(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'users')) {
            abort(403, 'Unauthorized module access.');
        }

        $search = $request->query('search');
        $deptId = $request->query('department') ? (int) $request->query('department') : null;
        $roleId = $request->query('role') ? (int) $request->query('role') : null;

        $employees = $this->teamService->getEmployees($search, $deptId, $roleId);
        $lookups = $this->teamService->getLookups();

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'roles' => $lookups['roles'],
            'departments' => $lookups['departments'],
            'filters' => [
                'search' => $search ?? '',
                'department' => $deptId ?? '',
                'role' => $roleId ?? '',
            ],
            'can_manage' => AuthorizationService::isAdmin($user),
        ]);
    }

    /**
     * Create or update employee
     */
    public function saveEmployee(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $data = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:150',
            'employee_code' => 'nullable|string|max:50',
            'department_id' => 'nullable|integer',
            'role_id' => 'required|integer',
            'hide_financials' => 'nullable|boolean',
            'can_jump_stage' => 'nullable|boolean',
            'assignment_modal_permissions' => 'nullable|array',
            'password' => 'nullable|string|min:6',
        ]);

        $empId = $data['id'] ?? null;
        $success = $this->teamService->saveEmployee($data, $empId, $actor);

        return response()->json([
            'success' => $success,
            'message' => $empId ? 'Employee updated successfully.' : 'Employee created successfully.',
        ]);
    }

    /**
     * Get module access grants for employee
     */
    public function getUserGrants(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $grants = $this->teamService->getUserGrants($id);

        return response()->json([
            'success' => true,
            'grants' => $grants,
        ]);
    }

    /**
     * Save single module grant for employee
     */
    public function saveUserModuleGrant(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $data = $request->validate([
            'module_id' => 'required|integer',
            'can_view' => 'nullable|boolean',
            'can_create' => 'nullable|boolean',
            'can_edit' => 'nullable|boolean',
            'can_delete' => 'nullable|boolean',
            'hide_financials' => 'nullable|boolean',
            'assignment_modal_permissions' => 'nullable|array',
        ]);

        $success = $this->teamService->saveUserModuleGrant($id, $data['module_id'], $data);

        return response()->json([
            'success' => $success,
            'message' => 'Module permission grant saved successfully.',
        ]);
    }

    /**
     * Batch save module grants for employee
     */
    public function saveUserBatchGrants(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor) && !AuthorizationService::isSuperAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $data = $request->validate([
            'grants' => 'required|array',
            'grants.*.module_id' => 'required|integer',
            'grants.*.can_view' => 'nullable|boolean',
            'grants.*.can_create' => 'nullable|boolean',
            'grants.*.can_edit' => 'nullable|boolean',
            'grants.*.can_delete' => 'nullable|boolean',
            'grants.*.hide_financials' => 'nullable|boolean',
            'grants.*.assignment_modal_permissions' => 'nullable|array',
        ]);

        $success = $this->teamService->saveUserBatchGrants($id, $data['grants']);

        return response()->json([
            'success' => $success,
            'message' => 'All module authorizations for this user saved successfully.',
        ]);
    }

    /**
     * Apply role preset template to user
     */
    public function applyRolePresetToUser(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor) && !AuthorizationService::isSuperAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $roleId = $request->input('role_id') ? (int)$request->input('role_id') : null;
        $grants = $this->teamService->applyRolePresetToUser($id, $roleId);

        return response()->json([
            'success' => true,
            'grants' => $grants,
            'message' => 'Role preset template applied as active authorizations for this user.',
        ]);
    }

    /**
     * Reset module grant to default (403)
     */
    public function resetUserModuleGrant(Request $request, int $id, int $moduleId): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $success = $this->teamService->resetUserModuleGrant($id, $moduleId);

        return response()->json([
            'success' => $success,
            'message' => 'Module grant reset to restricted default (403).',
        ]);
    }

    /**
     * Toggle stage jumping permission for employee
     */
    public function toggleJumpStage(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $val = $request->has('value') ? (bool)$request->input('value') : null;
        $state = $this->teamService->toggleUserJumpStage($id, $val);

        return response()->json([
            'success' => true,
            'can_jump_stage' => $state,
            'message' => $state ? 'Stage jumping is now AUTHORIZED for this user.' : 'Stage jumping is now RESTRICTED (Sequential only).',
        ]);
    }

    /**
     * Toggle financials masking for employee
     */
    public function toggleFinancials(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $val = $request->has('value') ? (bool)$request->input('value') : null;
        $state = $this->teamService->toggleUserFinancials($id, $val);

        return response()->json([
            'success' => true,
            'hide_financials' => $state,
            'message' => $state ? 'Financial numbers are now MASKED for this user.' : 'Financial numbers are now VISIBLE for this user.',
        ]);
    }

    /**
     * Clone all grants from source employee to target employee
     */
    public function copyGrants(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $sourceId = (int)$request->input('source_employee_id');
        if (!$sourceId || $sourceId === $id) {
            return response()->json(['success' => false, 'message' => 'Please select a valid different source employee.'], 422);
        }

        $success = $this->teamService->copyUserGrants($sourceId, $id);

        return response()->json([
            'success' => $success,
            'message' => 'All permissions and tool grants cloned successfully.',
        ]);
    }

    /**
     * Reset all custom module grants for employee
     */
    public function resetAllGrants(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $success = $this->teamService->resetAllUserGrants($id);

        return response()->json([
            'success' => $success,
            'message' => 'All module overrides reset back to role baseline.',
        ]);
    }

    /**
     * Delete single user
     */
    public function deleteUser(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        try {
            $this->teamService->deleteUser($id, $actor);
            return response()->json([
                'success' => true,
                'message' => 'User deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Bulk delete selected users
     */
    public function bulkDeleteUsers(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $ids = $request->input('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return response()->json(['success' => false, 'message' => 'No user IDs provided for deletion.'], 422);
        }

        try {
            $res = $this->teamService->bulkDeleteUsers($ids, $actor);
            return response()->json($res, $res['success'] ? 200 : 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get module access grants and settings for a Role
     */
    public function getRoleGrants(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $data = $this->teamService->getRoleGrants($id);

        return response()->json([
            'success' => true,
            'role' => $data['role'],
            'grants' => $data['grants'],
        ]);
    }

    /**
     * Save single module grant for a Role
     */
    public function saveRoleModuleGrant(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $validated = $request->validate([
            'module_id' => 'required|integer',
            'can_view' => 'nullable|boolean',
            'can_create' => 'nullable|boolean',
            'can_edit' => 'nullable|boolean',
            'can_delete' => 'nullable|boolean',
            'hide_financials' => 'nullable|boolean',
            'assignment_modal_permissions' => 'nullable|array',
        ]);

        $success = $this->teamService->saveRoleModuleGrant($id, $validated['module_id'], $validated);

        return response()->json([
            'success' => $success,
            'message' => 'Role module permissions updated successfully.',
        ]);
    }

    /**
     * Save role-level settings (can_jump_stage, hide_financials)
     */
    public function saveRoleSettings(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $validated = $request->validate([
            'can_jump_stage' => 'nullable|boolean',
            'hide_financials' => 'nullable|boolean',
        ]);

        $success = $this->teamService->saveRoleSettings($id, $validated);

        return response()->json([
            'success' => $success,
            'message' => 'Role settings updated and synchronized with all users in this role.',
        ]);
    }

    /**
     * Batch save role grants and settings
     */
    public function saveRoleBatchGrants(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $validated = $request->validate([
            'grants' => 'required|array',
            'grants.*.module_id' => 'required|integer',
            'grants.*.can_view' => 'nullable|boolean',
            'grants.*.can_create' => 'nullable|boolean',
            'grants.*.can_edit' => 'nullable|boolean',
            'grants.*.can_delete' => 'nullable|boolean',
            'grants.*.hide_financials' => 'nullable|boolean',
            'grants.*.assignment_modal_permissions' => 'nullable|array',
            'role_settings' => 'nullable|array',
        ]);

        $success = $this->teamService->batchSaveRoleGrants($id, $validated['grants'], $validated['role_settings'] ?? []);

        return response()->json([
            'success' => $success,
            'message' => 'Role permissions and settings batch updated successfully.',
        ]);
    }

    /**
     * Save authorized workstation modal components & action buttons for a user
     */
    public function saveUserWorkstationComponents(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor) && !AuthorizationService::isSuperAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $validated = $request->validate([
            'components' => 'present|array',
            'components.*' => 'string',
        ]);

        $updated = $this->teamService->saveUserWorkstationComponents($id, $validated['components']);

        return response()->json([
            'success' => true,
            'components' => $updated,
            'message' => 'Modal components & buttons authorization updated successfully.',
        ]);
    }

    /**
     * Save authorized workstation modal components & action buttons for a Role
     */
    public function saveRoleWorkstationComponents(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        if (!AuthorizationService::isAdmin($actor) && !AuthorizationService::isSuperAdmin($actor)) {
            return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
        }

        $validated = $request->validate([
            'components' => 'present|array',
            'components.*' => 'string',
        ]);

        $updated = $this->teamService->saveRoleWorkstationComponents($id, $validated['components']);

        return response()->json([
            'success' => true,
            'components' => $updated,
            'message' => 'Role modal components & buttons baseline updated successfully.',
        ]);
    }
}
