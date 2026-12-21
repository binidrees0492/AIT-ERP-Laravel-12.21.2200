<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import OrderWorkstationModal from '@/Components/OrderWorkstationModal.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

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
const activeStageFilter = ref(props.filters.stage || 'Planning & Costing');

const handleFilterClick = (filterKey) => {
    if (activeStageFilter.value === filterKey) {
        activeStageFilter.value = 'all';
    } else {
        activeStageFilter.value = filterKey;
    }
    applyFilters();
};

const applyFilters = () => {
    router.get(route('materials.index'), {
        search: searchQuery.value || undefined,
        stage: activeStageFilter.value || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const clearFilters = () => {
    searchQuery.value = '';
    activeStageFilter.value = 'Planning & Costing';
    applyFilters();
};

// Shop-Floor Product Cost & Material BOM Modal state
const isBOMModalOpen = ref(false);
const isLoadingDetails = ref(false);
const isSaving = ref(false);
const isIssuingReq = ref(false);
const activeOrderData = ref(null);
const activeModalTab = ref('requisition'); // 'requisition' | 'itemized' | 'history'

// Workstation modal for directly opening Cost Validation if order not saved
const isCostValidationModalOpen = ref(false);
const selectedCostValidationOrder = ref('');

const openCostValidationDirectly = (orderNumber) => {
    selectedCostValidationOrder.value = orderNumber;
    isCostValidationModalOpen.value = true;
};

const openShopCostingModal = async (orderNumber) => {
    isBOMModalOpen.value = true;
    isLoadingDetails.value = true;
    activeOrderData.value = null;
    activeModalTab.value = 'requisition';

    try {
        const res = await axios.get(route('materials.show', orderNumber));
        if (res.data.success) {
            activeOrderData.value = res.data.data;
        } else {
            toast.error(res.data.message || 'Failed to load order BOM details.');
        }
    } catch (err) {
        toast.error('Error fetching order shop-floor details: ' + (err.response?.data?.message || err.message));
    } finally {
        isLoadingDetails.value = false;
    }
};

// Computed grand total for factory shop-floor BOM in PKR
const computedTotalFactoryCostPkr = computed(() => {
    if (!activeOrderData.value?.aggregated_materials) return 0;
    return activeOrderData.value.aggregated_materials.reduce((acc, m) => {
        return acc + (m.total_cost_pkr || 0);
    }, 0);
});

// Update wastage % and dynamically adjust gross required quantity
const updateWastage = (material, newPct) => {
    const pct = Math.max(0, parseFloat(newPct) || 0);
    material.wastage_pct = pct;
    material.gross_qty = +(material.saved_qty * (1 + pct / 100)).toFixed(2);
    material.total_cost_pkr = +(material.gross_qty * material.unit_cost_pkr).toFixed(2);
};

// Save Material Reconciliation (Wastage %, Scrap, Net PKR)
const handleSaveReconciliation = async () => {
    if (!activeOrderData.value?.aggregated_materials) return;
    isSaving.value = true;

    const rows = activeOrderData.value.aggregated_materials.map(m => ({
        material_name: m.label,
        fk_material_id: m.material_id,
        item_type: m.item_type,
        uom: m.uom,
        stock_utilized: m.total_gross_qty,
        stock_recyclable: +(m.total_gross_qty * 0.05).toFixed(2),
        stock_salvaged: +(m.total_gross_qty * 0.03).toFixed(2),
        unit_cost_pkr: m.unit_cost_pkr,
        net_cost_pkr: m.total_cost_pkr,
        notes: `Validated qty: ${m.total_saved_qty} ${m.uom}`,
    }));

    try {
        const res = await axios.post(route('materials.reconcile', activeOrderData.value.order.order_number), {
            reconciliation_rows: rows,
        });

        if (res.data.success) {
            toast.success(res.data.message);
            applyFilters();
        } else {
            toast.error(res.data.message);
        }
    } catch (err) {
        toast.error('Failed to save reconciliation: ' + (err.response?.data?.message || err.message));
    } finally {
        isSaving.value = false;
    }
};

// Active requisition check for activeOrderData to prevent duplication
const activeRequisition = computed(() => {
    if (!activeOrderData.value?.requisitions) return null;
    const activeStatuses = ['submitted', 'pending', 'pending_approval', 'approved', 'picking'];
    return activeOrderData.value.requisitions.find(r => 
        activeStatuses.includes((r.status || '').toLowerCase())
    );
});

// Issue Store Requisition to Warehouse & Store with exact validated quantities
const handleIssueRequisition = async () => {
    if (activeRequisition.value) {
        toast.warning(`Order already has an active requisition (${activeRequisition.value.request_no}) in status '${activeRequisition.value.status}'.`);
        return;
    }
    if (!activeOrderData.value?.aggregated_materials || activeOrderData.value.aggregated_materials.length === 0) return;
    isIssuingReq.value = true;

    try {
        const res = await axios.post(route('materials.requisition', activeOrderData.value.order.order_number), {
            materials: activeOrderData.value.aggregated_materials,
            priority: activeOrderData.value.order.priority === 'Rush' ? 'Rush' : 'Standard',
            notes: `Auto-generated from Shop-Floor BOM for Order #${activeOrderData.value.order.order_number}`,
        });

        if (res.data.success) {
            toast.success(res.data.message);
            // Refresh order details to show new requisition
            await openShopCostingModal(activeOrderData.value.order.order_number);
            applyFilters();
        } else {
            toast.error(res.data.message);
        }
    } catch (err) {
        toast.error('Failed to issue store requisition: ' + (err.response?.data?.message || err.message));
    } finally {
        isIssuingReq.value = false;
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Product Cost &amp; Material BOM (Factory Shop-Floor)" />

        <div class="space-y-3.5 max-w-[1600px] mx-auto pb-10">
            <!-- Compact Header Banner -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center text-lg shadow-2xs shrink-0">
                        <i class="fa-solid fa-industry"></i>
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            Product Cost &amp; Shop-Floor BOM
                            <span class="px-2 py-0.5 text-[10px] font-mono font-bold rounded-md bg-indigo-100 text-indigo-800 border border-indigo-200 uppercase">
                                Stage 31 &bull; Factory PKR (Rs.)
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Calculates local shop-floor costs from validated quantities, lists all individual material SKUs (fabrics, tie downs, grommets, accessories), and issues warehouse store requisitions in PKR (Rs.).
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
                <!-- Total Production Orders -->
                <div
                    @click="handleFilterClick('all')"
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-slate-50/50 transition cursor-pointer group"
                    :class="activeStageFilter === 'all' ? 'ring-2 ring-indigo-500/30 border-l-indigo-600 bg-indigo-50/10' : 'border-l-indigo-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Production Orders</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-boxes-stacked"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ telemetry.total_orders || 0 }}</span>
                        <span class="text-[10px] text-indigo-600 font-medium group-hover:underline">All Orders &rarr;</span>
                    </div>
                </div>

                <!-- Orders in Planning & Material Costing -->
                <div
                    @click="handleFilterClick('Planning & Costing')"
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-amber-50/20 transition cursor-pointer group"
                    :class="activeStageFilter === 'Planning & Costing' ? 'ring-2 ring-amber-500/30 border-l-amber-500 bg-amber-50/10' : 'border-l-amber-500'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Planning &amp; Costing</span>
                        <div class="w-6 h-6 rounded bg-amber-50 text-amber-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-calculator"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-amber-700 font-mono tracking-tight">{{ telemetry.planning_orders || 0 }}</span>
                        <span class="text-[10px] text-amber-600 font-medium group-hover:underline">Stage 30/31 &rarr;</span>
                    </div>
                </div>

                <!-- Costing Saved Orders -->
                <div
                    @click="handleFilterClick('Costing Saved')"
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-emerald-50/20 transition cursor-pointer group"
                    :class="activeStageFilter === 'Costing Saved' ? 'ring-2 ring-emerald-500/30 border-l-emerald-600 bg-emerald-50/10' : 'border-l-emerald-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Validated &amp; Saved</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-emerald-700 font-mono tracking-tight">{{ telemetry.saved_costing_orders || 0 }}</span>
                        <span class="text-[10px] text-emerald-600 font-medium group-hover:underline">Ready for BOM &rarr;</span>
                    </div>
                </div>

                <!-- Total Factory Shop-Floor BOM in PKR -->
                <div
                    class="p-3 rounded-xl bg-white border border-slate-200 border-l-4 border-l-cyan-600 shadow-xs flex flex-col justify-between hover:bg-cyan-50/10 transition group"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Factory BOM</span>
                        <div class="w-6 h-6 rounded bg-cyan-50 text-cyan-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-coins"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-cyan-900 font-mono tracking-tight">Rs. {{ (telemetry.total_factory_cost_pkr || 0).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }) }}</span>
                        <span class="text-[10px] text-cyan-600 font-medium">PKR Valuation</span>
                    </div>
                </div>
            </div>

            <!-- Compact Filter Ribbon & Search Bar -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex flex-col md:flex-row gap-2.5 items-center justify-between">
                <div class="relative w-full md:w-80">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input
                        v-model="searchQuery"
                        @keyup.enter="applyFilters"
                        type="text"
                        placeholder="Search order #, customer, or vendor..."
                        class="w-full pl-8 pr-3 py-1.5 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition"
                    />
                </div>

                <div class="flex items-center gap-2 w-full md:w-auto justify-end flex-wrap">
                    <span class="text-xs font-semibold text-slate-500 font-mono">Scope:</span>
                    <button 
                        @click="handleFilterClick('Planning & Costing')"
                        :class="activeStageFilter === 'Planning & Costing' ? 'bg-indigo-600 text-white border-indigo-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-2.5 py-1 text-xs font-bold rounded-lg border transition shadow-2xs font-mono"
                    >
                        Planning &amp; Costing (Stage 30/31)
                    </button>
                    <button 
                        @click="handleFilterClick('Costing Saved')"
                        :class="activeStageFilter === 'Costing Saved' ? 'bg-emerald-600 text-white border-emerald-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-2.5 py-1 text-xs font-bold rounded-lg border transition shadow-2xs font-mono"
                    >
                        Costing Saved
                    </button>
                    <button 
                        @click="handleFilterClick('Requisitioned')"
                        :class="activeStageFilter === 'Requisitioned' ? 'bg-amber-600 text-white border-amber-700' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-2.5 py-1 text-xs font-bold rounded-lg border transition shadow-2xs font-mono"
                    >
                        Store Requisitioned
                    </button>
                    <button 
                        @click="handleFilterClick('all')"
                        :class="activeStageFilter === 'all' ? 'bg-slate-800 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-2.5 py-1 text-xs font-bold rounded-lg border transition shadow-2xs font-mono"
                    >
                        All Pipeline
                    </button>
                </div>
            </div>

            <!-- Orders Table for Product Cost & Material BOM -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="px-3.5 py-2 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <h2 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono flex items-center gap-2">
                        <i class="fa-solid fa-calculator text-indigo-600"></i>
                        Factory Orders for Shop-Floor Costing &amp; Store Requisitioning
                    </h2>
                    <span class="text-[11px] text-slate-400 font-mono">{{ orders.length }} Orders Loaded</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider font-mono">
                                <th class="py-2.5 px-3">Order #</th>
                                <th class="py-2.5 px-3">Customer &amp; Vendor</th>
                                <th class="py-2.5 px-3">Timeline</th>
                                <th class="py-2.5 px-3">Current Stage</th>
                                <th class="py-2.5 px-3 text-center">Items</th>
                                <th class="py-2.5 px-3 text-center">Costing Status</th>
                                <th class="py-2.5 px-3 text-right">Factory BOM (Rs.)</th>
                                <th class="py-2.5 px-3 text-center">Store Requisition</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono">
                            <tr v-if="orders.length === 0">
                                <td colspan="9" class="text-center py-10 text-slate-400">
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
                                        :class="order.shipping_priority === 'Rush' ? 'bg-rose-500' : 'bg-slate-300'"
                                        class="w-2 h-2 rounded-full shrink-0"
                                        :title="order.shipping_priority"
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
                                <td class="py-2 px-3 text-center">
                                    <span 
                                        v-if="order.is_costing_saved"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        :title="`${order.saved_materials_count} attribute materials saved`"
                                    >
                                        <i class="fa-solid fa-check text-[9px]"></i> Saved ({{ order.saved_materials_count }} SKUs)
                                    </span>
                                    <span 
                                        v-else
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                        title="Cost Validation has not been saved for this order"
                                    >
                                        <i class="fa-solid fa-triangle-exclamation text-[9px]"></i> Not Saved
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right font-bold font-mono" :class="order.is_costing_saved ? 'text-slate-900' : 'text-slate-300'">
                                    {{ order.is_costing_saved && order.factory_cost_pkr !== null ? ('Rs. ' + order.factory_cost_pkr.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 })) : '---' }}
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span 
                                        v-if="order.has_requisition"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        :title="order.requisition_no"
                                    >
                                        <i class="fa-solid fa-dolly text-[9px]"></i>
                                        {{ order.requisition_no || 'Requisitioned' }}
                                    </span>
                                    <span 
                                        v-else
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500 border border-slate-200"
                                    >
                                        <i class="fa-solid fa-clock text-[9px]"></i> Pending Req
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right">
                                    <!-- If Costing is saved, open Shop Costing & BOM -->
                                    <button 
                                        v-if="order.is_costing_saved"
                                        @click="openShopCostingModal(order.order_number)"
                                        class="px-2.5 py-1 bg-indigo-50 hover:bg-indigo-600 hover:text-white text-indigo-700 font-bold text-[11px] rounded-lg border border-indigo-200 transition flex items-center gap-1.5 ml-auto shadow-2xs"
                                        title="View local shop-floor BOM, wastage & issue store requisitions"
                                    >
                                        <i class="fa-solid fa-calculator text-[10px]"></i>
                                        <span>Shop BOM &amp; Req</span>
                                    </button>

                                    <!-- If Costing is NOT saved, direct operator to Cost Validation -->
                                    <button 
                                        v-else
                                        @click="openCostValidationDirectly(order.order_number)"
                                        class="px-2.5 py-1 bg-amber-50 hover:bg-amber-600 hover:text-white text-amber-800 font-bold text-[11px] rounded-lg border border-amber-200 transition flex items-center gap-1.5 ml-auto shadow-2xs"
                                        title="Audit and save cost validation first before shop BOM calculation"
                                    >
                                        <i class="fa-solid fa-scale-balanced text-[10px]"></i>
                                        <span>Audit in Validation</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Dedicated Shop-Floor Product Costing & Material BOM Modal -->
        <Modal :show="isBOMModalOpen" @close="isBOMModalOpen = false" max-width="6xl">
            <div class="p-5 space-y-4">
                <!-- Modal Header -->
                <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-700 flex items-center justify-center text-lg shadow-2xs">
                            <i class="fa-solid fa-industry"></i>
                        </div>
                        <div>
                            <h3 class="text-sm sm:text-base font-black text-slate-900 flex items-center gap-2">
                                Factory Product Cost &amp; Shop-Floor BOM
                                <span class="text-indigo-600 font-mono">#{{ activeOrderData?.order?.order_number }}</span>
                            </h3>
                            <p class="text-xs text-slate-500">
                                Exact validated material quantities derived from Cost Validation. Track store balances, cutting wastage %, and issue store requisitions in PKR (Rs.).
                            </p>
                        </div>
                    </div>

                    <button 
                        @click="isBOMModalOpen = false"
                        class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition"
                    >
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                <!-- Loading State -->
                <div v-if="isLoadingDetails" class="py-16 text-center text-slate-400">
                    <i class="fa-solid fa-circle-notch fa-spin text-3xl text-indigo-500"></i>
                    <p class="text-xs font-mono mt-2">Loading factory shop-floor specifications...</p>
                </div>

                <!-- GUARD: If Costing is NOT saved, show clear prompt -->
                <div v-else-if="activeOrderData && !activeOrderData.is_costing_saved" class="py-8 px-6 bg-amber-50 border border-amber-200 rounded-2xl text-center space-y-3">
                    <div class="w-12 h-12 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center text-2xl mx-auto shadow-2xs">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <h4 class="text-base font-bold text-amber-900">Cost Validation Not Saved for this Order</h4>
                    <p class="text-xs text-amber-700 max-w-xl mx-auto">
                        {{ activeOrderData.message }}
                    </p>
                    <div class="pt-2">
                        <button
                            type="button"
                            @click="isBOMModalOpen = false; openCostValidationDirectly(activeOrderData.order.order_number)"
                            class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-xl shadow-xs transition inline-flex items-center gap-2"
                        >
                            <i class="fa-solid fa-scale-balanced"></i>
                            <span>Open in Cost Validation ($)</span>
                        </button>
                    </div>
                </div>

                <!-- Order Content (When Costing IS Saved) -->
                <div v-else-if="activeOrderData && activeOrderData.is_costing_saved" class="space-y-4">
                    <!-- Order Summary Bar -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs font-mono">
                        <div>
                            <span class="text-slate-400 text-[10px] block uppercase font-bold">Customer</span>
                            <span class="font-bold text-slate-800">{{ activeOrderData.order.customer_name }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 text-[10px] block uppercase font-bold">Due Date</span>
                            <span class="font-bold text-slate-800">{{ activeOrderData.order.due_date || 'N/A' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 text-[10px] block uppercase font-bold">Priority</span>
                            <span class="font-bold" :class="activeOrderData.order.priority === 'Rush' ? 'text-rose-600' : 'text-slate-700'">
                                {{ activeOrderData.order.priority }}
                            </span>
                        </div>
                        <div class="text-right">
                            <span class="text-slate-400 text-[10px] block uppercase font-bold">Shop-Floor BOM Total</span>
                            <span class="font-extrabold text-indigo-700 text-sm">
                                Rs. {{ computedTotalFactoryCostPkr.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }) }}
                            </span>
                        </div>
                    </div>

                    <!-- Modal Navigation Tabs -->
                    <div class="flex items-center gap-2 border-b border-slate-200 pb-2">
                        <button
                            type="button"
                            @click="activeModalTab = 'requisition'"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5',
                                activeModalTab === 'requisition' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                            ]"
                        >
                            <i class="fa-solid fa-dolly"></i>
                            <span>Store Requisition Bill ({{ activeOrderData.aggregated_materials?.length || 0 }} SKUs)</span>
                        </button>

                        <button
                            type="button"
                            @click="activeModalTab = 'itemized'"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5',
                                activeModalTab === 'itemized' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                            ]"
                        >
                            <i class="fa-solid fa-boxes-stacked"></i>
                            <span>Itemized Cover Breakdown ({{ activeOrderData.items?.length || 0 }} Covers)</span>
                        </button>

                        <button
                            type="button"
                            @click="activeModalTab = 'history'"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5',
                                activeModalTab === 'history' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                            ]"
                        >
                            <i class="fa-solid fa-list-check"></i>
                            <span>Requisition History ({{ activeOrderData.requisitions?.length || 0 }})</span>
                        </button>
                    </div>

                    <!-- TAB 1: Aggregated Store Requisition Bill -->
                    <div v-if="activeModalTab === 'requisition'" class="border border-slate-200 rounded-xl overflow-hidden shadow-2xs">
                        <div class="px-3.5 py-2 bg-slate-100/70 border-b border-slate-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-700 uppercase tracking-wider font-mono flex items-center gap-2">
                                <i class="fa-solid fa-warehouse text-indigo-600"></i>
                                Warehouse Requisition Bill (Order-Wide SKU Aggregation)
                            </span>
                            <span class="text-[11px] text-slate-500 font-mono">
                                Exact quantities derived from Cost Validation
                            </span>
                        </div>

                        <div class="overflow-x-auto max-h-[380px]">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold text-slate-500 uppercase tracking-wider font-mono">
                                        <th class="py-2 px-3">SKU &amp; Material Description</th>
                                        <th class="py-2 px-3">Attribute Spec</th>
                                        <th class="py-2 px-3 text-center">Type</th>
                                        <th class="py-2 px-3 text-center">Validated Qty</th>
                                        <th class="py-2 px-3 text-center">Gross Req.</th>
                                        <th class="py-2 px-3 text-right">Shop Rate (Rs.)</th>
                                        <th class="py-2 px-3 text-center">Store In-Stock</th>
                                        <th class="py-2 px-3 text-center">Stock Status</th>
                                        <th class="py-2 px-3 text-right">Subtotal (Rs.)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-mono">
                                    <tr v-for="mat in activeOrderData.aggregated_materials" :key="mat.sku" class="hover:bg-slate-50/60">
                                        <td class="py-2 px-3">
                                            <div class="font-bold text-slate-900">{{ mat.label }}</div>
                                            <div class="text-[10px] text-indigo-600 font-mono font-bold">{{ mat.sku }}</div>
                                        </td>
                                        <td class="py-2 px-3 text-[11px] text-slate-600">
                                            <span class="font-semibold">{{ mat.name }}:</span> {{ mat.value || 'Standard' }}
                                        </td>
                                        <td class="py-2 px-3 text-center">
                                            <span 
                                                class="px-2 py-0.5 rounded text-[10px] font-bold uppercase"
                                                :class="mat.is_area_based ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-600'"
                                            >
                                                {{ mat.item_type }}
                                            </span>
                                        </td>
                                        <td class="py-2 px-3 text-center font-bold text-slate-700">
                                            {{ mat.total_saved_qty }} {{ mat.uom }}
                                        </td>
                                        <td class="py-2 px-3 text-center font-black" :class="mat.is_area_based ? 'text-amber-800 bg-amber-50/40' : 'text-slate-900'">
                                            {{ mat.total_gross_qty }} {{ mat.uom }}
                                        </td>
                                        <td class="py-2 px-3 text-right font-bold text-slate-700">
                                            Rs. {{ mat.unit_cost_pkr.toLocaleString() }}
                                        </td>
                                        <td class="py-2 px-3 text-center text-slate-600">
                                            {{ mat.store_balance }} in stock
                                            <span class="block text-[9px] text-slate-400 font-mono">{{ mat.warehouse_location }}</span>
                                        </td>
                                        <td class="py-2 px-3 text-center">
                                            <span 
                                                v-if="mat.in_stock"
                                                class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                            >
                                                In Stock
                                            </span>
                                            <span 
                                                v-else
                                                class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                                :title="`Shortage: Need ${mat.stock_deficit} more`"
                                            >
                                                Need {{ mat.stock_deficit }} more
                                            </span>
                                        </td>
                                        <td class="py-2 px-3 text-right font-black text-slate-900 font-mono">
                                            Rs. {{ mat.total_cost_pkr.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 2: Itemized Cover Breakdown -->
                    <div v-if="activeModalTab === 'itemized'" class="space-y-3">
                        <div 
                            v-for="item in activeOrderData.items" 
                            :key="item.item_index"
                            class="border border-slate-200 rounded-xl overflow-hidden shadow-2xs"
                        >
                            <div class="px-3.5 py-2 bg-slate-100/70 border-b border-slate-200 flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-800 font-mono flex items-center gap-2">
                                    <i class="fa-solid fa-box text-indigo-600"></i>
                                    Item #{{ item.item_index + 1 }}: {{ item.product_name }} (Qty: {{ item.item_quantity }})
                                </span>
                                <span class="text-[11px] text-slate-500 font-mono">
                                    {{ item.materials.length }} Assigned Attribute Materials
                                </span>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold text-slate-500 uppercase tracking-wider font-mono">
                                            <th class="py-1.5 px-3">Material &amp; Attribute</th>
                                            <th class="py-1.5 px-3">SKU</th>
                                            <th class="py-1.5 px-3 text-center">Validated Qty</th>
                                            <th class="py-1.5 px-3 text-center">Wastage %</th>
                                            <th class="py-1.5 px-3 text-center">Gross Req.</th>
                                            <th class="py-1.5 px-3 text-right">Shop Rate (Rs.)</th>
                                            <th class="py-1.5 px-3 text-right">Cost (Rs.)</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 font-mono">
                                        <tr v-for="mat in item.materials" :key="mat.sku" class="hover:bg-slate-50/50">
                                            <td class="py-2 px-3">
                                                <div class="font-bold text-slate-800">{{ mat.label }}</div>
                                                <div class="text-[10px] text-slate-400">{{ mat.name }}: {{ mat.value || 'Standard' }}</div>
                                            </td>
                                            <td class="py-2 px-3 text-indigo-600 font-bold font-mono">
                                                {{ mat.sku }}
                                            </td>
                                            <td class="py-2 px-3 text-center font-bold text-slate-700">
                                                {{ mat.display_qty }} {{ mat.display_uom }}
                                            </td>
                                            <td class="py-2 px-3 text-center">
                                                <div v-if="mat.is_area_based" class="inline-flex items-center gap-1">
                                                    <input 
                                                        type="number"
                                                        min="0"
                                                        max="50"
                                                        step="0.5"
                                                        :value="mat.wastage_pct"
                                                        @change="updateWastage(mat, $event.target.value)"
                                                        class="w-14 px-1.5 py-0.5 text-center text-xs font-mono font-bold border border-slate-200 rounded focus:ring-1 focus:ring-indigo-500"
                                                    />
                                                    <span class="text-[10px] text-slate-400">%</span>
                                                </div>
                                                <span v-else class="text-slate-300">&mdash;</span>
                                            </td>
                                            <td class="py-2 px-3 text-center font-black text-amber-900 bg-amber-50/30">
                                                {{ mat.gross_qty }} {{ mat.display_uom }}
                                            </td>
                                            <td class="py-2 px-3 text-right font-bold text-slate-700">
                                                Rs. {{ mat.unit_cost_pkr.toLocaleString() }}
                                            </td>
                                            <td class="py-2 px-3 text-right font-black text-slate-900">
                                                Rs. {{ mat.total_cost_pkr.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }) }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: Store Requisitions History -->
                    <div v-if="activeModalTab === 'history'" class="border border-slate-200 rounded-xl overflow-hidden shadow-2xs p-4 bg-slate-50 space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono">
                                Store Requisition Lifecycle Audit Trail
                            </h4>
                            <span class="text-[11px] text-slate-500 font-mono">{{ activeOrderData.requisitions?.length || 0 }} Requests Logged</span>
                        </div>

                        <div v-if="!activeOrderData.requisitions || activeOrderData.requisitions.length === 0" class="py-8 text-center text-slate-400">
                            <i class="fa-solid fa-dolly text-3xl text-slate-300"></i>
                            <p class="text-xs font-mono mt-1">No store requisitions issued yet for this order.</p>
                        </div>

                        <div v-else class="space-y-2.5">
                            <div 
                                v-for="req in activeOrderData.requisitions" 
                                :key="req.pk_request_id"
                                class="p-3 bg-white border border-slate-200 rounded-xl shadow-2xs font-mono space-y-2"
                            >
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center text-sm font-bold">
                                            <i class="fa-solid fa-file-invoice"></i>
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-900 text-xs">{{ req.request_no }}</span>
                                            <span class="text-[10px] text-slate-400 block">Created: {{ req.created_at || 'Just now' }}</span>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <span class="px-2.5 py-0.5 rounded text-[10px] font-bold" :class="['COMPLETED', 'completed', 'issued'].includes(req.status) ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                                            {{ req.status }}
                                        </span>
                                        <span class="text-xs text-slate-500">
                                            Dept: <strong>{{ req.department }}</strong>
                                        </span>
                                        <a
                                            :href="route('logistics.index', { tab: 'requisitions' })"
                                            target="_blank"
                                            class="px-2 py-0.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-[10px] font-bold rounded border border-indigo-200 inline-flex items-center gap-1 transition"
                                            title="View in Warehouse Command Center"
                                        >
                                            <i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i>
                                            <span>Store</span>
                                        </a>
                                    </div>
                                </div>

                                <!-- Items in this requisition -->
                                <div v-if="req.items && req.items.length" class="pt-2 border-t border-slate-100 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="it in req.items"
                                        :key="it.pk_req_item_id"
                                        class="px-2 py-0.5 bg-slate-50 border border-slate-200 rounded text-[10px] text-slate-700 font-mono"
                                    >
                                        {{ it.item_name }}: <strong>{{ it.qty_requested }} {{ it.uom }}</strong> (Issued: {{ it.qty_issued || 0 }})
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bottom Action Bar -->
                    <div class="flex items-center justify-between pt-3 border-t border-slate-200 flex-wrap gap-2">
                        <div class="text-xs text-slate-500 font-mono">
                            Total Shop-Floor Material Cost: <strong class="text-slate-900 font-black text-sm">Rs. {{ computedTotalFactoryCostPkr.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }) }}</strong>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <!-- Active Requisition Notification Capsule -->
                            <div v-if="activeRequisition" class="px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-mono flex items-center gap-1.5 shadow-2xs">
                                <i class="fa-solid fa-clock-rotate-left text-amber-600"></i>
                                <span>Active Requisition: <strong>{{ activeRequisition.request_no }}</strong> ({{ activeRequisition.status }})</span>
                            </div>

                            <!-- Link directly to Warehouse Fulfillment -->
                            <a
                                v-if="activeRequisition"
                                :href="route('logistics.index', { tab: 'requisitions' })"
                                target="_blank"
                                class="px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-xs rounded-xl border border-indigo-200 transition flex items-center gap-1.5"
                                title="Open in Logistics to fulfill or issue materials"
                            >
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                <span>Warehouse Store</span>
                            </a>

                            <!-- Save Reconciliation Button -->
                            <button
                                type="button"
                                @click="handleSaveReconciliation"
                                :disabled="isSaving"
                                class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl border border-slate-300 transition shadow-xs flex items-center gap-1.5"
                            >
                                <i class="fa-solid fa-save text-indigo-600"></i>
                                <span>{{ isSaving ? 'Saving...' : 'Save Reconciliation' }}</span>
                            </button>

                            <!-- Issue Store Requisition Button (Disabled if already active) -->
                            <button
                                type="button"
                                @click="handleIssueRequisition"
                                :disabled="isIssuingReq || !!activeRequisition"
                                :class="activeRequisition ? 'bg-slate-200 text-slate-400 border border-slate-300 cursor-not-allowed shadow-none' : 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs'"
                                class="px-4 py-2 font-bold text-xs rounded-xl transition flex items-center gap-1.5"
                                :title="activeRequisition ? 'An active requisition already exists for this order.' : 'Generate material requisition for storekeeper'"
                            >
                                <i class="fa-solid fa-dolly"></i>
                                <span>{{ isIssuingReq ? 'Issuing Requisition...' : (activeRequisition ? 'Requisition In-Progress' : 'Issue Store Requisition') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Direct Cost Validation Modal (when order is not saved) -->
        <OrderWorkstationModal
            :show="isCostValidationModalOpen"
            :order-number="selectedCostValidationOrder"
            initial-tab="materials"
            @close="isCostValidationModalOpen = false"
            @updated="applyFilters"
        />
    </AuthenticatedLayout>
</template>
