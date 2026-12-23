<script setup>
import { ref, computed, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    roles: {
        type: Array,
        default: () => [],
    },
    employees: {
        type: Array,
        default: () => [],
    },
    initial_role_id: {
        type: Number,
        default: null,
    },
    can_manage: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();

const selectedRoleId = ref(
    props.initial_role_id && props.roles.some(r => r.id === props.initial_role_id)
        ? props.initial_role_id
        : (props.roles[0]?.id || 2)
);
const roleGrants = ref([]);
const roleMetadata = ref(null);
const isLoading = ref(false);
const isBatchSaving = ref(false);
const isCloning = ref(false);
const cloneSourceRoleId = ref('');
const filterText = ref('');
const groupFilter = ref('all');

const activeRole = computed(() => {
    const base = props.roles.find(r => r.id === Number(selectedRoleId.value));
    if (roleMetadata.value && Number(roleMetadata.value.id) === Number(selectedRoleId.value)) {
        return { ...base, ...roleMetadata.value };
    }
    return base || null;
});

const assignedStaffCount = computed(() =>
    props.employees.filter(e => Number(e.role_id || e.fk_role_id) === Number(selectedRoleId.value)).length
);

const authorizedCount = computed(() => roleGrants.value.filter(g => g.can_view).length);
const restrictedCount = computed(() => roleGrants.value.filter(g => !g.can_view).length);

const uniqueGroups = computed(() => {
    const set = new Set();
    roleGrants.value.forEach(g => {
        if (g.module_group) set.add(g.module_group);
    });
    return Array.from(set);
});

const filteredGrants = computed(() => {
    let list = roleGrants.value;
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
    if (!selectedRoleId.value) return;
    isLoading.value = true;
    try {
        const res = await axios.get(route('users.roles.grants', { id: selectedRoleId.value }));
        if (res.data.success) {
            roleGrants.value = res.data.grants;
            roleMetadata.value = res.data.role;
        }
    } catch (e) {
        toast.error('Failed to load role module grants.');
    } finally {
        isLoading.value = false;
    }
};

const toggleAccess = async (g) => {
    const nextVal = !g.can_view;
    g.can_view = nextVal;
    g.is_authorized = nextVal;
    try {
        const res = await axios.post(route('users.roles.grants.save', { id: selectedRoleId.value }), {
            module_id: g.module_id,
            can_view: nextVal,
            is_authorized: nextVal,
        });
        if (res.data.success) {
            toast.success(`${g.module_name}: ${nextVal ? 'Authorized for role' : 'Restricted for role'}`);
        }
    } catch (e) {
        g.can_view = !nextVal;
        g.is_authorized = !nextVal;
        toast.error('Failed to update role module access.');
    }
};

const authorizeAll = async () => {
    if (!activeRole.value) return;
    if (!confirm(`Authorize ALL modules for role "${activeRole.value.name}"?`)) return;
    isBatchSaving.value = true;
    try {
        roleGrants.value.forEach(g => {
            g.can_view = true;
            g.is_authorized = true;
        });
        await axios.post(route('users.roles.batch_save', { id: selectedRoleId.value }), {
            grants: roleGrants.value,
        });
        toast.success(`All modules authorized for ${activeRole.value.name}.`);
    } catch (e) {
        toast.error('Failed to authorize role modules.');
    } finally {
        isBatchSaving.value = false;
    }
};

const revokeAll = async () => {
    if (!activeRole.value) return;
    if (!confirm(`Revoke ALL modules for role "${activeRole.value.name}"?`)) return;
    isBatchSaving.value = true;
    try {
        roleGrants.value.forEach(g => {
            g.can_view = false;
            g.is_authorized = false;
        });
        await axios.post(route('users.roles.batch_save', { id: selectedRoleId.value }), {
            grants: roleGrants.value,
        });
        toast.success(`All modules restricted for ${activeRole.value.name}.`);
    } catch (e) {
        toast.error('Failed to revoke role modules.');
    } finally {
        isBatchSaving.value = false;
    }
};

const cloneFromRole = async () => {
    if (!cloneSourceRoleId.value || !selectedRoleId.value) return;
    isCloning.value = true;
    try {
        const res = await axios.get(route('users.roles.grants', { id: cloneSourceRoleId.value }));
        if (res.data.success) {
            await axios.post(route('users.roles.batch_save', { id: selectedRoleId.value }), {
                grants: res.data.grants,
            });
            toast.success(`Cloned template from ${res.data.role?.name} to ${activeRole.value?.name}.`);
            cloneSourceRoleId.value = '';
            await loadGrants();
        }
    } catch (e) {
        toast.error('Failed to clone role template.');
    } finally {
        isCloning.value = false;
    }
};

onMounted(loadGrants);
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Role Templates & Presets" />

        <div class="p-3.5 space-y-3.5 max-w-[1650px] mx-auto font-mono">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-700 to-sky-600 text-white flex items-center justify-center text-base shadow-sm shrink-0">
                        <i class="fa-solid fa-layer-group"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">
                            Role Templates &amp; Presets
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Default module permission baselines stamped onto users
                        </p>
                    </div>
                </div>

                <div v-if="can_manage" class="flex items-center gap-2 flex-wrap">
                    <Link
                        :href="route('access.tools', { type: 'role', id: selectedRoleId })"
                        class="px-3 py-1.5 text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 rounded-lg transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-shapes text-indigo-600"></i>
                        <span>Role Modal Tools</span>
                    </Link>
                    <button
                        type="button"
                        @click="authorizeAll"
                        :disabled="isBatchSaving"
                        class="px-3 py-1.5 text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-lg transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <i class="fa-solid fa-check-double text-emerald-600"></i>
                        <span>Authorize All</span>
                    </button>
                    <button
                        type="button"
                        @click="revokeAll"
                        :disabled="isBatchSaving"
                        class="px-3 py-1.5 text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 rounded-lg transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <i class="fa-solid fa-ban text-rose-600"></i>
                        <span>Revoke All</span>
                    </button>
                </div>
            </div>

            <!-- Role Selector & Clone -->
            <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs space-y-3">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-end">
                    <div class="lg:col-span-6">
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                            Target Role
                        </label>
                        <select
                            v-model="selectedRoleId"
                            @change="loadGrants"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-indigo-200 focus:border-indigo-600 rounded-lg font-bold text-slate-900 cursor-pointer"
                        >
                            <option v-for="r in roles" :key="r.id" :value="r.id">
                                {{ r.name }} (Level {{ r.hierarchy_level }})
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-6">
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                            Clone Permissions From Role
                        </label>
                        <div class="flex items-center gap-1.5">
                            <select
                                v-model="cloneSourceRoleId"
                                class="flex-1 text-xs py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-lg text-slate-700 cursor-pointer"
                            >
                                <option value="">— Select Source Role —</option>
                                <option
                                    v-for="src in roles"
                                    :key="src.id"
                                    :value="src.id"
                                    :disabled="src.id === Number(selectedRoleId)"
                                >
                                    {{ src.name }} (Level {{ src.hierarchy_level }})
                                </option>
                            </select>
                            <button
                                @click="cloneFromRole"
                                :disabled="!cloneSourceRoleId || isCloning"
                                class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 disabled:opacity-50 text-white font-bold text-xs rounded-lg transition cursor-pointer"
                            >
                                Clone
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="activeRole" class="pt-2.5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="text-slate-600">
                        <strong class="text-slate-900">{{ activeRole.name }}</strong> &bull;
                        Level {{ activeRole.hierarchy_level }} &bull;
                        <span class="text-indigo-600 font-bold">{{ assignedStaffCount }} staff assigned</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold">
                            {{ authorizedCount }} Authorized
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 border border-slate-200 font-bold">
                            {{ restrictedCount }} Restricted
                        </span>
                    </div>
                </div>
            </div>

            <!-- Role Grants Table -->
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
                        <p>Loading role template...</p>
                    </div>
                    <table v-else class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider sticky top-0 z-10">
                                <th class="py-2.5 px-3">Module</th>
                                <th class="py-2.5 px-3">Key</th>
                                <th class="py-2.5 px-3">Group</th>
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
                                <td class="py-2 px-3 text-center">
                                    <span
                                        :class="g.can_view ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                    >
                                        {{ g.can_view ? 'Authorized' : 'Restricted' }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right">
                                    <button
                                        type="button"
                                        @click="toggleAccess(g)"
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
