<script setup>
import { ref, computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import KpiCapsule from '@/Components/KpiCapsule.vue';
import StatCard from '@/Components/StatCard.vue';
import SearchInput from '@/Components/SearchInput.vue';
import Button from '@/Components/Button.vue';
import EmployeeAvatar from '@/Components/EmployeeAvatar.vue';
import TaskboardTableView from './Partials/TaskboardTableView.vue';
import TaskboardSidebar from './Partials/TaskboardSidebar.vue';
import TaskboardModal from './Partials/TaskboardModal.vue';
import { useToast } from '@/Composables/useToast';
import { useConfirm } from '@/Composables/useConfirm';

const props = defineProps({
    orders: {
        type: Array,
        default: () => [],
    },
    telemetry: {
        type: Object,
        required: true,
    },
    stages: {
        type: Array,
        default: () => [],
    },
    stage_counts: {
        type: Array,
        default: () => [],
    },
    dashboard_metrics: {
        type: Object,
        default: () => ({ catalog_items: 0, active_employees: 0, reconciliation_orders: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const toast = useToast();
const { ask: askConfirm } = useConfirm();
const page = usePage();
const authUser = computed(() => page.props.auth?.user || null);

const currentViewScope = ref(props.filters.view || 'personal'); // 'personal' default or 'department'
const currentStatus = ref(props.filters.status || 'all');
const currentSearch = ref(props.filters.search || '');
const activeStageFilter = ref(props.filters.stage_id || null);
const activeEmployeeFilter = ref(props.filters.employee_id || null);
const activeDepartmentFilter = ref(props.filters.department_id || null);

// Modal state
const isModalOpen = ref(false);
const selectedOrderNumber = ref('');

// Active Team modal state (shows users working in their related department)
const isTeamModalOpen = ref(false);
const teamModalDeptId = ref(null); // null = all departments
const teamModalSearch = ref('');

const openTeamModal = () => {
    teamModalSearch.value = '';
    if (activeDepartmentFilter.value) {
        teamModalDeptId.value = activeDepartmentFilter.value;
    } else if (authUser.value?.fk_department_id) {
        teamModalDeptId.value = authUser.value.fk_department_id;
    } else {
        teamModalDeptId.value = null;
    }
    isTeamModalOpen.value = true;
};

const teamDepartmentOptions = computed(() => {
    const map = new Map();
    for (const member of (props.telemetry.teamMembers || [])) {
        const key = member.department_id ?? 'unassigned';
        if (!map.has(key)) {
            map.set(key, {
                id: member.department_id ?? null,
                key,
                name: member.department || 'Unassigned',
                color: member.department_color || '#6366f1',
                count: 0,
            });
        }
        map.get(key).count++;
    }
    return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name));
});

const groupedTeamMembers = computed(() => {
    const q = teamModalSearch.value.trim().toLowerCase();
    const groups = new Map();

    for (const member of (props.telemetry.teamMembers || [])) {
        if (teamModalDeptId.value !== null && member.department_id !== teamModalDeptId.value) {
            continue;
        }
        if (q) {
            const hay = `${member.name || ''} ${member.email || ''} ${member.role_name || ''} ${member.department || ''}`.toLowerCase();
            if (!hay.includes(q)) continue;
        }
        const key = member.department_id ?? 'unassigned';
        if (!groups.has(key)) {
            groups.set(key, {
                key,
                id: member.department_id ?? null,
                name: member.department || 'Unassigned',
                color: member.department_color || '#6366f1',
                members: [],
            });
        }
        groups.get(key).members.push(member);
    }

    return Array.from(groups.values()).sort((a, b) => a.name.localeCompare(b.name));
});

const filteredTeamMemberCount = computed(() =>
    groupedTeamMembers.value.reduce((sum, g) => sum + g.members.length, 0)
);

const selectTeamMemberFromModal = (memberId) => {
    activeEmployeeFilter.value = memberId;
    isTeamModalOpen.value = false;
    applyFilters();
};

// Active filter label
const activeFilterLabel = computed(() => {
    if (activeStageFilter.value) {
        const s = props.stages.find(st => st.id === activeStageFilter.value);
        return `Stage: ${s ? s.name : activeStageFilter.value}`;
    }
    if (activeEmployeeFilter.value) {
        const emp = (props.telemetry.teamMembers || []).find(e => e.id === activeEmployeeFilter.value);
        return `Staff: ${emp ? emp.name : activeEmployeeFilter.value}`;
    }
    if (activeDepartmentFilter.value) {
        const d = (props.telemetry.departmentKPIs || []).find(dp => dp.id === activeDepartmentFilter.value);
        return `Dept: ${d ? d.name : activeDepartmentFilter.value}`;
    }
    return null;
});

const applyFilters = () => {
    router.get(route('taskboard.index'), {
        mode: 'table',
        view: currentViewScope.value,
        status: currentStatus.value,
        search: currentSearch.value,
        stage_id: activeStageFilter.value,
        employee_id: activeEmployeeFilter.value,
        department_id: activeDepartmentFilter.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        only: ['orders', 'telemetry', 'filters'],
    });
};

const handleViewScopeChange = (scope) => {
    currentViewScope.value = scope;
    applyFilters();
};

const handleKpiClick = (status) => {
    currentStatus.value = status;
    applyFilters();
};

const handleSearch = (query) => {
    currentSearch.value = query;
    applyFilters();
};

const clearContextFilter = () => {
    activeStageFilter.value = null;
    activeEmployeeFilter.value = null;
    activeDepartmentFilter.value = null;
    applyFilters();
};

const handleFilterStage = (stageName) => {
    const s = props.stages.find(st => st.name === stageName);
    if (s) {
        activeStageFilter.value = s.id;
        applyFilters();
    }
};

const handleFilterEmployee = (empId) => {
    activeEmployeeFilter.value = empId;
    applyFilters();
};

const handleOpenDetails = (orderNumber) => {
    selectedOrderNumber.value = orderNumber;
    isModalOpen.value = true;
};

// Handle order hard delete (Super Admin action)
const handleDeleteOrder = async (orderNumber) => {
    const ok = await askConfirm({
        title: `Delete Order #${orderNumber}?`,
        message: `Are you sure you want to permanently delete order #${orderNumber}?\nAll related line items, production history, and files will be permanently purged. This action cannot be undone.`,
        confirmText: 'Yes, Delete Order',
        variant: 'danger',
    });
    if (!ok) return;

    try {
        const res = await axios.delete(`/system/orders/${orderNumber}/hard-delete`);
        if (res.data?.success) {
            toast.success('Order Deleted', res.data.message || `Order #${orderNumber} deleted.`);
            router.reload({ preserveScroll: true, preserveState: true });
        } else {
            toast.error('Delete Failed', res.data?.message || 'Failed to delete order.');
        }
    } catch (err) {
        toast.error('Delete Failed', err.response?.data?.message || 'Error deleting order.');
    }
};

const handleBulkDelete = async ({ orders, clear }) => {
    if (!orders?.length) return;
    const ok = await askConfirm({
        title: `Permanently Delete ${orders.length} Orders?`,
        message: `DANGER: ${orders.length} selected order(s) and all related records will be permanently purged. This cannot be undone.`,
        confirmText: 'Delete Selected',
        variant: 'danger',
    });
    if (!ok) return;

    let deletedCount = 0;
    for (const order of orders) {
        try {
            const res = await axios.delete(`/system/orders/${order.order_number}/hard-delete`);
            if (res.data?.success) deletedCount++;
        } catch {}
    }
    clear();
    toast.success('Bulk Purge Complete', `${deletedCount} of ${orders.length} orders permanently deleted.`);
    router.reload({ preserveScroll: true, preserveState: true });
};

const refreshBoard = () => {
    router.reload({ preserveScroll: true, preserveState: true });
    toast.success('Board Synced', 'Activity board synced with live database.');
};
</script>

<template>
    <Head title="Activity Board & Taskboard" />

    <AuthenticatedLayout>
        <div class="space-y-3 max-w-[1600px] mx-auto pb-10">
            <!-- Compact Header Banner -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 bg-white border border-slate-200 p-3.5 rounded-xl shadow-xs">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-base sm:text-lg font-black tracking-tight text-slate-900 flex items-center gap-2 leading-none">
                            <i class="fa-solid fa-list-check text-indigo-600"></i>
                            Activity Board
                        </h1>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono">
                            Live Pipeline
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Interactive dispatch board, stage workflows, and team assignments with zero latency.
                    </p>
                </div>

                <!-- Action & Scope Switchers -->
                <div class="flex items-center gap-2 flex-wrap">
                    <!-- Scope Switcher (Department / Personal) -->
                    <div class="bg-slate-100 p-0.5 rounded-lg border border-slate-200 flex items-center shadow-xs">
                        <button 
                            type="button"
                            @click="handleViewScopeChange('department')"
                            :class="[
                                'px-2.5 py-1 rounded-md text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer',
                                currentViewScope === 'department' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-slate-600 hover:text-slate-900'
                            ]"
                        >
                            <i class="fa-solid fa-users text-[11px]"></i>
                            Team View
                        </button>
                        <button 
                            type="button"
                            @click="handleViewScopeChange('personal')"
                            :class="[
                                'px-2.5 py-1 rounded-md text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer',
                                currentViewScope === 'personal' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-slate-600 hover:text-slate-900'
                            ]"
                        >
                            <i class="fa-solid fa-user text-[11px]"></i>
                            My Orders
                        </button>
                    </div>

                    <!-- Refresh Button -->
                    <Button 
                        variant="secondary" 
                        size="sm" 
                        @click="refreshBoard"
                        title="Sync live records"
                    >
                        <i class="fa-solid fa-arrows-rotate mr-1 text-[11px]"></i>
                        Sync
                    </Button>
                </div>
            </div>

            <!-- Colorful Gradient KPI Tiles with 1-Click Interactive Filtering -->
            <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5">
                <!-- Total Orders / Assigned -->
                <div 
                    @click="handleKpiClick('all')"
                    class="p-3 rounded-xl bg-gradient-to-br from-indigo-50 via-white to-indigo-100/70 border border-indigo-200/80 border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer group"
                    :class="currentStatus === 'all' ? 'ring-2 ring-indigo-500/35' : ''"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-indigo-800/80 uppercase tracking-wider">{{ currentViewScope === 'personal' ? 'Assigned to Me' : 'Total Orders' }}</span>
                        <div class="w-7 h-7 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-list-ol"></i>
                        </div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-xl font-black text-slate-900 font-mono tracking-tight">{{ telemetry.stats.totalAssigned }}</span>
                        <span class="text-[10px] text-indigo-700 font-bold group-hover:underline">All &rarr;</span>
                    </div>
                </div>

                <!-- In Progress -->
                <div 
                    @click="handleKpiClick('active')"
                    class="p-3 rounded-xl bg-gradient-to-br from-cyan-50 via-white to-cyan-100/70 border border-cyan-200/80 border-l-4 border-l-cyan-600 shadow-xs flex flex-col justify-between hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer group"
                    :class="currentStatus === 'active' ? 'ring-2 ring-cyan-500/35' : ''"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-cyan-800/80 uppercase tracking-wider">In Progress</span>
                        <div class="w-7 h-7 rounded-lg bg-cyan-600 text-white flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-play"></i>
                        </div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-xl font-black text-cyan-900 font-mono tracking-tight">{{ telemetry.stats.activeOrders }}</span>
                        <span class="text-[10px] text-cyan-700 font-bold group-hover:underline">Active &rarr;</span>
                    </div>
                </div>

                <!-- Completed -->
                <div 
                    @click="handleKpiClick('completed')"
                    class="p-3 rounded-xl bg-gradient-to-br from-emerald-50 via-white to-emerald-100/70 border border-emerald-200/80 border-l-4 border-l-emerald-600 shadow-xs flex flex-col justify-between hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer group"
                    :class="currentStatus === 'completed' ? 'ring-2 ring-emerald-500/35' : ''"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-emerald-800/80 uppercase tracking-wider">Completed</span>
                        <div class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-xl font-black text-emerald-900 font-mono tracking-tight">{{ telemetry.stats.completedOrders }}</span>
                        <span class="text-[10px] text-emerald-700 font-bold group-hover:underline">Finished &rarr;</span>
                    </div>
                </div>

                <!-- Cancelled -->
                <div 
                    @click="handleKpiClick('cancelled')"
                    class="p-3 rounded-xl bg-gradient-to-br from-slate-100 via-white to-slate-200/60 border border-slate-300/80 border-l-4 border-l-slate-500 shadow-xs flex flex-col justify-between hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer group"
                    :class="currentStatus === 'cancelled' ? 'ring-2 ring-slate-400/35' : ''"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Cancelled</span>
                        <div class="w-7 h-7 rounded-lg bg-slate-600 text-white flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-ban"></i>
                        </div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-xl font-black text-slate-700 font-mono tracking-tight">{{ telemetry.stats.cancelledOrders }}</span>
                        <span class="text-[10px] text-slate-600 font-bold group-hover:underline">Void &rarr;</span>
                    </div>
                </div>

                <!-- Overdue -->
                <div 
                    @click="handleKpiClick('overdue')"
                    class="p-3 rounded-xl bg-gradient-to-br from-rose-50 via-white to-rose-100/70 border border-rose-200/80 border-l-4 border-l-rose-600 shadow-xs flex flex-col justify-between hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer group"
                    :class="currentStatus === 'overdue' ? 'ring-2 ring-rose-500/35' : ''"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-rose-800/80 uppercase tracking-wider">Overdue</span>
                        <div class="w-7 h-7 rounded-lg bg-rose-600 text-white flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-xl font-black text-rose-800 font-mono tracking-tight">{{ telemetry.stats.overdueOrders }}</span>
                        <span class="text-[10px] text-rose-700 font-bold group-hover:underline">Late &rarr;</span>
                    </div>
                </div>

                <!-- Rush -->
                <div 
                    @click="handleKpiClick('rush')"
                    class="p-3 rounded-xl bg-gradient-to-br from-amber-50 via-white to-amber-100/70 border border-amber-200/80 border-l-4 border-l-amber-600 shadow-xs flex flex-col justify-between hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer group"
                    :class="currentStatus === 'rush' ? 'ring-2 ring-amber-500/35' : ''"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-amber-800/80 uppercase tracking-wider">Rush Priority</span>
                        <div class="w-7 h-7 rounded-lg bg-amber-600 text-white flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-bolt"></i>
                        </div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-xl font-black text-amber-900 font-mono tracking-tight">{{ telemetry.stats.rushOrders }}</span>
                        <span class="text-[10px] text-amber-700 font-bold group-hover:underline">Urgent &rarr;</span>
                    </div>
                </div>
            </div>

            <!-- Merged Dashboard Quick Metric Pills & Stage Pipeline Strip -->
            <div v-if="stage_counts && stage_counts.length" class="flex flex-wrap items-center gap-2">
                <button
                    v-for="sc in stage_counts.filter(s => Number(s.count) > 0)"
                    :key="sc.pk_stage_id"
                    type="button"
                    @click="handleFilterStage(sc.pk_stage_id)"
                    class="cursor-pointer"
                >
                    <KpiCapsule
                        :label="sc.stage_name"
                        :value="sc.count"
                        :numeric-value="Number(sc.count)"
                        :icon="sc.icon_class ? `fa-solid ${sc.icon_class}` : 'fa-solid fa-circle-dot'"
                        :color="sc.color_code || '#0d9488'"
                    />
                </button>
                <button
                    v-if="dashboard_metrics?.reconciliation_orders > 0"
                    type="button"
                    @click="router.visit(route('accounts.index'))"
                    class="cursor-pointer"
                >
                    <KpiCapsule
                        label="Reconciliation"
                        :value="dashboard_metrics.reconciliation_orders"
                        :numeric-value="Number(dashboard_metrics.reconciliation_orders)"
                        icon="fa-solid fa-scale-balanced"
                        variant="violet"
                    />
                </button>
                <button
                    v-if="dashboard_metrics?.catalog_items > 0"
                    type="button"
                    @click="router.visit(route('items_catalog.index'))"
                    class="cursor-pointer"
                >
                    <KpiCapsule
                        label="Items & SKUs"
                        :value="dashboard_metrics.catalog_items"
                        :numeric-value="Number(dashboard_metrics.catalog_items)"
                        icon="fa-solid fa-cubes"
                        variant="indigo"
                    />
                </button>
                <button
                    v-if="dashboard_metrics?.active_employees > 0"
                    type="button"
                    @click="openTeamModal"
                    class="cursor-pointer"
                    title="View active team members by department"
                >
                    <KpiCapsule
                        label="Active Team"
                        :value="dashboard_metrics.active_employees"
                        :numeric-value="Number(dashboard_metrics.active_employees)"
                        icon="fa-solid fa-users"
                        variant="amber"
                    />
                </button>
            </div>

            <!-- Department-wise Overview Cards -->
            <div 
                v-if="telemetry.departmentKPIs && telemetry.departmentKPIs.length > 1"
                class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs"
            >
                <div class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-2 mb-3">
                    <i class="fa-solid fa-sitemap text-purple-600"></i>
                    Department Pipeline Breakdown
                    <span class="text-[11px] text-slate-500 font-normal">
                        (Orders currently positioned in department stages)
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    <div 
                        v-for="dept in telemetry.departmentKPIs" 
                        :key="dept.id"
                        @click="activeDepartmentFilter = (activeDepartmentFilter === dept.id ? null : dept.id); applyFilters()"
                        :class="[
                            'p-3 rounded-xl border bg-slate-50 cursor-pointer transition-all hover:bg-slate-100/70',
                            activeDepartmentFilter === dept.id ? 'border-purple-500 ring-2 ring-purple-500/20' : 'border-slate-200'
                        ]"
                    >
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-xs text-slate-900 truncate">{{ dept.name }}</span>
                            <span 
                                class="w-2 h-2 rounded-full flex-shrink-0" 
                                :style="{ backgroundColor: dept.color_code || '#8b5cf6' }"
                            ></span>
                        </div>
                        <div class="flex items-center justify-between text-xs font-mono">
                            <span class="text-slate-500">Active:</span>
                            <span class="font-bold text-cyan-600">{{ dept.active_orders }}</span>
                        </div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-0.5">
                            <span class="text-slate-500">Late:</span>
                            <span :class="dept.overdue_orders > 0 ? 'text-rose-600 font-bold' : 'text-slate-500'">{{ dept.overdue_orders }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Controls Bar -->
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 bg-white border border-slate-200 p-4 rounded-2xl shadow-xs">
                <div class="flex items-center gap-3 w-full sm:w-auto flex-wrap">
                    <div class="w-full sm:w-72">
                        <SearchInput 
                            v-model="currentSearch"
                            placeholder="Search orders, customers, items..."
                            @update:modelValue="handleSearch"
                        />
                    </div>

                    <!-- Active Filter Pill -->
                    <div 
                        v-if="activeFilterLabel"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-xs"
                    >
                        <span>{{ activeFilterLabel }}</span>
                        <button @click="clearContextFilter" class="hover:text-indigo-900 cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </div>

                <div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
                    <span>Showing <strong class="text-slate-900 font-mono">{{ orders.length }}</strong> orders</span>
                </div>
            </div>

            <!-- Workspace Grid (Table View + Telemetry Sidebar) -->
            <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6 items-start">
                <!-- Main Board View (Interactive Table) -->
                <main class="min-w-0">
                    <TaskboardTableView 
                        :orders="orders"
                        @openDetails="handleOpenDetails"
                        @deleteOrder="handleDeleteOrder"
                        @bulkDelete="handleBulkDelete"
                    />
                </main>

                <!-- Sidebar Widgets -->
                <aside class="sticky top-6">
                    <TaskboardSidebar 
                        :telemetry="telemetry"
                        :activeStageId="activeStageFilter"
                        :activeEmployeeId="activeEmployeeFilter"
                        @filterStage="handleFilterStage"
                        @filterEmployee="handleFilterEmployee"
                        @openDetails="handleOpenDetails"
                        @clearFilters="clearContextFilter"
                    />
                </aside>
            </div>
        </div>

        <!-- Full Interactive Order Inspection & Progression Modal -->
        <TaskboardModal 
            :show="isModalOpen"
            :orderNumber="selectedOrderNumber"
            @close="isModalOpen = false"
            @updated="refreshBoard"
        />

        <!-- Active Team by Department Modal -->
        <div
            v-if="isTeamModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 backdrop-blur-[2px] p-4"
            @click.self="isTeamModalOpen = false"
        >
            <div class="bg-white border border-slate-200 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] flex flex-col overflow-hidden">
                <!-- Modal Header -->
                <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-slate-200 bg-slate-50/70">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 border border-amber-200 flex items-center justify-center text-sm shrink-0">
                            <i class="fa-solid fa-users"></i>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-black text-slate-900 tracking-tight leading-tight">
                                Active Team by Department
                            </h3>
                            <p class="text-[11px] text-slate-500 leading-tight mt-0.5">
                                Showing <span class="font-mono font-bold text-slate-700">{{ filteredTeamMemberCount }}</span> active team member{{ filteredTeamMemberCount === 1 ? '' : 's' }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="isTeamModalOpen = false"
                        class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 flex items-center justify-center transition cursor-pointer"
                        title="Close"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <!-- Filters & Search -->
                <div class="px-5 py-3 border-b border-slate-100 space-y-2.5 bg-white">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input
                            v-model="teamModalSearch"
                            type="text"
                            placeholder="Search staff by name, role, email, or department..."
                            class="w-full pl-8 pr-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-400/40 focus:border-amber-400"
                        />
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            @click="teamModalDeptId = null"
                            :class="[
                                'inline-flex items-center gap-1.5 px-2.5 h-7 rounded-full border text-[11px] font-bold transition cursor-pointer',
                                teamModalDeptId === null
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                            ]"
                        >
                            <span>All Departments</span>
                            <span class="font-mono opacity-80">{{ (telemetry.teamMembers || []).length }}</span>
                        </button>
                        <button
                            v-for="dept in teamDepartmentOptions"
                            :key="dept.key"
                            type="button"
                            @click="teamModalDeptId = dept.id"
                            :class="[
                                'inline-flex items-center gap-1.5 px-2.5 h-7 rounded-full border text-[11px] font-bold transition cursor-pointer',
                                teamModalDeptId === dept.id && dept.id !== null
                                    ? 'bg-amber-50 text-amber-900 border-amber-400 ring-1 ring-amber-400/40'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                            ]"
                        >
                            <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: dept.color }"></span>
                            <span>{{ dept.name }}</span>
                            <span class="font-mono text-slate-400">{{ dept.count }}</span>
                        </button>
                    </div>
                </div>

                <!-- Department Groups & Members List -->
                <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4 custom-scroll">
                    <div v-if="!groupedTeamMembers.length" class="text-center py-10 text-slate-400 text-xs">
                        <i class="fa-solid fa-user-slash text-xl mb-2 block text-slate-300"></i>
                        No active team members match your filter.
                    </div>

                    <div v-for="group in groupedTeamMembers" :key="group.key" class="space-y-2">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-1.5">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: group.color }"></span>
                                <span class="text-xs font-black uppercase tracking-wider text-slate-700">{{ group.name }}</span>
                            </div>
                            <span class="text-[11px] font-mono font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
                                {{ group.members.length }}
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div
                                v-for="member in group.members"
                                :key="member.id"
                                @click="selectTeamMemberFromModal(member.id)"
                                class="flex items-center justify-between gap-2.5 p-2.5 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-amber-50/60 hover:border-amber-300 transition cursor-pointer group"
                                :class="activeEmployeeFilter === member.id ? 'border-amber-400 bg-amber-50 ring-1 ring-amber-400/30' : ''"
                                title="Click to filter Activity Board by this team member"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <EmployeeAvatar :name="member.name" :src="member.profile_image" size="sm" ring-class="ring-1 ring-slate-200" />
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-slate-900 truncate">{{ member.name }}</div>
                                        <div class="text-[10px] text-slate-500 truncate">
                                            {{ member.role_name || 'Staff' }}
                                            <span v-if="member.email" class="text-slate-400"> · {{ member.email }}</span>
                                        </div>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-mono font-bold border"
                                    :class="member.active_tasks_count > 0 ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-white text-slate-400 border-slate-200'"
                                >
                                    {{ member.active_tasks_count }}
                                    <span class="font-sans font-semibold text-[9px] uppercase">tasks</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="px-5 py-3 border-t border-slate-200 bg-slate-50/70 flex items-center justify-between text-[11px] text-slate-500">
                    <span>Click a team member to filter the board by their assigned orders.</span>
                    <button
                        type="button"
                        @click="isTeamModalOpen = false"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition cursor-pointer"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.custom-scroll::-webkit-scrollbar {
    width: 6px;
    height: 6px;
}
.custom-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scroll::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 6px;
}
.custom-scroll::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}
</style>
