<?php

namespace App\Http\Middleware;

use App\Models\SysCompanySetting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $defaultTheme = SysCompanySetting::get('default_theme', 'teal');
        $defaultFont = SysCompanySetting::get('default_font', 'plus-jakarta');
        $serverTz = SysCompanySetting::get('server_timezone', 'Asia/Karachi');

        $activeTheme = $request->session()->get('user_theme', $user?->theme_preference ?: $defaultTheme);
        $activeFont = $request->session()->get('user_font', $user?->font_preference ?: $defaultFont);
        $activeTz = $request->session()->get('user_timezone', $user?->timezone_name ?: $serverTz);

        $shortTz = 'PKT';
        if (str_contains($activeTz, 'Karachi')) $shortTz = 'PKT';
        elseif (str_contains($activeTz, 'New_York')) $shortTz = 'EST';
        elseif (str_contains($activeTz, 'Chicago')) $shortTz = 'CST';
        elseif (str_contains($activeTz, 'Denver')) $shortTz = 'MST';
        elseif (str_contains($activeTz, 'Los_Angeles')) $shortTz = 'PST';
        elseif (str_contains($activeTz, 'UTC')) $shortTz = 'UTC';
        elseif (str_contains($activeTz, 'London')) $shortTz = 'GMT';

        return [
            ...parent::share($request),
            'app_settings' => [
                'name' => SysCompanySetting::get('app_name', config('app.name', 'AIT ERP v.12.19.1500')),
                'company' => SysCompanySetting::get('company_name', 'AITCovers'),
                'logo' => SysCompanySetting::get('company_logo', 'uploads/core/logo_1791015813.jpg'),
                'favicon' => SysCompanySetting::get('favicon_url', 'uploads/core/favicon_1791887901.ico'),
                'theme' => $activeTheme,
                'font' => $activeFont,
                'timezone' => $activeTz,
                'timezone_short' => $shortTz,
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->pk_employee_id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'employee_code' => $user->employee_code,
                    'role_key' => $user->role_key,
                    'role_name' => $user->role_name,
                    'department' => $user->department?->department_name,
                    'profile_image' => $user->profile_image,
                    'theme' => $activeTheme,
                    'font' => $activeFont,
                    'timezone' => $activeTz,
                    'timezone_short' => $shortTz,
                    'is_admin' => $user->isAdmin(),
                    'is_super_admin' => $user->isSuperAdmin(),
                    'can_view_financials' => \App\Services\AuthorizationService::canViewFinancials($user),
                    'can_jump_stage' => \App\Services\AuthorizationService::canJumpStage($user),
                ] : null,
                'permissions' => fn () => $user ? \App\Services\AuthorizationService::getUserModulePermissions($user) : [],
                'assignment_modal_permissions' => fn () => $user ? \App\Services\AuthorizationService::getAssignmentModalPermissions($user) : [],
            ],
            'visuals' => [
                'stages' => fn () => \App\Services\StageVisualService::getStages(),
                'departments' => fn () => \App\Services\StageVisualService::getDepartments(),
            ],
            'nav_modules' => fn () => \Illuminate\Support\Facades\DB::table('sys_modules')
                ->get(['module_key', 'show_in_nav', 'is_active'])
                ->mapWithKeys(fn ($m) => [
                    $m->module_key => [
                        'show_in_nav' => (bool) $m->show_in_nav,
                        'is_active' => (bool) $m->is_active,
                    ],
                ])->all(),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
