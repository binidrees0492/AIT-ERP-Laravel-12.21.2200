<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import KpiCapsule from '@/Components/KpiCapsule.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmployeeAvatar from '@/Components/EmployeeAvatar.vue';
import KpiPill from '@/Components/KpiPill.vue';
import DataTable from '@/Components/DataTable.vue';

const props = defineProps({
    metrics: {
        type: Object,
        default: () => ({
            total_orders: 0,
            active_production: 0,
            delivered_orders: 0,
            rush_orders: 0,
            reconciliation_orders: 0,
            catalog_items: 0,
            active_employees: 0,
        }),
    },
    recent_orders: {
        type: Array,
        default: () => [],
    },
    stage_counts: {
        type: Array,
        default: () => [],
    },
    recent_activity: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user || {});

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    } catch {
        return dateStr;
    }
};

const formatTimeAgo = (dateStr) => {
    if (!dateStr) return '—';
    try {
        const diffMs = new Date() - new Date(dateStr);
        const diffMins = Math.round(diffMs / 60000);
        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        const diffHours = Math.round(diffMins / 60);
        if (diffHours < 24) return `${diffHours}h ago`;
        const diffDays = Math.round(diffHours / 24);
        return `${diffDays}d ago`;
    } catch {
        return dateStr;
    }
};

const recentOrderColumns = [
    { key: 'pk_order_number', label: 'Order #', sortable: true },
    { key: 'customer_name', label: 'Customer', sortable: true },
    { key: 'order_date', label: 'Order Date', sortable: true },
    { key: 'due_date', label: 'Due Date', sortable: true },
    { key: 'shipping_priority', label: 'Priority', sortable: true },
    { key: 'stage_name', label: 'Production Stage', sortable: true, align: 'right' },
];
</script>

<template>
    <Head title="Operational Command Center" />

    <AuthenticatedLayout>
        <!-- Compact Header Banner -->
        <template #header>
            <div class="flex items-center justify-between w-full">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-md bg-teal-600 text-white flex items-center justify-center font-bold text-sm shadow-xs">
                        <i class="fa-solid fa-gauge-high"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            <span>Operations Command Center</span>
                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-teal-100 text-teal-800 uppercase tracking-wider font-mono">
                                Live Telemetry
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Real-time order throughput, stage pipeline distribution & audit stream
                        </p>
                    </div>
                </div>

                <!-- Sleek Header Actions -->
                <div class="flex items-center gap-2">
                    <Link :href="route('imports.index')">
                        <button class="px-2.5 py-1 bg-teal-600 hover:bg-teal-700 text-white rounded font-medium text-xs flex items-center gap-1.5 shadow-2xs transition">
                            <i class="fa-solid fa-file-import text-[11px]"></i> Import Orders
                        </button>
                    </Link>
                    <Link :href="route('taskboard.index')">
                        <button class="px-2.5 py-1 bg-slate-800 hover:bg-slate-900 text-white rounded font-medium text-xs flex items-center gap-1.5 shadow-2xs transition">
                            <i class="fa-solid fa-table-columns text-[11px]"></i> Taskboard
                        </button>
                    </Link>
                </div>
            </div>
        </template>

        <div class="space-y-4 max-w-[1600px] mx-auto pb-10">
            <!-- 1. PRIMARY OPERATIONAL METRICS (Compact Metric Pill Strip) -->
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="router.visit(route('imports.index'))" class="cursor-pointer">
                    <KpiCapsule
                        label="Total Orders"
                        :value="metrics.total_orders"
                        :numeric-value="Number(metrics.total_orders || 0)"
                        icon="fa-solid fa-boxes-stacked"
                        variant="teal"
                        :hide-when-zero="false"
                    />
                </button>
                <button type="button" @click="router.visit(route('taskboard.index'))" class="cursor-pointer">
                    <KpiCapsule
                        label="In Production"
                        :value="metrics.active_production"
                        :numeric-value="Number(metrics.active_production || 0)"
                        icon="fa-solid fa-gears"
                        variant="sky"
                    />
                </button>
                <button type="button" @click="router.visit(route('taskboard.index', { priority: 'Rush Order' }))" class="cursor-pointer">
                    <KpiCapsule
                        label="Rush Priority"
                        :value="metrics.rush_orders"
                        :numeric-value="Number(metrics.rush_orders || 0)"
                        icon="fa-solid fa-bolt"
                        variant="rose"
                    />
                </button>
                <button type="button" @click="router.visit(route('taskboard.index', { stage: 'Delivered' }))" class="cursor-pointer">
                    <KpiCapsule
                        label="Delivered"
                        :value="metrics.delivered_orders"
                        :numeric-value="Number(metrics.delivered_orders || 0)"
                        icon="fa-solid fa-circle-check"
                        variant="emerald"
                    />
                </button>
                <button type="button" @click="router.visit(route('accounts.index'))" class="cursor-pointer">
                    <KpiCapsule
                        label="Reconciliation"
                        :value="metrics.reconciliation_orders"
                        :numeric-value="Number(metrics.reconciliation_orders || 0)"
                        icon="fa-solid fa-scale-balanced"
                        variant="violet"
                    />
                </button>
                <button type="button" @click="router.visit(route('items_catalog.index'))" class="cursor-pointer">
                    <KpiCapsule
                        label="Items & SKUs"
                        :value="metrics.catalog_items"
                        :numeric-value="Number(metrics.catalog_items || 0)"
                        icon="fa-solid fa-cubes"
                        variant="indigo"
                    />
                </button>
                <button type="button" @click="router.visit(route('users.index'))" class="cursor-pointer">
                    <KpiCapsule
                        label="Active Team"
                        :value="metrics.active_employees"
                        :numeric-value="Number(metrics.active_employees || 0)"
                        icon="fa-solid fa-users"
                        variant="amber"
                    />
                </button>
            </div>

            <!-- 2. PRODUCTION STAGE PIPELINE BREAKDOWN (Direct Database Colors, Icons, and Stage Orders) -->
            <div class="bg-white rounded-xl border border-slate-200 p-3.5 shadow-xs space-y-2.5">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-diagram-project text-teal-600 text-xs"></i>
                        <span class="text-xs font-bold text-slate-900 uppercase tracking-wider font-mono">
                            Live Production Stage Pipeline ({{ stage_counts.reduce((a, b) => a + Number(b.count), 0) }} Orders Tracked)
                        </span>
                    </div>
                    <span class="text-[11px] text-slate-400 font-mono hidden sm:inline">Click any stage tile to view filtered taskboard</span>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    <KpiPill
                        v-for="st in stage_counts"
                        :key="st.pk_stage_id"
                        :label="st.stage_name"
                        :value="st.count"
                        :color="st.color_code || '#0d9488'"
                        :icon="st.icon_class || 'fa-circle'"
                        :title="`${st.stage_name} (${st.timeline_group || 'Stage'})`"
                        @click="router.visit(route('taskboard.index', { stage: st.stage_name }))"
                    />
                </div>
            </div>

            <!-- 3. TWO-COLUMN DATA SECTIONS: Recent Orders & Activity Feed -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Recent Orders DataTable (2 Cols) -->
                <div class="lg:col-span-2">
                    <DataTable
                        :rows="recent_orders"
                        :columns="recentOrderColumns"
                        row-key="pk_order_number"
                        :default-per-page="10"
                        search-placeholder="Search latest orders by #, customer, stage..."
                        empty-text="Zero orders registered in database."
                        @row-click="(row) => router.visit(route('taskboard.index', { search: row.pk_order_number }))"
                    >
                        <template #toolbar-right>
                            <Link :href="route('imports.index')" class="text-xs font-bold text-teal-600 hover:underline mr-2">
                                View All Orders &rarr;
                            </Link>
                        </template>
                        <template #cell-pk_order_number="{ row }">
                            <span class="font-mono font-bold text-teal-700">#{{ row.pk_order_number }}</span>
                        </template>
                        <template #cell-customer_name="{ row }">
                            <span class="font-semibold text-slate-900">{{ row.customer_name || 'N/A' }}</span>
                        </template>
                        <template #cell-order_date="{ row }">
                            <span class="font-mono text-slate-500 text-[11px]">{{ formatDate(row.order_date) }}</span>
                        </template>
                        <template #cell-due_date="{ row }">
                            <span class="font-mono text-slate-500 text-[11px]">{{ formatDate(row.due_date) }}</span>
                        </template>
                        <template #cell-shipping_priority="{ row }">
                            <StatusBadge :status="row.shipping_priority" variant="priority" size="xs" />
                        </template>
                        <template #cell-stage_name="{ row }">
                            <span
                                v-if="row.stage_name"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-semibold font-mono border"
                                :style="{
                                    borderColor: (row.stage_color || '#0d9488') + '55',
                                    backgroundColor: (row.stage_color || '#0d9488') + '18',
                                    color: row.stage_color || '#0f172a'
                                }"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :style="{ backgroundColor: row.stage_color || '#0d9488' }"></span>
                                <span>{{ row.stage_name }}</span>
                            </span>
                            <StatusBadge v-else :status="row.order_status" size="xs" />
                        </template>
                    </DataTable>
                </div>

                <!-- Recent Production Activity Feed (1 Col) -->
                <div class="bg-white rounded-lg border border-slate-200 overflow-hidden shadow-xs flex flex-col justify-between">
                    <div>
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2">
                                <i class="fa-solid fa-clock-rotate-left text-teal-600"></i>
                                <span class="font-bold text-slate-900 font-mono uppercase tracking-wider text-[11px]">Audit Telemetry Feed</span>
                            </div>
                            <Link :href="route('history.index')">
                                <span class="text-[11px] font-medium text-teal-600 hover:underline">Full History &rarr;</span>
                            </Link>
                        </div>

                        <div class="p-2 space-y-2 max-h-[380px] overflow-y-auto">
                            <div
                                v-for="act in recent_activity"
                                :key="act.pk_history_id"
                                class="p-1.5 rounded bg-slate-50/70 border border-slate-200 text-xs flex items-start gap-2 hover:bg-slate-100/60 transition"
                            >
                                <EmployeeAvatar :name="act.employee_name || 'System'" :src="act.employee_image" size="sm" class="mt-0.5" />
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-bold text-teal-700 font-mono text-[11px]">#{{ act.fk_order_number }}</span>
                                        <span class="text-[10px] text-slate-400 font-mono shrink-0">{{ formatTimeAgo(act.changed_at) }}</span>
                                    </div>
                                    <p class="text-slate-700 text-[11px] truncate mt-0.5">
                                        {{ act.description || act.action_name || 'Workflow event' }}
                                    </p>
                                    <span v-if="act.employee_name" class="text-[10px] text-slate-500 font-mono block mt-0.5">
                                        by {{ act.employee_name }}
                                    </span>
                                </div>
                            </div>
                            <div v-if="!recent_activity.length" class="text-center py-6 text-slate-400 text-xs">
                                No recent activity recorded.
                            </div>
                        </div>
                    </div>

                    <div class="px-3 py-1.5 bg-slate-50 border-t border-slate-200 text-right">
                        <Link :href="route('events.index')">
                            <span class="text-[10px] font-mono font-semibold text-teal-700 hover:underline">
                                <i class="fa-solid fa-tower-broadcast mr-1"></i> Live Audit Stream &rarr;
                            </span>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
