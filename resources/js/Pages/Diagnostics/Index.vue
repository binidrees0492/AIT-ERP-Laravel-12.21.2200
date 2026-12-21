<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    db_connected: { type: Boolean, default: false },
    db_latency_ms: { type: Number, default: 0 },
    db_name: { type: String, default: '' },
    db_error: { type: String, default: null },
    tables: { type: Array, default: () => [] },
    directories: { type: Object, default: () => ({}) },
    php_version: { type: String, default: '' },
    extensions: { type: Object, default: () => ({}) },
    routes_count: { type: Number, default: 0 },
    server_software: { type: String, default: '' },
});

const toast = useToast();
const isPinging = ref(false);
const liveLatency = ref(props.db_latency_ms);

const triggerPing = async () => {
    isPinging.value = true;
    try {
        const res = await axios.get('/api/diagnostics/ping');
        liveLatency.value = res.data.latency_ms;
        toast.success(`DB Ping OK: ${res.data.latency_ms}ms (${res.data.orders_count} orders)`);
    } catch {
        toast.error('DB Ping failed.');
    } finally {
        isPinging.value = false;
    }
};
</script>

<template>
    <Head title="System Diagnostics & Health" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-lg font-bold text-slate-900 tracking-tight flex items-center gap-2">
                        <i class="fa-solid fa-stethoscope text-teal-600"></i>
                        <span>System Diagnostics & Route Health</span>
                    </h1>
                    <p class="text-[11px] text-slate-500">Database connectivity telemetry, table integrity audit, directory permissions & PHP runtime status</p>
                </div>
                <button
                    @click="triggerPing"
                    :disabled="isPinging"
                    class="px-3 py-1 bg-teal-600 hover:bg-teal-700 text-white rounded font-medium text-xs flex items-center gap-1.5 shadow-2xs"
                >
                    <i class="fa-solid fa-bolt" :class="{ 'animate-spin': isPinging }"></i> Live DB Ping
                </button>
            </div>
        </template>

        <div class="space-y-3 max-w-[1600px] mx-auto pb-8">
            <!-- Compact Standard KPI Tiles -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-emerald-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Database Status</span>
                    <div class="flex items-center gap-1.5 mt-1">
                        <span class="w-2 h-2 rounded-full" :class="db_connected ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500'"></span>
                        <span class="text-sm font-bold font-mono" :class="db_connected ? 'text-emerald-700' : 'text-rose-700'">
                            {{ db_connected ? 'Connected' : 'Error' }}
                        </span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-teal-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Query Latency</span>
                    <span class="text-base font-extrabold text-teal-700 font-mono">{{ liveLatency }} ms</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-indigo-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Core Tables Verified</span>
                    <span class="text-base font-extrabold text-indigo-700 font-mono">{{ tables.filter(t => t.exists).length }} / {{ tables.length }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-sky-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Registered Routes</span>
                    <span class="text-base font-extrabold text-sky-700 font-mono">{{ routes_count }}</span>
                </div>

                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-amber-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">PHP Runtime</span>
                    <span class="text-base font-extrabold text-amber-700 font-mono">{{ php_version }}</span>
                </div>
            </div>

            <!-- Two-Column Grid: Tables Matrix & Runtime Environment -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                <!-- Table Integrity Grid (2 Cols) -->
                <div class="lg:col-span-2 bg-white rounded-lg border border-slate-200 p-3 shadow-xs space-y-2">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-1.5">
                        <span class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                            <i class="fa-solid fa-table text-teal-600"></i> Core ERP Database Tables Integrity
                        </span>
                        <span class="text-[11px] font-mono text-slate-500">Database: {{ db_name }}</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 text-xs">
                        <div
                            v-for="tbl in tables"
                            :key="tbl.table_name"
                            class="p-2 rounded border flex items-center justify-between transition-colors"
                            :class="tbl.exists ? 'bg-slate-50/70 border-slate-200 hover:bg-teal-50/20' : 'bg-rose-50 border-rose-200'"
                        >
                            <div class="truncate mr-2">
                                <span class="font-mono text-[11px] font-semibold text-slate-800 block truncate">{{ tbl.table_name }}</span>
                                <span class="text-[10px] text-slate-500 font-mono">{{ tbl.row_count }} rows</span>
                            </div>
                            <span v-if="tbl.exists" class="text-emerald-600 text-xs shrink-0"><i class="fa-solid fa-circle-check"></i></span>
                            <span v-else class="text-rose-600 text-xs shrink-0"><i class="fa-solid fa-circle-xmark"></i></span>
                        </div>
                    </div>
                </div>

                <!-- Environment & Permissions Grid (1 Col) -->
                <div class="space-y-3">
                    <!-- Directory Permissions -->
                    <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-xs space-y-2 text-xs">
                        <div class="border-b border-slate-200 pb-1 font-bold text-slate-900 flex items-center gap-1.5">
                            <i class="fa-solid fa-folder-tree text-indigo-600"></i> Storage Directories
                        </div>
                        <div class="space-y-1.5">
                            <div v-for="(writable, dir) in directories" :key="dir" class="flex items-center justify-between font-mono text-[11px]">
                                <span class="text-slate-600 truncate">{{ dir }}</span>
                                <span class="px-1.5 py-0.2 rounded font-sans text-[10px] font-semibold" :class="writable ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
                                    {{ writable ? 'Writable' : 'Read-Only' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- PHP Extensions -->
                    <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-xs space-y-2 text-xs">
                        <div class="border-b border-slate-200 pb-1 font-bold text-slate-900 flex items-center gap-1.5">
                            <i class="fa-solid fa-microchip text-teal-600"></i> PHP Modules & Extensions
                        </div>
                        <div class="grid grid-cols-2 gap-1.5 font-mono text-[11px]">
                            <div v-for="(loaded, ext) in extensions" :key="ext" class="flex items-center justify-between p-1 bg-slate-50 rounded border border-slate-200">
                                <span class="text-slate-700">{{ ext }}</span>
                                <i class="fa-solid" :class="loaded ? 'fa-check text-emerald-600' : 'fa-xmark text-rose-600'"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
