<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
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
const companyLogo = computed(() => appSettings.value.logo ? `/${appSettings.value.logo}` : '/uploads/core/logo_1791015813.jpg');
const appName = computed(() => appSettings.value.name || 'AIT ERP v.12.19.1500');

const showPassword = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};

const fillPreset = (email, pass) => {
    form.email = email;
    form.password = pass;
};
</script>

<template>
    <GuestLayout>
        <Head :title="`Portal Login • ${appName}`" />

        <div class="bg-slate-800/80 backdrop-blur-xl border border-slate-700/70 rounded-2xl shadow-2xl shadow-black/50 overflow-hidden relative">
            <!-- Top Gradient Accent Bar -->
            <div class="h-1.5 w-full bg-gradient-to-r from-teal-500 via-cyan-400 to-indigo-500"></div>

            <div class="p-8 sm:p-10">
                <!-- Branding Header -->
                <div class="text-center mb-8">
                    <Link :href="route('home')" class="inline-flex flex-col items-center group">
                        <div class="w-16 h-16 rounded-2xl bg-slate-900/90 border border-slate-700 p-2 shadow-inner flex items-center justify-center transition-transform duration-300 group-hover:scale-105 group-hover:border-teal-500/50">
                            <img :src="companyLogo" :alt="appName" class="w-full h-full object-contain" />
                        </div>
                        <h1 class="mt-4 text-2xl font-bold tracking-tight text-white flex items-center justify-center gap-2">
                            <span>{{ appName }}</span>
                        </h1>
                    </Link>
                    <p class="mt-1 text-xs text-teal-400/90 font-medium tracking-wide uppercase">
                        Secure Operational Access Portal
                    </p>
                </div>

                <!-- Status alert if any -->
                <div v-if="status" class="mb-6 p-3.5 rounded-xl bg-teal-500/10 border border-teal-500/30 text-teal-300 text-sm flex items-center gap-2">
                    <i class="fa-solid fa-circle-check text-teal-400 text-base"></i>
                    <span>{{ status }}</span>
                </div>

                <!-- Error summary alert if any -->
                <div v-if="form.errors.email || form.errors.password" class="mb-6 p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-sm flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-rose-400 text-base"></i>
                    <span>{{ form.errors.email || form.errors.password }}</span>
                </div>

                <form @submit.prevent="submit" class="space-y-5">
                    <!-- Email / Username Field -->
                    <div>
                        <label for="email" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">
                            <i class="fa-solid fa-envelope text-teal-400 mr-1.5"></i> Work Email Address
                        </label>
                        <div class="relative rounded-xl bg-slate-900/70 border border-slate-700 focus-within:border-teal-400 focus-within:ring-2 focus-within:ring-teal-400/20 transition-all duration-200">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <i class="fa-regular fa-user text-sm"></i>
                            </div>
                            <input
                                id="email"
                                type="email"
                                v-model="form.email"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="name@aitcovers.com"
                                class="w-full pl-10 pr-4 py-3 bg-transparent text-sm text-white placeholder-slate-500 border-0 focus:ring-0 focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label for="password" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider">
                                <i class="fa-solid fa-lock text-teal-400 mr-1.5"></i> Password
                            </label>
                            <Link
                                v-if="canResetPassword"
                                :href="route('password.request')"
                                class="text-xs text-teal-400 hover:text-teal-300 transition-colors"
                            >
                                Forgot?
                            </Link>
                        </div>
                        <div class="relative rounded-xl bg-slate-900/70 border border-slate-700 focus-within:border-teal-400 focus-within:ring-2 focus-within:ring-teal-400/20 transition-all duration-200">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <i class="fa-solid fa-key text-sm"></i>
                            </div>
                            <input
                                id="password"
                                :type="showPassword ? 'text' : 'password'"
                                v-model="form.password"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••••••"
                                class="w-full pl-10 pr-11 py-3 bg-transparent text-sm text-white placeholder-slate-500 border-0 focus:ring-0 focus:outline-none"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-teal-300 transition-colors"
                                :title="showPassword ? 'Hide password' : 'Show password'"
                            >
                                <i :class="showPassword ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" class="text-sm"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me -->
                    <div class="flex items-center justify-between pt-1">
                        <label class="flex items-center cursor-pointer select-none">
                            <input
                                type="checkbox"
                                v-model="form.remember"
                                class="w-4 h-4 rounded border-slate-700 bg-slate-900 text-teal-500 focus:ring-teal-400/30 focus:ring-offset-slate-900"
                            />
                            <span class="ml-2.5 text-xs text-slate-400">Keep me logged in for 30 days</span>
                        </label>
                    </div>

                    <!-- Action Submit Button -->
                    <div class="pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full py-3.5 px-4 rounded-xl font-semibold text-sm text-white bg-gradient-to-r from-teal-500 via-teal-600 to-cyan-600 hover:from-teal-400 hover:to-cyan-500 active:scale-[0.99] transition-all duration-200 shadow-lg shadow-teal-500/25 flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed group cursor-pointer"
                        >
                            <span v-if="form.processing" class="inline-block w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                            <i v-else class="fa-solid fa-arrow-right-to-bracket transition-transform duration-200 group-hover:translate-x-1"></i>
                            <span>{{ form.processing ? 'Verifying Credentials...' : 'Sign In to Portal' }}</span>
                        </button>
                    </div>
                </form>

                <!-- Quick-Fill Accounts for Testing & Development -->
                <div class="mt-8 pt-6 border-t border-slate-700/60">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                            <i class="fa-solid fa-bolt text-amber-400"></i> Quick Select User
                        </span>
                        <span class="text-[10px] text-slate-500 font-mono">Dev / Staging</span>
                    </div>
                    <div class="grid grid-cols-1 gap-2 text-xs">
                        <button
                            type="button"
                            @click="fillPreset('ishtiaque.meyo@gmail.com', '')"
                            class="p-2.5 rounded-lg bg-slate-900/60 border border-slate-700/80 hover:border-teal-500/50 hover:bg-slate-900 text-left transition-colors flex items-center justify-between cursor-pointer"
                        >
                            <div>
                                <span class="font-bold text-slate-200">Ishtiaque</span>
                                <span class="text-[11px] text-slate-400 block font-mono">ishtiaque.meyo@gmail.com</span>
                            </div>
                            <span class="text-[10px] font-bold text-teal-400 bg-teal-500/10 border border-teal-500/30 px-2 py-0.5 rounded-full">Super Admin</span>
                        </button>
                    </div>
                </div>

                <!-- Back to Landing Link -->
                <div class="mt-6 text-center">
                    <Link
                        :href="route('home')"
                        class="text-xs text-slate-400 hover:text-teal-400 transition-colors inline-flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-arrow-left text-[10px]"></i>
                        <span>Return to Overview</span>
                    </Link>
                </div>
            </div>
        </div>
    </GuestLayout>
</template>
