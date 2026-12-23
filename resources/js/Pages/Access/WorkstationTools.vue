<script setup>
import { ref, computed, onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    all_employees: {
        type: Array,
        default: () => [],
    },
    roles: {
        type: Array,
        default: () => [],
    },
    workstation_components: {
        type: Array,
        default: () => [],
    },
    initial_type: {
        type: String,
        default: 'user',
    },
    initial_id: {
        type: Number,
        default: null,
    },
    can_manage: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();

const defaultWorkstationComponents = [
    { key: 'comp_user_assignments', name: 'User Assignments & Allocation', description: 'Staff allocation to workstation, assign/unassign personnel grouped by department.', icon: 'fa-users' },
    { key: 'comp_history', name: 'History & Activity Feed', description: 'Guidance, handover logs, operational history, and stage timeline.', icon: 'fa-clock-rotate-left' },
    { key: 'comp_comments', name: 'Comments & Design Instructions', description: 'Design guidance, comments composer, audio voice notes, and file attachments.', icon: 'fa-comments' },
    { key: 'comp_item_details', name: 'Item Details & Specs', description: 'Product specifications, dimensions breakdown, attributes, and photos lightbox.', icon: 'fa-box-open' },
    { key: 'comp_financial_info', name: 'Financial Info of the Order', description: 'Financial reconciliation, materialized amounts, payments, customer billing, and margin.', icon: 'fa-file-invoice-dollar' },
    { key: 'comp_heat_welding', name: 'Heat Welding Operations', description: 'Heat weld seams, weld length, rate calculations, and sealing specifications.', icon: 'fa-fire-burner' },
    { key: 'comp_fabrication', name: 'Fabrication & Stitching', description: 'Stitching rates, cover lengths, materials BOM breakdown, and fabrication costs.', icon: 'fa-scissors' },
    { key: 'comp_shipment_info', name: 'Shipment & Logistics Info', description: 'Carrier tracking, shipment date, estimated delivery, and delivery status.', icon: 'fa-truck-fast' },
    { key: 'comp_audit_info', name: 'Audit Information & System Trail', description: 'Complete audit log trail, transition logs, actor details, and timestamps.', icon: 'fa-shield-halved' },
];

const modalActionButtons = [
    { key: 'btn_advance_stage', name: 'Advance Stage Button', description: 'Move order forward to next sequential stage.', icon: 'fa-forward-step' },
    { key: 'btn_revert_stage', name: 'Revert Stage Button', description: 'Return order back to previous stage.', icon: 'fa-backward-step' },
    { key: 'btn_jump_stage', name: 'Jump Stage Button', description: 'Non-sequential stage jump across pipeline.', icon: 'fa-rocket' },
    { key: 'btn_assign_employee', name: 'Save / Assign Staff Button', description: 'Assign or unassign employees to the order.', icon: 'fa-user-plus' },
    { key: 'btn_save_activity', name: 'Post Comment / Activity Button', description: 'Save notes, comments, and attachments.', icon: 'fa-paper-plane' },
    { key: 'btn_logistics', name: 'Save Logistics / Tracking Button', description: 'Update carrier, tracking #, and delivery dates.', icon: 'fa-truck' },
    { key: 'btn_finance', name: 'Save Financials Button', description: 'Update reconciliation, payment, and dispute fields.', icon: 'fa-dollar-sign' },
    { key: 'btn_details', name: 'View Item Details Button', description: 'Inspect item specs and attributes.', icon: 'fa-eye' },
    { key: 'btn_manage_materials_costs', name: 'Manage Materials & Costs Button', description: 'Edit BOM materials and itemized order costs.', icon: 'fa-coins' },
    { key: 'btn_save_fabrication', name: 'Save Fabrication Button', description: 'Update stitching and fabrication measurements.', icon: 'fa-scissors' },
    { key: 'btn_save_heatweld', name: 'Save Heat Weld Button', description: 'Update heat welding seam and rate entries.', icon: 'fa-fire' },
    { key: 'override_stage_tab_visibility', name: 'Show All Modal Tabs (Override Stage)', description: 'Show all authorized modal tabs regardless of current stage.', icon: 'fa-layer-group' },
];

const componentsList = computed(() =>
    props.workstation_components?.length ? props.workstation_components : defaultWorkstationComponents
);

const allKeys = computed(() => [
    ...componentsList.value.map(c => c.key),
    ...modalActionButtons.map(b => b.key),
]);

const targetType = ref(props.initial_type === 'role' ? 'role' : 'user');
const targetId = ref(
    props.initial_id
        ? props.initial_id
        : (targetType.value === 'role' ? (props.roles[0]?.id || null) : (props.all_employees[0]?.id || null))
);
const selectedKeys = ref([]);
const isLoading = ref(false);
const isSaving = ref(false);

const targetName = computed(() => {
    if (targetType.value === 'role') {
        return props.roles.find(r => r.id === Number(targetId.value))?.name || 'Role';
    }
    return props.all_employees.find(e => e.id === Number(targetId.value))?.name || 'Employee';
});

const onTypeChange = () => {
    if (targetType.value === 'role') {
        targetId.value = props.roles[0]?.id || null;
    } else {
        targetId.value = props.all_employees[0]?.id || null;
    }
    loadPermissions();
};

const loadPermissions = async () => {
    if (!targetId.value) return;
    isLoading.value = true;
    try {
        const url = targetType.value === 'user'
            ? route('users.grants', { id: targetId.value })
            : route('users.roles.grants', { id: targetId.value });
        const res = await axios.get(url);
        if (res.data?.success) {
            const fromGrants = (res.data.grants || []).find(
                g => Array.isArray(g.assignment_modal_permissions) && g.assignment_modal_permissions.length > 0
            )?.assignment_modal_permissions;

            if (fromGrants) {
                selectedKeys.value = [...fromGrants];
            } else if (targetType.value === 'user') {
                const emp = props.all_employees.find(e => e.id === Number(targetId.value));
                selectedKeys.value = Array.isArray(emp?.assignment_modal_permissions) && emp.assignment_modal_permissions.length
                    ? [...emp.assignment_modal_permissions]
                    : [...allKeys.value];
            } else {
                selectedKeys.value = [...allKeys.value];
            }
        }
    } catch (e) {
        toast.error('Failed to load modal RBAC permissions.');
    } finally {
        isLoading.value = false;
    }
};

const toggleKey = (key) => {
    const idx = selectedKeys.value.indexOf(key);
    if (idx !== -1) selectedKeys.value.splice(idx, 1);
    else selectedKeys.value.push(key);
};

const grantAll = () => {
    selectedKeys.value = [...allKeys.value];
};

const revokeAll = () => {
    selectedKeys.value = [];
};

const save = async () => {
    if (!targetId.value) return;
    isSaving.value = true;
    try {
        const url = targetType.value === 'user'
            ? route('users.workstation_components.save', { id: targetId.value })
            : route('users.roles.workstation_components.save', { id: targetId.value });
        const res = await axios.post(url, { components: selectedKeys.value });
        if (res.data?.success) {
            toast.success(res.data.message || 'Modal RBAC permissions saved.');
        }
    } catch (e) {
        toast.error('Failed to save modal RBAC permissions.');
    } finally {
        isSaving.value = false;
    }
};

onMounted(loadPermissions);
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Modal Tools & Buttons RBAC" />

        <div class="p-3.5 space-y-3.5 max-w-[1650px] mx-auto font-mono">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-700 to-purple-600 text-white flex items-center justify-center text-base shadow-sm shrink-0">
                        <i class="fa-solid fa-shapes"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">
                            Modal Tools &amp; Buttons RBAC
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Individually manage workstation modal sub-components and action buttons per user or role
                        </p>
                    </div>
                </div>

                <div v-if="can_manage" class="flex items-center gap-2 flex-wrap">
                    <button
                        type="button"
                        @click="grantAll"
                        class="px-3 py-1.5 text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg transition cursor-pointer"
                    >
                        <i class="fa-solid fa-check-double mr-1"></i> Grant All
                    </button>
                    <button
                        type="button"
                        @click="revokeAll"
                        class="px-3 py-1.5 text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg transition cursor-pointer"
                    >
                        <i class="fa-solid fa-ban mr-1"></i> Revoke All
                    </button>
                    <PrimaryButton @click="save" :disabled="isSaving || isLoading">
                        <i v-if="isSaving" class="fa-solid fa-spinner fa-spin mr-1.5"></i>
                        <i v-else class="fa-solid fa-floppy-disk mr-1.5"></i>
                        <span>Save Modal RBAC</span>
                    </PrimaryButton>
                </div>
            </div>

            <!-- Target Selector -->
            <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                        Target Scope
                    </label>
                    <select
                        v-model="targetType"
                        @change="onTypeChange"
                        class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-300 rounded-lg font-bold text-slate-900 cursor-pointer"
                    >
                        <option value="user">Individual User</option>
                        <option value="role">Role Baseline</option>
                    </select>
                </div>

                <div class="md:col-span-6">
                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                        {{ targetType === 'user' ? 'Select Employee' : 'Select Role' }}
                    </label>
                    <select
                        v-model="targetId"
                        @change="loadPermissions"
                        class="w-full text-xs py-2 px-3 bg-slate-50 border border-indigo-200 focus:border-indigo-600 rounded-lg font-bold text-slate-900 cursor-pointer"
                    >
                        <template v-if="targetType === 'user'">
                            <option v-for="emp in all_employees" :key="emp.id" :value="emp.id">
                                {{ emp.name }} ({{ emp.email }}) — {{ emp.role_name || 'Staff' }}
                            </option>
                        </template>
                        <template v-else>
                            <option v-for="r in roles" :key="r.id" :value="r.id">
                                {{ r.name }} (Level {{ r.hierarchy_level }})
                            </option>
                        </template>
                    </select>
                </div>

                <div class="md:col-span-3 flex items-center justify-end">
                    <span class="px-3 py-2 rounded-lg bg-slate-100 border border-slate-200 text-xs font-bold text-slate-700">
                        {{ selectedKeys.length }} / {{ allKeys.length }} Enabled for {{ targetName }}
                    </span>
                </div>
            </div>

            <!-- Permissions Grid -->
            <div v-if="isLoading" class="bg-white rounded-xl border border-slate-200 p-10 text-center text-slate-400 text-xs">
                <i class="fa-solid fa-spinner fa-spin text-xl mb-2 text-indigo-600"></i>
                <p>Loading modal permissions...</p>
            </div>

            <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <!-- Modal Sub-Components -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-3">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600 flex items-center gap-1.5 border-b border-slate-100 pb-2">
                        <i class="fa-solid fa-cubes text-indigo-600"></i>
                        <span>Modal Sub-Components ({{ componentsList.length }})</span>
                    </h2>
                    <div class="space-y-2">
                        <div
                            v-for="comp in componentsList"
                            :key="comp.key"
                            @click="toggleKey(comp.key)"
                            class="p-2.5 rounded-xl border transition cursor-pointer flex items-center justify-between gap-2.5 select-none"
                            :class="selectedKeys.includes(comp.key) ? 'bg-indigo-50/70 border-indigo-300' : 'bg-white border-slate-200 hover:bg-slate-50'"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs shrink-0 border" :class="selectedKeys.includes(comp.key) ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-400'">
                                    <i :class="['fa-solid', comp.icon || 'fa-cubes']"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 truncate">{{ comp.name }}</div>
                                    <div class="text-[10px] text-slate-500 truncate">{{ comp.description }}</div>
                                </div>
                            </div>
                            <input type="checkbox" :checked="selectedKeys.includes(comp.key)" class="rounded border-slate-300 text-indigo-600 pointer-events-none" />
                        </div>
                    </div>
                </div>

                <!-- Modal Action Buttons -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-3">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600 flex items-center gap-1.5 border-b border-slate-100 pb-2">
                        <i class="fa-solid fa-toggle-on text-emerald-600"></i>
                        <span>Modal Action Buttons ({{ modalActionButtons.length }})</span>
                    </h2>
                    <div class="space-y-2">
                        <div
                            v-for="btn in modalActionButtons"
                            :key="btn.key"
                            @click="toggleKey(btn.key)"
                            class="p-2.5 rounded-xl border transition cursor-pointer flex items-center justify-between gap-2.5 select-none"
                            :class="selectedKeys.includes(btn.key) ? 'bg-emerald-50/70 border-emerald-300' : 'bg-white border-slate-200 hover:bg-slate-50'"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs shrink-0 border" :class="selectedKeys.includes(btn.key) ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-400'">
                                    <i :class="['fa-solid', btn.icon || 'fa-bolt']"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 truncate">{{ btn.name }}</div>
                                    <div class="text-[10px] text-slate-500 truncate">{{ btn.description }}</div>
                                </div>
                            </div>
                            <input type="checkbox" :checked="selectedKeys.includes(btn.key)" class="rounded border-slate-300 text-emerald-600 pointer-events-none" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
