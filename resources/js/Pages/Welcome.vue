<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    canLogin: {
        type: Boolean,
        default: true,
    },
    canRegister: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const appSettings = computed(() => page.props.app_settings || {});
const companyLogo = computed(() => appSettings.value.logo ? `/${appSettings.value.logo}` : '/uploads/core/logo_1791015813.jpg');
const appName = computed(() => appSettings.value.name || 'AIT ERP v.12.19.1500');
const user = computed(() => page.props.auth?.user);

const modules = [
    {
        title: 'Batch Order Importer',
        desc: 'Lightning-fast Excel & CSV file ingestion with automatic header detection, SKU mapping, and duplicate suppression.',
        icon: 'fa-solid fa-file-import',
        badge: 'Module 1 (Priority)',
        color: 'from-emerald-500/20 to-teal-500/20 text-teal-400 border-teal-500/30',
    },
    {
        title: 'Real-Time Activity Board',
        desc: 'Visual Kanban workflow tracking orders through Drawing, Heatweld, Stitching, and Quality Inspection with instant updates.',
        icon: 'fa-solid fa-list-check',
        badge: 'Module 2 (Up Next)',
        color: 'from-cyan-500/20 to-blue-500/20 text-cyan-400 border-cyan-500/30',
    },
    {
        title: 'BOM & Material Yield',
        desc: 'Automated square-inch material conversion, fabric yardage calculation, and real-time scrap reconciliation.',
        icon: 'fa-solid fa-cubes-stacked',
        badge: 'Core Engine',
        color: 'from-amber-500/20 to-orange-500/20 text-amber-400 border-amber-500/30',
    },
    {
        title: 'Logistics 2.0 & Tracking',
        desc: 'Purchase order generation, auto-inventory issuance, printable packing slips, and courier manifest synchronization.',
        icon: 'fa-solid fa-truck-fast',
        badge: 'Logistics Suite',
        color: 'from-indigo-500/20 to-purple-500/20 text-indigo-400 border-indigo-500/30',
    },
];
</script>

<template>
    <Head :title="`Enterprise Manufacturing & Operations Portal • ${appName}`" />

    <div class="min-h-screen bg-slate-950 text-slate-100 selection:bg-teal-500 selection:text-white flex flex-col relative overflow-hidden font-sans">
        <!-- Ambient Radial Light -->
        <div class="pointer-events-none fixed inset-0 overflow-hidden z-0">
            <div class="absolute -top-[20%] left-[10%] w-[700px] h-[700px] rounded-full bg-teal-500/15 blur-[160px]"></div>
            <div class="absolute top-[35%] -right-[15%] w-[800px] h-[800px] rounded-full bg-cyan-500/10 blur-[180px]"></div>
            <div class="absolute -bottom-[20%] left-[30%] w-[600px] h-[600px] rounded-full bg-indigo-500/10 blur-[150px]"></div>
        </div>

        <!-- Technical Background Grid -->
        <div 
            class="pointer-events-none fixed inset-0 z-0 opacity-[0.04] bg-[linear-gradient(to_right,#ffffff_1px,transparent_1px),linear-gradient(to_bottom,#ffffff_1px,transparent_1px)] bg-[size:48px_48px]"
            style="mask-image: radial-gradient(ellipse 70% 60% at 50% 40%, #000 60%, transparent 100%); -webkit-mask-image: radial-gradient(ellipse 70% 60% at 50% 40%, #000 60%, transparent 100%);"
        ></div>

        <!-- Navbar -->
        <header class="relative z-20 w-full border-b border-slate-800/80 bg-slate-950/70 backdrop-blur-md sticky top-0">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
                <!-- Brand -->
                <div class="flex items-center gap-3.5">
                    <div class="w-11 h-11 rounded-xl bg-slate-900 border border-slate-700/80 p-1.5 shadow-md flex items-center justify-center">
                        <img :src="companyLogo" :alt="appName" class="w-full h-full object-contain" />
                    </div>
                    <div>
                        <span class="text-lg font-bold tracking-tight text-white block leading-tight">{{ appName }}</span>
                        <span class="text-[11px] text-teal-400 font-medium tracking-wider uppercase block">Operations Platform</span>
                    </div>
                </div>

                <!-- Right Side Navigation Actions -->
                <div class="flex items-center gap-3">
                    <div class="hidden sm:flex items-center gap-2 px-3 py-1 rounded-full bg-slate-900/80 border border-slate-800 text-xs text-slate-400 font-mono">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>System Online • MySQL 8.0</span>
                    </div>

                    <Link
                        v-if="user"
                        :href="route('dashboard')"
                        class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-teal-500 to-cyan-600 hover:from-teal-400 hover:to-cyan-500 transition-all shadow-md shadow-teal-500/20 flex items-center gap-2"
                    >
                        <i class="fa-solid fa-chart-line"></i>
                        <span>Go to Dashboard ({{ user.name }})</span>
                    </Link>
                    <Link
                        v-else
                        :href="route('login')"
                        class="px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-teal-500 to-cyan-600 hover:from-teal-400 hover:to-cyan-500 transition-all shadow-md shadow-teal-500/25 flex items-center gap-2 group cursor-pointer"
                    >
                        <span>Access Portal</span>
                        <i class="fa-solid fa-arrow-right text-xs transition-transform duration-200 group-hover:translate-x-1"></i>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Hero Section -->
        <main class="relative z-10 flex-1 flex flex-col justify-center max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 sm:py-24">
            <!-- Hero Header -->
            <div class="text-center max-w-3xl mx-auto">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-teal-500/10 border border-teal-500/30 text-teal-400 text-xs font-semibold tracking-wide uppercase mb-6 backdrop-blur-sm">
                    <i class="fa-solid fa-sparkles text-amber-400"></i>
                    <span>Vue 3 + Inertia Single Page Architecture</span>
                </div>

                <h1 class="text-4xl sm:text-6xl font-extrabold tracking-tight text-white leading-[1.15]">
                    Seamless, Real-Time
                    <span class="block bg-gradient-to-r from-teal-400 via-cyan-400 to-blue-400 bg-clip-text text-transparent">
                        Manufacturing ERP
                    </span>
                </h1>

                <p class="mt-6 text-base sm:text-lg text-slate-400 leading-relaxed max-w-2xl mx-auto">
                    Transforming legacy batch processing into a snappy, zero-reload experience.
                    Import multi-order Excel spreadsheets, monitor live pipeline stages, and sync production BOM in real time.
                </p>

                <!-- Action CTA Buttons -->
                <div class="mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
                    <Link
                        :href="user ? route('dashboard') : route('login')"
                        class="w-full sm:w-auto px-8 py-4 rounded-xl font-semibold text-base text-white bg-gradient-to-r from-teal-500 via-teal-600 to-cyan-600 hover:from-teal-400 hover:to-cyan-500 shadow-xl shadow-teal-500/30 transition-all duration-200 flex items-center justify-center gap-3 cursor-pointer group"
                    >
                        <span>{{ user ? 'Launch Operational Dashboard' : 'Sign In to Operations Portal' }}</span>
                        <i class="fa-solid fa-arrow-right text-sm transition-transform duration-200 group-hover:translate-x-1"></i>
                    </Link>

                    <a
                        href="#modules"
                        class="w-full sm:w-auto px-6 py-4 rounded-xl font-semibold text-base text-slate-300 bg-slate-900/80 hover:bg-slate-800 border border-slate-800 hover:border-slate-700 transition-all flex items-center justify-center gap-2"
                    >
                        <i class="fa-solid fa-layer-group text-slate-400"></i>
                        <span>Explore Migration Roadmap</span>
                    </a>
                </div>
            </div>

            <!-- Features / Modules Grid -->
            <section id="modules" class="mt-24">
                <div class="text-center mb-12">
                    <h2 class="text-xs uppercase tracking-widest text-teal-400 font-bold mb-2">Step-by-Step Modernization</h2>
                    <p class="text-2xl sm:text-3xl font-bold text-white tracking-tight">Structured Module Implementation</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div
                        v-for="(mod, i) in modules"
                        :key="i"
                        class="p-6 rounded-2xl bg-slate-900/70 border border-slate-800 hover:border-slate-700 transition-all duration-300 flex flex-col justify-between group hover:-translate-y-1 hover:shadow-xl hover:shadow-black/40"
                    >
                        <div>
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-12 h-12 rounded-xl bg-gradient-to-br flex items-center justify-center border" :class="mod.color">
                                    <i :class="mod.icon" class="text-lg"></i>
                                </div>
                                <span class="px-2.5 py-1 rounded-md text-[10px] font-mono font-medium border bg-slate-800/80 text-slate-300 border-slate-700">
                                    {{ mod.badge }}
                                </span>
                            </div>
                            <h3 class="text-base font-bold text-white mb-2 group-hover:text-teal-300 transition-colors">
                                {{ mod.title }}
                            </h3>
                            <p class="text-xs text-slate-400 leading-relaxed">
                                {{ mod.desc }}
                            </p>
                        </div>

                        <div class="mt-6 pt-4 border-t border-slate-800/80 flex items-center justify-between text-xs text-slate-500 font-mono">
                            <span>Ready to build</span>
                            <i class="fa-solid fa-chevron-right text-[10px] text-teal-400 transition-transform group-hover:translate-x-1"></i>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- Footer -->
        <footer class="relative z-10 border-t border-slate-800/80 bg-slate-950/90 py-8 text-center text-xs text-slate-500">
            <div class="max-w-7xl mx-auto px-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-2">
                    <span class="font-bold text-slate-400">{{ appName }}</span>
                    <span>&copy; {{ new Date().getFullYear() }} • Enterprise Operations</span>
                </div>
                <div class="flex items-center gap-4 text-slate-400">
                    <Link :href="route('login')" class="hover:text-teal-400 transition-colors">Portal Login</Link>
                    <span>•</span>
                    <span class="font-mono text-slate-500">Zero-Reload Vue 3 + Inertia</span>
                </div>
            </div>
        </footer>
    </div>
</template>
