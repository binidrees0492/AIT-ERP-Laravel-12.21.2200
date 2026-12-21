<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AccountsService
{
    /**
     * Get orders for the financial ledger with reconciliation details
     */
    public function getLedgerOrders(array $filters = []): array
    {
        $search = trim($filters['search'] ?? '');
        $status = trim($filters['status'] ?? '');
        $stage = trim($filters['stage'] ?? '');
        $perPage = min(100, max(10, (int)($filters['per_page'] ?? 25)));
        $page = max(1, (int)($filters['page'] ?? 1));

        $query = DB::table('ord_orders as o')
            ->leftJoin('prod_order_state as pos', 'pos.pk_order_number', '=', 'o.pk_order_number')
            ->leftJoin('prod_stages as s', 's.pk_stage_id', '=', 'pos.fk_current_stage_id')
            ->where('o.is_active', 1)
            ->where(function ($q) {
                $q->whereNull('o.is_deleted')->orWhere('o.is_deleted', 0);
            });

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('o.pk_order_number', 'like', "%{$search}%")
                    ->orWhere('o.customer_name', 'like', "%{$search}%")
                    ->orWhere('o.tracking_number', 'like', "%{$search}%")
                    ->orWhere('o.carrier', 'like', "%{$search}%")
                    ->orWhereExists(function ($sub) use ($search) {
                        $sub->select(DB::raw(1))
                            ->from('ord_invoices as inv')
                            ->whereColumn('inv.fk_order_number', 'o.pk_order_number')
                            ->where('inv.invoice_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('o.reconciliation_status', $status);
        }

        if ($stage !== '' && $stage !== 'all') {
            $query->where('s.stage_name', $stage);
        }

        $totalCount = $query->count();

        $orders = $query
            ->select([
                'o.pk_order_number as order_number',
                'o.customer_name',
                'o.vendor_name',
                'o.order_date',
                'o.due_date',
                'o.order_status',
                'o.shipping_priority',
                'o.carrier',
                'o.tracking_number',
                'o.reconciliation_status',
                'o.materialized_amount',
                'o.payment_received',
                'o.dispute_reason',
                'o.reconciliation_notes',
                's.pk_stage_id as stage_id',
                's.stage_name',
                's.color_code as stage_color',
                's.icon_class as stage_icon',
                's.timeline_group',
                DB::raw('(SELECT SUM(billing_value) FROM ord_billing_details WHERE fk_order_number = o.pk_order_number AND billing_type = "Total") as total_order_value'),
                DB::raw('(SELECT invoice_number FROM ord_invoices WHERE fk_order_number = o.pk_order_number ORDER BY pk_invoice_id DESC LIMIT 1) as invoice_number'),
                DB::raw('(SELECT invoice_date FROM ord_invoices WHERE fk_order_number = o.pk_order_number ORDER BY pk_invoice_id DESC LIMIT 1) as invoice_date'),
                DB::raw('(SELECT payment_due_date FROM ord_invoices WHERE fk_order_number = o.pk_order_number ORDER BY pk_invoice_id DESC LIMIT 1) as payment_due_date'),
            ])
            ->orderBy('o.order_date', 'desc')
            ->forPage($page, $perPage)
            ->get();

        // Calculate Global Summary Stats
        $statsRaw = DB::table('ord_orders as o')
            ->where('o.is_active', 1)
            ->where(function ($q) {
                $q->whereNull('o.is_deleted')->orWhere('o.is_deleted', 0);
            })
            ->select([
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('COALESCE(SUM(o.materialized_amount), 0) as total_materialized'),
                DB::raw('COALESCE(SUM(o.payment_received), 0) as total_received'),
                DB::raw('COUNT(CASE WHEN o.reconciliation_status = "reconciled" THEN 1 END) as reconciled_count'),
                DB::raw('COUNT(CASE WHEN o.reconciliation_status IN ("dispute", "conflict") THEN 1 END) as dispute_count'),
                DB::raw('COUNT(CASE WHEN o.reconciliation_status = "invoice_submitted" THEN 1 END) as invoice_submitted_count'),
                DB::raw('COUNT(CASE WHEN o.reconciliation_status IS NULL OR o.reconciliation_status = "" OR o.reconciliation_status = "pending" THEN 1 END) as pending_count'),
            ])
            ->first();

        // Global billing sum
        $totalBilling = DB::table('ord_billing_details')
            ->where('billing_type', 'Total')
            ->sum('billing_value') ?: 0;

        $stats = [
            'total_orders' => (int)($statsRaw->total_orders ?? 0),
            'total_value' => (float)($totalBilling > 0 ? $totalBilling : ($statsRaw->total_materialized ?? 0)),
            'total_received' => (float)($statsRaw->total_received ?? 0),
            'total_outstanding' => max(0, (float)($totalBilling - ($statsRaw->total_received ?? 0))),
            'reconciled_count' => (int)($statsRaw->reconciled_count ?? 0),
            'dispute_count' => (int)($statsRaw->dispute_count ?? 0),
            'invoice_submitted_count' => (int)($statsRaw->invoice_submitted_count ?? 0),
            'pending_count' => (int)($statsRaw->pending_count ?? 0),
        ];

        // Format and compute per-order outstanding
        $formattedOrders = $orders->map(function ($ord) {
            $val = (float)($ord->total_order_value ?? $ord->materialized_amount ?? 0);
            $rec = (float)($ord->payment_received ?? 0);
            $ord->total_order_value = $val;
            $ord->payment_received = $rec;
            $ord->outstanding_amount = max(0, $val - $rec);
            $ord->reconciliation_status = $ord->reconciliation_status ?: 'pending';
            return $ord;
        });

        return [
            'orders' => $formattedOrders,
            'stats' => $stats,
            'pagination' => [
                'total' => $totalCount,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => ceil($totalCount / $perPage),
            ],
        ];
    }

    /**
     * Quick Reconcile an order
     */
    public function quickReconcile(string $orderNumber, float $amount, int $employeeId, string $employeeName): bool
    {
        DB::table('ord_orders')
            ->where('pk_order_number', $orderNumber)
            ->update([
                'reconciliation_status' => 'reconciled',
                'payment_received' => $amount,
                'materialized_amount' => $amount,
                'updated_at' => now(),
            ]);

        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 13, // RECONCILED
            'fk_changed_by_employee_id' => $employeeId,
            'description' => "Financial Reconciliation completed by {$employeeName}. Amount received: \${$amount}.",
            'changed_at' => now(),
        ]);

        return true;
    }

    /**
     * Quick Dispute an order
     */
    public function quickDispute(string $orderNumber, string $reason, int $employeeId, string $employeeName): bool
    {
        DB::table('ord_orders')
            ->where('pk_order_number', $orderNumber)
            ->update([
                'reconciliation_status' => 'dispute',
                'dispute_reason' => $reason,
                'updated_at' => now(),
            ]);

        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 14, // DISPUTE
            'fk_changed_by_employee_id' => $employeeId,
            'description' => "Order marked with financial dispute by {$employeeName}. Reason: {$reason}",
            'changed_at' => now(),
        ]);

        return true;
    }

    /**
     * Attach / Generate Invoice for an order
     */
    public function saveInvoice(string $orderNumber, string $invoiceNumber, float $amount, ?string $dueDate, int $employeeId): int
    {
        $existing = DB::table('ord_invoices')
            ->where('fk_order_number', $orderNumber)
            ->where('invoice_number', $invoiceNumber)
            ->first();

        if ($existing) {
            DB::table('ord_invoices')
                ->where('pk_invoice_id', $existing->pk_invoice_id)
                ->update([
                    'total_amount' => $amount,
                    'payment_due_date' => $dueDate,
                    'updated_at' => now(),
                ]);
            $invId = $existing->pk_invoice_id;
        } else {
            $invId = DB::table('ord_invoices')->insertGetId([
                'invoice_number' => $invoiceNumber,
                'fk_order_number' => $orderNumber,
                'invoice_date' => now()->toDateString(),
                'payment_due_date' => $dueDate,
                'due_date' => $dueDate,
                'total_amount' => $amount,
                'generated_by_employee_id' => $employeeId,
                'status' => 'ISSUED',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('ord_orders')
            ->where('pk_order_number', $orderNumber)
            ->update([
                'reconciliation_status' => 'invoice_submitted',
                'updated_at' => now(),
            ]);

        return $invId;
    }

    /**
     * Update complete order ledger details
     */
    public function updateLedger(string $orderNumber, array $data, int $employeeId, string $employeeName): bool
    {
        $update = [];
        if (isset($data['materialized_amount'])) $update['materialized_amount'] = (float)$data['materialized_amount'];
        if (isset($data['payment_received'])) $update['payment_received'] = (float)$data['payment_received'];
        if (isset($data['reconciliation_status'])) $update['reconciliation_status'] = $data['reconciliation_status'];
        if (isset($data['dispute_reason'])) $update['dispute_reason'] = $data['dispute_reason'];
        if (isset($data['reconciliation_notes'])) $update['reconciliation_notes'] = $data['reconciliation_notes'];
        $update['updated_at'] = now();

        DB::table('ord_orders')->where('pk_order_number', $orderNumber)->update($update);

        DB::table('prod_history')->insert([
            'fk_order_number' => $orderNumber,
            'fk_action_id' => 7, // PAYMENT / LEDGER
            'fk_changed_by_employee_id' => $employeeId,
            'description' => "Financial Ledger updated by {$employeeName}. Status: " . ($data['reconciliation_status'] ?? 'unchanged'),
            'changed_at' => now(),
        ]);

        return true;
    }
}
