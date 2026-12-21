<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    value: {
        type: [String, Number],
        required: true,
    },
    subtitle: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        default: 'fa-solid fa-chart-simple',
    },
    color: {
        type: String,
        default: 'indigo', // primary, accent, success, warning, danger, secondary, indigo, teal, cyan
    },
    trend: {
        type: String,
        default: '',
    },
    trendType: {
        type: String,
        default: 'positive', // positive, negative, neutral
    },
    clickable: {
        type: Boolean,
        default: false,
    },
    active: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['click']);

const colorClasses = computed(() => {
    const map = {
        primary: {
            iconBg: 'bg-indigo-50 border-indigo-200 text-indigo-600',
            activeRing: 'border-indigo-500 ring-2 ring-indigo-500/20 bg-indigo-50/30',
        },
        indigo: {
            iconBg: 'bg-indigo-50 border-indigo-200 text-indigo-600',
            activeRing: 'border-indigo-500 ring-2 ring-indigo-500/20 bg-indigo-50/30',
        },
        accent: {
            iconBg: 'bg-cyan-50 border-cyan-200 text-cyan-600',
            activeRing: 'border-cyan-500 ring-2 ring-cyan-500/20 bg-cyan-50/30',
        },
        cyan: {
            iconBg: 'bg-cyan-50 border-cyan-200 text-cyan-600',
            activeRing: 'border-cyan-500 ring-2 ring-cyan-500/20 bg-cyan-50/30',
        },
        teal: {
            iconBg: 'bg-teal-50 border-teal-200 text-teal-600',
            activeRing: 'border-teal-500 ring-2 ring-teal-500/20 bg-teal-50/30',
        },
        success: {
            iconBg: 'bg-emerald-50 border-emerald-200 text-emerald-600',
            activeRing: 'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/30',
        },
        emerald: {
            iconBg: 'bg-emerald-50 border-emerald-200 text-emerald-600',
            activeRing: 'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/30',
        },
        warning: {
            iconBg: 'bg-amber-50 border-amber-200 text-amber-600',
            activeRing: 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/30',
        },
        amber: {
            iconBg: 'bg-amber-50 border-amber-200 text-amber-600',
            activeRing: 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/30',
        },
        danger: {
            iconBg: 'bg-rose-50 border-rose-200 text-rose-600',
            activeRing: 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/30',
        },
        rose: {
            iconBg: 'bg-rose-50 border-rose-200 text-rose-600',
            activeRing: 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/30',
        },
        secondary: {
            iconBg: 'bg-slate-100 border-slate-200 text-slate-600',
            activeRing: 'border-slate-500 ring-2 ring-slate-500/20 bg-slate-50',
        },
    };
    return map[props.color] || map.indigo;
});
</script>

<template>
    <div 
        @click="clickable ? $emit('click') : null"
        :class="[
            active ? colorClasses.activeRing : 'border-slate-200 bg-white hover:border-slate-300',
            clickable ? 'cursor-pointer hover:shadow-md hover:-translate-y-0.5 select-none' : ''
        ]"
        class="p-3 rounded-xl border shadow-xs relative overflow-hidden group transition-all duration-200"
    >
        <div class="flex items-center justify-between mb-1">
            <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider font-mono">{{ title }}</span>
            <div class="flex items-center gap-1.5">
                <span v-if="active" class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-ping"></span>
                <div class="w-7 h-7 rounded-lg border flex items-center justify-center text-xs shadow-2xs transition-transform group-hover:scale-105" :class="colorClasses.iconBg">
                    <i :class="icon"></i>
                </div>
            </div>
        </div>
        <div class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900 font-mono">
            {{ value }}
        </div>
        <div v-if="subtitle || trend" class="mt-1 text-[11px] text-slate-500 flex items-center gap-1.5 font-mono">
            <span v-if="trend" :class="trendType === 'positive' ? 'text-emerald-600' : (trendType === 'negative' ? 'text-rose-600' : 'text-slate-500')" class="font-semibold flex items-center">
                <i v-if="trendType === 'positive'" class="fa-solid fa-arrow-trend-up mr-1 text-[9px]"></i>
                <i v-else-if="trendType === 'negative'" class="fa-solid fa-arrow-trend-down mr-1 text-[9px]"></i>
                {{ trend }}
            </span>
            <span v-if="subtitle" class="truncate">{{ subtitle }}</span>
        </div>
    </div>
</template>
