<script setup>
import { usePage, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const appSettings = computed(() => page.props.app_settings || {});
const companyLogo = computed(() => appSettings.value.logo ? `/${appSettings.value.logo}` : '/uploads/core/logo_1791015813.jpg');
const appName = computed(() => appSettings.value.name || 'AIT ERP v.12.19.1500');
</script>

<template>
    <div class="min-h-screen relative flex flex-col justify-center items-center py-12 px-4 sm:px-6 lg:px-8 overflow-hidden bg-slate-900 text-slate-100 select-none">
        <!-- Radial Ambient Glows -->
        <div class="pointer-events-none fixed inset-0 overflow-hidden z-0">
            <div class="absolute -top-[25%] -left-[10%] w-[600px] h-[600px] rounded-full bg-teal-500/15 blur-[120px]"></div>
            <div class="absolute top-[40%] -right-[15%] w-[650px] h-[650px] rounded-full bg-cyan-500/12 blur-[140px]"></div>
            <div class="absolute -bottom-[20%] left-[25%] w-[550px] h-[550px] rounded-full bg-indigo-500/10 blur-[130px]"></div>
        </div>

        <!-- Subtle Technical Grid Overlay -->
        <div 
            class="pointer-events-none fixed inset-0 z-0 opacity-[0.035] bg-[linear-gradient(to_right,#ffffff_1px,transparent_1px),linear-gradient(to_bottom,#ffffff_1px,transparent_1px)] bg-[size:40px_40px]"
            style="mask-image: radial-gradient(ellipse 60% 50% at 50% 50%, #000 70%, transparent 100%); -webkit-mask-image: radial-gradient(ellipse 60% 50% at 50% 50%, #000 70%, transparent 100%);"
        ></div>

        <!-- Watermark in Background -->
        <div class="pointer-events-none fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[70vmin] h-[70vmin] opacity-[0.03] z-0 flex items-center justify-center">
            <img :src="companyLogo" alt="" class="max-w-full max-h-full object-contain filter grayscale" />
        </div>

        <!-- Content Container -->
        <div class="relative z-10 w-full max-w-md">
            <slot />
        </div>

        <!-- Footer Notice -->
        <div class="relative z-10 mt-8 text-center text-xs text-slate-500 font-mono flex items-center gap-2 justify-center">
            <span class="inline-block w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
            <span>Enterprise ERP Suite • Powered by Laravel & Vue 3</span>
        </div>
    </div>
</template>
