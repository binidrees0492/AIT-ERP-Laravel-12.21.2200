<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    canResetPassword: {
        type: Boolean,
        default: false,
    },
    status: {
        type: String,
        default: '',
    },
});

const page = usePage();
const appSettings = computed(() => page.props.app_settings || {});
const appName = computed(() => appSettings.value.name || 'AIT ERP');
const appVersion = '12.22.1230';

const showPassword = ref(false);
const selectedWorkspace = ref('Cloud-US-East-01 (Primary)');

const workspaces = [
    'Cloud-US-East-01 (Primary)',
    'Cloud-US-West-02 (DR)',
    'On-Premise-HQ (Local)',
];

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head :title="`Sign In • ${appName}`" />

    <div class="relative min-h-screen w-full overflow-hidden bg-[#080f1a] text-white flex flex-col justify-between select-none">
        <!-- Ambient Background Glows & Glass Panels -->
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <!-- Deep radial glows -->
            <div class="absolute -top-40 left-1/2 -translate-x-1/2 w-[900px] h-[520px] rounded-full bg-cyan-500/10 blur-[120px]"></div>
            <div class="absolute bottom-[-180px] left-[20%] w-[600px] h-[420px] rounded-full bg-indigo-600/15 blur-[120px]"></div>
            <div class="absolute top-[20%] right-[-10%] w-[520px] h-[480px] rounded-full bg-sky-500/10 blur-[110px]"></div>

            <!-- Translucent geometric glass plates (matching reference aesthetic) -->
            <div class="hidden md:block absolute -left-24 bottom-8 w-[340px] h-[260px] rounded-3xl border border-white/10 bg-gradient-to-br from-white/[0.06] to-transparent rotate-[-18deg] backdrop-blur-sm"></div>
            <div class="hidden md:block absolute left-10 bottom-20 w-[260px] h-[220px] rounded-3xl border border-cyan-400/15 bg-gradient-to-tr from-cyan-400/[0.05] to-transparent rotate-[22deg]"></div>
            <div class="hidden md:block absolute right-12 top-24 w-[380px] h-[300px] rounded-3xl border border-white/10 bg-gradient-to-bl from-white/[0.06] to-transparent rotate-[16deg] backdrop-blur-sm"></div>
            <div class="hidden md:block absolute -right-24 bottom-16 w-[320px] h-[280px] rounded-3xl border border-sky-400/15 bg-gradient-to-tl from-sky-400/[0.06] to-transparent rotate-[-14deg]"></div>
            <div class="hidden lg:block absolute left-[18%] top-20 w-[180px] h-[160px] rounded-2xl border border-white/8 bg-white/[0.03] rotate-[30deg]"></div>
            <div class="hidden lg:block absolute right-[24%] top-8 w-[140px] h-[140px] rounded-2xl border border-cyan-300/15 bg-cyan-300/[0.04] rotate-[-25deg]"></div>
        </div>

        <!-- Top Status Bar -->
        <header class="relative z-10 w-full">
            <div class="w-full flex items-center justify-between px-4 sm:px-6 py-2.5 bg-slate-900/55 border-b border-white/10 backdrop-blur-xl shadow-lg shadow-black/25">
                <Link :href="route('home')" class="flex items-center gap-2.5 group">
                    <!-- Hexagonal Node Logo -->
                    <svg class="w-7 h-7 shrink-0" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="aitGradSmall" x1="6" y1="6" x2="42" y2="42" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#22d3ee" />
                                <stop offset="0.55" stop-color="#60a5fa" />
                                <stop offset="1" stop-color="#818cf8" />
                            </linearGradient>
                        </defs>
                        <path d="M24 11L35.25 17.5V30.5L24 37L12.75 30.5V17.5L24 11Z" stroke="url(#aitGradSmall)" stroke-width="3" stroke-linejoin="round"/>
                        <path d="M24 18L29.2 21V27L24 30L18.8 27V21L24 18Z" stroke="url(#aitGradSmall)" stroke-width="2.2" stroke-linejoin="round"/>
                        <circle cx="24" cy="24" r="2.2" fill="#e0f2fe"/>
                        <path d="M24 11V6.5M35.25 17.5L39.2 15.2M35.25 30.5L39.2 32.8M24 37V41.5M12.75 30.5L8.8 32.8M12.75 17.5L8.8 15.2" stroke="url(#aitGradSmall)" stroke-width="2.5" stroke-linecap="round"/>
                        <circle cx="24" cy="5.5" r="2.3" fill="#22d3ee"/>
                        <circle cx="40.2" cy="14.6" r="2.3" fill="#60a5fa"/>
                        <circle cx="40.2" cy="33.4" r="2.3" fill="#818cf8"/>
                        <circle cx="24" cy="42.5" r="2.3" fill="#818cf8"/>
                        <circle cx="7.8" cy="33.4" r="2.3" fill="#60a5fa"/>
                        <circle cx="7.8" cy="14.6" r="2.3" fill="#22d3ee"/>
                    </svg>
                    <span class="text-sm sm:text-base font-bold tracking-wide text-white">AIT ERP</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-white/10 text-slate-300 border border-white/10">
                        v{{ appVersion }}
                    </span>
                </Link>

                <div class="flex items-center gap-2 text-xs text-slate-300">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 shadow-[0_0_8px_rgba(52,211,153,0.9)]"></span>
                    <span class="hidden sm:inline">System Status:</span>
                    <span class="text-slate-100 font-medium">Operational</span>
                </div>
            </div>
        </header>

        <!-- Centered Glassmorphic Login Card -->
        <main class="relative z-10 flex-1 flex items-center justify-center px-4 py-8">
            <div class="relative w-full max-w-[440px] rounded-2xl bg-slate-900/55 border border-white/15 backdrop-blur-2xl shadow-[0_24px_80px_rgba(0,0,0,0.65)] p-7 sm:p-9">
                <!-- Subtle Top/Bottom Edge Highlights -->
                <div class="pointer-events-none absolute -top-px left-10 right-10 h-px bg-gradient-to-r from-transparent via-cyan-300/60 to-transparent"></div>
                <div class="pointer-events-none absolute -bottom-px left-12 right-12 h-px bg-gradient-to-r from-transparent via-sky-400/50 to-transparent"></div>

                <!-- Card Branding Header -->
                <div class="text-center mb-7">
                    <div class="inline-flex items-center justify-center mb-3 drop-shadow-[0_0_24px_rgba(56,189,248,0.45)]">
                        <svg class="w-16 h-16" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="aitGradMain" x1="6" y1="6" x2="42" y2="42" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#22d3ee" />
                                    <stop offset="0.5" stop-color="#60a5fa" />
                                    <stop offset="1" stop-color="#818cf8" />
                                </linearGradient>
                            </defs>
                            <path d="M24 11L35.25 17.5V30.5L24 37L12.75 30.5V17.5L24 11Z" stroke="url(#aitGradMain)" stroke-width="3" stroke-linejoin="round"/>
                            <path d="M24 18L29.2 21V27L24 30L18.8 27V21L24 18Z" stroke="url(#aitGradMain)" stroke-width="2.2" stroke-linejoin="round"/>
                            <circle cx="24" cy="24" r="2.2" fill="#e0f2fe"/>
                            <path d="M24 11V6.5M35.25 17.5L39.2 15.2M35.25 30.5L39.2 32.8M24 37V41.5M12.75 30.5L8.8 32.8M12.75 17.5L8.8 15.2" stroke="url(#aitGradMain)" stroke-width="2.5" stroke-linecap="round"/>
                            <circle cx="24" cy="5.5" r="2.6" fill="#22d3ee"/>
                            <circle cx="40.2" cy="14.6" r="2.6" fill="#60a5fa"/>
                            <circle cx="40.2" cy="33.4" r="2.6" fill="#818cf8"/>
                            <circle cx="24" cy="42.5" r="2.6" fill="#818cf8"/>
                            <circle cx="7.8" cy="33.4" r="2.6" fill="#60a5fa"/>
                            <circle cx="7.8" cy="14.6" r="2.6" fill="#22d3ee"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl sm:text-[28px] font-bold tracking-tight text-white leading-tight">
                        AIT ERP
                    </h1>
                    <p class="mt-1 text-xs font-medium text-slate-300/80">
                        Version {{ appVersion }}
                    </p>
                    <p class="mt-1.5 text-xs text-slate-400">
                        Sign in to access your enterprise workspace
                    </p>
                </div>

                <!-- Status Alert -->
                <div v-if="status" class="mb-5 p-3 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-300 text-xs flex items-center gap-2">
                    <i class="fa-solid fa-circle-check text-emerald-400"></i>
                    <span>{{ status }}</span>
                </div>

                <!-- Validation Error Alert -->
                <div v-if="form.errors.email || form.errors.password" class="mb-5 p-3 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-300 text-xs flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-rose-400"></i>
                    <span>{{ form.errors.email || form.errors.password }}</span>
                </div>

                <form @submit.prevent="submit" class="space-y-4 select-text">
                    <!-- Remote Workspace Selector -->
                    <div>
                        <label for="workspace" class="block text-xs font-medium text-slate-200 mb-1.5">
                            Remote Workspace
                        </label>
                        <div class="relative rounded-lg bg-slate-950/45 border border-white/15 focus-within:border-cyan-400/60 transition">
                            <div class="pointer-events-none absolute inset-y-0 left-0 pl-3 flex items-center text-slate-300">
                                <i class="fa-solid fa-cloud text-xs"></i>
                            </div>
                            <select
                                id="workspace"
                                v-model="selectedWorkspace"
                                class="w-full appearance-none bg-transparent pl-9 pr-9 py-2.5 text-xs sm:text-sm text-slate-100 border-0 focus:ring-0 focus:outline-none cursor-pointer"
                            >
                                <option v-for="ws in workspaces" :key="ws" :value="ws" class="bg-slate-900 text-slate-100">
                                    Select Remote Workspace: {{ ws }}
                                </option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400">
                                <i class="fa-solid fa-chevron-down text-xs"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Username or Email -->
                    <div>
                        <label for="email" class="block text-xs font-medium text-slate-200 mb-1.5">
                            Username or Email
                        </label>
                        <div class="relative rounded-lg bg-slate-950/45 border border-white/15 focus-within:border-cyan-400/60 focus-within:ring-2 focus-within:ring-cyan-400/15 transition">
                            <div class="pointer-events-none absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                                <i class="fa-regular fa-user text-xs"></i>
                            </div>
                            <input
                                id="email"
                                type="email"
                                v-model="form.email"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="Enter your username or email"
                                class="w-full bg-transparent pl-9 pr-3 py-2.5 text-xs sm:text-sm text-white placeholder-slate-400/80 border-0 focus:ring-0 focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-xs font-medium text-slate-200 mb-1.5">
                            Password
                        </label>
                        <div class="relative rounded-lg bg-slate-950/45 border border-white/15 focus-within:border-cyan-400/60 focus-within:ring-2 focus-within:ring-cyan-400/15 transition">
                            <div class="pointer-events-none absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                                <i class="fa-solid fa-lock text-xs"></i>
                            </div>
                            <input
                                id="password"
                                :type="showPassword ? 'text' : 'password'"
                                v-model="form.password"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••••••"
                                class="w-full bg-transparent pl-9 pr-10 py-2.5 text-xs sm:text-sm text-white placeholder-slate-400/80 border-0 focus:ring-0 focus:outline-none"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-cyan-300 transition cursor-pointer"
                                :title="showPassword ? 'Hide password' : 'Show password'"
                            >
                                <i :class="showPassword ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye'" class="text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me & Reset Link -->
                    <div class="flex items-center justify-between pt-0.5 text-xs">
                        <label class="flex items-center cursor-pointer select-none">
                            <input
                                type="checkbox"
                                v-model="form.remember"
                                class="w-3.5 h-3.5 rounded border-slate-500/70 bg-slate-900/70 text-cyan-500 focus:ring-cyan-400/30 focus:ring-offset-0"
                            />
                            <span class="ml-2 text-slate-300">Remember me</span>
                        </label>
                        <Link
                            v-if="canResetPassword"
                            :href="route('password.request')"
                            class="text-sky-400 hover:text-cyan-300 transition"
                        >
                            Request password reset
                        </Link>
                        <span v-else class="text-sky-400/80">Request password reset</span>
                    </div>

                    <!-- Sign In Button -->
                    <div class="pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="relative w-full py-2.5 px-4 rounded-lg font-semibold text-sm text-white bg-gradient-to-r from-cyan-400 via-sky-500 to-blue-600 hover:from-cyan-300 hover:via-sky-400 hover:to-blue-500 active:scale-[0.99] transition-all shadow-[0_0_24px_rgba(56,189,248,0.35)] flex items-center justify-center disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer group"
                        >
                            <span>{{ form.processing ? 'Signing In...' : 'Sign In' }}</span>
                            <span v-if="form.processing" class="absolute right-4 inline-block w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                            <i v-else class="fa-solid fa-arrow-right absolute right-4 text-xs text-white/90 transition-transform group-hover:translate-x-0.5"></i>
                        </button>
                    </div>
                </form>
            </div>
        </main>

        <!-- Bottom Footer Bar -->
        <footer class="relative z-10 w-full">
            <div class="w-full grid grid-cols-1 sm:grid-cols-3 items-center gap-1 px-4 sm:px-6 py-2.5 bg-slate-900/55 border-t border-white/10 backdrop-blur-xl text-[11px] text-slate-400">
                <div class="text-center sm:text-left">
                    Developed by AIT Systems &middot; Version {{ appVersion }}
                </div>
                <div class="text-center">
                    &copy; 2026 AIT Global Systems, Inc. All rights reserved.
                </div>
                <div class="hidden sm:block"></div>
            </div>
        </footer>
    </div>
</template>
