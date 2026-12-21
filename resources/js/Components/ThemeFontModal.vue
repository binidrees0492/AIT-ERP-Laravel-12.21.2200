<script setup>
import { ref, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    show: Boolean,
});

const emit = defineEmits(['close']);
const page = usePage();
const toast = useToast();

const appSettings = computed(() => page.props.app_settings || {});
const user = computed(() => page.props.auth?.user || {});
const isAdmin = computed(() => user.value?.is_admin || user.value?.is_super_admin);

const themes = [
    {
        key: 'teal',
        name: 'Login Teal',
        desc: 'High Contrast (WCAG Baseline)',
        mode: 'Light Mode',
        gradient: 'from-teal-700 via-teal-500 to-cyan-400',
        badgeBg: 'bg-teal-100 text-teal-800',
    },
    {
        key: 'dark',
        name: 'Cyber Midnight',
        desc: 'Deep Modern Dark',
        mode: 'Dark Mode',
        gradient: 'from-slate-950 via-slate-900 to-sky-500',
        badgeBg: 'bg-slate-900 text-sky-400 border border-slate-700',
    },
    {
        key: 'slate',
        name: 'Corporate Slate',
        desc: 'Clean Executive Blue',
        mode: 'Light Mode',
        gradient: 'from-blue-700 via-blue-600 to-sky-400',
        badgeBg: 'bg-blue-100 text-blue-800',
    },
    {
        key: 'cream',
        name: 'Warm Ivory',
        desc: 'Minimalist Sand & Amber',
        mode: 'Light Mode',
        gradient: 'from-amber-700 via-amber-500 to-yellow-300',
        badgeBg: 'bg-amber-100 text-amber-900',
    },
    {
        key: 'nordic',
        name: 'Nordic Indigo',
        desc: 'Studio Indigo Crisp',
        mode: 'Light Mode',
        gradient: 'from-indigo-700 via-indigo-500 to-violet-400',
        badgeBg: 'bg-indigo-100 text-indigo-800',
    },
    {
        key: 'sage',
        name: 'Chalkboard Sage',
        desc: 'Classroom Dark Board',
        mode: 'Dark Board',
        gradient: 'from-emerald-950 via-emerald-800 to-teal-400',
        badgeBg: 'bg-emerald-950 text-emerald-300 border border-emerald-800',
    },
];

const fonts = [
    { key: 'plus-jakarta', name: 'Plus Jakarta Sans', family: "'Plus Jakarta Sans', sans-serif", desc: 'Contemporary geometric clean neo-grotesque.' },
    { key: 'inter', name: 'Inter', family: "'Inter', sans-serif", desc: 'The premier modern interface typography standard.' },
    { key: 'outfit', name: 'Outfit', family: "'Outfit', sans-serif", desc: 'Tech-forward geometric sans with wide proportions.' },
    { key: 'manrope', name: 'Manrope', family: "'Manrope', sans-serif", desc: 'Semi-condensed grotesque with exceptional legibility.' },
    { key: 'dm-sans', name: 'DM Sans', family: "'DM Sans', sans-serif", desc: 'High-clarity geometric sans for high-density UI.' },
    { key: 'space-grotesk', name: 'Space Grotesk', family: "'Space Grotesk', sans-serif", desc: 'Futuristic proportional tech typography.' },
    { key: 'roboto', name: 'Roboto', family: "'Roboto', sans-serif", desc: 'Google standard balanced and reliable sans-serif.' },
    { key: 'poppins', name: 'Poppins', family: "'Poppins', sans-serif", desc: 'Geometric aesthetic with friendly curves.' },
    { key: 'jetbrains-mono', name: 'JetBrains Mono', family: "'JetBrains Mono', monospace", desc: 'Developer-grade code & tabular monospace.' },
    { key: 'fira-code', name: 'Fira Code', family: "'Fira Code', monospace", desc: 'Monospace technical engineering display.' },
];

const selectedTheme = ref(document.body.getAttribute('data-theme') || appSettings.value.theme || 'teal');
const selectedFont = ref(document.body.getAttribute('data-font') || appSettings.value.font || 'plus-jakarta');
const saveScope = ref('temporary');
const isSubmitting = ref(false);

function previewTheme(themeKey) {
    selectedTheme.value = themeKey;
    document.body.setAttribute('data-theme', themeKey);
}

function previewFont(fontKey) {
    selectedFont.value = fontKey;
    document.body.setAttribute('data-font', fontKey);
}

async function applyPreferences() {
    isSubmitting.value = true;
    try {
        const response = await axios.post(route('api.user.preferences'), {
            theme: selectedTheme.value,
            font: selectedFont.value,
            scope: saveScope.value,
        });

        if (response.data?.success) {
            toast.success(response.data.message || 'Theme and typography preferences applied successfully!');
            emit('close');
        } else {
            toast.error(response.data?.message || 'Failed to update preferences.');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error saving preferences.');
    } finally {
        isSubmitting.value = false;
    }
}
</script>

<template>
    <div v-if="show" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in" @click.self="$emit('close')">
        <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full max-h-[92vh] flex flex-col border border-slate-200 overflow-hidden transform transition-all animate-scale-up">
            
            <!-- Modal Header -->
            <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-purple-600 to-indigo-500 flex items-center justify-center text-white shadow-md">
                        <i class="fa-solid fa-palette text-base"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-white tracking-tight">Theme & Typography Customizer</h3>
                        <p class="text-xs text-slate-400">Personalize color theme, typography, and contrast settings</p>
                    </div>
                </div>
                <button type="button" @click="$emit('close')" class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-white hover:bg-slate-800 transition">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto space-y-6 custom-scrollbar">
                
                <!-- 1. Color Palettes Grid -->
                <div>
                    <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3 flex items-center gap-2">
                        <i class="fa-solid fa-swatchbook text-indigo-600"></i> Color Theme Preset
                    </label>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <div v-for="t in themes" :key="t.key"
                             @click="previewTheme(t.key)"
                             :class="[
                                 'p-3.5 rounded-xl border cursor-pointer text-center transition-all',
                                 selectedTheme === t.key ? 'border-teal-600 ring-2 ring-teal-500/20 bg-teal-50/30 shadow-sm' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50'
                             ]">
                            <div :class="['w-10 h-10 rounded-full bg-gradient-to-tr mx-auto mb-2 shadow-sm border border-black/10', t.gradient]"></div>
                            <div class="text-xs font-bold text-slate-900">{{ t.name }}</div>
                            <div class="text-[10.5px] text-slate-500 truncate mt-0.5">{{ t.desc }}</div>
                            <span :class="['inline-block mt-2 px-2 py-0.5 text-[9px] font-black uppercase rounded-full', t.badgeBg]">
                                {{ t.mode }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- 2. Typography Font Family Grid (10 fonts) -->
                <div>
                    <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3 flex items-center gap-2">
                        <i class="fa-solid fa-font text-indigo-600"></i> Typography Font Family (10 Curated Fonts)
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div v-for="f in fonts" :key="f.key"
                             @click="previewFont(f.key)"
                             :class="[
                                 'p-3 rounded-xl border cursor-pointer transition-all',
                                 selectedFont === f.key ? 'border-indigo-600 ring-2 ring-indigo-500/20 bg-indigo-50/30 shadow-sm' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50'
                             ]">
                            <div class="text-sm font-bold text-slate-900" :style="{ fontFamily: f.family }">{{ f.name }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5" :style="{ fontFamily: f.family }">{{ f.desc }}</div>
                        </div>
                    </div>
                </div>

                <!-- 3. Application Scope -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-xs font-bold text-slate-800 mb-2.5 flex items-center gap-2">
                        <i class="fa-solid fa-sliders text-indigo-600"></i> Persistence Scope:
                    </div>
                    <div class="space-y-2.5 text-xs text-slate-700">
                        <label class="flex items-center gap-2.5 cursor-pointer">
                            <input type="radio" v-model="saveScope" value="temporary" class="text-teal-600 focus:ring-teal-500">
                            <span><strong>Temporary:</strong> Apply for this browsing session only (Active Workspace)</span>
                        </label>
                        <label class="flex items-center gap-2.5 cursor-pointer">
                            <input type="radio" v-model="saveScope" value="permanent" class="text-teal-600 focus:ring-teal-500">
                            <span><strong>My Profile Default:</strong> Save permanently to my employee account</span>
                        </label>
                        <label class="flex items-center gap-2.5 cursor-pointer">
                            <input type="radio" v-model="saveScope" value="reset_company" class="text-teal-600 focus:ring-teal-500">
                            <span><strong>Reset to Company Default:</strong> Clear personal override and follow organization standard</span>
                        </label>
                        <div v-if="isAdmin" class="pt-2 border-t border-slate-200">
                            <label class="flex items-center gap-2.5 cursor-pointer text-amber-900">
                                <input type="radio" v-model="saveScope" value="company_default" class="text-amber-600 focus:ring-amber-500">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 rounded text-[9.5px] font-black uppercase bg-amber-100 text-amber-900 border border-amber-300">ADMIN</span>
                                    <strong>Company Standard:</strong> Set as default for all enterprise users
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2 bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 font-bold text-xs rounded-xl shadow-xs transition">
                    Cancel
                </button>
                <button type="button" @click="applyPreferences" :disabled="isSubmitting" class="px-5 py-2 bg-teal-600 hover:bg-teal-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2">
                    <i v-if="isSubmitting" class="fa-solid fa-spinner fa-spin"></i>
                    <i v-else class="fa-solid fa-check"></i>
                    <span>Apply Preferences</span>
                </button>
            </div>

        </div>
    </div>
</template>
