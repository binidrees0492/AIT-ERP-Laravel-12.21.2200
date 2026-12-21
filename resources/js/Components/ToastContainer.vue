<script setup>
import { useToast } from '@/Composables/useToast';

const { toasts, remove } = useToast();

const getIcon = (type) => {
    switch (type) {
        case 'success':
            return 'fa-solid fa-circle-check text-emerald-500';
        case 'error':
            return 'fa-solid fa-circle-xmark text-rose-500';
        case 'warning':
            return 'fa-solid fa-triangle-exclamation text-amber-500';
        case 'info':
        default:
            return 'fa-solid fa-circle-info text-indigo-500';
    }
};

const getBadgeBorder = (type) => {
    switch (type) {
        case 'success':
            return 'border-l-4 border-l-emerald-500 border-slate-200/80 shadow-emerald-500/5';
        case 'error':
            return 'border-l-4 border-l-rose-500 border-slate-200/80 shadow-rose-500/5';
        case 'warning':
            return 'border-l-4 border-l-amber-500 border-slate-200/80 shadow-amber-500/5';
        case 'info':
        default:
            return 'border-l-4 border-l-indigo-500 border-slate-200/80 shadow-indigo-500/5';
    }
};
</script>

<template>
    <div 
        aria-live="assertive" 
        class="fixed top-5 right-5 z-[999999] flex flex-col gap-3 pointer-events-none max-w-sm w-full select-none"
    >
        <TransitionGroup
            enter-active-class="transform ease-out duration-300 transition"
            enter-from-class="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-4"
            enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
            leave-active-class="transition ease-in duration-200"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                :class="[
                    'pointer-events-auto bg-white border rounded-2xl p-4 shadow-xl backdrop-blur-md transition-all flex items-start gap-3.5',
                    getBadgeBorder(toast.type)
                ]"
                role="alert"
            >
                <div class="flex-shrink-0 mt-0.5 text-lg">
                    <i :class="getIcon(toast.type)"></i>
                </div>

                <div class="flex-1 min-w-0">
                    <h5 v-if="toast.title" class="text-xs font-bold text-slate-900 tracking-tight">
                        {{ toast.title }}
                    </h5>
                    <p class="text-xs text-slate-600 mt-0.5 leading-relaxed whitespace-pre-line">
                        {{ toast.message }}
                    </p>
                </div>

                <button
                    type="button"
                    @click="remove(toast.id)"
                    class="flex-shrink-0 text-slate-400 hover:text-slate-700 p-1 rounded-lg hover:bg-slate-100 transition"
                    title="Dismiss"
                >
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
