<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'primary', // 'primary', 'secondary', 'danger', 'outline', 'ghost', 'accent'
    },
    size: {
        type: String,
        default: 'md', // 'xs', 'sm', 'md', 'lg'
    },
    loading: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    icon: {
        type: String,
        default: '',
    },
    iconPosition: {
        type: String,
        default: 'left', // 'left', 'right'
    },
    type: {
        type: String,
        default: 'button',
    },
});

const variantClasses = computed(() => {
    switch (props.variant) {
        case 'primary':
            return 'bg-gradient-to-r from-teal-500 via-teal-600 to-cyan-600 hover:from-teal-600 hover:to-cyan-700 text-white shadow-sm shadow-teal-500/20 border-transparent';
        case 'secondary':
            return 'bg-white hover:bg-slate-50 text-slate-700 hover:text-slate-900 border-slate-300 hover:border-slate-400 shadow-xs';
        case 'danger':
            return 'bg-gradient-to-r from-rose-600 to-rose-700 hover:from-rose-500 hover:to-rose-600 text-white shadow-sm shadow-rose-500/20 border-transparent';
        case 'outline':
            return 'bg-transparent hover:bg-teal-50 text-teal-700 hover:text-teal-800 border-teal-300 hover:border-teal-400';
        case 'ghost':
            return 'bg-transparent hover:bg-slate-100 text-slate-600 hover:text-slate-900 border-transparent';
        case 'accent':
            return 'bg-gradient-to-r from-cyan-600 to-indigo-600 hover:from-cyan-500 hover:to-indigo-500 text-white shadow-sm shadow-indigo-500/20 border-transparent';
        default:
            return 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50';
    }
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'xs': return 'px-2.5 py-1.5 text-[11px] rounded-lg gap-1.5';
        case 'sm': return 'px-3 py-1.5 text-xs rounded-lg gap-1.5';
        case 'lg': return 'px-6 py-3.5 text-base rounded-xl gap-2.5';
        default: return 'px-4 py-2.5 text-xs sm:text-sm rounded-xl gap-2';
    }
});
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        :class="[
            variantClasses,
            sizeClasses,
            disabled || loading ? 'opacity-50 cursor-not-allowed' : 'active:scale-[0.98] cursor-pointer'
        ]"
        class="inline-flex items-center justify-center font-semibold border transition-all duration-200 select-none group"
    >
        <span v-if="loading" class="w-3.5 h-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin shrink-0"></span>
        <i 
            v-else-if="icon && iconPosition === 'left'" 
            :class="icon" 
            class="shrink-0 transition-transform group-hover:scale-110"
        ></i>

        <span class="truncate"><slot /></span>

        <i 
            v-if="icon && iconPosition === 'right' && !loading" 
            :class="icon" 
            class="shrink-0 transition-transform group-hover:translate-x-0.5"
        ></i>
    </button>
</template>
