<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import DataTable from '@/Components/DataTable.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    overview: {
        type: Object,
        default: () => ({}),
    },
    inventory: {
        type: Array,
        default: () => [],
    },
    requisitions: {
        type: Array,
        default: () => [],
    },
    purchase_orders: {
        type: Array,
        default: () => [],
    },
    transactions: {
        type: Array,
        default: () => [],
    },
    suppliers: {
        type: Array,
        default: () => [],
    },
    active_tab: {
        type: String,
        default: 'overview',
    },
    can_edit: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();
const normalizeTab = (t) => {
    if (t === 'pos') return 'orders';
    if (t === 'movements') return 'transactions';
    if (t === 'returns') return 'warehouse';
    return t || 'overview';
};
const currentTab = ref(normalizeTab(props.active_tab));

const warehouseColumns = [
    { key: 'name', label: 'Material / SKU', sortable: true },
    { key: 'type', label: 'Type', sortable: true },
    { key: 'location', label: 'Location', sortable: true },
    { key: 'balance', label: 'In Store', sortable: true, align: 'right' },
    { key: 'reorder_level', label: 'Safety Level', sortable: true, align: 'right' },
    { key: 'buying_cost', label: 'Unit Price', sortable: true, align: 'right' },
    { key: 'is_low', label: 'Status', sortable: true, align: 'center' },
];

const poColumns = [
    { key: 'po_number', label: 'PO #', sortable: true },
    { key: 'supplier_name', label: 'Supplier', sortable: true },
    { key: 'order_date', label: 'Order Date', sortable: true },
    { key: 'expected_delivery', label: 'Expected Delivery', sortable: true },
    { key: 'total_amount', label: 'PO Valuation', sortable: true, align: 'right' },
    { key: 'status', label: 'Status', sortable: true, align: 'center' },
];

const txColumns = [
    { key: 'date', label: 'Date / Time', sortable: true },
    { key: 'type', label: 'Type', sortable: true },
    { key: 'material_name', label: 'Material / SKU', sortable: true },
    { key: 'quantity', label: 'Quantity', sortable: true, align: 'right' },
    { key: 'notes', label: 'Reference / Reason', sortable: true },
    { key: 'created_by', label: 'Logged By', sortable: true },
];

const supplierColumns = [
    { key: 'name', label: 'Supplier Name', sortable: true },
    { key: 'contact_person', label: 'Contact', sortable: true },
    { key: 'phone', label: 'Phone', sortable: true },
    { key: 'email', label: 'Email', sortable: true },
    { key: 'city', label: 'City', sortable: true },
];

// Clickable KPI Tab Switchers
const handleKpiClick = (tabName) => {
    currentTab.value = tabName;
};

// Filtered Warehouse items
const filteredInventory = computed(() => {
    if (!searchInventory.value) return props.inventory;
    const q = searchInventory.value.toLowerCase();
    return props.inventory.filter(item => 
        (item.name && item.name.toLowerCase().includes(q)) ||
        (item.sku && item.sku.toLowerCase().includes(q)) ||
        (item.location && item.location.toLowerCase().includes(q))
    );
});

// Stock Adjustment Modal
const isAdjustModalOpen = ref(false);
const adjustForm = ref({
    material_id: '',
    material_name: '',
    quantity: 0,
    type: 'in', // 'in', 'out', 'adjustment'
    reason: '',
});
const isSubmittingAdjustment = ref(false);

const openAdjustModal = (item = null) => {
    if (item) {
        adjustForm.value.material_id = item.id;
        adjustForm.value.material_name = item.name;
    } else if (props.inventory.length > 0) {
        adjustForm.value.material_id = props.inventory[0].id;
        adjustForm.value.material_name = props.inventory[0].name;
    }
    adjustForm.value.quantity = 0;
    adjustForm.value.type = 'in';
    adjustForm.value.reason = 'Regular inventory cycle count adjustment';
    isAdjustModalOpen.value = true;
};

const submitStockAdjustment = async () => {
    if (!adjustForm.value.material_id || adjustForm.value.quantity <= 0) {
        toast.warning('Please specify a valid quantity greater than zero.');
        return;
    }

    isSubmittingAdjustment.value = true;
    try {
        const delta = adjustForm.value.type === 'out' ? -Math.abs(adjustForm.value.quantity) : Math.abs(adjustForm.value.quantity);
        const response = await axios.post(route('logistics.adjustStock'), {
            material_id: adjustForm.value.material_id,
            quantity: delta,
            type: adjustForm.value.type,
            reason: adjustForm.value.reason,
        });

        if (response.data.success) {
            toast.success(response.data.message);
            isAdjustModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to submit stock adjustment.');
    } finally {
        isSubmittingAdjustment.value = false;
    }
};

// Requisition Issue Action
const selectedRequisitionForIssue = ref(null);
const isConfirmIssueOpen = ref(false);
const isIssuing = ref(false);

const confirmIssueRequisition = (req) => {
    selectedRequisitionForIssue.value = req;
    isConfirmIssueOpen.value = true;
};

const executeIssueRequisition = async () => {
    if (!selectedRequisitionForIssue.value) return;

    isIssuing.value = true;
    try {
        const response = await axios.post(route('logistics.issueRequisition', selectedRequisitionForIssue.value.id));
        if (response.data.success) {
            toast.success(response.data.message);
            isConfirmIssueOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to issue requisition.');
    } finally {
        isIssuing.value = false;
    }
};

// Create PO Modal
const isCreatePoModalOpen = ref(false);
const poForm = ref({
    supplier_id: '',
    expected_date: '',
    notes: '',
    items: [{ material_id: '', qty: 1, cost: 0 }],
});
const isSubmittingPo = ref(false);

const openCreatePoModal = () => {
    poForm.value.supplier_id = props.suppliers.length > 0 ? props.suppliers[0].id : '';
    poForm.value.expected_date = '';
    poForm.value.notes = 'Bulk replenishment';
    poForm.value.items = [{ material_id: props.inventory[0]?.id || '', qty: 50, cost: props.inventory[0]?.buying_cost || 0 }];
    isCreatePoModalOpen.value = true;
};

const addPoItem = () => {
    poForm.value.items.push({ material_id: props.inventory[0]?.id || '', qty: 10, cost: 0 });
};

const removePoItem = (index) => {
    poForm.value.items.splice(index, 1);
};

const onPoMaterialSelect = (poItem, matId) => {
    const mat = props.inventory.find(m => m.id == matId);
    if (mat) {
        poItem.cost = mat.buying_cost || 0;
    }
};

const submitCreatePo = async () => {
    if (!poForm.value.supplier_id) {
        toast.warning('Please select a supplier.');
        return;
    }

    isSubmittingPo.value = true;
    try {
        const response = await axios.post(route('logistics.createPo'), poForm.value);
        if (response.data.success) {
            toast.success(response.data.message);
            isCreatePoModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to create Purchase Order.');
    } finally {
        isSubmittingPo.value = false;
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Logistics & Store 2.0" />

        <div class="space-y-3 max-w-[1600px] mx-auto pb-10">
            <!-- Compact Header Banner -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-cyan-50 border border-cyan-200 text-cyan-600 flex items-center justify-center text-base shadow-2xs shrink-0">
                        <i class="fa-solid fa-truck-fast"></i>
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight leading-none">
                            Logistics &amp; Store 2.0 Command Center
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Warehouse inventory control, material requisition approvals, procurement purchase orders, and stock movements.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        @click="openAdjustModal()"
                        class="px-2.5 py-1 text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition flex items-center gap-1.5 shadow-2xs font-mono"
                    >
                        <i class="fa-solid fa-sliders text-[10px]"></i>
                        <span>Adjust Stock</span>
                    </button>
                    <button 
                        @click="openCreatePoModal()"
                        class="px-3 py-1 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition flex items-center gap-1.5 shadow-2xs font-mono"
                    >
                        <i class="fa-solid fa-file-invoice text-[10px]"></i>
                        <span>Create PO</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <!-- Warehouse Valuation -->
                <div
                    @click="handleKpiClick('overview')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-slate-50/50 transition cursor-pointer group"
                    :class="currentTab === 'overview' ? 'ring-2 ring-cyan-500/30 border-l-cyan-600 bg-cyan-50/10' : 'border-l-cyan-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Warehouse Valuation</span>
                        <div class="w-6 h-6 rounded bg-cyan-50 text-cyan-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-coins"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-cyan-800 font-mono tracking-tight">PKR {{ (overview.valuation?.total_valuation ? overview.valuation.total_valuation.toLocaleString() : '0') }}</span>
                        <span class="text-[10px] text-cyan-600 font-medium group-hover:underline">Active Balance &rarr;</span>
                    </div>
                </div>

                <!-- Low Stock Alerts -->
                <div
                    @click="handleKpiClick('warehouse')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-rose-50/20 transition cursor-pointer group"
                    :class="currentTab === 'warehouse' ? 'ring-2 ring-rose-500/30 border-l-rose-600 bg-rose-50/10' : 'border-l-rose-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Low Stock Alerts</span>
                        <div class="w-6 h-6 rounded bg-rose-50 text-rose-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-rose-700 font-mono tracking-tight">{{ overview.valuation?.low_stock_count || 0 }}</span>
                        <span class="text-[10px] text-rose-600 font-medium group-hover:underline">Critical &rarr;</span>
                    </div>
                </div>

                <!-- Pending Requisitions -->
                <div
                    @click="handleKpiClick('requisitions')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-amber-50/20 transition cursor-pointer group"
                    :class="currentTab === 'requisitions' ? 'ring-2 ring-amber-500/30 border-l-amber-500 bg-amber-50/10' : 'border-l-amber-500'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pending Requisitions</span>
                        <div class="w-6 h-6 rounded bg-amber-50 text-amber-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-dolly"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-amber-700 font-mono tracking-tight">{{ overview.pending_requisitions_count || 0 }}</span>
                        <span class="text-[10px] text-amber-600 font-medium group-hover:underline">Needs Approval &rarr;</span>
                    </div>
                </div>

                <!-- Active Purchase Orders -->
                <div
                    @click="handleKpiClick('orders')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-emerald-50/20 transition cursor-pointer group"
                    :class="currentTab === 'orders' ? 'ring-2 ring-emerald-500/30 border-l-emerald-600 bg-emerald-50/10' : 'border-l-emerald-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Active Purchase Orders</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-emerald-700 font-mono tracking-tight">{{ overview.active_pos_count || 0 }}</span>
                        <span class="text-[10px] text-emerald-600 font-medium group-hover:underline">Procurement &rarr;</span>
                    </div>
                </div>
            </div>

            <!-- Comfortable Navigation Sub-Tabs -->
            <div class="flex items-center gap-2 border-b border-slate-200 pb-2 overflow-x-auto">
                <button
                    v-for="tab in [
                        { key: 'overview', label: 'Command Overview', icon: 'fa-solid fa-chart-pie' },
                        { key: 'warehouse', label: 'Warehouse Catalog', icon: 'fa-solid fa-warehouse' },
                        { key: 'requisitions', label: 'Store Requisitions', icon: 'fa-solid fa-share-from-square' },
                        { key: 'orders', label: 'Procurement (POs)', icon: 'fa-solid fa-file-invoice-dollar' },
                        { key: 'transactions', label: 'Ledger Audit', icon: 'fa-solid fa-timeline' },
                        { key: 'suppliers', label: 'Vendors', icon: 'fa-solid fa-address-book' },
                    ]"
                    :key="tab.key"
                    @click="currentTab = tab.key"
                    :class="[
                        currentTab === tab.key 
                            ? 'bg-slate-900 text-white shadow-xs' 
                            : 'bg-white text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                    ]"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shrink-0 border border-slate-200/80 font-mono cursor-pointer"
                >
                    <i :class="tab.icon" class="text-[11px]"></i>
                    <span>{{ tab.label }}</span>
                </button>
            </div>

            <!-- TAB 1: Command Overview -->
            <div v-if="currentTab === 'overview'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Valuation Breakdown -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono flex items-center gap-2">
                        <i class="fa-solid fa-vault text-cyan-600"></i>
                        <span>Stock Valuation Split</span>
                    </h3>
                    <div class="space-y-3 font-mono text-xs">
                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                            <span class="text-slate-500 font-semibold">Raw Materials</span>
                            <span class="font-bold text-slate-900">PKR {{ (overview.valuation?.raw_mat_val || 0).toLocaleString() }}</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                            <span class="text-slate-500 font-semibold">Accessories &amp; Hardware</span>
                            <span class="font-bold text-slate-900">PKR {{ (overview.valuation?.acc_val || 0).toLocaleString() }}</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                            <span class="text-slate-500 font-semibold">Reusable Stock Balance</span>
                            <span class="font-bold text-emerald-700">PKR {{ (overview.valuation?.reusable_val || 0).toLocaleString() }}</span>
                        </div>
                        <div class="flex items-center justify-between p-3 bg-indigo-50 border border-indigo-100 rounded-xl text-indigo-900">
                            <span class="font-bold">Total Physical Units</span>
                            <span class="font-black">{{ (overview.valuation?.total_units || 0).toLocaleString() }} Units</span>
                        </div>
                    </div>
                </div>

                <!-- Recent Stock Movements -->
                <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono flex items-center gap-2">
                            <i class="fa-solid fa-timeline text-indigo-600"></i>
                            <span>Recent Store Movements</span>
                        </h3>
                        <button @click="currentTab = 'transactions'" class="text-xs text-indigo-600 font-bold hover:underline font-mono">
                            View All
                        </button>
                    </div>

                    <div class="divide-y divide-slate-100 font-mono text-xs">
                        <div 
                            v-for="tx in transactions.slice(0, 5)" 
                            :key="tx.id"
                            class="py-2.5 flex items-center justify-between gap-3"
                        >
                            <div class="flex items-center gap-2.5">
                                <span 
                                    :class="tx.type === 'in' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                                    class="w-6 h-6 rounded-lg font-bold text-[10px] flex items-center justify-center uppercase"
                                >
                                    {{ tx.type }}
                                </span>
                                <div>
                                    <div class="font-bold text-slate-800">{{ tx.material_name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ tx.notes || tx.reference_doc }}</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-black text-slate-900">{{ tx.quantity }} {{ tx.uom }}</div>
                                <div class="text-[10px] text-slate-400">{{ tx.date }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Warehouse Inventory Catalog (DataTable) -->
            <div v-if="currentTab === 'warehouse'">
                <DataTable
                    :rows="inventory"
                    :columns="warehouseColumns"
                    row-key="id"
                    search-placeholder="Filter by material name, SKU, or rack..."
                    empty-text="No materials found in warehouse."
                >
                    <template #cell-name="{ row }">
                        <div class="font-bold text-slate-900 leading-tight">{{ row.name }}</div>
                        <div class="text-[10px] text-slate-400 font-mono">SKU: {{ row.sku }}</div>
                    </template>
                    <template #cell-type="{ row }">
                        <span class="capitalize text-slate-600">{{ (row.type || '').replace('_', ' ') }}</span>
                    </template>
                    <template #cell-balance="{ row }">
                        <span class="font-mono font-black" :class="row.is_low ? 'text-rose-600' : 'text-slate-900'">
                            {{ row.balance }} {{ row.uom }}
                        </span>
                    </template>
                    <template #cell-reorder_level="{ row }">
                        <span class="font-mono text-slate-500">{{ row.reorder_level }} {{ row.uom }}</span>
                    </template>
                    <template #cell-buying_cost="{ row }">
                        <span class="font-mono font-bold text-slate-800">PKR {{ Number(row.buying_cost || 0).toLocaleString() }}</span>
                    </template>
                    <template #cell-is_low="{ row }">
                        <span
                            v-if="row.is_low"
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                        >
                            Low Stock
                        </span>
                        <span
                            v-else
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                        >
                            Sufficient
                        </span>
                    </template>
                    <template #actions="{ row }">
                        <button
                            @click="openAdjustModal(row)"
                            class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] rounded-lg transition shadow-2xs cursor-pointer"
                        >
                            Adjust
                        </button>
                    </template>
                </DataTable>
            </div>

            <!-- TAB 3: Store Requisitions & Issue -->
            <div v-if="currentTab === 'requisitions'" class="space-y-4">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider font-mono">
                            Material Issue Requests from Production
                        </h3>
                        <span class="text-xs text-slate-400 font-mono">{{ requisitions.length }} Requisitions</span>
                    </div>

                    <div class="divide-y divide-slate-100 font-mono text-xs">
                        <div v-if="requisitions.length === 0" class="p-12 text-center text-slate-400">
                            No active store requisitions currently pending.
                        </div>
                        <div 
                            v-for="req in requisitions" 
                            :key="req.id"
                            class="p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-slate-50 transition"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <span class="font-black text-indigo-600 text-sm">{{ req.request_no }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-slate-100 text-slate-700">
                                        Order: {{ req.order_number }}
                                    </span>
                                    <StatusBadge :status="req.status" />
                                </div>
                                <div class="text-slate-500 text-xs">
                                    Requested by: <strong class="text-slate-800">{{ req.requested_by_name }}</strong> ({{ req.department }})
                                </div>
                                <!-- Items List -->
                                <div class="flex flex-wrap gap-2 pt-1">
                                    <span 
                                        v-for="item in req.items" 
                                        :key="item.item_id"
                                        class="px-2 py-0.5 bg-slate-100 rounded text-[10px] text-slate-700 border border-slate-200"
                                    >
                                        {{ item.material_name }}: <strong>{{ item.qty_requested }} {{ item.uom }}</strong>
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <button 
                                    v-if="!['completed', 'issued', 'fulfilled', 'rejected'].includes((req.status || '').toLowerCase())"
                                    @click="confirmIssueRequisition(req)"
                                    class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-dolly text-xs"></i>
                                    <span>Issue to Floor</span>
                                </button>
                                <span v-else class="text-xs text-slate-400 font-bold uppercase flex items-center gap-1">
                                    <i class="fa-solid fa-circle-check text-emerald-500"></i>
                                    <span>{{ req.status }}</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 4: Procurement & Purchase Orders (DataTable) -->
            <div v-if="currentTab === 'orders'">
                <DataTable
                    :rows="purchase_orders"
                    :columns="poColumns"
                    row-key="id"
                    search-placeholder="Search POs by number, supplier, status..."
                    empty-text="No purchase orders found."
                >
                    <template #toolbar-right>
                        <button
                            @click="openCreatePoModal()"
                            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl transition flex items-center gap-1.5 cursor-pointer"
                        >
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>New PO</span>
                        </button>
                    </template>
                    <template #cell-po_number="{ row }">
                        <span class="font-mono font-bold text-indigo-600">{{ row.po_number }}</span>
                    </template>
                    <template #cell-supplier_name="{ row }">
                        <span class="font-bold text-slate-900">{{ row.supplier_name }}</span>
                    </template>
                    <template #cell-expected_delivery="{ row }">
                        <span class="text-slate-500">{{ row.expected_delivery || 'Flexible' }}</span>
                    </template>
                    <template #cell-total_amount="{ row }">
                        <span class="font-mono font-black text-slate-900">PKR {{ Number(row.total_amount || 0).toLocaleString() }}</span>
                    </template>
                    <template #cell-status="{ row }">
                        <StatusBadge :status="row.status" />
                    </template>
                </DataTable>
            </div>

            <!-- TAB 5: Stock Movements Audit (DataTable) -->
            <div v-if="currentTab === 'transactions'">
                <DataTable
                    :rows="transactions"
                    :columns="txColumns"
                    row-key="id"
                    search-placeholder="Search movements by material, reason, user..."
                    empty-text="No stock movement entries logged."
                >
                    <template #cell-type="{ row }">
                        <span
                            :class="row.type === 'in' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                            class="px-2 py-0.5 rounded text-[10px] font-bold uppercase border font-mono"
                        >
                            {{ row.type }}
                        </span>
                    </template>
                    <template #cell-material_name="{ row }">
                        <span class="font-bold text-slate-900">{{ row.material_name }}</span>
                    </template>
                    <template #cell-quantity="{ row }">
                        <span class="font-mono font-black text-slate-900">{{ row.quantity }} {{ row.uom }}</span>
                    </template>
                    <template #cell-notes="{ row }">
                        <span class="text-slate-600">{{ row.notes || row.reference_doc || '—' }}</span>
                    </template>
                </DataTable>
            </div>

            <!-- TAB 6: Vendors / Suppliers Directory (DataTable) -->
            <div v-if="currentTab === 'suppliers'">
                <DataTable
                    :rows="suppliers"
                    :columns="supplierColumns"
                    row-key="id"
                    search-placeholder="Search suppliers by name, contact, city..."
                    empty-text="No suppliers registered."
                >
                    <template #cell-name="{ row }">
                        <span class="font-bold text-slate-900">{{ row.name }}</span>
                    </template>
                </DataTable>
            </div>
        </div>

        <!-- Adjust Stock Modal -->
        <Modal :show="isAdjustModalOpen" @close="isAdjustModalOpen = false" max-width="md">
            <div class="p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <h3 class="text-base font-black text-slate-900 font-mono">Adjust Warehouse Stock</h3>
                    <button @click="isAdjustModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="space-y-4 font-mono text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Target Material:</label>
                        <select 
                            v-model="adjustForm.material_id"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                        >
                            <option v-for="m in inventory" :key="m.id" :value="m.id">
                                {{ m.name }} (Current: {{ m.balance }} {{ m.uom }})
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Movement Type:</label>
                            <select 
                                v-model="adjustForm.type"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                            >
                                <option value="in">+ Stock In (Add)</option>
                                <option value="out">- Stock Out (Deduct)</option>
                                <option value="adjustment">Cycle Adjustment</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Quantity:</label>
                            <input 
                                v-model.number="adjustForm.quantity"
                                type="number"
                                step="1"
                                min="0"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Reason / Reference:</label>
                        <input 
                            v-model="adjustForm.reason"
                            type="text"
                            placeholder="e.g., Physical cycle count variance"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <SecondaryButton @click="isAdjustModalOpen = false">Cancel</SecondaryButton>
                        <PrimaryButton @click="submitStockAdjustment" :disabled="isSubmittingAdjustment">
                            Confirm Adjustment
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Create PO Modal -->
        <Modal :show="isCreatePoModalOpen" @close="isCreatePoModalOpen = false" max-width="2xl">
            <div class="p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <h3 class="text-base font-black text-slate-900 font-mono">Create Purchase Order (PO)</h3>
                    <button @click="isCreatePoModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="space-y-4 font-mono text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Supplier:</label>
                            <select 
                                v-model="poForm.supplier_id"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                            >
                                <option v-for="s in suppliers" :key="s.id" :value="s.id">
                                    {{ s.name }} ({{ s.phone || 'No phone' }})
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Expected Delivery Date:</label>
                            <input 
                                v-model="poForm.expected_date"
                                type="date"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            />
                        </div>
                    </div>

                    <!-- Items selection -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold text-slate-600 uppercase">Procured Materials:</label>
                            <button @click="addPoItem" class="text-indigo-600 hover:text-indigo-800 font-bold flex items-center gap-1">
                                <i class="fa-solid fa-plus text-[10px]"></i> Add Item
                            </button>
                        </div>

                        <div v-for="(it, idx) in poForm.items" :key="idx" class="flex items-center gap-2">
                            <select 
                                v-model="it.material_id"
                                @change="onPoMaterialSelect(it, $event.target.value)"
                                class="flex-1 text-xs py-1.5 px-3 bg-slate-50 border border-slate-200 rounded-lg"
                            >
                                <option v-for="m in inventory" :key="m.id" :value="m.id">
                                    {{ m.name }} (SKU: {{ m.sku }})
                                </option>
                            </select>
                            <input 
                                v-model.number="it.qty"
                                type="number"
                                placeholder="Qty"
                                class="w-20 text-xs py-1.5 px-2 bg-slate-50 border border-slate-200 rounded-lg text-center"
                            />
                            <input 
                                v-model.number="it.cost"
                                type="number"
                                placeholder="Cost PKR"
                                class="w-24 text-xs py-1.5 px-2 bg-slate-50 border border-slate-200 rounded-lg text-right"
                            />
                            <button @click="removePoItem(idx)" class="text-slate-400 hover:text-rose-600 p-1">
                                <i class="fa-solid fa-trash text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Notes / Terms:</label>
                        <input 
                            v-model="poForm.notes"
                            type="text"
                            placeholder="Payment terms, delivery instructions..."
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <SecondaryButton @click="isCreatePoModalOpen = false">Cancel</SecondaryButton>
                        <PrimaryButton @click="submitCreatePo" :disabled="isSubmittingPo">
                            Issue Purchase Order
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Issue Requisition Confirmation Modal -->
        <ConfirmModal
            :show="isConfirmIssueOpen"
            title="Issue Materials to Production"
            :message="`Are you sure you want to approve and issue materials for ${selectedRequisitionForIssue?.request_no} (Order ${selectedRequisitionForIssue?.order_number})? This will deduct the required quantities from warehouse inventory.`"
            confirm-button-text="Yes, Issue Materials"
            type="info"
            @close="isConfirmIssueOpen = false"
            @confirm="executeIssueRequisition"
        />
    </AuthenticatedLayout>
</template>
