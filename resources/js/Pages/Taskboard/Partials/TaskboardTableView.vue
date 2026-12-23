<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import DataTable from '@/Components/DataTable.vue';
import EmployeeAvatar from '@/Components/EmployeeAvatar.vue';

const props = defineProps({
    orders: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['openDetails', 'deleteOrder', 'bulkDelete']);

const isSuperAdmin = computed(() => Boolean(usePage().props.auth?.user?.is_super_admin));

const columns = [
    { key: 'order_number', label: 'Order #', sortable: true },
    { key: 'customer_name', label: 'Customer', sortable: true },
    { key: 'is_rush', label: 'Priority', sortable: true },
    { key: 'stage_name', label: 'Current Stage', sortable: true },
    { key: 'fulfillment_status', label: 'Fulfillment', sortable: true },
    { key: 'assignees', label: 'Assignees', sortable: false },
    { key: 'items_count', label: 'Items', sortable: true, align: 'center' },
    { key: 'due_date', label: 'Due Date', sortable: true },
];

const isRevisedOrder = (orderNumber, orderObj = null) => {
    if (orderObj?.is_revised) return true;
    const str = String(orderNumber || '');
    const m = str.match(/-(\d+)$/);
    if (m && parseInt(m[1], 10) > 0) return true;
    return /-R\d+$/i.test(str);
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};
</script>

<template>
    <DataTable
        :rows="orders"
        :columns="columns"
        row-key="order_number"
        selectable
        search-placeholder="Filter board orders by #, customer, stage..."
        empty-text="No orders found matching the selected filters."
        @row-click="(row) => emit('openDetails', row.order_number)"
    >
        <template #bulk-actions="{ selected, clear }">
            <button
                v-if="isSuperAdmin"
                type="button"
                @click="emit('bulkDelete', { orders: selected, clear })"
                class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-2xs transition cursor-pointer flex items-center gap-1.5"
            >
                <i class="fa-solid fa-trash-can text-[10px]"></i>
                <span>Delete Selected ({{ selected.length }})</span>
            </button>
        </template>
        <template #cell-order_number="{ row }">
            <div class="inline-flex items-center gap-1.5">
                <span class="font-mono font-bold text-indigo-600 underline underline-offset-2">#{{ row.order_number }}</span>
                <span
                    v-if="isRevisedOrder(row.order_number, row)"
                    class="inline-flex items-center gap-1 h-5 px-2 rounded-full text-[9.5px] font-bold bg-amber-50 text-amber-800 border border-amber-200"
                    title="Revised Order"
                >
                    <i class="fa-solid fa-code-branch text-[8px]"></i> Revised
                </span>
            </div>
        </template>

        <template #cell-customer_name="{ row }">
            <span class="font-semibold text-slate-900">{{ row.customer_name }}</span>
        </template>

        <template #cell-is_rush="{ row }">
            <span
                v-if="row.is_rush"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
            >
                <i class="fa-solid fa-bolt text-[9px]"></i> Rush
            </span>
            <span
                v-else
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 text-slate-700 border border-slate-200"
            >
                Standard
            </span>
        </template>

        <template #cell-stage_name="{ row }">
            <span
                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border shadow-2xs"
                :style="{
                    backgroundColor: (row.stage_color || '#4f46e5') + '18',
                    color: row.stage_color || '#4f46e5',
                    borderColor: (row.stage_color || '#4f46e5') + '40'
                }"
            >
                <i :class="['fa-solid', row.stage_icon || 'fa-circle', 'text-[9px]']"></i>
                {{ row.stage_name }}
            </span>
        </template>

        <template #cell-fulfillment_status="{ row }">
            <span
                :class="[
                    'inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold border',
                    row.fulfillment_status === 'Complete' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                    row.fulfillment_status === 'Partial' ? 'bg-amber-50 text-amber-700 border-amber-200' :
                    'bg-slate-100 text-slate-600 border-slate-200'
                ]"
            >
                {{ row.fulfillment_status }}
            </span>
        </template>

        <template #cell-assignees="{ row }">
            <div class="flex items-center -space-x-1.5 overflow-hidden">
                <template v-if="row.assignees && row.assignees.length > 0">
                    <EmployeeAvatar
                        v-for="(assignee, idx) in row.assignees.slice(0, 3)"
                        :key="assignee.employee_id || idx"
                        :name="assignee.full_name"
                        :src="assignee.profile_image"
                        size="xs"
                        ring-class="ring-1 ring-white"
                    />
                    <div
                        v-if="row.assignees.length > 3"
                        class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-slate-200 text-[8px] font-bold text-slate-700 ring-1 ring-white flex-shrink-0"
                    >
                        +{{ row.assignees.length - 3 }}
                    </div>
                </template>
                <span v-else class="text-slate-400 italic text-[11px]">Unassigned</span>
            </div>
        </template>

        <template #cell-items_count="{ row }">
            <span class="font-mono font-semibold text-slate-700">{{ row.items_count }}</span>
        </template>

        <template #cell-due_date="{ row }">
            <span
                v-if="row.is_overdue"
                class="inline-flex items-center gap-1 text-rose-600 font-bold font-mono"
            >
                <i class="fa-solid fa-triangle-exclamation text-[10px]"></i>
                {{ formatDate(row.due_date) }}
            </span>
            <span v-else class="text-slate-600 font-mono">
                {{ formatDate(row.due_date) }}
            </span>
        </template>

        <template #actions="{ row }">
            <div class="flex items-center justify-end gap-1.5">
                <button
                    v-if="isSuperAdmin"
                    type="button"
                    @click="emit('deleteOrder', row.order_number)"
                    class="px-2 py-1 text-[11px] text-rose-600 hover:text-white bg-rose-50 hover:bg-rose-600 border border-rose-200 hover:border-rose-600 rounded-lg transition shadow-2xs cursor-pointer"
                    title="Delete Order (Super Admin)"
                >
                    <i class="fa-solid fa-trash-can text-[10px]"></i>
                </button>
            </div>
        </template>

        <!-- Mobile Card (< md): Main info & action buttons in card header -->
        <template #mobile-card="{ row }">
            <div
                @click="emit('openDetails', row.order_number)"
                class="p-4 space-y-2.5 odd:bg-white even:bg-slate-50/65 hover:bg-teal-50/30 transition cursor-pointer"
            >
                <div class="flex items-start justify-between gap-2 pb-2 border-b border-slate-100">
                    <div class="min-w-0">
                        <div class="font-mono font-extrabold text-xs text-indigo-600">#{{ row.order_number }}</div>
                        <div class="text-xs font-bold text-slate-900 truncate">{{ row.customer_name }}</div>
                    </div>
                    <div class="flex items-center gap-1 shrink-0" @click.stop>
                        <button
                            v-if="isSuperAdmin"
                            type="button"
                            @click="emit('deleteOrder', row.order_number)"
                            class="px-2 py-1 text-[11px] text-rose-600 hover:text-white bg-rose-50 hover:bg-rose-600 border border-rose-200 rounded-lg transition"
                        >
                            <i class="fa-solid fa-trash-can text-[10px]"></i>
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <div class="flex items-center gap-1.5">
                        <span
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10.5px] font-semibold border"
                            :style="{
                                backgroundColor: (row.stage_color || '#4f46e5') + '18',
                                color: row.stage_color || '#4f46e5',
                                borderColor: (row.stage_color || '#4f46e5') + '40'
                            }"
                        >
                            <i :class="['fa-solid', row.stage_icon || 'fa-circle', 'text-[9px]']"></i>
                            {{ row.stage_name }}
                        </span>
                        <span v-if="row.is_rush" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            <i class="fa-solid fa-bolt text-[9px]"></i> Rush
                        </span>
                    </div>
                    <span :class="row.is_overdue ? 'text-rose-600 font-bold' : 'text-slate-500'" class="font-mono text-[10.5px]">
                        Due: {{ formatDate(row.due_date) }}
                    </span>
                </div>
            </div>
        </template>
    </DataTable>
</template>
