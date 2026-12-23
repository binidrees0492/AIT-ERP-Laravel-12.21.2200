<script setup>
import { ref, computed, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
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
    initial_employee_id: {
        type: Number,
        default: null,
    },
    can_manage: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();

const selectedEmployeeId = ref(
    props.initial_employee_id && props.all_employees.some(e => e.id === props.initial_employee_id)
        ? props.initial_employee_id
        : (props.all_employees[0]?.id || null)
);
const userGrants = ref([]);
const isLoading = ref(false);
const isBatchSaving = ref(false);
const filterText = ref('');
const groupFilter = ref('all');

const activeEmployee = computed(() =>
    props.all_employees.find(e => e.id === Number(selectedEmployeeId.value)) || null
);

const isSuperAdminUser = (emp) => {
    if (!emp) return false;
    return emp.role_id === 1 || (emp.email || '').toLowerCase() === 'ishtiaque.meyo@gmail.com';
};

const authorizedCount = computed(() => userGrants.value.filter(g => g.can_view).length);
const restrictedCount = computed(() => userGrants.value.filter(g => !g.can_view).length);

const uniqueGroups = computed(() => {
    const set = new Set();
    userGrants.value.forEach(g => {
        if (g.module_group) set.add(g.module_group);
    });
    return Array.from(set);
});

const filteredGrants = computed(() => {
    let list = userGrants.value;
    if (groupFilter.value !== 'all') {
        list = list.filter(g => (g.module_group || '').toLowerCase() === groupFilter.value.toLowerCase());
    }
    if (filterText.value.trim()) {
        const q = filterText.value.trim().toLowerCase();
        list = list.filter(g =>
            (g.module_name || '').toLowerCase().includes(q) ||
            (g.module_key || '').toLowerCase().includes(q) ||
            (g.module_group || '').toLowerCase().includes(q)
        );
    }
    return list;
});

const loadGrants = async () => {
    if (!selectedEmployeeId.value) return;
    isLoading.value = true;
    try {
        const res = await axios.get(route('users.grants', { id: selectedEmployeeId.value }));
        if (res.data.success) {
            userGrants.value = res.data.grants;
        }
    } catch (e) {
        toast.error('Failed to load user module grants.');
    } finally {
        isLoading.value = false;
    }
};

const saveGrant = async (g) => {
    if (!selectedEmployeeId.value) return;
    await axios.post(route('users.grants.save', { id: selectedEmployeeId.value }), {
        module_id: g.module_id,
        can_view: g.can_view,
        can_create: g.can_create,
        can_edit: g.can_edit,
        can_delete: g.can_delete,
        hide_financials: g.hide_financials,
    });
};

const toggleModuleAccess = async (g) => {
    const nextVal = !g.can_view;
    g.can_view = nextVal;
    g.is_authorized = nextVal;
    if (!nextVal) {
        g.can_create = false;
        g.can_edit = false;
        g.can_delete = false;
    }
    try {
        await saveGrant(g);
        toast.success(`${g.module_name}: ${nextVal ? 'Authorized' : 'Restricted (403)'}`);
    } catch (e) {
        g.can_view = !nextVal;
        g.is_authorized = !nextVal;
        toast.error(`Failed to update access for ${g.module_name}.`);
    }
};

const togglePermissionFlag = async (g, flag) => {
    g[flag] = !g[flag];
    if (g[flag] && !g.can_view && flag !== 'hide_financials') {
        g.can_view = true;
    }
    try {
        await saveGrant(g);
        toast.success(`${g.module_name}: Updated ${flag.replace('can_', '')}.`);
    } catch (e) {
        g[flag] = !g[flag];
        toast.error('Failed to save permission change.');
    }
};

const toggleAllRow = async (g) => {
    const target = !(g.can_view && g.can_edit && g.can_create && g.can_delete);
    g.can_view = target;
    g.can_edit = target;
    g.can_create = target;
    g.can_delete = target;
    try {
        await saveGrant(g);
        toast.success(`${g.module_name}: ${target ? 'All permissions granted' : 'All permissions revoked'}`);
    } catch (e) {
        toast.error('Failed to update permissions.');
    }
};

const authorizeAll = async () => {
    if (!activeEmployee.value) return;
    if (!confirm(`Authorize ALL modules for "${activeEmployee.value.name}"?`)) return;
    isBatchSaving.value = true;
    try {
        userGrants.value.forEach(g => {
            g.can_view = true;
            g.can_create = true;
            g.can_edit = true;
            g.can_delete = true;
        });
        await axios.post(route('users.batch_save', { id: selectedEmployeeId.value }), {
            grants: userGrants.value,
        });
        toast.success(`All modules authorized for ${activeEmployee.value.name}.`);
    } catch (e) {
        toast.error('Failed to authorize modules.');
    } finally {
        isBatchSaving.value = false;
    }
};

const revokeAll = async () => {
    if (!activeEmployee.value) return;
    if (!confirm(`Revoke ALL module permissions (403 Default) for "${activeEmployee.value.name}"?`)) return;
    isBatchSaving.value = true;
    try {
        userGrants.value.forEach(g => {
            g.can_view = false;
            g.can_create = false;
            g.can_edit = false;
            g.can_delete = false;
        });
        await axios.post(route('users.batch_save', { id: selectedEmployeeId.value }), {
            grants: userGrants.value,
        });
        toast.success(`All permissions revoked for ${activeEmployee.value.name}.`);
    } catch (e) {
        toast.error('Failed to revoke permissions.');
    } finally {
        isBatchSaving.value = false;
    }
};

const applyRolePreset = async () => {
    if (!activeEmployee.value) return;
    const roleId = activeEmployee.value.role_id || activeEmployee.value.fk_role_id || 6;
    if (!confirm(`Apply default role template permissions to "${activeEmployee.value.name}"?`)) return;
    isBatchSaving.value = true;
    try {
        const res = await axios.post(route('users.apply_role_preset', { id: selectedEmployeeId.value }), {
            role_id: roleId,
        });
        if (res.data.success) {
            userGrants.value = res.data.grants;
            toast.success(`Applied role baseline to ${activeEmployee.value.name}.`);
        }
    } catch (e) {
        toast.error('Failed to apply role template.');
    } finally {
        isBatchSaving.value = false;
    }
};

onMounted(loadGrants);
</script>

<template>
    <AuthenticatedLayout>
        <Head title="User Authorizations (RBAC)" />

        <div class="p-3.5 space-y-3.5 max-w-[1650px] mx-auto font-mono">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-700 to-violet-600 text-white flex items-center justify-center text-base shadow-sm shrink-0">
                        <i class="fa-solid fa-user-shield"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">
                            User Authorizations (RBAC)
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Individual module permissions per employee (defaults to 403)
                        </p>
                    </div>
                </div>

                <div v-if="can_manage" class="flex items-center gap-2 flex-wrap">
                    <Link
                        :href="route('access.tools', { type: 'user', id: selectedEmployeeId })"
                        class="px-3 py-1.5 text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 rounded-lg transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-shapes text-indigo-600"></i>
                        <span>Modal Tools RBAC</span>
                    </Link>
                    <button
                        type="button"
                        @click="applyRolePreset"
                        :disabled="isBatchSaving || !activeEmployee"
                        class="px-3 py-1.5 text-xs font-bold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-lg transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <i class="fa-solid fa-wand-magic-sparkles text-amber-600"></i>
                        <span>Apply Role Template</span>
                    </button>
                    <button
                        type="button"
                        @click="authorizeAll"
                        :disabled="isBatchSaving || !activeEmployee"
                        class="px-3 py-1.5 text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-lg transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <i class="fa-solid fa-check-double text-emerald-600"></i>
                        <span>Authorize All</span>
                    </button>
                    <button
                        type="button"
                        @click="revokeAll"
                        :disabled="isBatchSaving || !activeEmployee"
                        class="px-3 py-1.5 text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 rounded-lg transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <i class="fa-solid fa-ban text-rose-600"></i>
                        <span>Revoke All</span>
                    </button>
                </div>
            </div>

            <!-- Target Employee Selector -->
            <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs space-y-3">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-center">
                    <div class="lg:col-span-8">
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                            Select Employee Account
                        </label>
                        <select
                            v-model="selectedEmployeeId"
                            @change="loadGrants"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-indigo-200 focus:border-indigo-600 rounded-lg font-bold text-slate-900 cursor-pointer"
                        >
                            <option v-for="emp in all_employees" :key="emp.id" :value="emp.id">
                                {{ emp.name }} ({{ emp.email }}) — {{ emp.role_name || 'Staff' }} [{{ emp.department_name || 'General' }}]
                            </option>
                        </select>
                    </div>
                    <div class="lg:col-span-4 flex items-center justify-end gap-2 pt-4">
                        <span class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold text-xs">
                            {{ authorizedCount }} Authorized
                        </span>
                        <span class="px-3 py-1.5 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 font-bold text-xs">
                            {{ restrictedCount }} Restricted (403)
                        </span>
                    </div>
                </div>

                <div v-if="activeEmployee" class="pt-2.5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-slate-900 text-white font-bold text-xs flex items-center justify-center shrink-0">
                            {{ (activeEmployee.name || 'U').substring(0, 2).toUpperCase() }}
                        </div>
                        <div>
                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                <span>{{ activeEmployee.name }}</span>
                                <span class="px-1.5 py-0.2 rounded text-[10px] bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">
                                    {{ activeEmployee.role_name || 'Staff' }}
                                </span>
                                <span v-if="isSuperAdminUser(activeEmployee)" class="px-1.5 py-0.2 rounded text-[10px] bg-amber-50 text-amber-800 border border-amber-200 font-bold">
                                    Super Admin Bypass
                                </span>
                            </div>
                            <div class="text-[10.5px] text-slate-400">
                                {{ activeEmployee.email }} &bull; {{ activeEmployee.employee_code || ('EMP-' + activeEmployee.id) }} &bull; {{ activeEmployee.department_name || 'Operations' }}
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 text-[10.5px] font-bold">
                        <span :class="activeEmployee.can_jump_stage ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'" class="px-2 py-0.5 rounded border">
                            {{ activeEmployee.can_jump_stage ? 'Stage Jump Allowed' : 'Sequential Only' }}
                        </span>
                        <span :class="activeEmployee.hide_financials ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200'" class="px-2 py-0.5 rounded border">
                            {{ activeEmployee.hide_financials ? 'Financials Masked' : 'Financials Visible' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Module Grants Table -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="p-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 flex-1 min-w-[240px] max-w-lg">
                        <div class="relative flex-1">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input
                                v-model="filterText"
                                type="text"
                                placeholder="Filter modules by name or key..."
                                class="w-full pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs"
                            />
                        </div>
                        <select
                            v-model="groupFilter"
                            class="py-1.5 px-2.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            <option value="all">All Groups</option>
                            <option v-for="g in uniqueGroups" :key="g" :value="g">{{ g }}</option>
                        </select>
                    </div>
                    <span class="text-slate-500 font-bold">{{ filteredGrants.length }} Modules</span>
                </div>

                <div class="overflow-x-auto max-h-[65vh] overflow-y-auto">
                    <div v-if="isLoading" class="p-10 text-center text-slate-400 text-xs">
                        <i class="fa-solid fa-spinner fa-spin text-xl mb-2 text-indigo-600"></i>
                        <p>Loading permissions...</p>
                    </div>
                    <table v-else class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider sticky top-0 z-10">
                                <th class="py-2.5 px-3">Module</th>
                                <th class="py-2.5 px-3">Key</th>
                                <th class="py-2.5 px-3">Group</th>
                                <th class="py-2.5 px-2 text-center">View</th>
                                <th class="py-2.5 px-2 text-center">Edit</th>
                                <th class="py-2.5 px-2 text-center">Add</th>
                                <th class="py-2.5 px-2 text-center">Delete</th>
                                <th class="py-2.5 px-2 text-center">All</th>
                                <th class="py-2.5 px-3 text-center">Status</th>
                                <th class="py-2.5 px-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="g in filteredGrants"
                                :key="g.module_id"
                                :class="g.can_view ? 'bg-white hover:bg-slate-50' : 'bg-slate-50/40 hover:bg-slate-50'"
                            >
                                <td class="py-2 px-3">
                                    <div class="flex items-center gap-2 font-bold text-slate-900">
                                        <i :class="['fa-solid', g.icon_class || g.module_icon || 'fa-cubes', g.can_view ? 'text-indigo-600' : 'text-slate-400', 'w-4 text-center']"></i>
                                        <span>{{ g.module_name }}</span>
                                    </div>
                                </td>
                                <td class="py-2 px-3">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ g.module_key }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-slate-600">{{ g.module_group || 'General' }}</td>
                                <td class="py-2 px-2 text-center">
                                    <input type="checkbox" :checked="g.can_view" @change="toggleModuleAccess(g)" class="rounded border-slate-300 text-emerald-600 cursor-pointer" />
                                </td>
                                <td class="py-2 px-2 text-center">
                                    <input type="checkbox" :checked="g.can_edit" @change="togglePermissionFlag(g, 'can_edit')" class="rounded border-slate-300 text-indigo-600 cursor-pointer" />
                                </td>
                                <td class="py-2 px-2 text-center">
                                    <input type="checkbox" :checked="g.can_create" @change="togglePermissionFlag(g, 'can_create')" class="rounded border-slate-300 text-sky-600 cursor-pointer" />
                                </td>
                                <td class="py-2 px-2 text-center">
                                    <input type="checkbox" :checked="g.can_delete" @change="togglePermissionFlag(g, 'can_delete')" class="rounded border-slate-300 text-rose-600 cursor-pointer" />
                                </td>
                                <td class="py-2 px-2 text-center">
                                    <input type="checkbox" :checked="g.can_view && g.can_edit && g.can_create && g.can_delete" @change="toggleAllRow(g)" class="rounded border-slate-300 text-purple-600 cursor-pointer" />
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span
                                        :class="g.can_view ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                    >
                                        {{ g.can_view ? 'Authorized' : '403' }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="toggleModuleAccess(g)"
                                        :class="g.can_view ? 'bg-emerald-600 hover:bg-rose-600 text-white' : 'bg-slate-100 hover:bg-indigo-600 text-slate-700 hover:text-white border border-slate-200'"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    >
                                        {{ g.can_view ? 'Revoke' : 'Authorize' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
