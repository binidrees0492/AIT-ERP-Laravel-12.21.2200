<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    settings: {
        type: Object,
        required: true,
    },
    timezones: {
        type: Array,
        default: () => [],
    },
    is_super_admin: {
        type: Boolean,
        default: false,
    },
});

const toast = useToast();

const form = ref({
    app_name: props.settings.app_name || '',
    company_name: props.settings.company_name || '',
    app_version: props.settings.app_version || '1.4.0',
    server_timezone: props.settings.server_timezone || 'UTC',
    default_theme: props.settings.default_theme || 'indigo',
});

const isSaving = ref(false);

const saveSettings = async () => {
    isSaving.value = true;
    try {
        const response = await axios.post(route('settings.update'), form.value);
        if (response.data.success) {
            toast.success(response.data.message);
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to update system settings.');
    } finally {
        isSaving.value = false;
    }
};

// Full Wipe Modal
const WIPE_CONFIRM_CODE = 'WIPE_ALL_ORDERS';
const isFullWipeModalOpen = ref(false);
const wipeConfirmationCode = ref('');
const isWiping = ref(false);

const isWipeCodeValid = computed(() => {
    const cleaned = wipeConfirmationCode.value.trim().toUpperCase();
    return cleaned === WIPE_CONFIRM_CODE || cleaned === 'CONFIRM_FULL_WIPE';
});

const closeFullWipeModal = () => {
    if (isWiping.value) return;
    isFullWipeModalOpen.value = false;
    wipeConfirmationCode.value = '';
};

const submitFullWipe = async () => {
    const cleanedCode = wipeConfirmationCode.value.trim().toUpperCase();
    if (!isWipeCodeValid.value) {
        toast.error(`Confirmation code does not match. Please type '${WIPE_CONFIRM_CODE}'.`);
        return;
    }

    isWiping.value = true;
    try {
        const response = await axios.post(route('system.orders.fullWipe'), {
            confirm_text: cleanedCode,
        });

        if (response.data.success) {
            toast.success(response.data.message);
            isFullWipeModalOpen.value = false;
            wipeConfirmationCode.value = '';
            router.visit(route('dashboard'));
        } else {
            toast.error(response.data.message || 'Purge failed.');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Purge failed.');
    } finally {
        isWiping.value = false;
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="ERP System Settings" />

        <div class="p-3.5 space-y-3 max-w-[1200px] mx-auto">
            <!-- Header Banner -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center text-sm shadow-inner shrink-0">
                        <i class="fa-solid fa-sliders"></i>
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight">
                            Company &amp; Global ERP Settings
                        </h1>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Manage branding, corporate profile, enterprise server timezone, and system-level administrative tools.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono">
                        v{{ form.app_version }} Stable
                    </span>
                </div>
            </div>

            <!-- Settings Form Card -->
            <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs space-y-3.5">
                <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider font-mono border-b border-slate-100 pb-2.5 flex items-center gap-2">
                    <i class="fa-solid fa-building text-indigo-600"></i>
                    <span>Enterprise Identity &amp; Branding</span>
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 font-mono text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Application Name:</label>
                        <input 
                            v-model="form.app_name"
                            type="text"
                            class="w-full text-xs py-1.5 px-3 bg-slate-50 border border-slate-200 rounded-lg font-bold"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Company Entity:</label>
                        <input 
                            v-model="form.company_name"
                            type="text"
                            class="w-full text-xs py-1.5 px-3 bg-slate-50 border border-slate-200 rounded-lg font-bold"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Version String:</label>
                        <input 
                            v-model="form.app_version"
                            type="text"
                            class="w-full text-xs py-1.5 px-3 bg-slate-50 border border-slate-200 rounded-lg"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Server Master Timezone:</label>
                        <select 
                            v-model="form.server_timezone"
                            class="w-full text-xs py-1.5 px-3 bg-slate-50 border border-slate-200 rounded-lg"
                        >
                            <option value="UTC">UTC (Coordinated Universal Time)</option>
                            <option v-for="tz in timezones" :key="tz.timezone_name" :value="tz.timezone_name">
                                {{ tz.display_label || tz.timezone_name }} ({{ tz.utc_offset }})
                            </option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-end pt-3 border-t border-slate-100">
                    <PrimaryButton @click="saveSettings" :disabled="isSaving" class="text-xs py-1.5 px-3">
                        <i class="fa-solid fa-floppy-disk mr-1.5"></i>
                        Save Master Settings
                    </PrimaryButton>
                </div>
            </div>

            <!-- Danger Zone: Order Purge & Hard Wipe (Super Admin Exclusive) -->
            <div v-if="is_super_admin" class="bg-rose-50/60 p-3.5 rounded-xl border border-rose-200 space-y-3">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-rose-100 text-rose-600 flex items-center justify-center text-sm shrink-0">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <div>
                        <h3 class="text-xs font-black text-rose-900 tracking-tight font-mono">Super Admin Order Purge Suite</h3>
                        <p class="text-xs text-rose-700 mt-0.5">
                            Completely wipe all test orders, assignments, and production history, cleanly resetting the system while preserving catalog reference data.
                        </p>
                    </div>
                </div>

                <div class="pt-1">
                    <button 
                        @click="isFullWipeModalOpen = true"
                        class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs rounded-lg shadow-xs transition flex items-center gap-1.5 font-mono"
                    >
                        <i class="fa-solid fa-skull text-xs"></i>
                        <span>Initiate Enterprise Order Wipe</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Confirm Wipe Modal -->
        <ConfirmModal
            :show="isFullWipeModalOpen"
            title="DANGER: Enterprise Orders Full Wipe"
            message="This action will permanently delete all orders, items, assignments, and history across the entire system. Master seed catalogs (materials, categories, stages, roles) will be preserved."
            :confirm-button-text="isWiping ? 'Wiping All Orders...' : 'Yes, Wipe All Orders'"
            :confirm-disabled="!isWipeCodeValid || isWiping"
            :close-on-confirm="false"
            type="danger"
            @close="closeFullWipeModal"
            @confirm="submitFullWipe"
        >
            <div class="mt-4 p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs font-mono text-rose-900">
                <label class="block font-bold mb-1">To confirm, type <span class="text-rose-700 select-all">WIPE_ALL_ORDERS</span> below:</label>
                <input 
                    v-model="wipeConfirmationCode" 
                    type="text" 
                    placeholder="WIPE_ALL_ORDERS"
                    :disabled="isWiping"
                    @keyup.enter="isWipeCodeValid && !isWiping && submitFullWipe()"
                    class="w-full text-xs py-1.5 px-3 bg-white border border-rose-300 rounded-lg text-rose-900 font-bold"
                />
            </div>
        </ConfirmModal>
    </AuthenticatedLayout>
</template>
