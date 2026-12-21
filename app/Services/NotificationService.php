<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /**
     * Get KPI summary
     */
    public function getKpiSummary(?int $userId = null): array
    {
        $base = DB::table('sys_notifications')->where(function ($q) use ($userId) {
            $q->whereNull('fk_employee_id');
            if ($userId) $q->orWhere('fk_employee_id', $userId);
        })->where('is_archived', 0);

        $total = (clone $base)->count();
        $unread = (clone $base)->where('is_read', 0)->count();
        $orderUpdates = (clone $base)->where('notification_type', 'like', '%order%')->orWhere('notification_type', 'stage_change')->count();
        $unassigned = (clone $base)->where('notification_type', 'unassigned')->count();

        return [
            'total_count' => $total,
            'unread_count' => $unread,
            'order_updates' => $orderUpdates,
            'unassigned_notices' => $unassigned,
        ];
    }

    /**
     * Get paginated notifications feed
     */
    public function getNotifications(Request $request, ?int $userId = null): LengthAwarePaginator
    {
        $query = DB::table('sys_notifications')
            ->where(function ($q) use ($userId) {
                $q->whereNull('fk_employee_id');
                if ($userId) $q->orWhere('fk_employee_id', $userId);
            })
            ->where('is_archived', 0);

        $filter = $request->input('filter_type', 'all');

        if ($filter === 'unread') {
            $query->where('is_read', 0);
        } elseif ($filter === 'assigned') {
            $query->where('notification_type', 'assignment');
        } elseif ($filter === 'stages') {
            $query->where('notification_type', 'stage_change');
        } elseif ($filter === 'unassigned') {
            $query->where('notification_type', 'unassigned');
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('message', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('is_read', 'asc')
                     ->orderBy('created_at', 'desc')
                     ->paginate($request->input('limit', 25));
    }
}
