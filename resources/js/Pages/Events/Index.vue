<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    events: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const searchQuery = ref(props.filters.search || '');
const activeType = ref(props.filters.type || 'all');

const applyFilters = (typeOverride = null) => {
    if (typeOverride !== null) {
        activeType.value = typeOverride;
    }
    router.get(route('events.index'), {
        search: searchQuery.value || undefined,
        type: activeType.value !== 'all' ? activeType.value : undefined,
    }, { preserveState: true, preserveScroll: true });
};

const refreshStream = () => {
    router.reload({ preserveScroll: true });
};

const totalEvents = computed(() => props.events.length);
const authEvents = computed(() => props.events.filter(e => e.source === 'auth' || e.source === 'security_403').length);
const activityEvents = computed(() => props.events.filter(e => e.source === 'app_activity').length);
const prodEvents = computed(() => props.events.filter(e => e.source === 'history').length);
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Live Audit & Event Stream" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            <!-- Header Banner -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-sky-50 border border-sky-200 text-sky-600 flex items-center justify-center text-sm shadow-inner shrink-0">
                        <i class="fa-solid fa-stream"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight">
                                Live Audit &amp; Event Stream
                            </h1>
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Live
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Chronological enterprise event feed capturing stage progressions, assignments, notes, and security audits.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        @click="refreshStream"
                        class="px-3 py-1.5 text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition flex items-center gap-2 font-mono"
                    >
                        <i class="fa-solid fa-rotate-right"></i>
                        <span>Refresh Stream</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Ribbon -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs font-bold text-slate-500">
                        <span>Total Events</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-layer-group"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-slate-900 mt-1 font-mono">{{ totalEvents }}</div>
                    <div class="text-[10px] text-slate-400 font-medium">Logged activities in buffer</div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-sky-500 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs font-bold text-sky-700">
                        <span>Security &amp; Auth</span>
                        <div class="w-6 h-6 rounded bg-sky-50 text-sky-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-sky-600 mt-1 font-mono">{{ authEvents }}</div>
                    <div class="text-[10px] text-sky-600/70 font-medium">Logins, permissions &amp; access</div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-teal-600 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs font-bold text-teal-700">
                        <span>Production &amp; Audits</span>
                        <div class="w-6 h-6 rounded bg-teal-50 text-teal-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-industry"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-teal-600 mt-1 font-mono">{{ prodEvents }}</div>
                    <div class="text-[10px] text-teal-600/70 font-medium">Workflow &amp; stage modifications</div>
                </div>
            </div>

            <!-- Search & Source Filter Ribbon -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 flex-wrap">
                    <button
                        v-for="tab in [
                            { key: 'all', label: 'All Events' },
                            { key: 'app_activity', label: 'User Activity (' + activityEvents + ')' },
                            { key: 'security_403', label: '403 Denied' },
                            { key: 'auth', label: 'Auth' },
                            { key: 'history', label: 'Production' }
                        ]"
                        :key="tab.key"
                        type="button"
                        @click="applyFilters(tab.key)"
                        :class="activeType === tab.key
                            ? 'bg-indigo-600 text-white shadow-2xs'
                            : 'bg-slate-100 hover:bg-slate-200 text-slate-700'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div class="flex items-center gap-3 w-full md:w-auto">
                    <div class="relative w-full md:w-72">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input
                            v-model="searchQuery"
                            @keyup.enter="applyFilters()"
                            type="text"
                            placeholder="Filter by user, IP, location, URL..."
                            class="w-full pl-8 pr-3 py-1.5 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                    <span class="text-xs font-mono text-slate-400 shrink-0">{{ events.length }} Events</span>
                </div>
            </div>

            <!-- Chronological Event Stream -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 space-y-3">
                <div v-if="events.length === 0" class="py-8 text-center text-slate-400 font-mono text-xs">
                    No recent events logged matching query.
                </div>

                <div class="relative pl-5 space-y-2.5 before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-200">
                    <div 
                        v-for="(ev, idx) in events" 
                        :key="idx"
                        class="relative group"
                    >
                        <!-- Timeline Dot -->
                        <span 
                            :class="ev.source === 'security_403' ? 'bg-rose-600 ring-rose-100' : ev.source === 'auth' ? 'bg-sky-500 ring-sky-100' : ev.source === 'app_activity' ? 'bg-emerald-500 ring-emerald-100' : 'bg-indigo-600 ring-indigo-100'"
                            class="absolute -left-[23px] top-2 w-2.5 h-2.5 rounded-full ring-2 transition group-hover:scale-125"
                        ></span>

                        <div class="p-2.5 bg-slate-50/70 hover:bg-slate-50 rounded-lg border border-slate-200/80 transition space-y-1.5 font-mono text-xs">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span 
                                        :class="ev.source === 'security_403' ? 'bg-rose-100 text-rose-800' : ev.source === 'auth' ? 'bg-sky-100 text-sky-800' : ev.source === 'app_activity' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800'"
                                        class="px-1.5 py-0.5 rounded text-[9.5px] font-bold uppercase"
                                    >
                                        {{ ev.source === 'app_activity' ? 'Activity' : ev.source === 'security_403' ? '403 Denied' : ev.source }}
                                    </span>
                                    <span v-if="ev.http_method" class="px-1.5 py-0.5 rounded bg-slate-200/80 text-slate-700 text-[9.5px] font-bold">
                                        {{ ev.http_method }} {{ ev.status_code }}
                                    </span>
                                    <strong class="text-slate-900 font-bold text-xs">{{ ev.event_title }}</strong>
                                    <span v-if="ev.reference" class="text-indigo-600 font-bold text-[11px]">[{{ ev.reference }}]</span>
                                </div>
                                <span class="text-[10px] text-slate-400">{{ ev.timestamp }}</span>
                            </div>

                            <p class="text-slate-600 text-xs">{{ ev.details || 'No additional details provided.' }}</p>

                            <div class="text-[10.5px] text-slate-500 flex items-center flex-wrap gap-x-3 gap-y-1 pt-1.5 border-t border-slate-200/60">
                                <span>User: <strong class="text-slate-800">{{ ev.user || 'System' }}</strong></span>
                                <span v-if="ev.context">&bull; Role/Scope: {{ ev.context }}</span>
                                <span v-if="ev.ip_address" class="inline-flex items-center gap-1 text-slate-700 bg-white px-1.5 py-0.5 rounded border border-slate-200">
                                    <i class="fa-solid fa-network-wired text-[9px] text-indigo-500"></i>
                                    {{ ev.ip_address }}
                                </span>
                                <span v-if="ev.location" class="inline-flex items-center gap-1 text-slate-700 bg-white px-1.5 py-0.5 rounded border border-slate-200">
                                    <i class="fa-solid fa-location-dot text-[9px] text-rose-500"></i>
                                    {{ ev.location }}
                                </span>
                                <span v-if="ev.browser || ev.platform" class="inline-flex items-center gap-1 text-slate-600 bg-white px-1.5 py-0.5 rounded border border-slate-200">
                                    <i :class="ev.device_type === 'Mobile' ? 'fa-solid fa-mobile-screen' : 'fa-solid fa-desktop'" class="text-[9px] text-sky-500"></i>
                                    {{ ev.browser }} &bull; {{ ev.platform }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
