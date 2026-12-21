<script setup>
defineProps({
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
    icon: {
        type: String,
        default: '',
    },
    noPadding: {
        type: Boolean,
        default: false,
    },
    headerBorder: {
        type: Boolean,
        default: true,
    },
});
</script>

<template>
    <div class="rounded-2xl bg-white border border-slate-200/90 shadow-sm overflow-hidden relative">
        <!-- Top Highlight Line -->
        <div class="h-0.5 w-full bg-gradient-to-r from-transparent via-slate-200 to-transparent"></div>

        <!-- Card Header -->
        <div 
            v-if="title || $slots.header || $slots.actions" 
            :class="[headerBorder ? 'border-b border-slate-100' : '']"
            class="px-4 py-2.5 flex items-center justify-between gap-3"
        >
            <div class="flex items-center gap-2.5 min-w-0">
                <slot name="header">
                    <div v-if="icon" class="w-7 h-7 rounded-lg bg-teal-50 border border-teal-200 text-teal-700 flex items-center justify-center text-xs shrink-0">
                        <i :class="icon"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs sm:text-sm font-bold text-slate-900 tracking-tight truncate">
                            {{ title }}
                        </h3>
                        <p v-if="subtitle" class="text-[11px] text-slate-500 truncate">
                            {{ subtitle }}
                        </p>
                    </div>
                </slot>
            </div>

            <!-- Header Action Controls -->
            <div v-if="$slots.actions" class="flex items-center gap-2 shrink-0">
                <slot name="actions" />
            </div>
        </div>

        <!-- Card Body -->
        <div :class="noPadding ? '' : 'p-3.5 sm:p-4'">
            <slot />
        </div>

        <!-- Card Footer -->
        <div 
            v-if="$slots.footer" 
            class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between"
        >
            <slot name="footer" />
        </div>
    </div>
</template>
