<script setup>
import { computed } from 'vue';
import EmployeeAvatar from '@/Components/EmployeeAvatar.vue';

const props = defineProps({
    order: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['openDetails']);

const isRush = computed(() => props.order.is_rush || props.order.shipping_priority === 'Rush Order');
const isRevised = computed(() => {
    if (props.order.is_revised) return true;
    const str = String(props.order.order_number || '');
    const m = str.match(/-(\d+)$/);
    return (m && parseInt(m[1], 10) > 0) || /-R\d+$/i.test(str);
});
const isOverdue = computed(() => props.order.is_overdue);

const formattedDueDate = computed(() => {
    if (!props.order.due_date) return 'No Date';
    try {
        const d = new Date(props.order.due_date);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    } catch (e) {
        return props.order.due_date;
    }
});

const getInitials = (name) => {
    if (!name) return 'U';
    return name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
};

const handleDragStart = (e) => {
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', JSON.stringify({
        orderNumber: props.order.order_number,
        sourceStageId: props.order.stage_id,
    }));
    e.target.classList.add('opacity-40', 'scale-95');
};

const handleDragEnd = (e) => {
    e.target.classList.remove('opacity-40', 'scale-95');
};
</script>

<template>
    <div 
        draggable="true"
        @dragstart="handleDragStart"
        @dragend="handleDragEnd"
        @click="emit('openDetails', order.order_number)"
        class="group relative bg-white hover:bg-slate-50 border border-slate-200 hover:border-indigo-400 rounded-xl p-3.5 shadow-xs hover:shadow-md transition-all duration-200 cursor-pointer select-none space-y-2.5"
    >
        <!-- Top Row: Order Number & Priority Pill -->
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 min-w-0">
                <span class="font-mono text-xs font-bold text-indigo-600 group-hover:text-indigo-800 truncate">
                    {{ order.order_number }}
                </span>
                <span
                    v-if="isRevised"
                    class="inline-flex items-center gap-0.5 h-5 px-1.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-800 border border-amber-200 shrink-0"
                    title="Revised Order"
                >
                    <i class="fa-solid fa-code-branch text-[8px]"></i> Revised
                </span>
                <span 
                    v-if="isRush"
                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 animate-pulse"
                    title="Priority Rush Order"
                >
                    <i class="fa-solid fa-bolt text-[9px]"></i>
                    Rush
                </span>
            </div>

            <!-- Overdue or Due Date Pill -->
            <div 
                v-if="isOverdue"
                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200"
                title="Due date has passed!"
            >
                <i class="fa-solid fa-clock text-[9px]"></i>
                Late
            </div>
            <div 
                v-else-if="order.due_date"
                class="text-[11px] font-medium text-slate-500 flex items-center gap-1"
            >
                <i class="fa-regular fa-calendar text-[10px] text-slate-400"></i>
                {{ formattedDueDate }}
            </div>
        </div>

        <!-- Customer & Title -->
        <div class="min-w-0">
            <h4 class="text-xs font-semibold text-slate-800 truncate group-hover:text-slate-900" :title="order.customer_name">
                {{ order.customer_name }}
            </h4>
        </div>

        <!-- Meta Counts & Cost -->
        <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1" title="Line items count">
                    <i class="fa-solid fa-box text-slate-400 text-[10px]"></i>
                    {{ order.items_count }} {{ order.items_count === 1 ? 'item' : 'items' }}
                </span>
                <span v-if="order.images_count > 0" class="inline-flex items-center gap-1 text-slate-500" title="Drawings / Images">
                    <i class="fa-solid fa-image text-slate-400 text-[10px]"></i>
                    {{ order.images_count }}
                </span>
            </div>

            <div v-if="order.total_amount !== null && order.total_amount !== undefined" class="font-mono text-xs font-bold text-emerald-600">
                ${{ Number(order.total_amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
            </div>
        </div>

        <!-- Bottom Row: Assignee Avatars & Quick Actions -->
        <div class="flex items-center justify-between gap-2 pt-1">
            <!-- Avatars Stack -->
            <div class="flex items-center -space-x-1.5 overflow-hidden">
                <template v-if="order.assignees && order.assignees.length > 0">
                    <EmployeeAvatar
                        v-for="(assignee, idx) in order.assignees.slice(0, 3)"
                        :key="assignee.employee_id || idx"
                        :name="`${assignee.full_name} (${assignee.department_name || 'Staff'})`"
                        :src="assignee.profile_image"
                        size="sm"
                        ring-class="ring-2 ring-white"
                    />
                    <div 
                        v-if="order.assignees.length > 3"
                        class="relative inline-flex items-center justify-center w-6 h-6 rounded-full bg-slate-200 text-[9px] font-bold text-slate-700 ring-2 ring-white flex-shrink-0"
                    >
                        +{{ order.assignees.length - 3 }}
                    </div>
                </template>
                <span v-else class="text-[11px] text-slate-400 italic">
                    Unassigned
                </span>
            </div>
        </div>
    </div>
</template>
