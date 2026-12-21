<script setup>
import { ref, watch } from 'vue';

const props = defineProps({
    order: {
        type: Object,
        default: () => ({}),
    },
    billingDetails: {
        type: Array,
        default: () => [],
    },
    hideFinancials: {
        type: Boolean,
        default: false,
    },
    isSaving: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['save-finance']);

const financeForm = ref({
    reconciliation_status: props.order?.reconciliation_status || 'pending',
    materialized_amount: props.order?.materialized_amount || 0,
    payment_received: props.order?.payment_received || 0,
    dispute_reason: props.order?.dispute_reason || '',
    notes: '',
});

watch(() => props.order, (o) => {
    if (o) {
        financeForm.value.reconciliation_status = o.reconciliation_status || 'pending';
        financeForm.value.materialized_amount = o.materialized_amount || 0;
        financeForm.value.payment_received = o.payment_received || 0;
        financeForm.value.dispute_reason = o.dispute_reason || '';
    }
}, { immediate: true });

const submitFinance = () => {
    emit('save-finance', { ...financeForm.value });
};

const formatCurrency = (val) => {
    if (props.hideFinancials) return '***';
    const num = parseFloat(val);
    if (isNaN(num)) return '$0.00';
    return `$${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};
</script>

<template>
    <div class="space-y-4">
        <!-- Masked Notice if financials are hidden -->
        <div v-if="hideFinancials" class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2">
            <i class="fa-solid fa-eye-slash text-amber-600 text-sm"></i>
            <span>Financial figures and sensitive billing amounts are masked for your user account.</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Left: Financial Reconciliation Form -->
            <div class="lg:col-span-6 bg-white border border-slate-200 rounded-2xl p-4 shadow-xs space-y-3.5">
                <div class="border-b border-slate-100 pb-2">
                    <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-file-invoice-dollar text-indigo-600"></i>
                        Order Financial Reconciliation
                    </h4>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Manage payment clearing, materialized amount, and accounting reconciliation status.
                    </p>
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Reconciliation Status
                        </label>
                        <select 
                            v-model="financeForm.reconciliation_status"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 cursor-pointer focus:bg-white focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="pending">Pending</option>
                            <option value="in_progress">In Progress</option>
                            <option value="reconciled">Reconciled / Settled</option>
                            <option value="conflict">Billing Conflict</option>
                            <option value="dispute">Payment Dispute</option>
                            <option value="invoice_submitted">Invoice Submitted</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                Materialized Amount ($)
                            </label>
                            <input 
                                v-model.number="financeForm.materialized_amount"
                                type="number" 
                                step="0.01" 
                                :disabled="hideFinancials"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:bg-white focus:ring-1 focus:ring-indigo-500 disabled:opacity-50"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                Payment Received ($)
                            </label>
                            <input 
                                v-model.number="financeForm.payment_received"
                                type="number" 
                                step="0.01" 
                                :disabled="hideFinancials"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:bg-white focus:ring-1 focus:ring-indigo-500 disabled:opacity-50"
                            />
                        </div>
                    </div>

                    <div v-if="financeForm.reconciliation_status === 'dispute' || financeForm.reconciliation_status === 'conflict'">
                        <label class="block text-[11px] font-bold text-rose-700 uppercase tracking-wider mb-1">
                            Dispute Reason / Conflict Notes
                        </label>
                        <textarea 
                            v-model="financeForm.dispute_reason"
                            rows="2"
                            placeholder="Specify customer claim, chargeback or accounting discrepancy..."
                            class="w-full text-xs p-2.5 bg-rose-50/50 border border-rose-200 rounded-xl focus:bg-white focus:ring-1 focus:ring-rose-500"
                        ></textarea>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Accounting Notes
                        </label>
                        <textarea 
                            v-model="financeForm.notes"
                            rows="2"
                            placeholder="Internal financial notes, invoice number, or payment reference..."
                            class="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-1 focus:ring-indigo-500"
                        ></textarea>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <button 
                            type="button" 
                            @click="submitFinance" 
                            :disabled="isSaving"
                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl transition shadow-xs flex items-center gap-1.5 active:scale-95 cursor-pointer"
                        >
                            <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                            <i v-else class="fa-solid fa-floppy-disk text-xs"></i>
                            <span>Save Financial Details</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Right: Billing Breakdown & Charges -->
            <div class="lg:col-span-6 bg-white border border-slate-200 rounded-2xl p-4 shadow-xs space-y-3.5">
                <div class="border-b border-slate-100 pb-2">
                    <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-receipt text-indigo-600"></i>
                        Billing Statement &amp; Customer Ledger
                    </h4>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Itemized billing components imported from order invoice.
                    </p>
                </div>

                <div v-if="!billingDetails || billingDetails.length === 0" class="py-8 text-center text-slate-400 text-xs">
                    <i class="fa-regular fa-file-lines text-2xl mb-1 text-slate-300 block"></i>
                    No itemized billing line items found.
                </div>

                <div v-else class="space-y-2">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-[10px] font-bold text-slate-400 uppercase">
                                <th class="py-2 px-2">Charge Type</th>
                                <th class="py-2 px-2 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(b, bIdx) in billingDetails" :key="bIdx" class="hover:bg-slate-50">
                                <td class="py-2 px-2 font-medium text-slate-700">
                                    {{ b.billing_type || 'Line Item' }}
                                </td>
                                <td class="py-2 px-2 text-right font-mono font-bold text-slate-900">
                                    {{ formatCurrency(b.billing_value) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
