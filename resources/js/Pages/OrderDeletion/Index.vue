<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    total_orders: Number,
    total_items: Number,
    total_audit: Number,
    recent_audit: Array,
    sample_orders: Array,
    orphans_summary: Object,
});

const toast = useToast();

const isCleaningOrphans = ref(false);

const rawOrderNumbers = ref('');
const impactAnalysis = ref(null);
const isAnalyzing = ref(false);

const showPurgeModal = ref(false);
const confirmCode = ref('');
const isPurging = ref(false);

const showAuditModal = ref(false);
const auditLogs = ref(props.recent_audit || []);
const isAuditLoading = ref(false);

function parseOrderNumbers() {
    return rawOrderNumbers.value
        .split(/[\n,;]+/)
        .map(s => s.trim())
        .filter(s => s.length > 0);
}

function selectSampleOrder(orderNum) {
    if (!rawOrderNumbers.value.includes(orderNum)) {
        rawOrderNumbers.value = rawOrderNumbers.value ? `${rawOrderNumbers.value}, ${orderNum}` : orderNum;
    }
}

async function runAnalysis() {
    const list = parseOrderNumbers();
    if (list.length === 0) {
        toast.warning('Please enter at least one order number.');
        return;
    }

    isAnalyzing.value = true;
    impactAnalysis.value = null;
    try {
        const res = await axios.post(route('api.order_deletion.analyze'), { order_numbers: list });
        if (res.data?.success) {
            impactAnalysis.value = res.data.impact;
            if (impactAnalysis.value.orders_found === 0) {
                toast.warning('None of the specified orders were found in the database.');
            } else {
                toast.info(`Analysis complete: ${impactAnalysis.value.orders_found} order(s) identified with ${impactAnalysis.value.total_impact} cascade records.`);
            }
        }
    } catch (e) {
        toast.error('Failed to run impact analysis.');
    } finally {
        isAnalyzing.value = false;
    }
}

function openPurgeModal() {
    confirmCode.value = '';
    showPurgeModal.value = true;
}

async function executePurge() {
    if (confirmCode.value.toUpperCase() !== 'DELETE-ORDERS') {
        toast.error('Confirmation code does not match "DELETE-ORDERS".');
        return;
    }

    const list = parseOrderNumbers();
    isPurging.value = true;
    try {
        const res = await axios.post(route('api.order_deletion.purge'), {
            order_numbers: list,
            confirm_code: confirmCode.value,
        });

        if (res.data?.success) {
            toast.success(res.data.message);
            showPurgeModal.value = false;
            rawOrderNumbers.value = '';
            impactAnalysis.value = null;
            router.reload({ only: ['total_orders', 'total_items', 'total_audit', 'sample_orders'] });
        } else {
            toast.error(res.data?.message || 'Purge failed.');
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Cascade purge failed.');
    } finally {
        isPurging.value = false;
    }
}

async function openAuditHistory() {
    showAuditModal.value = true;
    isAuditLoading.value = true;
    try {
        const res = await axios.get(route('api.order_deletion.audit'));
        if (res.data?.success) {
            auditLogs.value = res.data.audit_log || [];
        }
    } catch (e) {
        toast.error('Failed to load audit history.');
    } finally {
        isAuditLoading.value = false;
    }
}

async function cleanOrphans() {
    isCleaningOrphans.value = true;
    try {
        const res = await axios.post(route('api.order_deletion.clean_orphans'));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload();
        } else {
            toast.error(res.data?.message || 'Failed to clean orphaned records.');
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Orphan cleanup failed.');
    } finally {
        isCleaningOrphans.value = false;
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Order Deletion & Purge" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            
            <!-- Compact Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-tr from-rose-700 via-rose-600 to-red-600 text-white flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-trash-can"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">Order Deletion &amp; Clean-up Engine</h1>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-rose-50 text-rose-700 border border-rose-200">
                                <i class="fa-solid fa-shield-halved mr-1"></i> Admin Only
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 font-medium mt-0.5">
                            Permanent cascade eradication across 20+ tables with immutable audit logging
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="openAuditHistory" class="px-3 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-history text-slate-500 text-[11px]"></i>
                        <span>Purge Audit History</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-slate-100 font-bold border border-slate-200">{{ total_audit }}</span>
                    </button>
                </div>
            </div>

            <!-- Compact Caution Banner -->
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 flex items-start gap-2.5 text-xs text-rose-900 shadow-xs">
                <div class="w-7 h-7 rounded-lg bg-rose-600 text-white flex items-center justify-center shrink-0 font-bold text-xs shadow-2xs">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <div>
                    <h3 class="font-bold text-rose-950 text-xs">Irreversible Cascade Purge Warning</h3>
                    <p class="mt-0.5 leading-relaxed text-rose-800 text-[11px]">
                        Permanently deletes orders and removes records across line items, specifications, assignments, notes, costing, billing lines, and inventory logs with an immutable audit trail.
                    </p>
                </div>
            </div>

            <!-- Orphaned Records & Cardinality Warning -->
            <div v-if="orphans_summary?.total_orphans > 0" class="p-3.5 rounded-xl bg-amber-50 border border-amber-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-amber-950 shadow-xs animate-in fade-in">
                <div class="flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0 font-bold text-sm shadow-2xs">
                        <i class="fa-solid fa-link-slash"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-black text-amber-950 text-xs">Data Cardinality Alert: {{ orphans_summary.total_orphans }} Orphaned Records Detected</h3>
                            <span class="px-2 py-0.2 rounded-full text-[10px] font-bold bg-amber-200 text-amber-900 border border-amber-300">Action Required</span>
                        </div>
                        <p class="mt-0.5 leading-relaxed text-amber-800 text-[11px]">
                            Found records belonging to deleted parent orders: 
                            <strong v-for="(cnt, tbl) in orphans_summary.tables" :key="tbl" class="mr-2">{{ cnt }} in {{ tbl }}</strong>.
                            These cause broken references in Logistics and compromise database cardinality.
                        </p>
                    </div>
                </div>

                <button 
                    type="button" 
                    @click="cleanOrphans"
                    :disabled="isCleaningOrphans"
                    class="px-4 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center justify-center gap-2 shrink-0 active:scale-95"
                >
                    <i v-if="isCleaningOrphans" class="fa-solid fa-spinner fa-spin"></i>
                    <i v-else class="fa-solid fa-broom"></i>
                    <span>Purge Orphaned Records</span>
                </button>
            </div>

            <!-- Standard Compact Colorful KPI Tiles -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:bg-indigo-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Orders in Database</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-file-invoice"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ Number(total_orders || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-slate-400 font-medium">Live database records</span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-teal-600 shadow-xs flex flex-col justify-between hover:bg-teal-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Items &amp; Line Specs</span>
                        <div class="w-6 h-6 rounded bg-teal-50 text-teal-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-boxes-stacked"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-teal-700 font-mono tracking-tight">{{ Number(total_items || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-teal-600 font-medium">Itemized order details</span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-rose-600 shadow-xs flex flex-col justify-between hover:bg-rose-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Purge Operations Executed</span>
                        <div class="w-6 h-6 rounded bg-rose-50 text-rose-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-rose-700 font-mono tracking-tight">{{ Number(total_audit || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-rose-600 font-medium">Immutable audit logs</span>
                    </div>
                </div>
            </div>

            <!-- Two Column Layout: Purge Input & Analysis -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
                
                <!-- Left: Order Numbers Input -->
                <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-800 mb-1">
                            Target Order Numbers to Purge *
                        </label>
                        <p class="text-xs text-slate-500 mb-2">
                            Enter single order number or multiple orders separated by comma or new line.
                        </p>
                        <textarea v-model="rawOrderNumbers" rows="4" placeholder="e.g. 10245, 10246&#10;10247"
                                  class="w-full font-mono text-xs font-semibold rounded-xl border border-slate-300 p-3 bg-slate-50 focus:bg-white focus:border-rose-500 focus:outline-none transition"></textarea>
                    </div>

                    <!-- Quick Pick Sample Orders -->
                    <div>
                        <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-2">Recent Orders (Click to add):</div>
                        <div class="flex flex-wrap gap-1.5 max-h-28 overflow-y-auto custom-scrollbar">
                            <button v-for="o in sample_orders" :key="o.order_number" type="button" @click="selectSampleOrder(o.order_number)"
                                    class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-mono font-semibold transition">
                                #{{ o.order_number }}
                            </button>
                        </div>
                    </div>

                    <div class="pt-2 flex items-center gap-3">
                        <button type="button" @click="runAnalysis" :disabled="isAnalyzing || !rawOrderNumbers.trim()"
                                class="px-5 py-2.5 bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white text-xs font-bold rounded-xl shadow-sm transition flex items-center gap-2">
                            <i v-if="isAnalyzing" class="fa-solid fa-spinner fa-spin"></i>
                            <i v-else class="fa-solid fa-microscope text-sky-400"></i>
                            <span>Pre-Deletion Impact Analysis</span>
                        </button>
                        <button v-if="rawOrderNumbers" type="button" @click="rawOrderNumbers = ''; impactAnalysis = null" class="text-xs text-slate-400 hover:text-slate-600">
                            Clear
                        </button>
                    </div>
                </div>

                <!-- Right: Impact Analysis Card -->
                <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-xs p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                            <h3 class="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                                <i class="fa-solid fa-chart-pie text-rose-600"></i>
                                <span>Cascade Impact Breakdown</span>
                            </h3>
                            <span v-if="impactAnalysis" class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-rose-100 text-rose-800">
                                {{ impactAnalysis.orders_found }} Orders Matched
                            </span>
                        </div>

                        <div v-if="!impactAnalysis" class="py-12 text-center text-slate-400 text-xs">
                            <i class="fa-solid fa-chart-line text-2xl text-slate-300 mb-2 block"></i>
                            <span>Enter order numbers and run analysis to inspect cascade impact before purging.</span>
                        </div>

                        <div v-else class="space-y-2.5 text-xs">
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 font-semibold">
                                <span class="text-slate-600">Master Orders Table:</span>
                                <span class="font-mono font-bold text-slate-900">{{ impactAnalysis.orders_found }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 font-semibold">
                                <span class="text-slate-600">Line Items:</span>
                                <span class="font-mono font-bold text-slate-900">{{ impactAnalysis.items_count }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 font-semibold">
                                <span class="text-slate-600">Item Specifications & Attributes:</span>
                                <span class="font-mono font-bold text-slate-900">{{ impactAnalysis.attributes_count }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 font-semibold">
                                <span class="text-slate-600">Workstation Assignments:</span>
                                <span class="font-mono font-bold text-slate-900">{{ impactAnalysis.assignments_count }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 font-semibold">
                                <span class="text-slate-600">Stage Audit & History Events:</span>
                                <span class="font-mono font-bold text-slate-900">{{ impactAnalysis.history_count }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 font-semibold">
                                <span class="text-slate-600">Costing & Financial Lines:</span>
                                <span class="font-mono font-bold text-slate-900">{{ impactAnalysis.costing_count }}</span>
                            </div>

                            <div class="pt-3 border-t border-slate-200 flex items-center justify-between font-extrabold text-sm text-rose-700">
                                <span>Total Records to Purge:</span>
                                <span class="font-mono text-base">{{ impactAnalysis.total_impact }}</span>
                            </div>
                        </div>
                    </div>

                    <div v-if="impactAnalysis && impactAnalysis.orders_found > 0" class="pt-4 border-t border-slate-100 mt-4">
                        <button type="button" @click="openPurgeModal"
                                class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-black uppercase tracking-wider rounded-xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>Proceed to Cascade Purge</span>
                        </button>
                    </div>
                </div>

            </div>

        </div>

        <!-- Purge Confirmation Guard Modal -->
        <div v-if="showPurgeModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-rose-300 overflow-hidden">
                <div class="p-6 text-center">
                    <div class="w-16 h-16 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center text-2xl mx-auto mb-3.5 shadow-inner border border-rose-200">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <h3 class="text-lg font-black text-slate-900 tracking-tight">Confirm Permanent Eradication</h3>
                    <p class="text-xs text-slate-500 mt-1">
                        You are about to permanently purge <strong class="text-rose-600">{{ impactAnalysis?.orders_found }} order(s)</strong> and <strong class="text-rose-600">{{ impactAnalysis?.total_impact }} database records</strong>.
                    </p>

                    <div class="mt-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-left text-xs text-rose-900">
                        <label class="block font-bold mb-1">Type <code class="font-mono text-rose-700 font-black">DELETE-ORDERS</code> below to unlock:</label>
                        <input type="text" v-model="confirmCode" placeholder="DELETE-ORDERS" class="w-full uppercase font-mono font-bold text-center p-2 rounded-lg border border-rose-300 bg-white" />
                    </div>
                </div>

                <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showPurgeModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="executePurge" :disabled="confirmCode.toUpperCase() !== 'DELETE-ORDERS' || isPurging"
                            class="px-5 py-2 text-xs font-black uppercase tracking-wider bg-rose-600 hover:bg-rose-700 disabled:opacity-40 text-white rounded-xl shadow-sm transition flex items-center gap-2">
                        <i v-if="isPurging" class="fa-solid fa-spinner fa-spin"></i>
                        <span>Eradicate Records</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Audit History Modal -->
        <div v-if="showAuditModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full border border-slate-200 overflow-hidden max-h-[85vh] flex flex-col">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm flex items-center gap-2">
                        <i class="fa-solid fa-history text-slate-400"></i>
                        <span>Order Purge Immutable Audit Trail</span>
                    </h3>
                    <button type="button" @click="showAuditModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="p-6 overflow-y-auto custom-scrollbar flex-1">
                    <div v-if="isAuditLoading" class="py-12 text-center text-slate-400 text-xs">
                        <i class="fa-solid fa-circle-notch fa-spin text-base text-rose-500 mb-1"></i>
                        <div>Loading audit history...</div>
                    </div>
                    <div v-else-if="!auditLogs.length" class="py-12 text-center text-slate-400 text-xs">
                        No purge operations recorded.
                    </div>
                    <div v-else class="space-y-3">
                        <div v-for="log in auditLogs" :key="log.pk_log_id" class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 text-xs">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-bold text-slate-900">{{ log.deleted_by_name || 'Admin' }}</span>
                                <span class="text-[11px] text-slate-400 font-mono">{{ log.created_at }}</span>
                            </div>
                            <div class="font-mono text-slate-700 mb-1">Orders: {{ log.order_numbers }}</div>
                            <div class="flex items-center justify-between text-[11px] text-slate-500">
                                <span>Records purged: <strong class="text-rose-600 font-mono">{{ log.total_records_purged }}</strong></span>
                                <span v-if="log.ip_address" class="font-mono text-slate-400">IP: {{ log.ip_address }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex justify-end">
                    <button type="button" @click="showAuditModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Close</button>
                </div>
            </div>
        </div>

    </AuthenticatedLayout>
</template>
