<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        default: '',
    },
    variant: {
        type: String,
        default: 'status', // 'status', 'priority', 'stage', 'pill'
    },
    label: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'sm', // 'xs', 'sm', 'md'
    },
    color: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        default: '',
    },
});

const displayLabel = computed(() => props.label || props.status || 'Active');

const customStyle = computed(() => {
    if (props.color) {
        return {
            backgroundColor: `${props.color}15`,
            borderColor: `${props.color}40`,
            color: props.color,
        };
    }
    return {};
});

const badgeStyle = computed(() => {
    if (props.color) return '';
    const s = String(props.status).toLowerCase();
    
    // Priority badges
    if (props.variant === 'priority' || s.includes('rush') || s.includes('urgent') || s.includes('high')) {
        return 'bg-rose-50 text-rose-700 border-rose-200';
    }
    if (s.includes('medium') || s.includes('priority 2')) {
        return 'bg-amber-50 text-amber-700 border-amber-200';
    }
    if (s.includes('low') || s.includes('standard')) {
        return 'bg-slate-100 text-slate-700 border-slate-200';
    }

    // Status badges
    if (s === 'active' || s === 'completed' || s === 'delivered' || s === 'verified') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    }
    if (s === 'in progress' || s === 'production' || s === 'processing') {
        return 'bg-sky-50 text-sky-700 border-sky-200';
    }
    if (s === 'pending' || s === 'queued' || s === 'hold') {
        return 'bg-amber-50 text-amber-700 border-amber-200';
    }
    if (s === 'cancelled' || s === 'rejected' || s === 'failed') {
        return 'bg-rose-50 text-rose-700 border-rose-200';
    }
    if (s === 'shipped') {
        return 'bg-indigo-50 text-indigo-700 border-indigo-200';
    }

    return 'bg-slate-100 text-slate-700 border-slate-200';
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'xs': return 'px-1.5 py-0.5 text-[9px]';
        case 'md': return 'px-3 py-1 text-xs';
        default: return 'px-2 py-0.5 text-[10px]';
    }
});
</script>

<template>
    <span 
        :class="[badgeStyle, sizeClasses]"
        :style="customStyle"
        class="inline-flex items-center gap-1.5 font-mono font-bold rounded-full border shrink-0 tracking-wide shadow-2xs"
    >
        <i v-if="icon" :class="icon" class="text-[9px] shrink-0"></i>
        <span v-else class="w-1.5 h-1.5 rounded-full bg-current opacity-85 shrink-0"></span>
        <span>{{ displayLabel }}</span>
    </span>
</template>
