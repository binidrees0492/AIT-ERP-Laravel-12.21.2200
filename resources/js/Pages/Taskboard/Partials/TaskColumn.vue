<script setup>
import { ref } from 'vue';
import TaskCard from './TaskCard.vue';

const props = defineProps({
    stage: {
        type: Object,
        required: true,
    },
    orders: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['orderDrop', 'openDetails']);

const isDragOver = ref(false);

const handleDragOver = (e) => {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    isDragOver.value = true;
};

const handleDragLeave = () => {
    isDragOver.value = false;
};

const handleDrop = (e) => {
    e.preventDefault();
    isDragOver.value = false;
    try {
        const raw = e.dataTransfer.getData('text/plain');
        if (!raw) return;
        const data = JSON.parse(raw);
        if (data.sourceStageId !== props.stage.id) {
            emit('orderDrop', {
                orderNumber: data.orderNumber,
                targetStageId: props.stage.id,
            });
        }
    } catch (err) {
        console.error('Drop error:', err);
    }
};
</script>

<template>
    <div 
        @dragover="handleDragOver"
        @dragleave="handleDragLeave"
        @drop="handleDrop"
        :class="[
            'flex flex-col flex-shrink-0 w-80 bg-slate-100/90 border rounded-2xl p-3 transition-all duration-200 select-none min-h-[500px]',
            isDragOver 
                ? 'border-indigo-500 ring-2 ring-indigo-500/20 bg-indigo-50' 
                : 'border-slate-200/90 hover:border-slate-300'
        ]"
    >
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 mb-2 border-b border-slate-200">
            <div class="flex items-center gap-2.5 min-w-0">
                <span 
                    class="w-3 h-3 rounded-full flex-shrink-0 shadow-xs"
                    :style="{ backgroundColor: stage.color || '#4f46e5' }"
                ></span>
                <h3 class="text-xs font-bold text-slate-800 tracking-wide uppercase truncate" :title="stage.name">
                    {{ stage.name }}
                </h3>
            </div>

            <!-- Orders Count Badge -->
            <span 
                class="px-2 py-0.5 rounded-full text-xs font-mono font-bold bg-white text-slate-700 border border-slate-200 flex-shrink-0 shadow-xs"
            >
                {{ orders.length }}
            </span>
        </div>

        <!-- Cards List Container -->
        <div class="flex-1 overflow-y-auto space-y-2.5 pr-1 custom-scroll max-h-[calc(100vh-280px)]">
            <template v-if="orders.length > 0">
                <TaskCard 
                    v-for="order in orders" 
                    :key="order.order_number" 
                    :order="order"
                    @openDetails="emit('openDetails', $event)"
                />
            </template>

            <!-- Empty Drop Zone Placeholder -->
            <div 
                v-else 
                class="h-32 border-2 border-dashed border-slate-300 rounded-xl flex flex-col items-center justify-center text-slate-400 text-xs gap-1.5 transition-colors"
                :class="{ 'border-indigo-500 bg-indigo-50/50 text-indigo-600': isDragOver }"
            >
                <i class="fa-regular fa-folder-open text-base opacity-50"></i>
                <span>Drop orders here</span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.custom-scroll::-webkit-scrollbar {
    width: 4px;
}
.custom-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scroll::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 4px;
}
.custom-scroll::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}
</style>
