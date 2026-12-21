<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RequisitionLifecycleService
{
    /**
     * Get dashboard metrics and active requisitions
     */
    public function getDashboardData(Request $request): array
    {
        $kpis = [
            'total_requests' => DB::table('inv_issue_requests')->count(),
            'pending_approval' => DB::table('inv_issue_requests')->whereIn('status', ['PENDING_APPROVAL', 'Submitted', 'pending', 'Pending'])->count(),
            'in_picking' => DB::table('inv_issue_requests')->whereIn('status', ['APPROVED', 'approved', 'PICKING', 'picking'])->count(),
            'completed' => DB::table('inv_issue_requests')->whereIn('status', ['COMPLETED', 'completed', 'issued', 'Issued'])->count(),
            'rejected' => DB::table('inv_issue_requests')->whereIn('status', ['REJECTED', 'rejected'])->count(),
        ];

        $query = DB::table('inv_issue_requests as r')
            ->select('r.*')
            ->orderBy('r.pk_request_id', 'desc');

        if ($status = $request->input('status')) {
            if ($status === 'PENDING_APPROVAL') {
                $query->whereIn('r.status', ['PENDING_APPROVAL', 'Submitted', 'pending', 'Pending']);
            } elseif ($status === 'APPROVED') {
                $query->whereIn('r.status', ['APPROVED', 'approved']);
            } elseif ($status === 'PICKING') {
                $query->whereIn('r.status', ['PICKING', 'picking']);
            } elseif ($status === 'COMPLETED') {
                $query->whereIn('r.status', ['COMPLETED', 'completed', 'issued', 'Issued']);
            } else {
                $query->where('r.status', $status);
            }
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('r.request_no', 'like', "%{$search}%")
                  ->orWhere('r.fk_order_number', 'like', "%{$search}%")
                  ->orWhere('r.requested_by_name', 'like', "%{$search}%")
                  ->orWhere('r.department', 'like', "%{$search}%");
            });
        }

        $requests = $query->paginate(20);

        // Fetch line items for current page requests
        $reqIds = collect($requests->items())->pluck('pk_request_id')->toArray();
        $itemsByReq = [];
        if (!empty($reqIds)) {
            $items = DB::table('inv_issue_request_items')
                ->whereIn('fk_request_id', $reqIds)
                ->get();
            foreach ($items as $item) {
                $itemsByReq[$item->fk_request_id][] = $item;
            }
        }

        // Attach items to each request
        $formatted = collect($requests->items())->map(function ($r) use ($itemsByReq) {
            $r->items = $itemsByReq[$r->pk_request_id] ?? [];
            return $r;
        });

        return [
            'kpis' => $kpis,
            'requests' => $requests->setCollection($formatted),
        ];
    }

    /**
     * Create a new requisition request
     */
    public function createRequisition(array $data, User $user): int
    {
        return DB::transaction(function () use ($data, $user) {
            $reqNo = 'REQ-' . date('Ymd') . '-' . rand(1000, 9999);

            $reqId = DB::table('inv_issue_requests')->insertGetId([
                'request_no' => $reqNo,
                'fk_order_number' => $data['order_number'] ?? null,
                'requested_by' => $user->pk_employee_id,
                'requested_by_name' => $user->name,
                'department' => $data['department'] ?? ($user->department?->department_name ?? 'Production'),
                'required_date' => $data['required_date'] ?? date('Y-m-d', strtotime('+2 days')),
                'priority' => $data['priority'] ?? 'Standard',
                'status' => 'PENDING_APPROVAL',
                'notes' => $data['notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($data['items'] as $item) {
                DB::table('inv_issue_request_items')->insert([
                    'fk_request_id' => $reqId,
                    'sku' => $item['sku'] ?? 'GEN-SKU',
                    'item_name' => $item['item_name'] ?? 'Material Item',
                    'uom' => $item['uom'] ?? 'ea',
                    'qty_requested' => (float)($item['qty_requested'] ?? 1),
                    'qty_approved' => (float)($item['qty_requested'] ?? 1),
                    'qty_picked' => 0,
                    'qty_issued' => 0,
                    'bin_location' => $item['bin_location'] ?? 'A-01-01',
                    'status' => 'PENDING',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $reqId;
        });
    }

    /**
     * Authorize or reject requisition
     */
    public function authorizeRequisition(int $reqId, string $decision, ?string $reason, User $user): bool
    {
        $status = ($decision === 'approve') ? 'APPROVED' : 'REJECTED';

        $updated = DB::table('inv_issue_requests')
            ->where('pk_request_id', $reqId)
            ->update([
                'status' => $status,
                'approved_by' => $user->pk_employee_id,
                'approved_by_name' => $user->name,
                'approved_at' => now(),
                'rejection_reason' => ($decision === 'reject') ? $reason : null,
                'updated_at' => now(),
            ]);

        if ($decision === 'approve') {
            DB::table('inv_issue_request_items')
                ->where('fk_request_id', $reqId)
                ->update(['status' => 'APPROVED', 'updated_at' => now()]);
        }

        return (bool)$updated;
    }

    /**
     * Start picking
     */
    public function startPicking(int $reqId, User $user): bool
    {
        return (bool)DB::table('inv_issue_requests')
            ->where('pk_request_id', $reqId)
            ->update([
                'status' => 'PICKING',
                'assigned_storeman_id' => $user->pk_employee_id,
                'assigned_storeman_name' => $user->name,
                'picklist_generated_at' => now(),
                'picking_started_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Complete item picking
     */
    public function completeItemPick(int $itemId): bool
    {
        return (bool)DB::table('inv_issue_request_items')
            ->where('pk_req_item_id', $itemId)
            ->update([
                'is_picked' => 1,
                'qty_picked' => DB::raw('qty_approved'),
                'updated_at' => now(),
            ]);
    }

    /**
     * Final fulfillment issuance
     */
    public function completeFulfillment(int $reqId, User $user): bool
    {
        return DB::transaction(function () use ($reqId, $user) {
            $req = DB::table('inv_issue_requests')->where('pk_request_id', $reqId)->first();
            if (!$req) return false;

            $items = DB::table('inv_issue_request_items')->where('fk_request_id', $reqId)->get();

            foreach ($items as $item) {
                // If qty_picked is 0, fulfill requested quantity
                $qtyToIssue = (float)($item->qty_picked > 0 ? $item->qty_picked : ($item->qty_approved > 0 ? $item->qty_approved : $item->qty_requested));

                $mat = null;
                if ($item->fk_material_id) {
                    $mat = DB::table('ref_materials')->where('pk_material_id', $item->fk_material_id)->first();
                }
                if (!$mat && !empty($item->sku)) {
                    $mat = DB::table('ref_materials')->where('sku', $item->sku)->first();
                }

                if ($mat) {
                    $balanceBefore = (float)$mat->current_store_balance;
                    $newBalance = max(0, $balanceBefore - $qtyToIssue);

                    DB::table('ref_materials')->where('pk_material_id', $mat->pk_material_id)->update([
                        'current_store_balance' => $newBalance,
                        'updated_at' => now(),
                    ]);

                    DB::table('inv_stock_transactions')->insert([
                        'fk_material_id' => $mat->pk_material_id,
                        'transaction_type' => 'issue_production',
                        'quantity' => $qtyToIssue,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $newBalance,
                        'reference_no' => $req->request_no,
                        'notes' => 'Fulfillment for Requisition ' . $req->request_no . ($req->fk_order_number ? (' (Order #' . $req->fk_order_number . ')') : ''),
                        'created_by' => $user->pk_employee_id,
                        'created_at' => now(),
                    ]);
                }

                DB::table('inv_issue_request_items')
                    ->where('pk_req_item_id', $item->pk_req_item_id)
                    ->update([
                        'status' => 'ISSUED',
                        'is_picked' => 1,
                        'qty_picked' => $qtyToIssue,
                        'qty_issued' => $qtyToIssue,
                        'issued_at' => now(),
                        'issued_by' => $user->name,
                        'updated_at' => now(),
                    ]);
            }

            DB::table('inv_issue_requests')
                ->where('pk_request_id', $reqId)
                ->update([
                    'status' => 'COMPLETED',
                    'completed_at' => now(),
                    'picking_completed_at' => now(),
                    'assigned_storeman_id' => $user->pk_employee_id,
                    'assigned_storeman_name' => $user->name,
                    'updated_at' => now(),
                ]);

            if (!empty($req->fk_order_number)) {
                DB::table('prod_history')->insert([
                    'fk_order_number' => $req->fk_order_number,
                    'fk_action_id' => 13,
                    'fk_changed_by_employee_id' => $user->pk_employee_id ?? 1,
                    'description' => "Store Requisition {$req->request_no} fulfilled & stock issued to production.",
                    'changed_at' => now(),
                ]);
            }

            return true;
        });
    }
}
