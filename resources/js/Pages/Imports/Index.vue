<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import KpiPill from '@/Components/KpiPill.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Card from '@/Components/Card.vue';
import Button from '@/Components/Button.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SearchInput from '@/Components/SearchInput.vue';
import Alert from '@/Components/Alert.vue';
import UploadOrdersModal from '@/Pages/Imports/Partials/UploadOrdersModal.vue';
import OrderWorkstationModal from '@/Components/OrderWorkstationModal.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import axios from 'axios';
import { useConfirm } from '@/Composables/useConfirm';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    orders: {
        type: Object,
        required: true,
    },
    kpis: {
        type: Object,
        default: () => ({
            total_active: 0,
            pipeline_value: 0,
            rush_count: 0,
            overdue_count: 0,
        }),
    },
    stages: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            status: 'active',
            stage: '',
        }),
    },
});

const page = usePage();
const flash = computed(() => page.props.flash || {});
const user = computed(() => page.props.auth?.user || {});
const { ask: askConfirm } = useConfirm();
const toast = useToast();

// Modals State
const showUploadModal = ref(false);
const showDetailsModal = ref(false);
const selectedOrderNumber = ref('');
const orderDetailsModalRef = ref(null);
const viewMode = ref('table'); // 'table' | 'cards'

const isRevisedOrder = (order) => {
    if (Boolean(Number(order?.is_revised))) return true;
    const str = String(order?.pk_order_number || '');
    return /-(?!0+$)\d+$/.test(str) || /-R\d+$/i.test(str);
};

const getCardStyleClass = (order) => {
    if (isRevisedOrder(order)) return 'border-amber-300 border-l-4 border-l-amber-500 bg-amber-50/30 hover:bg-amber-50/60';
    if (order.shipping_priority === 'Rush Order') return 'border-rose-200 border-l-4 border-l-rose-500 bg-rose-50/20 hover:bg-rose-50/40';
    if (['Shipped', 'Delivered'].includes(order.order_status)) return 'border-emerald-200 border-l-4 border-l-emerald-500 bg-emerald-50/20 hover:bg-emerald-50/40';
    return 'border-slate-200 border-l-4 border-l-teal-500 bg-white hover:bg-teal-50/20';
};

const getCardTypeBadge = (order) => {
    if (isRevisedOrder(order)) return { label: 'Revised', icon: 'fa-solid fa-code-branch', cls: 'bg-amber-50 text-amber-800 border-amber-300' };
    if (order.shipping_priority === 'Rush Order') return { label: 'Rush', icon: 'fa-solid fa-bolt', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
    if (['Shipped', 'Delivered'].includes(order.order_status)) return { label: order.order_status, icon: 'fa-solid fa-circle-check', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
    return { label: 'Standard', icon: 'fa-solid fa-box', cls: 'bg-slate-50 text-slate-600 border-slate-200' };
};

const currentSearch = ref(props.filters.search || '');
const currentStatus = ref(props.filters.status || 'active');
const currentStage = ref(props.filters.stage || '');

const statusTabs = [
    { key: 'active', label: 'Active Pipeline', icon: 'fa-solid fa-bolt' },
    { key: 'rush', label: 'Rush Orders', icon: 'fa-solid fa-fire' },
    { key: 'completed', label: 'Completed / Shipped', icon: 'fa-solid fa-circle-check' },
    { key: 'all', label: 'All Orders', icon: 'fa-solid fa-layer-group' },
];

const applyFilters = () => {
    router.get(
        route('imports.index'),
        {
            search: currentSearch.value || undefined,
            status: currentStatus.value || undefined,
            stage: currentStage.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

const handleTabChange = (key) => {
    currentStatus.value = key;
    applyFilters();
};

const handleSearch = (val) => {
    currentSearch.value = val;
    applyFilters();
};

const handleStageFilterChange = (e) => {
    currentStage.value = e.target.value;
    applyFilters();
};

const openOrderDetails = (orderNumber) => {
    selectedOrderNumber.value = orderNumber;
    showDetailsModal.value = true;
};

const handleStageUpdated = () => {
    // Refresh page data smoothly via Inertia
    router.reload({ only: ['orders', 'kpis'] });
};

const handleGenerateSample = () => {
    router.post(route('imports.sample'), {}, {
        preserveScroll: true,
        onSuccess: () => {
            toast.success('Sample Order Generated', '1-Click test manufacturing order added to pipeline.');
        },
    });
};

const selectedOrderNumbers = ref([]);
const allImportsSelected = computed(() => {
    const list = props.orders?.data || [];
    return list.length > 0 && list.every(o => selectedOrderNumbers.value.includes(o.pk_order_number));
});
const toggleAllImports = () => {
    const list = (props.orders?.data || []).map(o => o.pk_order_number);
    if (allImportsSelected.value) {
        selectedOrderNumbers.value = selectedOrderNumbers.value.filter(k => !list.includes(k));
    } else {
        selectedOrderNumbers.value = Array.from(new Set([...selectedOrderNumbers.value, ...list]));
    }
};
const toggleImportRow = (orderNum) => {
    const idx = selectedOrderNumbers.value.indexOf(orderNum);
    if (idx !== -1) selectedOrderNumbers.value.splice(idx, 1);
    else selectedOrderNumbers.value.push(orderNum);
};
const handleBulkHardDeleteImports = async () => {
    if (!selectedOrderNumbers.value.length) return;
    const ok = await askConfirm({
        title: `Permanently Purge ${selectedOrderNumbers.value.length} Orders?`,
        message: `DANGER: ${selectedOrderNumbers.value.length} selected order(s) will be permanently purged across all tables. Cannot be undone.`,
        confirmText: 'Purge Selected',
        variant: 'danger',
    });
    if (!ok) return;
    let purged = 0;
    for (const num of selectedOrderNumbers.value) {
        try {
            const res = await axios.delete(`/system/orders/${encodeURIComponent(num)}/hard-delete`);
            if (res.data?.success) purged++;
        } catch {}
    }
    selectedOrderNumbers.value = [];
    toast.success('Bulk Purge Complete', `${purged} order(s) permanently purged.`);
    router.reload({ preserveScroll: true });
};

const formatCurrency = (val) => {
    const n = parseFloat(val) || 0;
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        return new Date(dateStr).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};

const isOverdue = (order) => {
    if (!order.due_date) return false;
    if (['Shipped', 'Delivered', 'Cancelled'].includes(order.order_status)) return false;
    return new Date(order.due_date) < new Date().setHours(0, 0, 0, 0);
};
</script>

<template>
    <Head title="Order Importer Suite" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
                    <i class="fa-solid fa-file-import text-teal-600"></i>
                    <span>Order Importer & Pipeline Hub</span>
                </h1>
                <p class="text-xs text-slate-500">Multi-format spreadsheet ingestion & active manufacturing manifest</p>
            </div>
        </template>

        <div class="space-y-3 max-w-[1600px] mx-auto pb-10">
            <!-- Flash Notification Alerts -->
            <div v-if="flash.success" class="transition-all">
                <Alert type="success" :message="flash.success" @dismiss="flash.success = null" />
            </div>
            <div v-if="flash.error" class="transition-all">
                <Alert type="error" :message="flash.error" @dismiss="flash.error = null" />
            </div>

            <!-- Compact Horizontal Pill KPIs -->
            <div class="flex flex-wrap items-center justify-center gap-2.5">
                <KpiPill
                    label="Active In Ingestion"
                    :value="kpis.total_active"
                    color="#0d9488"
                    icon="fa-boxes-stacked"
                    :active="currentStatus === 'all'"
                    @click="handleTabChange('all')"
                />
                <KpiPill
                    label="Pipeline Value"
                    :value="formatCurrency(kpis.pipeline_value)"
                    color="#059669"
                    icon="fa-money-bill-wave"
                    :clickable="false"
                />
                <KpiPill
                    label="Rush Priority"
                    :value="kpis.rush_count"
                    color="#e11d48"
                    icon="fa-fire"
                    :active="currentPriority === 'Rush'"
                    @click="currentPriority = 'Rush'; applyFilters()"
                />
                <KpiPill
                    label="Overdue Schedule"
                    :value="kpis.overdue_count"
                    :color="kpis.overdue_count > 0 ? '#d97706' : '#64748b'"
                    icon="fa-triangle-exclamation"
                    @click="handleTabChange('all')"
                />
            </div>

            <!-- Action Controls Card -->
            <Card :noPadding="true">
                <!-- Top Toolbar -->
                <div class="p-4 sm:p-6 border-b border-slate-200 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
                    <!-- Status Filter Tabs -->
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-2 md:pb-0 scrollbar-none">
                        <button
                            v-for="tab in statusTabs"
                            :key="tab.key"
                            type="button"
                            @click="handleTabChange(tab.key)"
                            :class="[
                                currentStatus === tab.key
                                    ? 'bg-teal-50 text-teal-800 border-teal-300 font-semibold shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 border-transparent'
                            ]"
                            class="px-3 py-1.5 rounded-xl text-xs border transition-all flex items-center gap-2 whitespace-nowrap cursor-pointer"
                        >
                            <i :class="tab.icon" class="text-[11px]"></i>
                            <span>{{ tab.label }}</span>
                        </button>
                    </div>

                    <!-- Right Action Buttons -->
                    <div class="flex items-center gap-2.5 shrink-0">
                        <Button
                            variant="secondary"
                            size="sm"
                            @click="handleGenerateSample"
                            icon="fa-solid fa-wand-magic-sparkles"
                            title="Generate a realistic sample order with 1 click"
                        >
                            <span class="hidden sm:inline">1-Click</span> Sample
                        </Button>

                        <Button
                            variant="primary"
                            size="sm"
                            @click="showUploadModal = true"
                            icon="fa-solid fa-cloud-arrow-up"
                        >
                            Import Spreadsheets
                        </Button>
                    </div>
                </div>

                <!-- Secondary Filter Bar (Search & Stage Selector) -->
                <div class="px-4 sm:px-6 py-3 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                    <!-- Search Input -->
                    <div class="w-full sm:w-80">
                        <SearchInput
                            v-model="currentSearch"
                            placeholder="Search order #, customer, address..."
                            @search="handleSearch"
                        />
                    </div>

                    <!-- Stage Filter Selector & View Toggle -->
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <label class="text-xs text-slate-500 font-mono hidden sm:inline">Stage:</label>
                        <select
                            :value="currentStage"
                            @change="handleStageFilterChange"
                            class="text-xs bg-white border border-slate-300 rounded-xl px-3 py-2 text-slate-800 focus:ring-teal-500 focus:border-teal-500 cursor-pointer shadow-xs"
                        >
                            <option value="">All Production Stages</option>
                            <option v-for="s in stages" :key="s.pk_stage_id" :value="s.pk_stage_id">
                                {{ s.stage_name }}
                            </option>
                        </select>

                        <!-- Table / Cards Toggle -->
                        <div class="hidden md:inline-flex items-center bg-white border border-slate-200 rounded-xl p-0.5 shadow-2xs">
                            <button
                                type="button"
                                @click="viewMode = 'table'"
                                :class="viewMode === 'table' ? 'bg-teal-600 text-white shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer"
                                title="Table View"
                            >
                                <i class="fa-solid fa-table-list text-[11px]"></i>
                                <span>Table</span>
                            </button>
                            <button
                                type="button"
                                @click="viewMode = 'cards'"
                                :class="viewMode === 'cards' ? 'bg-teal-600 text-white shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer"
                                title="Card View"
                            >
                                <i class="fa-solid fa-grip text-[11px]"></i>
                                <span>Cards</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Bulk Actions Bar -->
                <div
                    v-if="selectedOrderNumbers.length > 0"
                    class="px-4 py-2.5 bg-indigo-50 border-b border-indigo-200 flex flex-wrap items-center justify-between gap-3 text-xs"
                >
                    <div class="flex items-center gap-2.5">
                        <span class="px-2.5 py-0.5 rounded-full bg-indigo-600 text-white font-bold text-[11px]">
                            {{ selectedOrderNumbers.length }} selected
                        </span>
                        <button type="button" @click="selectedOrderNumbers = []" class="text-xs font-semibold text-indigo-700 hover:underline cursor-pointer">
                            Clear selection
                        </button>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="user?.is_super_admin"
                            type="button"
                            @click="handleBulkHardDeleteImports"
                            class="px-3 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-2xs transition cursor-pointer"
                        >
                            <i class="fa-solid fa-trash-can mr-1"></i> Hard Delete Selected
                        </button>
                    </div>
                </div>

                <!-- Desktop Card View (when Cards toggle selected) -->
                <div v-if="viewMode === 'cards'" class="hidden md:block p-4 bg-slate-50/40">
                    <div v-if="!orders.data.length" class="py-8">
                        <EmptyState
                            title="No Orders Match Your Criteria"
                            description="You can ingest purchase orders from spreadsheets (.xlsx, .xls, .xlsm, .csv) or generate a sample industrial order."
                            icon="fa-solid fa-file-excel"
                            actionText="Import Spreadsheets Now"
                            actionIcon="fa-solid fa-cloud-arrow-up"
                            @action="showUploadModal = true"
                        />
                    </div>
                    <div v-else class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-3.5">
                        <div
                            v-for="order in orders.data"
                            :key="'card-' + order.pk_order_number"
                            :class="getCardStyleClass(order)"
                            class="rounded-2xl border p-3.5 shadow-xs hover:shadow-md transition-all flex flex-col gap-3 cursor-pointer"
                            @click="openOrderDetails(order.pk_order_number)"
                        >
                            <div class="flex items-start justify-between gap-2.5">
                                <div class="flex items-center gap-3 min-w-0">
                                    <!-- Thumbnail Preview -->
                                    <div v-if="order.primary_image" class="w-14 h-14 rounded-xl overflow-hidden border border-slate-200 bg-white shrink-0 relative shadow-2xs">
                                        <img :src="order.primary_image" class="w-full h-full object-cover" />
                                        <span v-if="order.images_count > 1" class="absolute bottom-0.5 right-0.5 px-1 rounded bg-slate-900/80 text-white text-[9px] font-mono font-bold">
                                            +{{ order.images_count - 1 }}
                                        </span>
                                    </div>
                                    <div v-else class="w-14 h-14 rounded-xl border border-dashed border-slate-200 bg-slate-50 text-slate-300 flex items-center justify-center shrink-0">
                                        <i class="fa-regular fa-image text-lg"></i>
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="font-mono font-black text-sm text-teal-700">#{{ order.pk_order_number }}</span>
                                            <span
                                                :class="getCardTypeBadge(order).cls"
                                                class="inline-flex items-center gap-1 h-5 px-2 rounded-full text-[9.5px] font-bold border"
                                            >
                                                <i :class="getCardTypeBadge(order).icon" class="text-[8px]"></i>
                                                {{ getCardTypeBadge(order).label }}
                                            </span>
                                        </div>
                                        <div class="text-xs font-bold text-slate-900 truncate mt-0.5">{{ order.customer_name || 'N/A' }}</div>
                                        <div class="text-[10.5px] text-slate-400 truncate">{{ (order.shipping_address || '').split('|')[0] || 'No shipping address' }}</div>
                                    </div>
                                </div>
                                <input
                                    type="checkbox"
                                    :checked="selectedOrderNumbers.includes(order.pk_order_number)"
                                    @click.stop
                                    @change="toggleImportRow(order.pk_order_number)"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer mt-1 shrink-0"
                                />
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
                                <span
                                    class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[10.5px] font-bold border"
                                    :style="{
                                        backgroundColor: (order.stage_color || '#0d9488') + '18',
                                        borderColor: (order.stage_color || '#0d9488') + '45',
                                        color: order.stage_color || '#0f172a'
                                    }"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :style="{ backgroundColor: order.stage_color || '#0d9488' }"></span>
                                    {{ order.stage_name || 'Unassigned' }}
                                </span>
                                <div class="text-right font-mono">
                                    <span class="text-sm font-black text-emerald-700">{{ formatCurrency(order.total_amount) }}</span>
                                    <span class="text-[10px] text-slate-400 ml-1">({{ order.items_count || 0 }} items)</span>
                                </div>
                            </div>

                            <div class="flex items-center justify-between text-[10.5px] font-mono text-slate-500">
                                <span>Ordered: {{ formatDate(order.order_date) }}</span>
                                <span :class="isOverdue(order) ? 'text-rose-600 font-bold' : ''">Due: {{ formatDate(order.due_date) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Orders Data Grid Table (Desktop >= md) -->
                <div v-if="viewMode === 'table'" class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-600 font-mono uppercase tracking-wider bg-slate-100/80 text-[11px]">
                                <th class="py-3 px-3.5 w-10 text-center">
                                    <input type="checkbox" :checked="allImportsSelected" @change="toggleAllImports" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer" />
                                </th>
                                <th class="py-3 px-3.5 font-semibold">Order Number</th>
                                <th class="py-3 px-3.5 font-semibold">Customer / Address</th>
                                <th class="py-3 px-3.5 font-semibold">Order / Due Date</th>
                                <th class="py-3 px-3.5 font-semibold">Priority</th>
                                <th class="py-3 px-3.5 font-semibold">Current Stage</th>
                                <th class="py-3 px-3.5 font-semibold text-right">Items / Total</th>
                                <th class="py-3 px-3.5 font-semibold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 font-mono">
                            <tr
                                v-for="order in orders.data"
                                :key="order.pk_order_number"
                                :class="[order.is_deleted ? 'opacity-60 bg-rose-50/50' : 'odd:bg-white even:bg-slate-50/75 hover:bg-teal-50/40']"
                                class="transition-colors group"
                            >
                                <!-- Checkbox -->
                                <td class="py-2.5 px-3.5 text-center">
                                    <input type="checkbox" :checked="selectedOrderNumbers.includes(order.pk_order_number)" @change="toggleImportRow(order.pk_order_number)" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer" />
                                </td>

                                <!-- Order Number + Revised Icon + Thumbnail -->
                                <td class="py-2.5 px-3.5 font-mono font-bold">
                                    <div class="flex items-center gap-2.5">
                                        <div v-if="order.primary_image" class="w-9 h-9 rounded-lg overflow-hidden border border-slate-200 bg-white shrink-0 relative cursor-pointer" @click="openOrderDetails(order.pk_order_number)" title="View order images">
                                            <img :src="order.primary_image" class="w-full h-full object-cover" />
                                            <span v-if="order.images_count > 1" class="absolute bottom-0 right-0 px-1 bg-slate-900/80 text-white text-[8px] font-bold leading-tight">+{{ order.images_count - 1 }}</span>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <button
                                                    type="button"
                                                    @click="openOrderDetails(order.pk_order_number)"
                                                    class="text-teal-600 hover:text-teal-800 hover:underline flex items-center gap-1.5 cursor-pointer text-left font-semibold"
                                                >
                                                    <span>{{ order.pk_order_number }}</span>
                                                    <i class="fa-solid fa-arrow-up-right-from-square text-[9px] opacity-0 group-hover:opacity-100 transition-opacity"></i>
                                                </button>
                                                <span
                                                    v-if="isRevisedOrder(order)"
                                                    class="inline-flex items-center gap-1 h-5 px-1.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-800 border border-amber-300"
                                                    :title="order.revision_of ? `Revised from ${order.revision_of}` : 'Revised Order'"
                                                >
                                                    <i class="fa-solid fa-code-branch text-[8px]"></i> Revised
                                                </span>
                                            </div>
                                            <span v-if="order.source_filename" class="text-[10px] text-slate-400 font-normal block truncate max-w-[140px]">
                                                {{ order.source_filename }}
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Customer / Address -->
                                <td class="py-1.5 px-3 text-slate-900">
                                    <div class="font-bold truncate max-w-[180px] leading-tight">{{ order.customer_name || 'N/A' }}</div>
                                    <div class="text-[10px] text-slate-400 truncate max-w-[200px]">
                                        {{ (order.shipping_address || '').split('|')[0] || 'No shipping address' }}
                                    </div>
                                </td>

                                <!-- Dates -->
                                <td class="py-1.5 px-3 font-mono text-xs">
                                    <div class="text-slate-700 leading-tight">{{ formatDate(order.order_date) }}</div>
                                    <div 
                                        :class="isOverdue(order) ? 'text-rose-600 font-bold flex items-center gap-1' : 'text-slate-500'" 
                                        class="text-[10px]"
                                    >
                                        <i v-if="isOverdue(order)" class="fa-solid fa-clock text-[9px]"></i>
                                        <span>Due: {{ formatDate(order.due_date) }}</span>
                                    </div>
                                </td>

                                <!-- Priority -->
                                <td class="py-1.5 px-3">
                                    <StatusBadge :status="order.shipping_priority" variant="priority" size="xs" />
                                </td>

                                <!-- Production Stage -->
                                <td class="py-1.5 px-3">
                                    <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px]">
                                        <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: order.stage_color || '#0d9488' }"></span>
                                        <span class="text-slate-800 truncate font-medium">{{ order.stage_name || 'Unassigned' }}</span>
                                    </div>
                                </td>

                                <!-- Items / Total -->
                                <td class="py-1.5 px-3 text-right font-mono">
                                    <div class="text-emerald-600 font-bold text-xs">{{ formatCurrency(order.total_amount) }}</div>
                                    <div class="text-[10px] text-slate-400">{{ order.items_count || 0 }} item(s) ({{ order.total_qty || 0 }} pcs)</div>
                                </td>

                                <!-- Actions -->
                                <td class="py-1.5 px-3 text-right">
                                    <span class="text-[10px] text-slate-400 font-mono">Click Order #</span>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!orders.data.length">
                                <td colspan="7" class="py-12">
                                    <EmptyState
                                        title="No Orders Match Your Criteria"
                                        description="You can ingest purchase orders from spreadsheets (.xlsx, .xls, .xlsm, .csv) or generate a sample industrial order."
                                        icon="fa-solid fa-file-excel"
                                        actionText="Import Spreadsheets Now"
                                        actionIcon="fa-solid fa-cloud-arrow-up"
                                        @action="showUploadModal = true"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card View (< md): Main info, thumbnail & action button in card header -->
                <div class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="order in orders.data"
                        :key="'mob-' + order.pk_order_number"
                        :class="getCardStyleClass(order)"
                        class="p-3.5 space-y-2.5"
                    >
                        <!-- Card Header: Main Info + View Button -->
                        <div class="flex items-start justify-between gap-2 pb-2 border-b border-slate-100">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <img v-if="order.primary_image" :src="order.primary_image" class="w-11 h-11 rounded-lg object-cover border border-slate-200 shrink-0" />
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <button
                                            type="button"
                                            @click="openOrderDetails(order.pk_order_number)"
                                            class="font-mono font-extrabold text-xs text-teal-600 hover:underline text-left"
                                        >
                                            #{{ order.pk_order_number }}
                                        </button>
                                        <span
                                            v-if="isRevisedOrder(order)"
                                            class="inline-flex items-center gap-0.5 h-4 px-1.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-800 border border-amber-300"
                                        >
                                            <i class="fa-solid fa-code-branch text-[7px]"></i> Revised
                                        </span>
                                    </div>
                                    <div class="text-xs font-bold text-slate-900 truncate">{{ order.customer_name || 'N/A' }}</div>
                                </div>
                            </div>
                            <div class="flex items-center gap-1 shrink-0"></div>
                        </div>

                        <!-- Card Body Details -->
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                            <div class="flex items-center gap-1.5">
                                <StatusBadge :status="order.shipping_priority" variant="priority" size="xs" />
                                <span
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold font-mono border"
                                    :style="{
                                        backgroundColor: (order.stage_color || '#0d9488') + '18',
                                        borderColor: (order.stage_color || '#0d9488') + '45',
                                        color: order.stage_color || '#0f172a'
                                    }"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :style="{ backgroundColor: order.stage_color || '#0d9488' }"></span>
                                    {{ order.stage_name || 'Unassigned' }}
                                </span>
                            </div>
                            <div class="font-mono font-bold text-emerald-600">
                                {{ formatCurrency(order.total_amount) }}
                                <span class="text-[10px] text-slate-400 font-normal">({{ order.items_count || 0 }} items)</span>
                            </div>
                        </div>
                        <div class="flex items-center justify-between text-[10.5px] text-slate-500 font-mono">
                            <span>Ordered: {{ formatDate(order.order_date) }}</span>
                            <span :class="isOverdue(order) ? 'text-rose-600 font-bold' : ''">Due: {{ formatDate(order.due_date) }}</span>
                        </div>
                    </div>

                    <div v-if="!orders.data.length" class="py-10 px-4">
                        <EmptyState
                            title="No Orders Match Your Criteria"
                            description="You can ingest purchase orders from spreadsheets (.xlsx, .xls, .xlsm, .csv) or generate a sample industrial order."
                            icon="fa-solid fa-file-excel"
                            actionText="Import Spreadsheets Now"
                            actionIcon="fa-solid fa-cloud-arrow-up"
                            @action="showUploadModal = true"
                        />
                    </div>
                </div>

                <!-- Pagination Footer -->
                <div v-if="orders.data.length" class="px-6 py-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600 font-mono">
                    <div>
                        Showing <span class="text-slate-900 font-bold">{{ orders.from || 0 }}</span> to <span class="text-slate-900 font-bold">{{ orders.to || 0 }}</span> of <span class="text-slate-900 font-bold">{{ orders.total }}</span> orders
                    </div>

                    <div class="flex items-center gap-1.5">
                        <Link
                            v-if="orders.prev_page_url"
                            :href="orders.prev_page_url"
                            class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 transition-colors shadow-xs"
                        >
                            &larr; Previous
                        </Link>
                        <span v-else class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-400 cursor-not-allowed">
                            &larr; Previous
                        </span>

                        <span class="px-2 text-slate-500">
                            Page {{ orders.current_page }} of {{ orders.last_page }}
                        </span>

                        <Link
                            v-if="orders.next_page_url"
                            :href="orders.next_page_url"
                            class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 transition-colors shadow-xs"
                        >
                            Next &rarr;
                        </Link>
                        <span v-else class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-400 cursor-not-allowed">
                            Next &rarr;
                        </span>
                    </div>
                </div>
            </Card>
        </div>

        <!-- Ingestion Upload Modal -->
        <UploadOrdersModal
            :show="showUploadModal"
            @close="showUploadModal = false"
        />

        <!-- Unified Order Workstation / Assignments Modal (embedded Items & Specs view) -->
        <OrderWorkstationModal
            :show="showDetailsModal"
            :order-number="selectedOrderNumber"
            initial-tab="items"
            @close="showDetailsModal = false"
            @updated="handleStageUpdated"
        />
    </AuthenticatedLayout>
</template>
