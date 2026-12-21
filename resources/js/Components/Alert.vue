<script setup>
import { computed } from 'vue';

const props = defineProps({
    type: {
        type: String,
        default: 'info', // 'success', 'error', 'warning', 'info'
    },
    title: {
        type: String,
        default: '',
    },
    message: {
        type: String,
        default: '',
    },
    dismissible: {
        type: Boolean,
        default: true,
    },
});

defineEmits(['dismiss']);

const config = computed(() => {
    switch (props.type) {
        case 'success':
            return {
                wrap: 'bg-emerald-50 border-emerald-200 text-emerald-800',
                icon: 'fa-solid fa-circle-check text-emerald-600',
            };
        case 'error':
            return {
                wrap: 'bg-rose-50 border-rose-200 text-rose-800',
                icon: 'fa-solid fa-circle-xmark text-rose-600',
            };
        case 'warning':
            return {
                wrap: 'bg-amber-50 border-amber-200 text-amber-800',
                icon: 'fa-solid fa-triangle-exclamation text-amber-600',
            };
        default:
            return {
                wrap: 'bg-sky-50 border-sky-200 text-sky-800',
                icon: 'fa-solid fa-circle-info text-sky-600',
            };
    }
});
</script>

<template>
    <div :class="config.wrap" class="p-4 rounded-xl border flex items-start gap-3 text-xs transition-all shadow-xs">
        <i :class="config.icon" class="text-sm shrink-0 mt-0.5"></i>
        <div class="flex-1 min-w-0">
            <h5 v-if="title" class="font-bold text-slate-900 mb-0.5">{{ title }}</h5>
            <div class="leading-relaxed">
                <slot>{{ message }}</slot>
            </div>
        </div>
        <button
            v-if="dismissible"
            @click="$emit('dismiss')"
            type="button"
            class="text-slate-400 hover:text-slate-700 transition-colors shrink-0 cursor-pointer ml-1"
        >
            <i class="fa-solid fa-xmark text-xs"></i>
        </button>
    </div>
</template>
