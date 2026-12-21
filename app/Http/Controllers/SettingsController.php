<?php

namespace App\Http\Controllers;

use App\Models\SysCompanySetting;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /**
     * Enterprise System Settings
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user)) {
            abort(403, 'Unauthorized module access.');
        }

        $settings = [
            'app_name' => SysCompanySetting::get('app_name', 'AITCovers ERP'),
            'company_name' => SysCompanySetting::get('company_name', 'AITCovers'),
            'app_version' => SysCompanySetting::get('app_version', '1.4.0'),
            'company_logo' => SysCompanySetting::get('company_logo', 'uploads/core/logo_1791015813.jpg'),
            'favicon_url' => SysCompanySetting::get('favicon_url', 'uploads/core/favicon_1791887901.ico'),
            'default_theme' => SysCompanySetting::get('default_theme', 'indigo'),
            'server_timezone' => SysCompanySetting::get('server_timezone', 'UTC'),
        ];

        $timezones = DB::table('sys_timezones')
            ->where('is_active', 1)
            ->get(['timezone_name', 'display_label', 'utc_offset'])
            ->toArray();

        return Inertia::render('Settings/Index', [
            'settings' => $settings,
            'timezones' => $timezones,
            'is_super_admin' => AuthorizationService::isSuperAdmin($user),
        ]);
    }

    /**
     * Save settings
     */
    public function update(Request $request): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        if (!AuthorizationService::isAdmin($user)) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Admin permissions required.'], 403);
            }
            abort(403, 'Admin permissions required.');
        }

        $data = $request->validate([
            'app_name' => 'required|string|max:100',
            'company_name' => 'required|string|max:100',
            'app_version' => 'nullable|string|max:20',
            'default_theme' => 'nullable|string|max:50',
            'default_font' => 'nullable|string|max:50',
            'server_timezone' => 'nullable|string|max:100',
        ]);

        if (empty($data['app_version'])) {
            $data['app_version'] = SysCompanySetting::get('app_version', '1.4.0');
        }

        foreach ($data as $key => $value) {
            if ($value !== null) {
                SysCompanySetting::set($key, $value);
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Company & system settings updated successfully.',
            ]);
        }

        return redirect()->route('settings.index')->with('success', 'Company & system settings updated successfully.');
    }
}
