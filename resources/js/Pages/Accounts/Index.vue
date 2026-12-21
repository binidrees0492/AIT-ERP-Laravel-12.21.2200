<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    orders: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    can_manage: { type: Boolean, default: false },
});

const toast = useToast();

const searchQuery = ref(props.filters.search || '');
const selectedStatus = ref(props.filters.status || 'all');
const isProcessing = ref(false);

// Modals
const showReconcileModal = ref(false);
const showDisputeModal = ref(false);
const showInvoiceModal = ref(false);
const showEditModal = ref(false);
const selectedOrder = ref(null);

// Form models
const reconcileForm = ref({ amount: 0 });
const disputeForm = ref({ reason: '' });
const invoiceForm = ref({ invoice_number: '', amount: 0, due_date: '' });
const editForm = ref({
    materialized_amount: 0,
    payment_received: 0,
    reconciliation_status: 'pending',
    dispute_reason: '',
    reconciliation_notes: '',
});

const formatCurrency = (val) => {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(val || 0);
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    } catch {
        return dateStr;
    }
};

const applyFilters = () => {
    router.get(route('accounts.index'), {
        search: searchQuery.value,
        status: selectedStatus.value,
        page: 1,
    }, { preserveState: true, replace: true });
};

const changePage = (p) => {
    router.get(route('accounts.index'), {
        search: searchQuery.value,
        status: selectedStatus.value,
        page: p,
    }, { preserveState: true, replace: true });
};

// Modal Openers
const openReconcile = (order) => {
    selectedOrder.value = order;
    reconcileForm.value.amount = order.total_order_value || order.materialized_amount || 0;
    showReconcileModal.value = true;
};

const openDispute = (order) => {
    selectedOrder.value = order;
    disputeForm.value.reason = order.dispute_reason || '';
    showDisputeModal.value = true;
};

const openInvoice = (order) => {
    selectedOrder.value = order;
    invoiceForm.value = {
        invoice_number: order.invoice_number || `INV-${order.order_number}`,
        amount: order.total_order_value || 0,
        due_date: order.due_date ? order.due_date.substring(0, 10) : '',
    };
    showInvoiceModal.value = true;
};

const openEdit = (order) => {
    selectedOrder.value = order;
    editForm.value = {
        materialized_amount: order.materialized_amount || 0,
        payment_received: order.payment_received || 0,
        reconciliation_status: order.reconciliation_status || 'pending',
        dispute_reason: order.dispute_reason || '',
        reconciliation_notes: order.reconciliation_notes || '',
    };
    showEditModal.value = true;
};

// Submissions
const submitReconcile = async () => {
    if (!selectedOrder.value) return;
    isProcessing.value = true;
    try {
        const res = await axios.post('/api/accounts/reconcile', {
            order_number: selectedOrder.value.order_number,
            amount: reconcileForm.value.amount,
        });
        toast.success(res.data.message || 'Order reconciled successfully.');
        showReconcileModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to reconcile order.');
    } finally {
        isProcessing.value = false;
    }
};

const submitDispute = async () => {
    if (!selectedOrder.value) return;
    if (!disputeForm.value.reason.trim()) {
        toast.error('Please enter a dispute reason.');
        return;
    }
    isProcessing.value = true;
    try {
        const res = await axios.post('/api/accounts/dispute', {
            order_number: selectedOrder.value.order_number,
            reason: disputeForm.value.reason,
        });
        toast.success(res.data.message || 'Dispute saved.');
        showDisputeModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to record dispute.');
    } finally {
        isProcessing.value = false;
    }
};

const submitInvoice = async () => {
    if (!selectedOrder.value) return;
    if (!invoiceForm.value.invoice_number.trim()) {
        toast.error('Invoice number is required.');
        return;
    }
    isProcessing.value = true;
    try {
        const res = await axios.post('/api/accounts/invoice', {
            order_number: selectedOrder.value.order_number,
            invoice_number: invoiceForm.value.invoice_number,
            amount: invoiceForm.value.amount,
            due_date: invoiceForm.value.due_date || null,
        });
        toast.success(res.data.message || 'Invoice linked successfully.');
        showInvoiceModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to save invoice.');
    } finally {
        isProcessing.value = false;
    }
};

const submitEdit = async () => {
    if (!selectedOrder.value) return;
    isProcessing.value = true;
    try {
        const res = await axios.post('/api/accounts/update', {
            order_number: selectedOrder.value.order_number,
            ...editForm.value,
        });
        toast.success(res.data.message || 'Ledger updated successfully.');
        showEditModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to update ledger.');
    } finally {
        isProcessing.value = false;
    }
};

const getStatusBadge = (st) => {
    switch (st) {
        case 'reconciled':
            return { label: 'Reconciled', class: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
        case 'dispute':
        case 'conflict':
            return { label: 'Dispute / Conflict', class: 'bg-rose-50 text-rose-700 border-rose-200' };
        case 'invoice_submitted':
            return { label: 'Invoiced', class: 'bg-sky-50 text-sky-700 border-sky-200' };
        default:
            return { label: 'Pending', class: 'bg-amber-50 text-amber-700 border-amber-200' };
    }
};
</script>

<template>
    <Head title="Financial Ledger & Reconciliation" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-lg font-bold text-slate-900 tracking-tight flex items-center gap-2">
                        <i class="fa-solid fa-scale-balanced text-teal-600"></i>
                        <span>Financial Ledger & Reconciliation</span>
                    </h1>
                    <p class="text-[11px] text-slate-500">Order payment settlements, revenue materialization, invoice audits & dispute resolution</p>
                </div>
            </div>
        </template>

        <div class="space-y-3 max-w-[1600px] mx-auto pb-8">
            <!-- Dense Standard KPI Tiles (Minimal padding, Colorful borders from database palette) -->
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-teal-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Orders</span>
                    <span class="text-base font-extrabold text-slate-900 font-mono">{{ stats.total_orders || 0 }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-indigo-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Value</span>
                    <span class="text-base font-extrabold text-indigo-700 font-mono">{{ formatCurrency(stats.total_value) }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-emerald-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Received</span>
                    <span class="text-base font-extrabold text-emerald-700 font-mono">{{ formatCurrency(stats.total_received) }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-rose-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Outstanding</span>
                    <span class="text-base font-extrabold text-rose-700 font-mono">{{ formatCurrency(stats.total_outstanding) }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-emerald-600 border border-slate-200 shadow-xs flex flex-col justify-between cursor-pointer hover:bg-slate-50" @click="selectedStatus = 'reconciled'; applyFilters();">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Reconciled</span>
                    <span class="text-base font-extrabold text-emerald-800 font-mono">{{ stats.reconciled_count || 0 }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-amber-500 border border-slate-200 shadow-xs flex flex-col justify-between cursor-pointer hover:bg-slate-50" @click="selectedStatus = 'pending'; applyFilters();">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pending</span>
                    <span class="text-base font-extrabold text-amber-700 font-mono">{{ stats.pending_count || 0 }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-red-600 border border-slate-200 shadow-xs flex flex-col justify-between cursor-pointer hover:bg-slate-50" @click="selectedStatus = 'dispute'; applyFilters();">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Disputes</span>
                    <span class="text-base font-extrabold text-red-700 font-mono">{{ stats.dispute_count || 0 }}</span>
                </div>
            </div>

            <!-- Compact Filter Bar -->
            <div class="p-2 bg-white rounded-lg border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 flex-1 min-w-[280px]">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search Order #, Customer, Carrier, Tracking, or Invoice..."
                            class="w-full pl-8 pr-3 py-1 text-xs rounded-md border border-slate-300 focus:border-teal-500 focus:ring-1 focus:ring-teal-500"
                            @keyup.enter="applyFilters"
                        />
                    </div>
                    <button
                        @click="applyFilters"
                        class="px-2.5 py-1 bg-teal-600 hover:bg-teal-700 text-white rounded font-medium text-xs flex items-center gap-1 shadow-xs"
                    >
                        Filter
                    </button>
                </div>

                <!-- Status Filter Pills -->
                <div class="flex items-center gap-1 overflow-x-auto text-xs">
                    <button
                        v-for="st in [
                            { key: 'all', label: 'All Orders' },
                            { key: 'pending', label: 'Pending' },
                            { key: 'invoice_submitted', label: 'Invoiced' },
                            { key: 'reconciled', label: 'Reconciled' },
                            { key: 'dispute', label: 'Disputes' },
                        ]"
                        :key="st.key"
                        @click="selectedStatus = st.key; applyFilters();"
                        class="px-2 py-0.5 rounded-full font-medium transition text-[11px]"
                        :class="selectedStatus === st.key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    >
                        {{ st.label }}
                    </button>
                </div>
            </div>

            <!-- Orders Ledger Table -->
            <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-100/80 border-b border-slate-200 text-slate-600 font-semibold uppercase text-[10.5px] tracking-wider font-mono">
                                <th class="py-3 px-3.5">Order #</th>
                                <th class="py-3 px-3.5">Customer & Logistics</th>
                                <th class="py-3 px-3">Order Date</th>
                                <th class="py-3 px-3 text-right">Order Value</th>
                                <th class="py-3 px-3 text-right">Received</th>
                                <th class="py-3 px-3 text-right">Outstanding</th>
                                <th class="py-3 px-3 text-center">Status</th>
                                <th class="py-3 px-3">Invoice / Ref</th>
                                <th class="py-3 px-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 font-sans">
                            <tr
                                v-for="ord in orders"
                                :key="ord.order_number"
                                class="odd:bg-white even:bg-slate-50/75 hover:bg-teal-50/40 transition-colors"
                            >
                                <td class="py-2.5 px-3.5 font-mono font-bold text-teal-700">
                                    {{ ord.order_number }}
                                    <div v-if="ord.stage_name" class="inline-flex items-center gap-1 text-[10px] text-slate-500 font-sans block">
                                        <span class="w-1.5 h-1.5 rounded-full" :style="{ backgroundColor: ord.stage_color || '#94a3b8' }"></span>
                                        <span>{{ ord.stage_name }}</span>
                                    </div>
                                </td>

                                <td class="py-1.5 px-3">
                                    <div class="font-medium text-slate-900 truncate max-w-[180px]">{{ ord.customer_name || 'N/A' }}</div>
                                    <div v-if="ord.carrier || ord.tracking_number" class="text-[10px] text-slate-500 font-mono truncate max-w-[180px]">
                                        {{ ord.carrier }} {{ ord.tracking_number ? '• ' + ord.tracking_number : '' }}
                                    </div>
                                </td>

                                <td class="py-1.5 px-2 text-slate-600 font-mono text-[11px] whitespace-nowrap">
                                    {{ formatDate(ord.order_date) }}
                                </td>

                                <td class="py-1.5 px-2 text-right font-mono font-semibold text-slate-900 whitespace-nowrap">
                                    {{ formatCurrency(ord.total_order_value) }}
                                </td>

                                <td class="py-1.5 px-2 text-right font-mono font-semibold text-emerald-700 whitespace-nowrap">
                                    {{ formatCurrency(ord.payment_received) }}
                                </td>

                                <td class="py-1.5 px-2 text-right font-mono font-bold whitespace-nowrap" :class="ord.outstanding_amount > 0 ? 'text-rose-600' : 'text-slate-400'">
                                    {{ formatCurrency(ord.outstanding_amount) }}
                                </td>

                                <td class="py-1.5 px-2 text-center whitespace-nowrap">
                                    <span
                                        class="inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                        :class="getStatusBadge(ord.reconciliation_status).class"
                                    >
                                        {{ getStatusBadge(ord.reconciliation_status).label }}
                                    </span>
                                    <div v-if="ord.dispute_reason" class="text-[9px] text-rose-600 truncate max-w-[120px] font-medium" :title="ord.dispute_reason">
                                        ⚠ {{ ord.dispute_reason }}
                                    </div>
                                </td>

                                <td class="py-1.5 px-2 font-mono text-[11px] whitespace-nowrap">
                                    <span v-if="ord.invoice_number" class="text-sky-700 font-semibold">{{ ord.invoice_number }}</span>
                                    <span v-else class="text-slate-400 italic text-[10px]">Uninvoiced</span>
                                </td>

                                <td class="py-1.5 px-3 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1">
                                        <button
                                            v-if="ord.reconciliation_status !== 'reconciled'"
                                            @click="openReconcile(ord)"
                                            class="px-2 py-0.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[11px] font-medium shadow-2xs"
                                            title="Quick Reconcile Settlement"
                                        >
                                            <i class="fa-solid fa-check mr-0.5"></i> Settle
                                        </button>
                                        <button
                                            @click="openInvoice(ord)"
                                            class="px-2 py-0.5 bg-sky-600 hover:bg-sky-700 text-white rounded text-[11px] font-medium shadow-2xs"
                                            title="Link / Generate Invoice"
                                        >
                                            <i class="fa-solid fa-file-invoice mr-0.5"></i> Inv
                                        </button>
                                        <button
                                            @click="openDispute(ord)"
                                            class="px-2 py-0.5 bg-rose-600 hover:bg-rose-700 text-white rounded text-[11px] font-medium shadow-2xs"
                                            title="Dispute / Conflict"
                                        >
                                            <i class="fa-solid fa-triangle-exclamation"></i>
                                        </button>
                                        <button
                                            @click="openEdit(ord)"
                                            class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-[11px] font-medium"
                                            title="Edit Full Ledger Entry"
                                        >
                                            <i class="fa-solid fa-sliders"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!orders.length">
                                <td colspan="9" class="py-8 text-center text-slate-400">
                                    <i class="fa-solid fa-inbox text-2xl mb-1 block"></i>
                                    No financial ledger records found matching current criteria.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Dense Pagination Footer -->
                <div v-if="pagination.total_pages > 1" class="px-3 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 font-mono">
                    <span>Page {{ pagination.page }} of {{ pagination.total_pages }} ({{ pagination.total }} records)</span>
                    <div class="flex items-center gap-1">
                        <button
                            :disabled="pagination.page <= 1"
                            @click="changePage(pagination.page - 1)"
                            class="px-2 py-1 rounded border border-slate-300 bg-white disabled:opacity-40"
                        >
                            Prev
                        </button>
                        <button
                            :disabled="pagination.page >= pagination.total_pages"
                            @click="changePage(pagination.page + 1)"
                            class="px-2 py-1 rounded border border-slate-300 bg-white disabled:opacity-40"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 1. Quick Reconcile Modal -->
        <Modal :show="showReconcileModal" @close="showReconcileModal = false" maxWidth="md">
            <div class="p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-circle-check text-emerald-600"></i>
                        Confirm Order Reconciliation
                    </h3>
                    <button @click="showReconcileModal = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div v-if="selectedOrder" class="text-xs space-y-2 text-slate-700">
                    <p>Reconciling settlement for Order <strong class="font-mono text-teal-700">#{{ selectedOrder.order_number }}</strong>.</p>
                    <div class="bg-slate-50 p-2.5 rounded border border-slate-200 space-y-1 font-mono text-[11px]">
                        <div class="flex justify-between"><span>Customer:</span><span class="font-sans font-medium">{{ selectedOrder.customer_name }}</span></div>
                        <div class="flex justify-between"><span>Total Order Value:</span><span class="font-bold text-slate-900">{{ formatCurrency(selectedOrder.total_order_value) }}</span></div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Payment Received Settlement ($)</label>
                        <TextInput v-model="reconcileForm.amount" type="number" step="0.01" class="w-full text-xs" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showReconcileModal = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <PrimaryButton @click="submitReconcile" :disabled="isProcessing">Confirm Settlement</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- 2. Dispute Modal -->
        <Modal :show="showDisputeModal" @close="showDisputeModal = false" maxWidth="md">
            <div class="p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2 text-rose-600">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        Flag Financial Dispute / Conflict
                    </h3>
                    <button @click="showDisputeModal = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div v-if="selectedOrder" class="text-xs space-y-2 text-slate-700">
                    <p>Mark Order <strong class="font-mono text-teal-700">#{{ selectedOrder.order_number }}</strong> in reconciliation conflict.</p>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Dispute Reason & Investigation Notes</label>
                        <textarea
                            v-model="disputeForm.reason"
                            rows="3"
                            placeholder="Detail cost mismatch, short payment, damaged return or carrier discrepancy..."
                            class="w-full rounded border border-slate-300 p-2 text-xs focus:ring-1 focus:ring-rose-500"
                        ></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showDisputeModal = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <button
                        @click="submitDispute"
                        :disabled="isProcessing"
                        class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-medium rounded text-xs shadow-xs"
                    >
                        Save Dispute
                    </button>
                </div>
            </div>
        </Modal>

        <!-- 3. Invoice Modal -->
        <Modal :show="showInvoiceModal" @close="showInvoiceModal = false" maxWidth="md">
            <div class="p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-file-invoice text-sky-600"></i>
                        Link Customer Invoice
                    </h3>
                    <button @click="showInvoiceModal = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="space-y-2 text-xs">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Invoice Number</label>
                        <TextInput v-model="invoiceForm.invoice_number" class="w-full text-xs font-mono" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Invoice Total Amount ($)</label>
                        <TextInput v-model="invoiceForm.amount" type="number" step="0.01" class="w-full text-xs font-mono" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Payment Due Date</label>
                        <TextInput v-model="invoiceForm.due_date" type="date" class="w-full text-xs" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showInvoiceModal = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <PrimaryButton @click="submitInvoice" :disabled="isProcessing">Save Invoice</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- 4. Full Edit Ledger Modal -->
        <Modal :show="showEditModal" @close="showEditModal = false" maxWidth="lg">
            <div class="p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-sliders text-teal-600"></i>
                        Edit Order Ledger Parameters
                    </h3>
                    <button @click="showEditModal = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Materialized Revenue ($)</label>
                        <TextInput v-model="editForm.materialized_amount" type="number" step="0.01" class="w-full text-xs font-mono" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Payment Received ($)</label>
                        <TextInput v-model="editForm.payment_received" type="number" step="0.01" class="w-full text-xs font-mono" />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Reconciliation Status</label>
                        <select v-model="editForm.reconciliation_status" class="w-full rounded border border-slate-300 text-xs py-1.5">
                            <option value="pending">Pending Settlement</option>
                            <option value="invoice_submitted">Invoice Submitted</option>
                            <option value="reconciled">Reconciled & Closed</option>
                            <option value="dispute">Dispute Raised</option>
                            <option value="conflict">Conflict Under Review</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Dispute Reason (if applicable)</label>
                        <TextInput v-model="editForm.dispute_reason" class="w-full text-xs" />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Reconciliation Audit Notes</label>
                        <textarea v-model="editForm.reconciliation_notes" rows="2" class="w-full rounded border border-slate-300 p-2 text-xs"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showEditModal = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <PrimaryButton @click="submitEdit" :disabled="isProcessing">Save Changes</PrimaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
