<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import OrderWorkstationModal from '@/Components/OrderWorkstationModal.vue';
import { useToast } from '@/Composables/useToast';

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
    can_edit: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();

const searchQuery = ref(props.filters.search || '');
const activeStageFilter = ref(props.filters.stage || 'Cost Validation');

const handleFilterClick = (filterKey) => {
    if (activeStageFilter.value === filterKey) {
        activeStageFilter.value = 'all';
    } else {
        activeStageFilter.value = filterKey;
    }
    applyFilters();
};

const applyFilters = () => {
    router.get(route('cost_validation.index'), {
        search: searchQuery.value || undefined,
        stage: activeStageFilter.value || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const clearFilters = () => {
    searchQuery.value = '';
    activeStageFilter.value = 'Cost Validation';
    applyFilters();
};

// Workstation Modal state (opens directly on the Cost Validation tab)
const isModalOpen = ref(false);
const selectedOrderNumber = ref('');

const openValidationModal = (orderNumber) => {
    selectedOrderNumber.value = orderNumber;
    isModalOpen.value = true;
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Cost Validation &amp; Quotation Verification" />

        <div class="space-y-3.5 max-w-[1600px] mx-auto pb-10">
            <!-- Compact Header Banner -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center text-lg shadow-2xs shrink-0">
                        <i class="fa-solid fa-scale-balanced"></i>
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            Commercial Cost Validation &amp; Quotation Verification
                            <span class="px-2 py-0.5 text-[10px] font-mono font-bold rounded-md bg-amber-100 text-amber-800 border border-amber-200 uppercase">
                                Stage 12 &bull; USD ($)
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Verify customer quotation charges against validated specifications, dimensions, and order logistics in USD ($) before releasing orders to Planning and Shop-Floor BOM.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        @click="clearFilters"
                        class="px-2.5 py-1 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition flex items-center gap-1.5 font-mono shadow-2xs"
                        title="Reset Filters"
                    >
                        <i class="fa-solid fa-rotate-right text-[10px]"></i>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <!-- Total Orders in Pipeline -->
                <div
                    @click="handleFilterClick('all')"
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-slate-50/50 transition cursor-pointer group"
                    :class="activeStageFilter === 'all' ? 'ring-2 ring-indigo-500/30 border-l-indigo-600 bg-indigo-50/10' : 'border-l-indigo-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Orders</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-boxes-stacked"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ telemetry.total_orders || 0 }}</span>
                        <span class="text-[10px] text-indigo-600 font-medium group-hover:underline">All Pipeline &rarr;</span>
                    </div>
                </div>

                <!-- Pending Cost Validation (Stage 12) -->
                <div
                    @click="handleFilterClick('Cost Validation')"
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-amber-50/20 transition cursor-pointer group"
                    :class="activeStageFilter === 'Cost Validation' ? 'ring-2 ring-amber-500/30 border-l-amber-500 bg-amber-50/10' : 'border-l-amber-500'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pending Audit</span>
                        <div class="w-6 h-6 rounded bg-amber-50 text-amber-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-amber-700 font-mono tracking-tight">{{ telemetry.pending_validation || 0 }}</span>
                        <span class="text-[10px] text-amber-600 font-medium group-hover:underline">Stage 12 Queue &rarr;</span>
                    </div>
                </div>

                <!-- Validated & Routed to Planning -->
                <div
                    @click="handleFilterClick('Validated')"
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-emerald-50/20 transition cursor-pointer group"
                    :class="activeStageFilter === 'Validated' ? 'ring-2 ring-emerald-500/30 border-l-emerald-600 bg-emerald-50/10' : 'border-l-emerald-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Validated Orders</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-emerald-700 font-mono tracking-tight">{{ telemetry.validated_orders || 0 }}</span>
                        <span class="text-[10px] text-emerald-600 font-medium group-hover:underline">Passed to Planning &rarr;</span>
                    </div>
                </div>

                <!-- Total Quoted Pipeline Volume in USD -->
                <div
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 border-l-sky-600 shadow-xs flex flex-col justify-between hover:bg-sky-50/10 transition group"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Quoted Pipeline</span>
                        <div class="w-6 h-6 rounded bg-sky-50 text-sky-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-sky-900 font-mono tracking-tight">$ {{ (telemetry.total_quoted_pipeline || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</span>
                        <span class="text-[10px] text-sky-600 font-medium">Customer USD</span>
                    </div>
                </div>
            </div>

            <!-- Compact Search Bar (Filter Scope pills removed; use KPI tiles above) -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex items-center justify-between gap-2.5">
                <div class="relative w-full md:w-80">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input
                        v-model="searchQuery"
                        @keyup.enter="applyFilters"
                        type="text"
                        placeholder="Search order #, customer, or vendor..."
                        class="w-full pl-8 pr-3 py-1.5 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:ring-2 focus:ring-amber-500 focus:border-amber-500 transition"
                    />
                </div>
            </div>

            <!-- Orders Table for Cost Validation -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="px-3.5 py-2 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <h2 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono flex items-center gap-2">
                        <i class="fa-solid fa-list-check text-amber-600"></i>
                        Orders for Commercial Quotation Audit
                    </h2>
                    <span class="text-[11px] text-slate-400 font-mono">{{ orders.length }} Orders Loaded</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider font-mono">
                                <th class="py-2.5 px-3">Order #</th>
                                <th class="py-2.5 px-3">Customer &amp; Vendor</th>
                                <th class="py-2.5 px-3">Dates</th>
                                <th class="py-2.5 px-3">Current Stage</th>
                                <th class="py-2.5 px-3 text-center">Items</th>
                                <th class="py-2.5 px-3 text-right">Quoted Price ($)</th>
                                <th class="py-2.5 px-3 text-right">Validated Cost ($)</th>
                                <th class="py-2.5 px-3 text-center">Coverage Variance</th>
                                <th class="py-2.5 px-3 text-center">Status</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono">
                            <tr v-if="orders.length === 0">
                                <td colspan="10" class="text-center py-10 text-slate-400">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <i class="fa-solid fa-inbox text-3xl text-slate-300"></i>
                                        <span class="text-xs font-medium">No orders matched the selected filter.</span>
                                    </div>
                                </td>
                            </tr>
                            <tr 
                                v-for="order in orders" 
                                :key="order.order_number"
                                class="hover:bg-slate-50/80 transition-colors group"
                            >
                                <td class="py-2 px-3 font-bold text-slate-900 flex items-center gap-2">
                                    <span 
                                        :class="order.priority === 'Rush' ? 'bg-rose-500' : 'bg-slate-300'"
                                        class="w-2 h-2 rounded-full shrink-0"
                                        :title="order.priority"
                                    ></span>
                                    <span class="text-indigo-600 font-semibold">{{ order.order_number }}</span>
                                </td>
                                <td class="py-2 px-3">
                                    <div class="font-bold text-slate-800 leading-tight">{{ order.customer_name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ order.vendor_name }}</div>
                                </td>
                                <td class="py-2 px-3 text-[11px] text-slate-500">
                                    <div class="leading-tight">Placed: {{ order.order_date || 'N/A' }}</div>
                                    <div v-if="order.due_date" class="text-rose-600 font-semibold leading-tight">Due: {{ order.due_date }}</div>
                                </td>
                                <td class="py-2 px-3">
                                    <StatusBadge
                                        :label="order.stage_name"
                                        :color="order.stage_color"
                                        :icon="order.stage_icon"
                                    />
                                </td>
                                <td class="py-2 px-3 text-center font-bold text-slate-700">
                                    {{ order.items_count }}
                                </td>
                                <td class="py-2 px-3 text-right font-bold text-slate-900">
                                    $ {{ order.quoted_price.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                </td>
                                <td class="py-2 px-3 text-right font-bold font-mono" :class="order.validated_cost > 0 ? 'text-amber-700' : 'text-slate-400'">
                                    {{ order.validated_cost > 0 ? ('$ ' + order.validated_cost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : '---' }}
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span 
                                        v-if="order.variance !== null"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        :class="order.variance >= 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200'"
                                        :title="order.variance >= 0 ? 'Quotation exceeds or matches validated cost' : 'Validated cost exceeds quotation'"
                                    >
                                        <i :class="order.variance >= 0 ? 'fa-solid fa-arrow-up' : 'fa-solid fa-arrow-down'"></i>
                                        $ {{ Math.abs(order.variance).toFixed(2) }} {{ order.variance >= 0 ? 'Margin' : 'Deficit' }}
                                    </span>
                                    <span v-else class="text-slate-300 text-[11px]">&mdash;</span>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span 
                                        v-if="order.is_validated"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                    >
                                        <i class="fa-solid fa-check text-[9px]"></i> Validated
                                    </span>
                                    <span 
                                        v-else
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                    >
                                        <i class="fa-solid fa-pen-ruler text-[9px]"></i> Pending Audit
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right">
                                    <button 
                                        @click="openValidationModal(order.order_number)"
                                        class="px-2.5 py-1 bg-amber-50 hover:bg-amber-600 hover:text-white text-amber-800 font-bold text-[11px] rounded-lg border border-amber-200 transition flex items-center gap-1.5 ml-auto shadow-2xs"
                                        title="Audit and validate order costs in USD"
                                    >
                                        <i class="fa-solid fa-scale-balanced text-[10px]"></i>
                                        <span>Validate Costs ($)</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Unified Order Workstation Modal for Cost Validation -->
        <OrderWorkstationModal
            :show="isModalOpen"
            :order-number="selectedOrderNumber"
            initial-tab="materials"
            @close="isModalOpen = false"
            @updated="applyFilters"
        />
    </AuthenticatedLayout>
</template>
