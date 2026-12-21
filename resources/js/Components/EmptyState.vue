<script setup>
defineProps({
    title: {
        type: String,
        default: 'No Records Found',
    },
    description: {
        type: String,
        default: 'Get started by creating a new entry or importing data.',
    },
    icon: {
        type: String,
        default: 'fa-regular fa-folder-open',
    },
    actionText: {
        type: String,
        default: '',
    },
    actionIcon: {
        type: String,
        default: '',
    },
});

defineEmits(['action']);
</script>

<template>
    <div class="py-12 px-4 text-center flex flex-col items-center justify-center">
        <div class="w-16 h-16 rounded-2xl bg-slate-100 border border-slate-200 text-slate-500 flex items-center justify-center text-2xl mb-4 shadow-xs">
            <i :class="icon"></i>
        </div>
        <h4 class="text-base font-bold text-slate-900 mb-1.5">{{ title }}</h4>
        <p class="text-xs text-slate-500 max-w-sm mb-6 leading-relaxed">{{ description }}</p>
        
        <slot name="action">
            <button
                v-if="actionText"
                @click="$emit('action')"
                type="button"
                class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-gradient-to-r from-teal-500 to-cyan-600 hover:from-teal-600 hover:to-cyan-700 shadow-sm shadow-teal-500/20 transition-all flex items-center gap-2 cursor-pointer"
            >
                <i v-if="actionIcon" :class="actionIcon"></i>
                <span>{{ actionText }}</span>
            </button>
        </slot>
    </div>
</template>
