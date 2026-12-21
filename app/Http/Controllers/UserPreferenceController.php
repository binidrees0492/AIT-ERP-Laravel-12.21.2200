<?php

namespace App\Http\Controllers;

use App\Models\SysCompanySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserPreferenceController extends Controller
{
    /**
     * Get active timezones list
     */
    public function getTimezones(): JsonResponse
    {
        $timezones = DB::table('sys_timezones')
            ->where('is_active', 1)
            ->orderBy('utc_offset', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'timezones' => $timezones,
        ]);
    }

    /**
     * Update user or company theme & font preferences
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => 'required|string|in:teal,dark,slate,cream,nordic,sage',
            'font' => 'required|string|in:plus-jakarta,inter,outfit,manrope,dm-sans,space-grotesk,roboto,poppins,jetbrains-mono,fira-code',
            'scope' => 'required|string|in:temporary,permanent,reset_company,company_default',
        ]);

        $theme = $validated['theme'];
        $font = $validated['font'];
        $scope = $validated['scope'];
        $user = $request->user();

        // Always set in session for immediate feedback
        session([
            'user_theme' => $theme,
            'user_font' => $font,
        ]);

        if ($scope === 'permanent' && $user) {
            DB::table('sys_employees')
                ->where('pk_employee_id', $user->pk_employee_id)
                ->update([
                    'theme_preference' => $theme,
                    'font_preference' => $font,
                    'updated_at' => now(),
                ]);
        } elseif ($scope === 'reset_company' && $user) {
            DB::table('sys_employees')
                ->where('pk_employee_id', $user->pk_employee_id)
                ->update([
                    'theme_preference' => null,
                    'font_preference' => null,
                    'updated_at' => now(),
                ]);
            session()->forget(['user_theme', 'user_font']);
        } elseif ($scope === 'company_default') {
            if (!$user || (!$user->isAdmin() && !$user->isSuperAdmin())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Administrator privileges required to change company default standard.',
                ], 403);
            }

            SysCompanySetting::set('default_theme', $theme, 'general', $user->pk_employee_id);
            SysCompanySetting::set('default_font', $font, 'general', $user->pk_employee_id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Appearance preferences updated successfully.',
            'theme' => $theme,
            'font' => $font,
            'scope' => $scope,
        ]);
    }

    /**
     * Update user or company active timezone standard
     */
    public function updateTimezone(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'timezone' => 'required|string',
            'mode' => 'nullable|string|in:temporary,permanent,company_default',
        ]);

        $tzName = $validated['timezone'];
        $mode = $validated['mode'] ?? 'temporary';
        $user = $request->user();

        $tzRow = DB::table('sys_timezones')->where('timezone_name', $tzName)->first();
        if (!$tzRow) {
            return response()->json([
                'success' => false,
                'message' => "Invalid timezone identifier: {$tzName}",
            ], 422);
        }

        session(['user_timezone' => $tzName]);

        if ($mode === 'permanent' && $user) {
            DB::table('sys_employees')
                ->where('pk_employee_id', $user->pk_employee_id)
                ->update([
                    'fk_timezone_id' => $tzRow->pk_timezone_id,
                    'timezone_name' => $tzRow->timezone_name,
                    'updated_at' => now(),
                ]);
        } elseif ($mode === 'company_default' && $user && ($user->isAdmin() || $user->isSuperAdmin())) {
            SysCompanySetting::set('server_timezone', $tzName, 'general', $user->pk_employee_id);
        }

        $short = 'UTC';
        if (str_contains($tzRow->display_label, '(') && str_contains($tzRow->display_label, ')')) {
            preg_match('/\((.*?)\)/', $tzRow->display_label, $matches);
            if (!empty($matches[1])) {
                $parts = explode(' ', $matches[1]);
                $short = end($parts);
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Active timezone set to {$tzRow->display_label}",
            'timezone' => $tzName,
            'short_code' => $short,
        ]);
    }

    /**
     * Fetch unread notification count and latest notifications for navbar bell popover
     */
    public function getNotificationFeed(Request $request): JsonResponse
    {
        $user = $request->user();
        $userId = $user?->pk_employee_id;

        $unreadCount = DB::table('sys_notifications')
            ->where(function ($q) use ($userId) {
                $q->whereNull('fk_employee_id');
                if ($userId) {
                    $q->orWhere('fk_employee_id', $userId);
                }
            })
            ->where('is_read', 0)
            ->where('is_archived', 0)
            ->count();

        $notifications = DB::table('sys_notifications')
            ->where(function ($q) use ($userId) {
                $q->whereNull('fk_employee_id');
                if ($userId) {
                    $q->orWhere('fk_employee_id', $userId);
                }
            })
            ->where('is_archived', 0)
            ->orderBy('created_at', 'desc')
            ->take(8)
            ->get();

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }

    /**
     * Mark single notification or all as read
     */
    public function markNotificationRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $id = $request->input('id');

        if ($id === 'all') {
            DB::table('sys_notifications')
                ->where(function ($q) use ($user) {
                    $q->whereNull('fk_employee_id');
                    if ($user) $q->orWhere('fk_employee_id', $user->pk_employee_id);
                })
                ->where('is_read', 0)
                ->update([
                    'is_read' => 1,
                    'read_at' => now(),
                ]);
        } elseif ($id) {
            DB::table('sys_notifications')
                ->where('pk_notification_id', $id)
                ->update([
                    'is_read' => 1,
                    'read_at' => now(),
                ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read.',
        ]);
    }

    /**
     * Archive read notifications
     */
    public function archiveNotifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $id = $request->input('id');

        if ($id === 'all' || !$id) {
            DB::table('sys_notifications')
                ->where(function ($q) use ($user) {
                    $q->whereNull('fk_employee_id');
                    if ($user) $q->orWhere('fk_employee_id', $user->pk_employee_id);
                })
                ->where('is_read', 1)
                ->update([
                    'is_archived' => 1,
                    'archived_at' => now(),
                ]);
        } else {
            DB::table('sys_notifications')
                ->where('pk_notification_id', $id)
                ->update([
                    'is_archived' => 1,
                    'archived_at' => now(),
                ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifications archived.',
        ]);
    }
}
