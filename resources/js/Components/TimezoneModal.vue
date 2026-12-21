<script setup>
import { ref, watch, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    show: Boolean,
    currentTimezone: {
        type: String,
        default: 'Asia/Karachi',
    },
});

const emit = defineEmits(['close', 'timezone-updated']);
const toast = useToast();

const timezones = ref([]);
const searchQuery = ref('');
const selectedTimezone = ref(props.currentTimezone);
const saveMode = ref('temporary');
const isLoading = ref(false);
const isSaving = ref(false);

watch(() => props.show, (newVal) => {
    if (newVal) {
        selectedTimezone.value = props.currentTimezone;
        if (timezones.value.length === 0) {
            loadTimezones();
        }
    }
});

async function loadTimezones() {
    isLoading.value = true;
    try {
        const res = await axios.get(route('api.timezones'));
        if (res.data?.success) {
            timezones.value = res.data.timezones || [];
        }
    } catch (e) {
        toast.error('Failed to load timezone list.');
    } finally {
        isLoading.value = false;
    }
}

const filteredTimezones = () => {
    if (!searchQuery.value) return timezones.value;
    const q = searchQuery.value.toLowerCase();
    return timezones.value.filter(tz => 
        (tz.timezone_name && tz.timezone_name.toLowerCase().includes(q)) ||
        (tz.display_label && tz.display_label.toLowerCase().includes(q)) ||
        (tz.utc_offset && tz.utc_offset.includes(q))
    );
};

async function applyTimezone() {
    if (!selectedTimezone.value) return;
    isSaving.value = true;
    try {
        const res = await axios.post(route('api.user.timezone'), {
            timezone: selectedTimezone.value,
            mode: saveMode.value,
        });

        if (res.data?.success) {
            toast.success(res.data.message || 'Timezone standard updated successfully!');
            emit('timezone-updated', {
                timezone: selectedTimezone.value,
                short_code: res.data.short_code || selectedTimezone.value,
            });
            emit('close');
        } else {
            toast.error(res.data?.message || 'Failed to update timezone standard.');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error updating timezone.');
    } finally {
        isSaving.value = false;
    }
}
</script>

<template>
    <div v-if="show" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in" @click.self="$emit('close')">
        <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] flex flex-col border border-slate-200 overflow-hidden transform transition-all animate-scale-up">
            
            <!-- Header -->
            <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-sky-500 to-indigo-600 flex items-center justify-center text-white shadow-md">
                        <i class="fa-solid fa-earth-americas text-base"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-white tracking-tight">Active Timezone Configuration</h3>
                        <p class="text-xs text-slate-400">All dates, timestamps & logs dynamically convert to your selection</p>
                    </div>
                </div>
                <button type="button" @click="$emit('close')" class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-white hover:bg-slate-800 transition">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Body -->
            <div class="p-6 overflow-y-auto space-y-4 custom-scrollbar">
                
                <!-- Search Input -->
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" v-model="searchQuery" placeholder="Filter by region, city, or UTC offset..."
                           class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-sky-500 focus:bg-white transition" />
                </div>

                <!-- Timezone List -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Select Timezone Standard</label>
                    <div class="border border-slate-200 rounded-xl overflow-hidden max-h-56 overflow-y-auto custom-scrollbar divide-y divide-slate-100 bg-slate-50">
                        <div v-if="isLoading" class="p-6 text-center text-xs text-slate-400">
                            <i class="fa-solid fa-circle-notch fa-spin text-base text-sky-500 mb-1"></i>
                            <div>Loading timezones...</div>
                        </div>
                        <template v-else>
                            <div v-for="tz in filteredTimezones()" :key="tz.timezone_name"
                                 @click="selectedTimezone = tz.timezone_name"
                                 :class="[
                                     'p-2.5 text-xs font-semibold cursor-pointer flex items-center justify-between transition',
                                     selectedTimezone === tz.timezone_name ? 'bg-sky-50 text-sky-800 border-l-4 border-sky-500' : 'hover:bg-white text-slate-700'
                                 ]">
                                <div class="min-w-0 pr-2">
                                    <div class="font-bold truncate">{{ tz.display_label || tz.timezone_name }}</div>
                                    <div class="text-[10px] text-slate-400 truncate">{{ tz.timezone_name }}</div>
                                </div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-black bg-slate-200 text-slate-700 shrink-0">
                                    UTC {{ tz.utc_offset }}
                                </span>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Scope -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    <div class="text-xs font-bold text-slate-800 mb-1">Application Scope:</div>
                    <label class="flex items-center gap-2.5 text-xs text-slate-700 cursor-pointer">
                        <input type="radio" v-model="saveMode" value="temporary" class="text-sky-600 focus:ring-sky-500">
                        <span><strong>Temporary:</strong> Apply for this browsing session only</span>
                    </label>
                    <label class="flex items-center gap-2.5 text-xs text-slate-700 cursor-pointer">
                        <input type="radio" v-model="saveMode" value="permanent" class="text-sky-600 focus:ring-sky-500">
                        <span><strong>Permanent:</strong> Save permanently to my profile standard</span>
                    </label>
                </div>

            </div>

            <!-- Footer -->
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2 bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 font-bold text-xs rounded-xl shadow-xs transition">
                    Cancel
                </button>
                <button type="button" @click="applyTimezone" :disabled="isSaving" class="px-5 py-2 bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2">
                    <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                    <i v-else class="fa-solid fa-check"></i>
                    <span>Apply Timezone</span>
                </button>
            </div>

        </div>
    </div>
</template>
