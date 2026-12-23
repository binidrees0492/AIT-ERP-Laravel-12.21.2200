<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ModuleController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user)) {
            abort(403, 'Unauthorized module access.');
        }

        $modules = DB::table('sys_modules')
            ->orderBy('sort_order', 'asc')
            ->orderBy('pk_module_id', 'asc')
            ->get();

        $groups = $modules->pluck('module_group')->filter()->unique()->values();

        return Inertia::render('Modules/Index', [
            'modules' => $modules,
            'groups' => $groups,
            'can_manage' => AuthorizationService::isSuperAdmin($user),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isSuperAdmin($user)) {
            return response()->json(['success' => false, 'message' => 'Super Admin permission required.'], 403);
        }

        $data = $request->validate([
            'pk_module_id' => 'nullable|integer',
            'module_key' => 'required|string|max:100',
            'module_name' => 'required|string|max:150',
            'module_group' => 'nullable|string|max:100',
            'match_path' => 'required|string|max:200',
            'nav_url' => 'required|string|max:200',
            'icon_class' => 'nullable|string|max:100',
            'default_stage_scope' => 'nullable|string|in:all_orders,assigned_to_me,assigned_to_dept,assigned_to_team',
            'sort_order' => 'nullable|integer',
            'show_in_nav' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $now = now()->toDateTimeString();
        $payload = [
            'module_key' => trim($data['module_key']),
            'module_name' => trim($data['module_name']),
            'module_group' => trim($data['module_group'] ?? 'General') ?: 'General',
            'match_path' => trim($data['match_path']),
            'nav_url' => trim($data['nav_url']),
            'icon_class' => trim($data['icon_class'] ?? 'fa-circle') ?: 'fa-circle',
            'default_stage_scope' => $data['default_stage_scope'] ?? 'all_orders',
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'show_in_nav' => !empty($data['show_in_nav']) ? 1 : 0,
            'is_active' => isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1,
            'updated_at' => $now,
        ];

        $moduleId = $data['pk_module_id'] ?? null;

        if ($moduleId) {
            DB::table('sys_modules')
                ->where('pk_module_id', $moduleId)
                ->update($payload);
            $message = 'Module updated successfully.';
        } else {
            $exists = DB::table('sys_modules')
                ->where('module_key', $payload['module_key'])
                ->exists();
            if ($exists) {
                return response()->json([
                    'success' => false,
                    'message' => 'A module with this key already exists.',
                ], 422);
            }
            $payload['created_at'] = $now;
            DB::table('sys_modules')->insert($payload);
            $message = 'New module created successfully.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
        ]);
    }

    public function toggleFlag(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isSuperAdmin($user)) {
            return response()->json(['success' => false, 'message' => 'Super Admin permission required.'], 403);
        }

        $data = $request->validate([
            'field' => 'required|string|in:show_in_nav,is_active',
            'value' => 'required|boolean',
        ]);

        DB::table('sys_modules')
            ->where('pk_module_id', $id)
            ->update([
                $data['field'] => $data['value'] ? 1 : 0,
                'updated_at' => now()->toDateTimeString(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Module visibility updated.',
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isSuperAdmin($user)) {
            return response()->json(['success' => false, 'message' => 'Super Admin permission required.'], 403);
        }

        DB::table('sys_module_stages')->where('fk_module_id', $id)->delete();
        DB::table('sys_modules')->where('pk_module_id', $id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Module deleted successfully.',
        ]);
    }
}
