<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: Number,
        default: 403,
    },
    message: {
        type: String,
        default: 'You do not have permission to access this module or resource.',
    },
    requested_url: {
        type: String,
        default: '',
    },
    module_key: {
        type: String,
        default: '',
    },
    ip_address: {
        type: String,
        default: '',
    },
    location: {
        type: String,
        default: '',
    },
    timestamp: {
        type: String,
        default: '',
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user || null);
const appName = computed(() => page.props.app_settings?.name || 'AIT ERP v.12.19.1500');

const goBack = () => {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.href = '/dashboard';
    }
};
</script>

<template>
    <Head :title="`403 Access Restricted — ${appName}`" />

    <div class="min-h-screen bg-slate-50 text-slate-900 flex flex-col items-center justify-center p-4 sm:p-6 relative overflow-hidden">
        <!-- Subtle Decorative Backdrop -->
        <div class="pointer-events-none fixed inset-0 overflow-hidden">
            <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-rose-100/60 blur-3xl"></div>
            <div class="absolute -bottom-24 -left-24 w-96 h-96 rounded-full bg-indigo-100/60 blur-3xl"></div>
        </div>

        <div class="relative w-full max-w-2xl bg-white border border-slate-200 rounded-3xl shadow-xl overflow-hidden">
            <!-- Top Accent Bar -->
            <div class="h-1.5 w-full bg-gradient-to-r from-rose-500 via-amber-500 to-indigo-600"></div>

            <div class="p-6 sm:p-10 space-y-6">
                <!-- Hero Icon & Status Pill -->
                <div class="flex flex-col items-center text-center space-y-4">
                    <div class="relative">
                        <div class="w-20 h-20 rounded-2xl bg-rose-50 border border-rose-200 flex items-center justify-center text-rose-600 shadow-sm">
                            <i class="fa-solid fa-shield-halved text-4xl"></i>
                        </div>
                        <span class="absolute -bottom-2 -right-2 w-8 h-8 rounded-xl bg-amber-500 text-white flex items-center justify-center shadow-md border-2 border-white">
                            <i class="fa-solid fa-lock text-xs"></i>
                        </span>
                    </div>

                    <div class="space-y-1.5">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-black tracking-wider uppercase bg-rose-50 text-rose-700 border border-rose-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-600 animate-pulse"></span>
                            HTTP 403 &bull; Access Restricted
                        </span>
                        <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                            Clearance Required
                        </h1>
                        <p class="text-sm text-slate-600 max-w-lg mx-auto leading-relaxed">
                            {{ message }}
                        </p>
                    </div>
                </div>

                <!-- Security Context Card -->
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 sm:p-5 space-y-3 text-xs">
                    <div class="flex items-center justify-between border-b border-slate-200/80 pb-2.5">
                        <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px] flex items-center gap-2">
                            <i class="fa-solid fa-fingerprint text-indigo-600"></i>
                            Security &amp; Audit Context
                        </span>
                        <span class="font-mono text-[10px] text-slate-400">Logged to Activity Trail</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="bg-white border border-slate-200/80 rounded-xl p-3">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Account</div>
                            <div class="font-bold text-slate-800 mt-0.5 truncate">
                                {{ user ? user.name : 'Unauthenticated Guest' }}
                            </div>
                            <div class="text-[11px] text-slate-500 truncate">
                                {{ user ? `${user.role_name || 'Staff'} • ${user.email}` : 'Sign in required' }}
                            </div>
                        </div>

                        <div class="bg-white border border-slate-200/80 rounded-xl p-3">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Origin &amp; Location</div>
                            <div class="font-mono font-bold text-slate-800 mt-0.5 truncate">
                                {{ ip_address || '127.0.0.1' }}
                            </div>
                            <div class="text-[11px] text-slate-500 truncate flex items-center gap-1">
                                <i class="fa-solid fa-location-dot text-rose-500 text-[10px]"></i>
                                <span>{{ location || 'Localhost (Loopback)' }}</span>
                            </div>
                        </div>

                        <div v-if="requested_url" class="sm:col-span-2 bg-white border border-slate-200/80 rounded-xl p-3 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Requested Resource</div>
                                <div class="font-mono text-[11px] text-indigo-700 font-semibold truncate mt-0.5">
                                    {{ requested_url }}
                                </div>
                            </div>
                            <span v-if="module_key" class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono text-[10px] font-bold shrink-0">
                                {{ module_key }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-1">
                    <Link
                        href="/dashboard"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition"
                    >
                        <i class="fa-solid fa-house"></i>
                        <span>Return to Dashboard</span>
                    </Link>

                    <button
                        type="button"
                        @click="goBack"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold shadow-2xs transition cursor-pointer"
                    >
                        <i class="fa-solid fa-arrow-left"></i>
                        <span>Go Back</span>
                    </button>

                    <Link
                        v-if="!user"
                        href="/login"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-2xs transition"
                    >
                        <i class="fa-solid fa-right-to-bracket"></i>
                        <span>Sign In</span>
                    </Link>
                </div>

                <p class="text-center text-[11px] text-slate-400">
                    Need access to this module? Ask a Super Administrator to enable it in <strong class="text-slate-600">Users &amp; Access Governance</strong>.
                    <span v-if="timestamp" class="block mt-0.5 font-mono text-[10px]">{{ timestamp }}</span>
                </p>
            </div>
        </div>
    </div>
</template>
