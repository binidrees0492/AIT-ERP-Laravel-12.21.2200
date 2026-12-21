<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    kpis: Object,
    requests: Object,
    catalog_items: Array,
    filters: Object,
});

const toast = useToast();

const statusFilter = ref(props.filters?.status || '');
const searchQuery = ref(props.filters?.search || '');

// New Requisition Drawer
const showNewDrawer = ref(false);
const newForm = ref({
    order_number: '',
    department: 'Production',
    priority: 'Standard',
    required_date: new Date(Date.now() + 86400000 * 2).toISOString().split('T')[0],
    notes: '',
    items: [
        { sku: '', item_name: '', qty_requested: 1, uom: 'ea', bin_location: 'A-01-01' },
    ],
});

// Reject modal
const showRejectModal = ref(false);
const rejectTargetId = ref(null);
const rejectReason = ref('');

function applyFilters() {
    router.get(route('requisition_lifecycle.index'), {
        status: statusFilter.value,
        search: searchQuery.value,
    }, { preserveState: true, replace: true });
}

function addItemRow() {
    newForm.value.items.push({ sku: '', item_name: '', qty_requested: 1, uom: 'ea', bin_location: 'A-01-01' });
}

function removeItemRow(index) {
    if (newForm.value.items.length > 1) {
        newForm.value.items.splice(index, 1);
    }
}

function onCatalogItemSelect(index, item) {
    newForm.value.items[index].sku = item.sku;
    newForm.value.items[index].item_name = item.material_label;
    newForm.value.items[index].uom = item.uom || 'ea';
    newForm.value.items[index].bin_location = item.warehouse_location || 'A-01-01';
}

async function submitNewRequisition() {
    if (!newForm.value.items.length || !newForm.value.items[0].item_name) {
        toast.error('Please add at least one valid item to requisition.');
        return;
    }

    try {
        const res = await axios.post(route('api.requisition_lifecycle.create'), newForm.value);
        if (res.data?.success) {
            toast.success(res.data.message);
            showNewDrawer.value = false;
            router.reload({ only: ['requests', 'kpis'] });
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Error submitting requisition.');
    }
}

async function authorizeRequisition(id, decision) {
    if (decision === 'reject') {
        rejectTargetId.value = id;
        rejectReason.value = '';
        showRejectModal.value = true;
        return;
    }

    try {
        const res = await axios.post(route('api.requisition_lifecycle.authorize', id), { decision: 'approve' });
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['requests', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to authorize request.');
    }
}

async function submitReject() {
    if (!rejectTargetId.value) return;
    try {
        const res = await axios.post(route('api.requisition_lifecycle.authorize', rejectTargetId.value), {
            decision: 'reject',
            reason: rejectReason.value,
        });
        if (res.data?.success) {
            toast.success(res.data.message);
            showRejectModal.value = false;
            router.reload({ only: ['requests', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to reject requisition.');
    }
}

async function startPicking(id) {
    try {
        const res = await axios.post(route('api.requisition_lifecycle.start_picking', id));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['requests', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to start picking.');
    }
}

async function checkPickItem(itemId) {
    try {
        const res = await axios.post(route('api.requisition_lifecycle.pick_item', itemId));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['requests'] });
        }
    } catch (e) {
        toast.error('Failed to check pick item.');
    }
}

async function completeFulfillment(id) {
    try {
        const res = await axios.post(route('api.requisition_lifecycle.complete_fulfillment', id));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['requests', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to fulfill requisition.');
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Requisition & Fulfillment Lifecycle" />

        <div class="space-y-6">
            
            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-indigo-700 via-indigo-600 to-sky-600 text-white flex items-center justify-center text-xl shadow-lg shadow-indigo-500/20">
                        <i class="fa-solid fa-dolly-flatbed"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Requisition & Fulfillment Lifecycle</h1>
                            <span class="px-2.5 py-0.5 rounded-full text-[10.5px] font-black uppercase bg-emerald-100 text-emerald-800 border border-emerald-200">
                                <i class="fa-solid fa-shield-alt text-emerald-600 mr-1"></i> 9-Step Machine
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 font-medium mt-0.5">
                            Seamless flow from requisition intent to authorization, bin-routed picklists, barcode verification, and inventory deduction.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Link :href="route('logistics.index')" class="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-xl shadow-xs transition flex items-center gap-2">
                        <i class="fa-solid fa-boxes-stacked text-indigo-600"></i>
                        <span>Logistics & Store 2.0</span>
                    </Link>
                    <button type="button" @click="showNewDrawer = true" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-sm transition flex items-center gap-2">
                        <i class="fa-solid fa-plus-circle"></i>
                        <span>New Requisition</span>
                    </button>
                </div>
            </div>

            <!-- 9-Step Lifecycle Visual Stepper -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs overflow-x-auto">
                <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
                    <i class="fa-solid fa-timeline text-indigo-600"></i>
                    <span>End-to-End Fulfillment Pipeline</span>
                </div>
                <div class="flex items-center justify-between min-w-[750px] gap-2">
                    <div class="flex items-center gap-2 flex-1 p-2 rounded-xl bg-indigo-50/60 border border-indigo-200">
                        <div class="w-6 h-6 rounded-full bg-indigo-600 text-white text-[10px] font-bold flex items-center justify-center">1</div>
                        <div class="text-[11px] font-bold text-indigo-900 leading-tight">Requisition Intent</div>
                    </div>
                    <i class="fa-solid fa-arrow-right text-slate-300 text-xs"></i>
                    <div class="flex items-center gap-2 flex-1 p-2 rounded-xl bg-blue-50/60 border border-blue-200">
                        <div class="w-6 h-6 rounded-full bg-blue-600 text-white text-[10px] font-bold flex items-center justify-center">2</div>
                        <div class="text-[11px] font-bold text-blue-900 leading-tight">Supervisor Authorization</div>
                    </div>
                    <i class="fa-solid fa-arrow-right text-slate-300 text-xs"></i>
                    <div class="flex items-center gap-2 flex-1 p-2 rounded-xl bg-sky-50/60 border border-sky-200">
                        <div class="w-6 h-6 rounded-full bg-sky-600 text-white text-[10px] font-bold flex items-center justify-center">3</div>
                        <div class="text-[11px] font-bold text-sky-900 leading-tight">Picklist Routing</div>
                    </div>
                    <i class="fa-solid fa-arrow-right text-slate-300 text-xs"></i>
                    <div class="flex items-center gap-2 flex-1 p-2 rounded-xl bg-amber-50/60 border border-amber-200">
                        <div class="w-6 h-6 rounded-full bg-amber-600 text-white text-[10px] font-bold flex items-center justify-center">4</div>
                        <div class="text-[11px] font-bold text-amber-900 leading-tight">Physical Pick Scan</div>
                    </div>
                    <i class="fa-solid fa-arrow-right text-slate-300 text-xs"></i>
                    <div class="flex items-center gap-2 flex-1 p-2 rounded-xl bg-emerald-50/60 border border-emerald-200">
                        <div class="w-6 h-6 rounded-full bg-emerald-600 text-white text-[10px] font-bold flex items-center justify-center">5</div>
                        <div class="text-[11px] font-bold text-emerald-900 leading-tight">Ledger Deduction</div>
                    </div>
                </div>
            </div>

            <!-- KPI Metric Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3.5">
                <div @click="statusFilter = ''; applyFilters()" :class="['bg-white p-4 rounded-2xl border shadow-xs transition cursor-pointer hover:border-indigo-400', !statusFilter ? 'border-indigo-500 ring-2 ring-indigo-500/10' : 'border-slate-200']">
                    <div class="text-xs font-bold text-slate-500 mb-1">Total Requisitions</div>
                    <div class="text-2xl font-black text-slate-900">{{ kpis?.total_requests || 0 }}</div>
                    <div class="text-[11px] text-slate-400 font-semibold mt-1">All logged workflows</div>
                </div>

                <div @click="statusFilter = 'PENDING_APPROVAL'; applyFilters()" :class="['bg-white p-4 rounded-2xl border shadow-xs transition cursor-pointer hover:border-amber-400', statusFilter === 'PENDING_APPROVAL' ? 'border-amber-500 ring-2 ring-amber-500/10' : 'border-slate-200']">
                    <div class="text-xs font-bold text-amber-700 mb-1">Awaiting Authorization</div>
                    <div class="text-2xl font-black text-amber-600">{{ kpis?.pending_approval || 0 }}</div>
                    <div class="text-[11px] text-amber-600 font-semibold mt-1">Supervisor review needed</div>
                </div>

                <div @click="statusFilter = 'PICKING'; applyFilters()" :class="['bg-white p-4 rounded-2xl border shadow-xs transition cursor-pointer hover:border-sky-400', statusFilter === 'PICKING' ? 'border-sky-500 ring-2 ring-sky-500/10' : 'border-slate-200']">
                    <div class="text-xs font-bold text-sky-700 mb-1">In Picking & Warehouse</div>
                    <div class="text-2xl font-black text-sky-600">{{ kpis?.in_picking || 0 }}</div>
                    <div class="text-[11px] text-sky-600 font-semibold mt-1">Active warehouse picklists</div>
                </div>

                <div @click="statusFilter = 'COMPLETED'; applyFilters()" :class="['bg-white p-4 rounded-2xl border shadow-xs transition cursor-pointer hover:border-emerald-400', statusFilter === 'COMPLETED' ? 'border-emerald-500 ring-2 ring-emerald-500/10' : 'border-slate-200']">
                    <div class="text-xs font-bold text-emerald-700 mb-1">Completed & Fulfilled</div>
                    <div class="text-2xl font-black text-emerald-600">{{ kpis?.completed || 0 }}</div>
                    <div class="text-[11px] text-emerald-600 font-semibold mt-1">Deducted from stock</div>
                </div>

                <div @click="statusFilter = 'REJECTED'; applyFilters()" :class="['bg-white p-4 rounded-2xl border shadow-xs transition cursor-pointer hover:border-rose-400', statusFilter === 'REJECTED' ? 'border-rose-500 ring-2 ring-rose-500/10' : 'border-slate-200']">
                    <div class="text-xs font-bold text-rose-700 mb-1">Rejected Requests</div>
                    <div class="text-2xl font-black text-rose-600">{{ kpis?.rejected || 0 }}</div>
                    <div class="text-[11px] text-rose-600 font-semibold mt-1">Declined by supervisor</div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 flex-1 w-full">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input type="text" v-model="searchQuery" placeholder="Search request #, order #, requester, department..."
                               @keydown.enter="applyFilters"
                               class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition" />
                    </div>
                    <select v-model="statusFilter" @change="applyFilters" class="py-2 px-3 text-xs font-semibold rounded-xl border border-slate-300 bg-white">
                        <option value="">All Statuses</option>
                        <option value="PENDING_APPROVAL">Pending Approval</option>
                        <option value="APPROVED">Approved / Picklist Ready</option>
                        <option value="PICKING">In Picking</option>
                        <option value="COMPLETED">Completed</option>
                        <option value="REJECTED">Rejected</option>
                    </select>
                    <button type="button" @click="applyFilters" class="px-4 py-2 bg-indigo-600 text-white rounded-xl text-xs font-bold shadow-xs">
                        Filter
                    </button>
                </div>
            </div>

            <!-- Requisitions List Card -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-100/70 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-600">
                                <th class="py-3 px-4">Request # & Priority</th>
                                <th class="py-3 px-4">Order # & Department</th>
                                <th class="py-3 px-4">Requester & Date</th>
                                <th class="py-3 px-4">Fulfillment Details</th>
                                <th class="py-3 px-4 text-center">Lifecycle Status</th>
                                <th class="py-3 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700">
                            <tr v-if="!requests?.data?.length">
                                <td colspan="6" class="text-center py-12 text-slate-400">No requisitions found</td>
                            </tr>
                            <template v-for="req in requests?.data" :key="req.pk_request_id">
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="py-3 px-4">
                                        <div class="font-mono font-bold text-xs text-indigo-700">{{ req.request_no }}</div>
                                        <span :class="[
                                            'inline-block mt-0.5 px-2 py-0.2 rounded text-[10px] font-black uppercase',
                                            req.priority === 'AOG Critical' ? 'bg-rose-100 text-rose-800 animate-pulse' : (req.priority === 'High' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700')
                                        ]">
                                            {{ req.priority }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-900">{{ req.fk_order_number ? '#' + req.fk_order_number : 'General Dept' }}</div>
                                        <div class="text-[11px] text-slate-400">{{ req.department }}</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-800">{{ req.requested_by_name || 'Staff' }}</div>
                                        <div class="text-[10.5px] text-slate-400">{{ req.required_date || req.created_at }}</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="text-slate-700 font-semibold">{{ req.items?.length || 0 }} item line(s)</div>
                                        <div v-if="req.assigned_storeman_name" class="text-[10.5px] text-sky-600 font-medium">Storeman: {{ req.assigned_storeman_name }}</div>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <span :class="[
                                            'px-2.5 py-1 rounded-full text-[10px] font-black uppercase border',
                                            req.status === 'COMPLETED' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                            (req.status === 'PICKING' ? 'bg-sky-50 text-sky-700 border-sky-200' :
                                            (req.status === 'APPROVED' ? 'bg-blue-50 text-blue-700 border-blue-200' :
                                            (req.status === 'REJECTED' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200')))
                                        ]">
                                            {{ req.status }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-right space-x-1">
                                        <!-- Supervisor actions -->
                                        <template v-if="['PENDING_APPROVAL', 'Submitted', 'pending', 'Pending'].includes(req.status)">
                                            <button type="button" @click="authorizeRequisition(req.pk_request_id, 'approve')" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-2xs">
                                                Approve
                                            </button>
                                            <button type="button" @click="authorizeRequisition(req.pk_request_id, 'reject')" class="px-2.5 py-1 bg-white hover:bg-rose-50 text-rose-600 border border-rose-200 rounded-lg text-xs font-bold">
                                                Reject
                                            </button>
                                        </template>

                                        <!-- Warehouse actions -->
                                        <template v-else-if="['APPROVED', 'approved'].includes(req.status)">
                                            <button type="button" @click="startPicking(req.pk_request_id)" class="px-2.5 py-1 bg-sky-600 hover:bg-sky-700 text-white rounded-lg text-xs font-bold shadow-2xs">
                                                Start Picking
                                            </button>
                                            <button type="button" @click="completeFulfillment(req.pk_request_id)" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-2xs" title="Fulfill all items directly">
                                                Fast Issue
                                            </button>
                                        </template>

                                        <template v-else-if="['PICKING', 'picking'].includes(req.status)">
                                            <button type="button" @click="completeFulfillment(req.pk_request_id)" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-2xs">
                                                Issue Stock
                                            </button>
                                        </template>
                                    </td>
                                </tr>

                                <!-- Sub-table for Items in Request -->
                                <tr v-if="req.items?.length" class="bg-slate-50/50">
                                    <td colspan="6" class="px-8 py-2.5">
                                        <div class="space-y-1">
                                            <div v-for="it in req.items" :key="it.pk_req_item_id" class="flex items-center justify-between text-[11px] bg-white p-2 rounded-lg border border-slate-200">
                                                <div class="flex items-center gap-2">
                                                    <span class="font-mono font-bold text-indigo-700">{{ it.sku }}</span>
                                                    <span class="font-bold text-slate-800">{{ it.item_name }}</span>
                                                    <span class="text-slate-400">Bin: <strong class="font-mono text-slate-600">{{ it.bin_location }}</strong></span>
                                                </div>
                                                <div class="flex items-center gap-3">
                                                    <span class="font-bold text-slate-700">Req: {{ it.qty_requested }} {{ it.uom }}</span>
                                                    <button v-if="req.status === 'PICKING' && !it.is_picked" type="button" @click="checkPickItem(it.pk_req_item_id)" class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 text-[10px] font-bold hover:bg-sky-200 transition">
                                                        Check Pick
                                                    </button>
                                                    <span v-else-if="it.is_picked" class="text-emerald-600 font-bold text-[10px]">
                                                        <i class="fa-solid fa-check"></i> Picked
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="requests?.links?.length" class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500">
                    <div>Showing {{ requests.from }} to {{ requests.to }} of {{ requests.total }} records</div>
                    <div class="flex items-center gap-1">
                        <Link v-for="l in requests.links" :key="l.label" :href="l.url || '#'" v-html="l.label"
                              :class="['px-2.5 py-1 rounded-lg border text-xs font-bold transition', l.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100', !l.url ? 'opacity-40 pointer-events-none' : '']" />
                    </div>
                </div>
            </div>

        </div>

        <!-- New Requisition Modal -->
        <div v-if="showNewDrawer" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">Initiate Material Requisition</h3>
                    <button type="button" @click="showNewDrawer = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="p-6 overflow-y-auto space-y-4 text-xs">
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Connected Order #</label>
                            <input type="text" v-model="newForm.order_number" placeholder="e.g. 10245" class="w-full font-mono font-bold rounded-xl border border-slate-300 p-2" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Department</label>
                            <select v-model="newForm.department" class="w-full font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="Production">Production</option>
                                <option value="Fabrication">Fabrication</option>
                                <option value="Stitching">Stitching</option>
                                <option value="Heatweld">Heatweld</option>
                                <option value="Logistics">Logistics</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Priority Urgency</label>
                            <select v-model="newForm.priority" class="w-full font-bold rounded-xl border border-slate-300 p-2 text-indigo-700">
                                <option value="Standard">Standard</option>
                                <option value="High">High</option>
                                <option value="AOG Critical">AOG Critical (Urgent)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Items Table -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="font-bold text-slate-800 uppercase tracking-wider text-[11px]">Requested Material Items</label>
                            <button type="button" @click="addItemRow" class="text-indigo-600 hover:text-indigo-800 font-bold flex items-center gap-1 text-xs">
                                <i class="fa-solid fa-plus"></i> Add Line
                            </button>
                        </div>

                        <div class="space-y-2">
                            <div v-for="(it, idx) in newForm.items" :key="idx" class="grid grid-cols-12 gap-2 p-2 bg-slate-50 rounded-xl border border-slate-200 items-center">
                                <div class="col-span-5">
                                    <input type="text" v-model="it.item_name" placeholder="Item name / spec..." class="w-full rounded-lg border border-slate-300 p-1.5 font-bold" />
                                </div>
                                <div class="col-span-3">
                                    <input type="text" v-model="it.sku" placeholder="SKU code" class="w-full font-mono rounded-lg border border-slate-300 p-1.5" />
                                </div>
                                <div class="col-span-2">
                                    <input type="number" step="0.1" v-model="it.qty_requested" placeholder="Qty" class="w-full rounded-lg border border-slate-300 p-1.5 font-bold text-center" />
                                </div>
                                <div class="col-span-1">
                                    <input type="text" v-model="it.uom" placeholder="uom" class="w-full rounded-lg border border-slate-300 p-1.5 text-center font-mono" />
                                </div>
                                <div class="col-span-1 text-center">
                                    <button type="button" @click="removeItemRow(idx)" class="text-slate-400 hover:text-rose-600"><i class="fa-solid fa-trash-can"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Notes / Special Instructions</label>
                        <textarea v-model="newForm.notes" rows="2" class="w-full rounded-xl border border-slate-300 p-2"></textarea>
                    </div>
                </div>

                <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showNewDrawer = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="submitNewRequisition" class="px-5 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl">Submit Requisition</button>
                </div>
            </div>
        </div>

        <!-- Rejection Reason Modal -->
        <div v-if="showRejectModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden">
                <div class="p-5 text-center">
                    <h3 class="font-black text-slate-900 text-base">Reject Requisition</h3>
                    <p class="text-xs text-slate-500 mt-1">Specify rejection reason to notify the requester.</p>
                    <textarea v-model="rejectReason" rows="3" placeholder="Reason for rejection..." class="w-full mt-3 rounded-xl border border-slate-300 p-2 text-xs font-medium"></textarea>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showRejectModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="submitReject" class="px-4 py-2 text-xs font-bold bg-rose-600 text-white rounded-xl">Confirm Rejection</button>
                </div>
            </div>
        </div>

    </AuthenticatedLayout>
</template>
