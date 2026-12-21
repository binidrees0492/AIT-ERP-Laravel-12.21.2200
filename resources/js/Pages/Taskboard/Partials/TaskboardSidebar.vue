<script setup>
import { computed } from 'vue';
import EmployeeAvatar from '@/Components/EmployeeAvatar.vue';

const props = defineProps({
    telemetry: {
        type: Object,
        required: true,
    },
    activeStageId: {
        type: Number,
        default: null,
    },
    activeEmployeeId: {
        type: Number,
        default: null,
    },
});

const emit = defineEmits(['filterStage', 'filterEmployee', 'openDetails', 'clearFilters']);

const getInitials = (name) => {
    if (!name) return 'U';
    return name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
};

const formatTimeAgo = (dateStr) => {
    if (!dateStr) return '';
    try {
        const d = new Date(dateStr);
        const now = new Date();
        const diffSec = Math.floor((now - d) / 1000);
        if (diffSec < 60) return 'Just now';
        if (diffSec < 3600) return `${Math.floor(diffSec / 60)}m ago`;
        if (diffSec < 86400) return `${Math.floor(diffSec / 3600)}h ago`;
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};
</script>

<template>
    <div class="space-y-4">
        <!-- Stage Breakdown Panel -->
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-layer-group text-indigo-600"></i>
                    Stage Breakdown
                </h3>
                <button 
                    v-if="activeStageId" 
                    @click="emit('clearFilters')"
                    class="text-[11px] text-indigo-600 hover:text-indigo-800 font-medium"
                >
                    Clear
                </button>
            </div>

            <div class="mt-3 space-y-1.5 max-h-56 overflow-y-auto pr-1 custom-scroll">
                <div 
                    v-for="stg in telemetry.stageDistribution || []" 
                    :key="stg.stage_name"
                    @click="emit('filterStage', stg.stage_name)"
                    class="flex items-center justify-between p-2 rounded-xl text-xs hover:bg-slate-50 cursor-pointer transition-colors border border-transparent"
                    :class="{ 'bg-indigo-50 border-indigo-200 text-indigo-800 font-semibold': false }"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <span 
                            class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                            :style="{ backgroundColor: stg.color_code }"
                        ></span>
                        <span class="text-slate-700 truncate">{{ stg.stage_name }}</span>
                    </div>
                    <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded-md bg-slate-100 text-slate-700">
                        {{ stg.count }}
                    </span>
                </div>

                <div v-if="!telemetry.stageDistribution || telemetry.stageDistribution.length === 0" class="text-center py-4 text-slate-400 text-xs">
                    No stage activity
                </div>
            </div>
        </div>

        <!-- Team Dispatch Snapshot -->
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-users text-cyan-600"></i>
                    Team Dispatch
                </h3>
                <button 
                    v-if="activeEmployeeId" 
                    @click="emit('clearFilters')"
                    class="text-[11px] text-cyan-600 hover:text-cyan-800 font-medium"
                >
                    Clear
                </button>
            </div>

            <div class="mt-3 space-y-2 max-h-60 overflow-y-auto pr-1 custom-scroll">
                <div 
                    v-for="member in telemetry.teamMembers || []" 
                    :key="member.id"
                    @click="emit('filterEmployee', member.id)"
                    class="flex items-center justify-between p-2 rounded-xl text-xs hover:bg-slate-50 cursor-pointer transition-colors border"
                    :class="activeEmployeeId === member.id ? 'bg-cyan-50 border-cyan-300 text-cyan-900' : 'border-transparent text-slate-700'"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <EmployeeAvatar :name="member.name" :src="member.profile_image" size="sm" ring-class="ring-1 ring-slate-200" />
                        <div class="min-w-0">
                            <div class="font-medium truncate text-slate-800">{{ member.name }}</div>
                            <div class="text-[10px] text-slate-400 truncate">{{ member.department }}</div>
                        </div>
                    </div>
                    <span 
                        class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold"
                        :class="member.active_tasks_count > 0 ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-slate-100 text-slate-500'"
                    >
                        {{ member.active_tasks_count }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Upcoming Due Dates -->
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
            <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider pb-3 border-b border-slate-100 flex items-center gap-2">
                <i class="fa-solid fa-calendar-xmark text-rose-500"></i>
                Upcoming Due Dates
            </h3>

            <div class="mt-3 space-y-2 max-h-52 overflow-y-auto pr-1 custom-scroll">
                <div 
                    v-for="item in telemetry.upcomingDue || []" 
                    :key="item.pk_order_number"
                    @click="emit('openDetails', item.pk_order_number)"
                    class="p-2.5 rounded-xl bg-slate-50 hover:bg-slate-100/80 border border-slate-200 cursor-pointer transition text-xs space-y-1"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-mono font-bold text-indigo-600">{{ item.pk_order_number }}</span>
                        <span class="text-[11px] text-slate-500">{{ item.due_date }}</span>
                    </div>
                    <div class="text-slate-700 text-[11px] truncate">{{ item.customer_name }}</div>
                </div>

                <div v-if="!telemetry.upcomingDue || telemetry.upcomingDue.length === 0" class="text-center py-4 text-slate-400 text-xs">
                    No urgent upcoming deadlines
                </div>
            </div>
        </div>

        <!-- Recent Audit Events -->
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
            <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider pb-3 border-b border-slate-100 flex items-center gap-2">
                <i class="fa-solid fa-timeline text-emerald-600"></i>
                Recent Activity
            </h3>

            <div class="mt-3 space-y-2.5 max-h-56 overflow-y-auto pr-1 custom-scroll text-xs">
                <div 
                    v-for="act in telemetry.recentActivity || []" 
                    :key="act.pk_history_id"
                    class="flex items-start gap-2.5 p-2 rounded-xl bg-slate-50 border border-slate-100"
                >
                    <EmployeeAvatar :name="act.user_name || 'System'" :src="act.user_image" size="sm" class="mt-0.5" ring-class="ring-1 ring-slate-300" />
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-1">
                            <span class="font-mono font-bold text-indigo-600 text-[11px] truncate">{{ act.order_number }}</span>
                            <span class="text-[10px] text-slate-400 flex-shrink-0">{{ formatTimeAgo(act.changed_at) }}</span>
                        </div>
                        <p class="text-slate-600 text-[11px] line-clamp-2 mt-0.5 leading-tight">{{ act.description }}</p>
                    </div>
                </div>

                <div v-if="!telemetry.recentActivity || telemetry.recentActivity.length === 0" class="text-center py-4 text-slate-400 text-xs">
                    No audit records yet
                </div>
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
