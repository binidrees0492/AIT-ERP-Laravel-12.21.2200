<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    modules: Array,
    stages: Array,
});

const toast = useToast();
const searchQuery = ref('');

const filteredModules = computed(() => {
    if (!searchQuery.value) return props.modules;
    const q = searchQuery.value.toLowerCase();
    return props.modules.filter(m => 
        m.name.toLowerCase().includes(q) ||
        m.key.toLowerCase().includes(q) ||
        (m.group && m.group.toLowerCase().includes(q))
    );
});

// Modal State
const showPickerModal = ref(false);
const activeModule = ref(null);
const selectedScope = ref('all_orders');
const selectedStageIds = ref([]);
const isSaving = ref(false);

function openConfigModal(m) {
    activeModule.value = m;
    selectedScope.value = m.default_scope || 'all_orders';
    selectedStageIds.value = m.stages ? m.stages.map(s => s.id) : [];
    showPickerModal.value = true;
}

function selectAllStages() {
    selectedStageIds.value = props.stages.map(s => s.pk_stage_id);
}

function clearAllStages() {
    selectedStageIds.value = [];
}

async function saveModuleConfig() {
    if (!activeModule.value) return;
    isSaving.value = true;
    try {
        const res = await axios.post(route('api.module_stages.save'), {
            module_id: activeModule.value.id,
            stage_ids: selectedStageIds.value,
            scope: selectedScope.value,
        });

        if (res.data?.success) {
            toast.success(res.data.message);
            showPickerModal.value = false;
            router.reload({ only: ['modules'] });
        } else {
            toast.error(res.data?.message || 'Failed to save configuration.');
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Error saving module stages configuration.');
    } finally {
        isSaving.value = false;
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Module Stages Configuration" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            
            <!-- Compact Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-tr from-indigo-700 via-indigo-600 to-violet-600 text-white flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-sliders"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">Module Stages Configuration</h1>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-indigo-50 text-indigo-700 border border-indigo-200">
                                RBAC &amp; Depiction
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 font-medium mt-0.5">
                            Pick and choose which production stages display on each module's index page and define order depiction scopes
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Link :href="route('stages.index')" class="px-3 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-route text-indigo-600 text-[11px]"></i>
                        <span>Stage Management</span>
                    </Link>
                </div>
            </div>

            <!-- Compact Search Bar -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex items-center justify-between gap-2.5">
                <div class="relative flex-1 max-w-md">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" v-model="searchQuery" placeholder="Search modules by name, key, or group..."
                           class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition" />
                </div>
                <span class="text-xs font-bold text-slate-500 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200 font-mono">
                    {{ filteredModules.length }} Modules
                </span>
            </div>

            <!-- Modules Table (Dense py-1.5 px-3 rows) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600 font-mono">
                                <th class="py-2 px-3">Module Name</th>
                                <th class="py-2 px-3">Module Key</th>
                                <th class="py-2 px-3">Group</th>
                                <th class="py-2 px-3">Configured Stages to Display on Index</th>
                                <th class="py-2 px-3">Order Depiction Scope</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700 font-mono">
                            <tr v-for="m in filteredModules" :key="m.id" class="hover:bg-slate-50/80 transition">
                                <td class="py-1.5 px-3">
                                    <div class="font-bold text-slate-900 text-xs">{{ m.name }}</div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <span class="font-mono text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-1.5 py-0.2 rounded">
                                        {{ m.key }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3">
                                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ m.group || 'Core' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3">
                                    <div v-if="!m.stages?.length" class="text-slate-400 italic text-xs">
                                        Default all active stages
                                    </div>
                                    <div v-else class="flex flex-wrap gap-1">
                                        <span v-for="st in m.stages" :key="st.id" 
                                              :style="{ backgroundColor: (st.color || '#64748b') + '15', color: st.color || '#64748b', borderColor: (st.color || '#64748b') + '40' }"
                                              class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded-full text-[9.5px] font-bold border">
                                            <span class="w-1.5 h-1.5 rounded-full" :style="{ backgroundColor: st.color || '#64748b' }"></span>
                                            <span>{{ st.name }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <span :class="[
                                        'px-2 py-0.2 rounded text-[9.5px] font-bold uppercase',
                                        m.default_scope === 'all_orders' ? 'bg-slate-100 text-slate-700 border border-slate-200' : 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                                    ]">
                                        {{ m.default_scope.replace(/_/g, ' ') }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right">
                                    <button type="button" @click="openConfigModal(m)"
                                            class="px-2.5 py-1 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-[10.5px] font-bold shadow-2xs transition flex items-center gap-1 ml-auto">
                                        <i class="fa-solid fa-sliders text-[9px]"></i>
                                        <span>Configure</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Stage Picker & Scope Modal -->
        <div v-if="showPickerModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div>
                        <h3 class="font-bold text-sm">Configure Stages & Scope: {{ activeModule?.name }}</h3>
                        <p class="text-xs text-slate-400">Select which stages and assignment criteria load for this module</p>
                    </div>
                    <button type="button" @click="showPickerModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="p-6 overflow-y-auto space-y-5 text-xs custom-scrollbar">
                    
                    <!-- Scope Selector -->
                    <div>
                        <label class="block font-bold text-slate-800 uppercase tracking-wider text-[11px] mb-2 flex items-center gap-1.5">
                            <i class="fa-solid fa-filter text-indigo-600"></i>
                            <span>Order Depiction & Assignment Scope</span>
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <label :class="['p-3 rounded-xl border cursor-pointer transition flex items-start gap-2.5', selectedScope === 'all_orders' ? 'border-indigo-600 bg-indigo-50/30 ring-2 ring-indigo-500/10' : 'border-slate-200 bg-slate-50']">
                                <input type="radio" v-model="selectedScope" value="all_orders" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                                <div>
                                    <div class="font-bold text-slate-900">🌐 All Orders in Stage</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">Show all orders in chosen stage(s) regardless of assignee</div>
                                </div>
                            </label>

                            <label :class="['p-3 rounded-xl border cursor-pointer transition flex items-start gap-2.5', selectedScope === 'assigned_to_me' ? 'border-indigo-600 bg-indigo-50/30 ring-2 ring-indigo-500/10' : 'border-slate-200 bg-slate-50']">
                                <input type="radio" v-model="selectedScope" value="assigned_to_me" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                                <div>
                                    <div class="font-bold text-slate-900">👤 Assigned to Me Only</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">Show only orders assigned to the logged-in employee</div>
                                </div>
                            </label>

                            <label :class="['p-3 rounded-xl border cursor-pointer transition flex items-start gap-2.5', selectedScope === 'assigned_to_dept' ? 'border-indigo-600 bg-indigo-50/30 ring-2 ring-indigo-500/10' : 'border-slate-200 bg-slate-50']">
                                <input type="radio" v-model="selectedScope" value="assigned_to_dept" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                                <div>
                                    <div class="font-bold text-slate-900">🏢 Assigned to My Department</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">Show orders assigned to employee's active department</div>
                                </div>
                            </label>

                            <label :class="['p-3 rounded-xl border cursor-pointer transition flex items-start gap-2.5', selectedScope === 'assigned_to_team' ? 'border-indigo-600 bg-indigo-50/30 ring-2 ring-indigo-500/10' : 'border-slate-200 bg-slate-50']">
                                <input type="radio" v-model="selectedScope" value="assigned_to_team" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                                <div>
                                    <div class="font-bold text-slate-900">👥 Assigned to My Team</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">Show orders assigned to coworker team members</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Stages Multi-Select -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="font-bold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                                <i class="fa-solid fa-route text-indigo-600"></i>
                                <span>Visible Production Stages ({{ selectedStageIds.length }} Selected)</span>
                            </label>
                            <div class="flex items-center gap-2 text-[11px]">
                                <button type="button" @click="selectAllStages" class="text-indigo-600 hover:underline font-bold">Select All</button>
                                <span class="text-slate-400">•</span>
                                <button type="button" @click="clearAllStages" class="text-slate-500 hover:underline">Clear All</button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-60 overflow-y-auto custom-scrollbar p-1">
                            <label v-for="st in stages" :key="st.pk_stage_id"
                                   :class="[
                                       'flex items-center gap-2.5 p-2.5 rounded-xl border cursor-pointer transition',
                                       selectedStageIds.includes(st.pk_stage_id) ? 'border-indigo-600 bg-indigo-50/30' : 'border-slate-200 hover:bg-slate-50'
                                   ]">
                                <input type="checkbox" :value="st.pk_stage_id" v-model="selectedStageIds" class="w-4 h-4 text-indigo-600 rounded cursor-pointer" />
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: st.color_code || '#64748b' }"></span>
                                <span class="font-bold text-slate-800 truncate flex-1">{{ st.stage_name }}</span>
                                <span class="text-[10px] text-slate-400 font-mono">#{{ st.stage_order }}</span>
                            </label>
                        </div>
                    </div>

                </div>

                <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showPickerModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveModuleConfig" :disabled="isSaving" class="px-5 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl flex items-center gap-2">
                        <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                        <span>Save Configuration</span>
                    </button>
                </div>
            </div>
        </div>

    </AuthenticatedLayout>
</template>
