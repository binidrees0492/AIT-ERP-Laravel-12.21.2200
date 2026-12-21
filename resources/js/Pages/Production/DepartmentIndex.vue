<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import OrderWorkstationModal from '@/Components/OrderWorkstationModal.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    department: {
        type: Object,
        required: true,
    },
    telemetry: {
        type: Object,
        default: () => ({}),
    },
    orders: {
        type: Array,
        default: () => [],
    },
    assignable_employees: {
        type: Array,
        default: () => [],
    },
    all_stages: {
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
const activeKpiFilter = ref(props.filters.kpi || '');

// Clickable KPI Filters
const handleKpiClick = (filterKey) => {
    if (activeKpiFilter.value === filterKey) {
        activeKpiFilter.value = '';
    } else {
        activeKpiFilter.value = filterKey;
    }
    applyFilters();
};

const applyFilters = () => {
    router.get(window.location.pathname, {
        search: searchQuery.value || undefined,
        kpi: activeKpiFilter.value || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const clearFilters = () => {
    searchQuery.value = '';
    activeKpiFilter.value = '';
    applyFilters();
};

// Stage Transition Modal
const isStageModalOpen = ref(false);
const selectedOrderForStage = ref(null);
const targetStageId = ref('');
const stageTransitionNotes = ref('');
const isSubmittingStage = ref(false);

const openStageModal = (order) => {
    selectedOrderForStage.value = order;
    targetStageId.value = order.stage_id || '';
    stageTransitionNotes.value = `Transitioned from ${props.department.name} station.`;
    isStageModalOpen.value = true;
};

const submitStageTransition = async () => {
    if (!selectedOrderForStage.value || !targetStageId.value) return;

    isSubmittingStage.value = true;
    try {
        const response = await axios.post(route('production.stage', selectedOrderForStage.value.order_number), {
            target_stage_id: targetStageId.value,
            notes: stageTransitionNotes.value,
        });

        if (response.data.success) {
            toast.success(response.data.message);
            isStageModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to transition stage.');
    } finally {
        isSubmittingStage.value = false;
    }
};

// Assignments Modal
const isAssignModalOpen = ref(false);
const selectedOrderForAssign = ref(null);
const selectedEmployeeIds = ref([]);
const isSubmittingAssign = ref(false);

const openAssignModal = (order) => {
    selectedOrderForAssign.value = order;
    selectedEmployeeIds.value = (order.assignees || []).map(a => a.pk_employee_id);
    isAssignModalOpen.value = true;
};

const toggleEmployeeSelection = (empId) => {
    const idx = selectedEmployeeIds.value.indexOf(empId);
    if (idx > -1) {
        selectedEmployeeIds.value.splice(idx, 1);
    } else {
        selectedEmployeeIds.value.push(empId);
    }
};

const submitAssignments = async () => {
    if (!selectedOrderForAssign.value) return;

    isSubmittingAssign.value = true;
    try {
        const response = await axios.post(route('production.assignments', selectedOrderForAssign.value.order_number), {
            employee_ids: selectedEmployeeIds.value,
        });

        if (response.data.success) {
            toast.success(response.data.message);
            isAssignModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to update assignments.');
    } finally {
        isSubmittingAssign.value = false;
    }
};

// Unified Order Workstation Modal
const isWorkstationOpen = ref(false);
const selectedWorkstationOrderNumber = ref('');

const workstationInitialTab = computed(() => {
    const key = (props.department?.key || '').toLowerCase();
    if (key === 'stitching') return 'stitching';
    if (key === 'heatweld') return 'heatweld';
    if (key === 'fabrication') return 'stitching';
    if (key === 'cost_validation' || key === 'materials') return 'materials';
    return 'workflow';
});

const openWorkstation = (orderNumber) => {
    selectedWorkstationOrderNumber.value = orderNumber;
    isWorkstationOpen.value = true;
};
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="department.name" />

        <div class="space-y-3 max-w-[1600px] mx-auto pb-10">
            <!-- Compact Header Banner -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div 
                        :style="{ backgroundColor: `${department.color}15`, borderColor: `${department.color}40`, color: department.color }"
                        class="w-9 h-9 rounded-lg border flex items-center justify-center text-base shadow-2xs shrink-0"
                    >
                        <i :class="department.icon"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight leading-none">
                                {{ department.name }}
                            </h1>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono">
                                {{ department.group }}
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Active queue filtered for {{ department.stage_names?.join(', ') || department.name }}.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        @click="clearFilters"
                        class="px-2.5 py-1 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition flex items-center gap-1.5 font-mono shadow-2xs"
                    >
                        <i class="fa-solid fa-rotate-right text-[10px]"></i>
                        <span>Reset Filters</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <!-- Active in Dept -->
                <div
                    @click="handleKpiClick('')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-slate-50/50 transition cursor-pointer group"
                    :class="activeKpiFilter === '' ? 'ring-2 ring-indigo-500/30 border-l-indigo-600 bg-indigo-50/10' : 'border-l-indigo-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Active In Dept</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs">
                            <i :class="department.icon"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ telemetry.total_active || 0 }}</span>
                        <span class="text-[10px] text-indigo-600 font-medium group-hover:underline">All Jobs &rarr;</span>
                    </div>
                </div>

                <!-- Rush / Urgent -->
                <div
                    @click="handleKpiClick('rush')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-rose-50/20 transition cursor-pointer group"
                    :class="activeKpiFilter === 'rush' ? 'ring-2 ring-rose-500/30 border-l-rose-600 bg-rose-50/10' : 'border-l-rose-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Rush / Urgent</span>
                        <div class="w-6 h-6 rounded bg-rose-50 text-rose-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-bolt"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-rose-700 font-mono tracking-tight">{{ telemetry.rush_count || 0 }}</span>
                        <span class="text-[10px] text-rose-600 font-medium group-hover:underline">High Priority &rarr;</span>
                    </div>
                </div>

                <!-- Assigned to Me -->
                <div
                    @click="handleKpiClick('assigned_to_me')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-teal-50/20 transition cursor-pointer group"
                    :class="activeKpiFilter === 'assigned_to_me' ? 'ring-2 ring-teal-500/30 border-l-teal-600 bg-teal-50/10' : 'border-l-teal-600'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Assigned to Me</span>
                        <div class="w-6 h-6 rounded bg-teal-50 text-teal-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-user-check"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-teal-700 font-mono tracking-tight">{{ telemetry.assigned_to_me || 0 }}</span>
                        <span class="text-[10px] text-teal-600 font-medium group-hover:underline">My Tasks &rarr;</span>
                    </div>
                </div>

                <!-- Overdue Orders -->
                <div
                    @click="handleKpiClick('overdue')"
                    class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 shadow-xs flex flex-col justify-between hover:bg-amber-50/20 transition cursor-pointer group"
                    :class="activeKpiFilter === 'overdue' ? 'ring-2 ring-amber-500/30 border-l-amber-500 bg-amber-50/10' : 'border-l-amber-500'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Overdue Orders</span>
                        <div class="w-6 h-6 rounded bg-amber-50 text-amber-700 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-amber-700 font-mono tracking-tight">{{ telemetry.overdue_count || 0 }}</span>
                        <span class="text-[10px] text-amber-600 font-medium group-hover:underline">Past Due &rarr;</span>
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
                        placeholder="Search by order # or customer..."
                        class="w-full pl-8 pr-3 py-1.5 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500"
                    />
                </div>

                <div class="flex items-center gap-2 w-full md:w-auto justify-end font-mono">
                    <span class="text-xs text-slate-500 font-bold">Quick Scope:</span>
                    <button 
                        @click="handleKpiClick('rush')"
                        :class="activeKpiFilter === 'rush' ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-2 py-0.5 text-xs font-bold rounded-md transition shadow-2xs"
                    >
                        Rush Only
                    </button>
                    <button 
                        @click="handleKpiClick('assigned_to_me')"
                        :class="activeKpiFilter === 'assigned_to_me' ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-2 py-0.5 text-xs font-bold rounded-md transition shadow-2xs"
                    >
                        My Tasks
                    </button>
                </div>
            </div>

            <!-- Orders Queue Table (Ultra Space-Optimized) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="px-3.5 py-2 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <h2 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono">
                        {{ department.name }} Production Queue
                    </h2>
                    <span class="text-[11px] text-slate-400 font-mono">{{ orders.length }} Orders</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider font-mono">
                                <th class="py-2 px-3">Order #</th>
                                <th class="py-2 px-3">Customer</th>
                                <th class="py-2 px-3">Target Due</th>
                                <th class="py-2 px-3">Current Stage</th>
                                <th class="py-2 px-3">Assignees</th>
                                <th class="py-2 px-3 text-center">Items</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono">
                            <tr v-if="orders.length === 0">
                                <td colspan="7" class="text-center py-8 text-slate-400">
                                    <div class="flex flex-col items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-inbox text-2xl text-slate-300"></i>
                                        <span class="text-xs font-medium">No active orders in this department.</span>
                                    </div>
                                </td>
                            </tr>
                            <tr 
                                v-for="order in orders" 
                                :key="order.order_number"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <td class="py-1.5 px-3 font-bold text-slate-900 flex items-center gap-2">
                                    <span 
                                        :class="order.shipping_priority === 'Rush' ? 'bg-rose-500' : 'bg-slate-300'"
                                        class="w-2 h-2 rounded-full shrink-0"
                                        :title="order.shipping_priority"
                                    ></span>
                                    <span 
                                        @click="openWorkstation(order.order_number)"
                                        class="text-indigo-600 font-semibold cursor-pointer hover:underline"
                                        title="Open Workstation"
                                    >
                                        {{ order.order_number }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3">
                                    <div class="font-bold text-slate-800 leading-tight">{{ order.customer_name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ order.vendor_name }}</div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <div v-if="order.due_date" :class="order.is_overdue ? 'text-rose-600 font-bold' : 'text-slate-600'" class="leading-tight">
                                        {{ order.due_date }}
                                        <span v-if="order.is_overdue" class="text-[9px] uppercase px-1 rounded bg-rose-100 text-rose-700 ml-1">Overdue</span>
                                    </div>
                                    <div v-else class="text-slate-400">Not set</div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <StatusBadge
                                        :label="order.stage_name"
                                        :color="order.stage_color"
                                        :icon="order.stage_icon"
                                    />
                                </td>
                                <td class="py-1.5 px-3">
                                    <div v-if="order.assignees && order.assignees.length > 0" class="flex flex-wrap gap-1">
                                        <span 
                                            v-for="a in order.assignees" 
                                            :key="a.pk_employee_id"
                                            class="px-1.5 py-0.2 rounded text-[10px] bg-slate-100 border border-slate-200 text-slate-700 font-bold"
                                        >
                                            {{ a.full_name }}
                                        </span>
                                    </div>
                                    <span v-else class="text-slate-400 italic text-[11px]">Unassigned</span>
                                </td>
                                <td class="py-1.5 px-3 text-center font-bold text-slate-700">
                                    {{ order.items_count }}
                                </td>
                                <td class="py-1.5 px-3 text-right">
                                    <div class="flex items-center justify-end">
                                        <button 
                                            @click="openWorkstation(order.order_number)"
                                            class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg transition shadow-2xs flex items-center gap-1.5 cursor-pointer"
                                            title="Open Workstation & Staff Assignments"
                                        >
                                            <i class="fa-solid fa-users-gear text-[11px]"></i>
                                            <span>Workstation &amp; Staff</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Unified Order Workstation Modal -->
        <OrderWorkstationModal
            :show="isWorkstationOpen"
            :order-number="selectedWorkstationOrderNumber"
            :initial-tab="workstationInitialTab"
            @close="isWorkstationOpen = false"
            @updated="router.reload({ preserveScroll: true })"
        />
    </AuthenticatedLayout>
</template>
