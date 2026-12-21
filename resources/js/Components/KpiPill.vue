<script setup>
import { computed } from 'vue';

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    value: {
        type: [String, Number],
        default: 0,
    },
    color: {
        type: String,
        default: '#2563eb', // Hex color from database or semantic default
    },
    icon: {
        type: String,
        default: '',
    },
    active: {
        type: Boolean,
        default: false,
    },
    clickable: {
        type: Boolean,
        default: true,
    },
    hideZero: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['click']);

const isZero = computed(() => {
    if (props.value === null || props.value === undefined || props.value === '') {
        return true;
    }
    if (typeof props.value === 'number') {
        return props.value === 0;
    }
    const str = String(props.value).trim();
    if (str === '0') {
        return true;
    }
    const numeric = Number(str.replace(/[^0-9.-]/g, ''));
    return !Number.isNaN(numeric) && numeric === 0 && /[0-9]/.test(str);
});

const darkenHex = (hex, factor = 0.28) => {
    if (!hex || typeof hex !== 'string' || !hex.startsWith('#')) {
        return '#1e293b';
    }
    const normalized = hex.length === 4
        ? `#${hex[1]}${hex[1]}${hex[2]}${hex[2]}${hex[3]}${hex[3]}`
        : hex;
    if (normalized.length !== 7) {
        return hex;
    }
    const r = Math.max(0, Math.round(parseInt(normalized.slice(1, 3), 16) * (1 - factor)));
    const g = Math.max(0, Math.round(parseInt(normalized.slice(3, 5), 16) * (1 - factor)));
    const b = Math.max(0, Math.round(parseInt(normalized.slice(5, 7), 16) * (1 - factor)));
    return `rgb(${r}, ${g}, ${b})`;
};

const pillStyle = computed(() => {
    const c = props.color || '#2563eb';
    return {
        backgroundColor: props.active ? `${c}2b` : `${c}1a`,
        borderColor: props.active ? c : `${c}55`,
        boxShadow: props.active ? `0 0 0 2px ${c}30` : undefined,
    };
});

const labelColor = computed(() => darkenHex(props.color || '#2563eb', 0.3));
</script>

<template>
    <button
        v-if="!(hideZero && isZero)"
        type="button"
        @click="clickable && emit('click')"
        :class="[
            'inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full border shadow-sm transition-all select-none max-w-full',
            clickable ? 'cursor-pointer hover:shadow-md hover:-translate-y-0.5 active:scale-[0.98]' : 'cursor-default',
        ]"
        :style="pillStyle"
    >
        <i v-if="icon" :class="['fa-solid', icon, 'text-[11px] shrink-0']" :style="{ color: labelColor }"></i>
        <span class="text-xs font-bold whitespace-nowrap truncate" :style="{ color: labelColor }">
            {{ label }}
        </span>
        <span
            class="px-2.5 py-0.5 rounded-full text-xs sm:text-[13px] font-extrabold tabular-nums font-mono bg-slate-900 text-white border border-slate-800 leading-tight shrink-0 shadow-xs"
        >
            {{ value }}
        </span>
    </button>
</template>
