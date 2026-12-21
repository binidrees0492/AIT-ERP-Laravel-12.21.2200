<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    stages: {
        type: Array,
        default: () => [],
    },
    can_manage: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();

const isStageModalOpen = ref(false);
const isSubmitting = ref(false);
const stageForm = ref({
    id: null,
    name: '',
    color: '#6366f1',
    icon: 'fa-solid fa-circle',
    order: 0,
    group: 'Operations',
});

const openStageModal = (s = null) => {
    if (s) {
        stageForm.value = {
            id: s.id,
            name: s.name,
            color: s.color,
            icon: s.icon,
            order: s.order,
            group: s.group,
        };
    } else {
        stageForm.value = {
            id: null,
            name: '',
            color: '#6366f1',
            icon: 'fa-solid fa-circle',
            order: props.stages.length + 1,
            group: 'Operations',
        };
    }
    isStageModalOpen.value = true;
};

const submitStage = async () => {
    if (!stageForm.value.name) {
        toast.warning('Stage name is required.');
        return;
    }

    isSubmitting.value = true;
    try {
        const response = await axios.post(route('stages.save'), stageForm.value);
        if (response.data.success) {
            toast.success(response.data.message);
            isStageModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error('Failed to save stage.');
    } finally {
        isSubmitting.value = false;
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Stage & Workflow Pipeline" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            <!-- Compact Header Banner -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-route"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            <span>Stage &amp; Workflow Pipeline Management</span>
                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 uppercase tracking-wider font-mono border border-indigo-200">
                                {{ stages.length }} Stages
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Order progression stages, lifecycle sequences, database color tokens &amp; FontAwesome icons
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        v-if="can_manage"
                        @click="openStageModal()"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg shadow-2xs transition flex items-center gap-1.5 font-mono"
                    >
                        <i class="fa-solid fa-plus text-[11px]"></i>
                        <span>Register Stage</span>
                    </button>
                </div>
            </div>

            <!-- Compact Visual Horizontal Flow Ribbon -->
            <div class="bg-white p-3 rounded-xl border border-slate-200 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider font-mono flex items-center gap-1.5">
                        <i class="fa-solid fa-diagram-project text-indigo-600"></i>
                        <span>Production Lifecycle Sequence</span>
                    </h3>
                    <span class="text-[10px] text-slate-400 font-mono">Horizontal Workflow Progression</span>
                </div>

                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 pt-0.5 font-mono">
                    <template v-for="(s, idx) in stages.slice(0, 10)" :key="s.id">
                        <div 
                            :style="{ backgroundColor: `${s.color}15`, borderColor: `${s.color}40`, color: s.color }"
                            class="px-2.5 py-1 rounded-lg border flex items-center gap-1.5 text-xs font-bold shrink-0 shadow-2xs"
                        >
                            <i :class="s.icon" class="text-[9px]"></i>
                            <span>{{ s.name }}</span>
                        </div>
                        <i v-if="idx < 9 && idx < stages.length - 1" class="fa-solid fa-arrow-right text-[9px] text-slate-300 shrink-0"></i>
                    </template>
                </div>
            </div>

            <!-- Stages Grid Table (Dense py-1.5 px-3 rows) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider font-mono">
                                <th class="py-2 px-3 w-14 text-center">Seq</th>
                                <th class="py-2 px-3">Stage Name</th>
                                <th class="py-2 px-3">Timeline Group</th>
                                <th class="py-2 px-3">Visual Styling</th>
                                <th class="py-2 px-3">Live Preview Badge</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono">
                            <tr v-for="s in stages" :key="s.id" class="hover:bg-slate-50/80 transition">
                                <td class="py-1.5 px-3 font-bold text-slate-400 text-center text-xs">
                                    {{ s.order }}
                                </td>
                                <td class="py-1.5 px-3 font-bold text-slate-900 text-xs">
                                    {{ s.name }}
                                </td>
                                <td class="py-1.5 px-3 text-slate-600 text-xs">
                                    {{ s.group }}
                                </td>
                                <td class="py-1.5 px-3">
                                    <div class="flex items-center gap-2.5">
                                        <div class="flex items-center gap-1.5">
                                            <span 
                                                :style="{ backgroundColor: s.color }" 
                                                class="w-3 h-3 rounded-full border border-black/10 shadow-2xs shrink-0"
                                            ></span>
                                            <span class="text-[10px] text-slate-500">{{ s.color }}</span>
                                        </div>
                                        <div class="text-[10px] text-slate-400">
                                            <i :class="s.icon" class="mr-1"></i> {{ s.icon }}
                                        </div>
                                    </div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <StatusBadge
                                        :label="s.name"
                                        :color="s.color"
                                        :icon="s.icon"
                                    />
                                </td>
                                <td class="py-1.5 px-3 text-right">
                                    <button 
                                        v-if="can_manage"
                                        @click="openStageModal(s)"
                                        class="px-2 py-0.5 text-slate-700 bg-slate-100 hover:bg-slate-200 rounded text-[10px] font-bold transition"
                                    >
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Edit Stage Modal -->
        <Modal :show="isStageModalOpen" @close="isStageModalOpen = false" max-width="md">
            <div class="p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <h3 class="text-base font-black text-slate-900 font-mono">
                        {{ stageForm.id ? 'Edit Stage Tokens' : 'Register New Production Stage' }}
                    </h3>
                    <button @click="isStageModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="space-y-3 font-mono text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Stage Name:</label>
                        <input 
                            v-model="stageForm.name" 
                            type="text" 
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Color Code:</label>
                            <div class="flex items-center gap-2">
                                <input 
                                    v-model="stageForm.color" 
                                    type="color" 
                                    class="w-8 h-8 rounded-lg border-0 cursor-pointer p-0"
                                />
                                <input 
                                    v-model="stageForm.color" 
                                    type="text" 
                                    class="flex-1 text-xs py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                                />
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">FontAwesome Icon:</label>
                            <input 
                                v-model="stageForm.icon" 
                                type="text" 
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Sequence Order:</label>
                            <input 
                                v-model.number="stageForm.order" 
                                type="number" 
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl text-center font-bold"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Timeline Group:</label>
                            <select 
                                v-model="stageForm.group"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            >
                                <option value="Recent Order">Recent Order</option>
                                <option value="Validation">Validation</option>
                                <option value="Designing">Designing</option>
                                <option value="Fabrication">Fabrication</option>
                                <option value="Inspection">Inspection</option>
                                <option value="Shipment">Shipment</option>
                                <option value="Reconciliation">Reconciliation</option>
                                <option value="Exception">Exception</option>
                            </select>
                        </div>
                    </div>

                    <!-- Live Badge Preview in Modal -->
                    <div class="pt-2">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Live Badge Preview:</label>
                        <StatusBadge
                            :label="stageForm.name || 'Sample Stage'"
                            :color="stageForm.color"
                            :icon="stageForm.icon"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <SecondaryButton @click="isStageModalOpen = false">Cancel</SecondaryButton>
                        <PrimaryButton @click="submitStage" :disabled="isSubmitting">
                            Save Stage
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
