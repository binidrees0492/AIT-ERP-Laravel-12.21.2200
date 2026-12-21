<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import DataTable from '@/Components/DataTable.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

const historyColumns = [
    { key: 'order_number', label: 'Order #', sortable: true },
    { key: 'customer_name', label: 'Customer', sortable: true },
    { key: 'order_date', label: 'Order Date', sortable: true },
    { key: 'stage_name', label: 'Stage', sortable: true },
    { key: 'total_amount', label: 'Invoiced Amount', sortable: true, align: 'right' },
    { key: 'payment_received', label: 'Payment Received', sortable: true, align: 'right' },
    { key: 'reconciliation_status', label: 'Reconciliation', sortable: true, align: 'center' },
];

const props = defineProps({
    telemetry: {
        type: Object,
        default: () => ({}),
    },
    orders: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const searchQuery = ref(props.filters.search || '');
const activeStatusFilter = ref(props.filters.status || '');

const handleKpiClick = (statusKey) => {
    if (activeStatusFilter.value === statusKey) {
        activeStatusFilter.value = '';
    } else {
        activeStatusFilter.value = statusKey;
    }
    applyFilters();
};

const applyFilters = () => {
    router.get(route('history.index'), {
        search: searchQuery.value || undefined,
        status: activeStatusFilter.value || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const clearFilters = () => {
    searchQuery.value = '';
    activeStatusFilter.value = '';
    applyFilters();
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Financial Ledger & Audit History" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            <!-- Compact Header Banner -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-receipt"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            <span>Financial Ledger &amp; Order History</span>
                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 uppercase tracking-wider font-mono border border-indigo-200">
                                Audit Trail
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Order billing totals, materialized production values, payment verification &amp; reconciliation status audit
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        @click="clearFilters"
                        class="px-3 py-1.5 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition flex items-center gap-1.5 font-mono"
                    >
                        <i class="fa-solid fa-rotate-right text-[11px]"></i>
                        <span>Reset Filters</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles (Clickable to Filter) -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:bg-indigo-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Gross Order Value</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-receipt"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-lg font-extrabold text-slate-900 font-mono tracking-tight">PKR {{ (telemetry.total_revenue || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-indigo-600 font-medium">Invoiced Total</span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-emerald-600 shadow-xs flex flex-col justify-between hover:bg-emerald-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Collected Payments</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-lg font-extrabold text-emerald-700 font-mono tracking-tight">PKR {{ (telemetry.payment_received || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-emerald-600 font-medium">Verified in Bank</span>
                    </div>
                </div>

                <div 
                    @click="handleKpiClick('Disputed')"
                    :class="[
                        'p-2.5 rounded-lg bg-white border border-l-4 border-l-rose-600 shadow-xs flex flex-col justify-between hover:bg-rose-50/20 transition cursor-pointer group',
                        activeStatusFilter === 'Disputed' ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/30' : 'border-slate-200'
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Disputed Accounts</span>
                        <div class="w-6 h-6 rounded bg-rose-50 text-rose-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-rose-700 font-mono tracking-tight">{{ telemetry.disputed_count || 0 }}</span>
                        <span class="text-[10px] text-rose-600 font-medium group-hover:underline">Needs Action &rarr;</span>
                    </div>
                </div>

                <div 
                    @click="handleKpiClick('Reconciled')"
                    :class="[
                        'p-2.5 rounded-lg bg-white border border-l-4 border-l-teal-600 shadow-xs flex flex-col justify-between hover:bg-teal-50/20 transition cursor-pointer group',
                        activeStatusFilter === 'Reconciled' ? 'border-teal-500 ring-2 ring-teal-500/20 bg-teal-50/30' : 'border-slate-200'
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Reconciled Ledger</span>
                        <div class="w-6 h-6 rounded bg-teal-50 text-teal-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-teal-700 font-mono tracking-tight">{{ telemetry.reconciled_count || 0 }}</span>
                        <span class="text-[10px] text-teal-600 font-medium group-hover:underline">Settled &rarr;</span>
                    </div>
                </div>
            </div>

            <!-- Compact Filter Ribbon -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex flex-col md:flex-row gap-2.5 items-center justify-between">
                <div class="relative w-full md:w-80">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input
                        v-model="searchQuery"
                        @keyup.enter="applyFilters"
                        type="text"
                        placeholder="Search order number or customer name..."
                        class="w-full pl-8 pr-3 py-1.5 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-indigo-500"
                    />
                </div>

                <div class="flex items-center gap-1.5 w-full md:w-auto justify-end font-mono">
                    <span class="text-[11px] text-slate-500 font-bold">Filter Status:</span>
                    <button 
                        @click="handleKpiClick('Disputed')"
                        :class="activeStatusFilter === 'Disputed' ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-2 py-0.5 text-xs font-bold rounded-md transition"
                    >
                        Disputed
                    </button>
                    <button 
                        @click="handleKpiClick('Reconciled')"
                        :class="activeStatusFilter === 'Reconciled' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-2 py-0.5 text-xs font-bold rounded-md transition"
                    >
                        Reconciled
                    </button>
                </div>
            </div>

            <!-- Ledger Entries DataTable (Sorting, Search, Reorder, Pagination, Alt Colors) -->
            <DataTable
                :rows="orders"
                :columns="historyColumns"
                row-key="order_number"
                search-placeholder="Filter ledger by order #, customer, stage..."
                empty-text="No ledger entries match criteria."
            >
                <template #cell-order_number="{ row }">
                    <span class="font-mono font-bold text-indigo-600">#{{ row.order_number }}</span>
                </template>
                <template #cell-customer_name="{ row }">
                    <span class="font-bold text-slate-800">{{ row.customer_name }}</span>
                </template>
                <template #cell-order_date="{ row }">
                    <span class="font-mono text-slate-500">{{ row.order_date }}</span>
                </template>
                <template #cell-stage_name="{ row }">
                    <StatusBadge
                        :label="row.stage_name"
                        :color="row.stage_color"
                        :icon="row.stage_icon"
                    />
                </template>
                <template #cell-total_amount="{ row }">
                    <span class="font-mono font-black text-slate-900 tabular-nums">PKR {{ Number(row.total_amount || 0).toLocaleString() }}</span>
                </template>
                <template #cell-payment_received="{ row }">
                    <span class="font-mono font-bold text-emerald-700 tabular-nums">PKR {{ Number(row.payment_received || 0).toLocaleString() }}</span>
                </template>
                <template #cell-reconciliation_status="{ row }">
                    <span
                        :class="[
                            row.reconciliation_status === 'Reconciled'
                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                : (row.reconciliation_status === 'Disputed' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-slate-100 text-slate-700 border-slate-200')
                        ]"
                        class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border uppercase"
                    >
                        {{ row.reconciliation_status }}
                    </span>
                </template>
            </DataTable>
        </div>
    </AuthenticatedLayout>
</template>
