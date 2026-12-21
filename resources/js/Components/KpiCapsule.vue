<script setup>
import { computed } from 'vue';

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    value: {
        type: [String, Number],
        default: '',
    },
    numericValue: {
        type: Number,
        default: null,
    },
    icon: {
        type: String,
        default: '',
    },
    color: {
        type: String,
        default: '', // Optional backend hex color (stage/person)
    },
    textColor: {
        type: String,
        default: '', // Optional backend font color
    },
    variant: {
        type: String,
        default: 'indigo', // 'teal' | 'sky' | 'rose' | 'emerald' | 'violet' | 'indigo' | 'amber' | 'slate'
    },
    hideWhenZero: {
        type: Boolean,
        default: true,
    },
    title: {
        type: String,
        default: '',
    },
});

const isZero = computed(() => {
    if (props.numericValue !== null && props.numericValue !== undefined) {
        return Number(props.numericValue) === 0;
    }
    if (typeof props.value === 'number') {
        return props.value === 0;
    }
    const str = String(props.value ?? '').replace(/[$,\s+()-]/g, '');
    if (str === '' || str === '0' || str === '0.00') return true;
    const parsed = Number(str);
    return !Number.isNaN(parsed) && parsed === 0 && /^[0-9.]+$/.test(str);
});

const shouldShow = computed(() => {
    if (!props.hideWhenZero) return true;
    return !isZero.value;
});

const paletteClasses = computed(() => {
    if (props.color) {
        return { outer: '', iconBox: '', divider: '', text: '' };
    }
    switch (props.variant) {
        case 'teal':
            return {
                outer: 'bg-teal-50/90 border-teal-200 text-teal-800',
                iconBox: 'bg-teal-600 text-white',
                divider: 'bg-teal-200',
                text: 'text-teal-800',
            };
        case 'sky':
            return {
                outer: 'bg-sky-50/90 border-sky-200 text-sky-800',
                iconBox: 'bg-sky-600 text-white',
                divider: 'bg-sky-200',
                text: 'text-sky-800',
            };
        case 'emerald':
            return {
                outer: 'bg-emerald-50/90 border-emerald-200 text-emerald-800',
                iconBox: 'bg-emerald-600 text-white',
                divider: 'bg-emerald-200',
                text: 'text-emerald-800',
            };
        case 'amber':
            return {
                outer: 'bg-amber-50/90 border-amber-200 text-amber-800',
                iconBox: 'bg-amber-600 text-white',
                divider: 'bg-amber-200',
                text: 'text-amber-800',
            };
        case 'rose':
            return {
                outer: 'bg-rose-50/90 border-rose-200 text-rose-800',
                iconBox: 'bg-rose-600 text-white',
                divider: 'bg-rose-200',
                text: 'text-rose-800',
            };
        case 'violet':
            return {
                outer: 'bg-purple-50/90 border-purple-200 text-purple-800',
                iconBox: 'bg-purple-600 text-white',
                divider: 'bg-purple-200',
                text: 'text-purple-800',
            };
        case 'slate':
            return {
                outer: 'bg-slate-50 border-slate-200 text-slate-800',
                iconBox: 'bg-slate-700 text-white',
                divider: 'bg-slate-300',
                text: 'text-slate-800',
            };
        default: // 'indigo' | 'brand'
            return {
                outer: 'bg-indigo-50/90 border-indigo-200 text-indigo-800',
                iconBox: 'bg-indigo-600 text-white',
                divider: 'bg-indigo-200',
                text: 'text-indigo-800',
            };
    }
});

const customOuterStyle = computed(() => {
    if (!props.color) return {};
    return {
        backgroundColor: `${props.color}14`,
        borderColor: `${props.color}45`,
        color: props.textColor || props.color,
    };
});

const customIconBoxStyle = computed(() => {
    if (!props.color) return {};
    return {
        backgroundColor: props.color,
        color: '#ffffff',
    };
});

const customDividerStyle = computed(() => {
    if (!props.color) return {};
    return {
        backgroundColor: `${props.color}40`,
    };
});
</script>

<template>
    <span
        v-if="shouldShow"
        :title="title || (value !== '' ? `${label}: ${value}` : label)"
        :class="paletteClasses.outer"
        :style="customOuterStyle"
        class="inline-flex items-center gap-2 h-8 pl-1.5 pr-3 rounded-full border text-xs font-bold shadow-2xs shrink-0 whitespace-nowrap select-none transition hover:shadow-xs"
    >
        <span
            v-if="icon"
            :class="paletteClasses.iconBox"
            :style="customIconBoxStyle"
            class="inline-flex items-center justify-center w-5 h-5 rounded-md text-[10px] shrink-0"
        >
            <i :class="icon"></i>
        </span>
        <span class="uppercase tracking-wide text-xs font-bold leading-none" :class="paletteClasses.text">
            {{ label }}
        </span>
        <template v-if="value !== '' && value !== null && value !== undefined">
            <span
                :class="paletteClasses.divider"
                :style="customDividerStyle"
                class="w-px h-4 shrink-0"
            ></span>
            <span class="text-xs font-black font-mono leading-none tabular-nums" :class="paletteClasses.text">
                {{ value }}
            </span>
        </template>
    </span>
</template>
