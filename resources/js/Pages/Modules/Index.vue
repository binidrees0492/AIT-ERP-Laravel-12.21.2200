<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useToast } from '@/Composables/useToast';
import { useConfirm } from '@/Composables/useConfirm';

const props = defineProps({
    modules: {
        type: Array,
        default: () => [],
    },
    groups: {
        type: Array,
        default: () => [],
    },
    can_manage: {
        type: Boolean,
        default: false,
    },
});

const toast = useToast();
const { ask: askConfirm } = useConfirm();

const searchQuery = ref('');
const filterGroup = ref('');
const isModalOpen = ref(false);
const isSaving = ref(false);

const form = ref({
    pk_module_id: null,
    module_key: '',
    module_name: '',
    module_group: 'Operations',
    match_path: '',
    nav_url: '',
    icon_class: 'fa-solid fa-circle',
    default_stage_scope: 'all_orders',
    sort_order: 0,
    show_in_nav: true,
    is_active: true,
});

const filteredModules = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.modules || []).filter((m) => {
        if (filterGroup.value && m.module_group !== filterGroup.value) return false;
        if (!q) return true;
        return (
            (m.module_name || '').toLowerCase().includes(q) ||
            (m.module_key || '').toLowerCase().includes(q) ||
            (m.module_group || '').toLowerCase().includes(q) ||
            (m.nav_url || '').toLowerCase().includes(q)
        );
    });
});

const openCreateModal = () => {
    form.value = {
        pk_module_id: null,
        module_key: '',
        module_name: '',
        module_group: 'Administration',
        match_path: '/',
        nav_url: '/',
        icon_class: 'fa-solid fa-cube',
        default_stage_scope: 'all_orders',
        sort_order: (props.modules?.length || 0) + 1,
        show_in_nav: true,
        is_active: true,
    };
    isModalOpen.value = true;
};

const openEditModal = (m) => {
    form.value = {
        pk_module_id: m.pk_module_id,
        module_key: m.module_key || '',
        module_name: m.module_name || '',
        module_group: m.module_group || 'General',
        match_path: m.match_path || '',
        nav_url: m.nav_url || '',
        icon_class: m.icon_class || 'fa-solid fa-circle',
        default_stage_scope: m.default_stage_scope || 'all_orders',
        sort_order: Number(m.sort_order ?? 0),
        show_in_nav: Boolean(Number(m.show_in_nav)),
        is_active: Boolean(Number(m.is_active)),
    };
    isModalOpen.value = true;
};

const saveModule = async () => {
    if (!form.value.module_key || !form.value.module_name || !form.value.nav_url) {
        toast.warning('Module key, name, and URL are required.');
        return;
    }
    isSaving.value = true;
    try {
        const res = await axios.post(route('modules.save'), form.value);
        if (res.data?.success) {
            toast.success(res.data.message);
            isModalOpen.value = false;
            router.reload({ only: ['modules', 'groups', 'nav_modules'] });
        } else {
            toast.error(res.data?.message || 'Failed to save module.');
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Error saving module.');
    } finally {
        isSaving.value = false;
    }
};

const toggleFlag = async (m, field) => {
    if (!props.can_manage) return;
    const nextVal = !Boolean(Number(m[field]));
    try {
        const res = await axios.post(route('modules.toggle', m.pk_module_id), {
            field,
            value: nextVal,
        });
        if (res.data?.success) {
            m[field] = nextVal ? 1 : 0;
            toast.success(res.data.message);
            router.reload({ only: ['nav_modules'], preserveScroll: true });
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to update module flag.');
    }
};

const deleteModule = async (m) => {
    if (!props.can_manage) return;
    const ok = await askConfirm({
        title: `Delete Module: ${m.module_name}?`,
        message: `Are you sure you want to delete "${m.module_name}" (${m.module_key})? This also clears its linked module stage rules.`,
        confirmText: 'Delete Module',
        variant: 'danger',
    });
    if (!ok) return;

    try {
        const res = await axios.delete(route('modules.destroy', m.pk_module_id));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['modules', 'groups'] });
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to delete module.');
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Modules Management" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center text-base shrink-0">
                        <i class="fa-solid fa-cubes"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            <span>Modules Management</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono">
                                {{ filteredModules.length }} Modules
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Add, edit, or remove ERP modules and control navbar visibility
                        </p>
                    </div>
                </div>

                <button
                    v-if="can_manage"
                    @click="openCreateModal"
                    class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg shadow-2xs transition flex items-center gap-1.5 cursor-pointer"
                >
                    <i class="fa-solid fa-plus text-[11px]"></i>
                    <span>Add Module</span>
                </button>
            </div>

            <!-- Search & Filter Bar -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex flex-wrap items-center gap-2.5">
                <div class="relative flex-1 min-w-[220px] max-w-md">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search by module name, key, group, or URL..."
                        class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition"
                    />
                </div>
                <select
                    v-model="filterGroup"
                    class="py-1.5 px-2.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-indigo-600"
                >
                    <option value="">All Groups</option>
                    <option v-for="g in groups" :key="g" :value="g">{{ g }}</option>
                </select>
            </div>

            <!-- Modules Table -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold text-slate-500 uppercase tracking-wider">
                                <th class="py-2 px-3">Order</th>
                                <th class="py-2 px-3">Module</th>
                                <th class="py-2 px-3">Key</th>
                                <th class="py-2 px-3">Group</th>
                                <th class="py-2 px-3">Route / URL</th>
                                <th class="py-2 px-3 text-center">Navbar</th>
                                <th class="py-2 px-3 text-center">Active</th>
                                <th v-if="can_manage" class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <tr v-for="m in filteredModules" :key="m.pk_module_id" class="hover:bg-slate-50/80 transition">
                                <td class="py-2 px-3 font-mono text-slate-500">{{ m.sort_order }}</td>
                                <td class="py-2 px-3">
                                    <div class="flex items-center gap-2 font-semibold text-slate-900">
                                        <i :class="[m.icon_class || 'fa-solid fa-circle', 'text-indigo-600 w-4 text-center']"></i>
                                        <span>{{ m.module_name }}</span>
                                    </div>
                                </td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-600">{{ m.module_key }}</td>
                                <td class="py-2 px-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ m.module_group || 'General' }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-500">{{ m.nav_url }}</td>
                                <td class="py-2 px-3 text-center">
                                    <button
                                        type="button"
                                        :disabled="!can_manage"
                                        @click="toggleFlag(m, 'show_in_nav')"
                                        :class="Number(m.show_in_nav) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold border transition cursor-pointer disabled:cursor-not-allowed"
                                    >
                                        {{ Number(m.show_in_nav) ? 'Shown' : 'Hidden' }}
                                    </button>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <button
                                        type="button"
                                        :disabled="!can_manage"
                                        @click="toggleFlag(m, 'is_active')"
                                        :class="Number(m.is_active) ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold border transition cursor-pointer disabled:cursor-not-allowed"
                                    >
                                        {{ Number(m.is_active) ? 'Active' : 'Disabled' }}
                                    </button>
                                </td>
                                <td v-if="can_manage" class="py-2 px-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditModal(m)"
                                            class="px-2 py-1 rounded-md bg-white hover:bg-indigo-50 text-indigo-700 border border-slate-200 text-[11px] font-semibold transition cursor-pointer"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteModule(m)"
                                            class="px-2 py-1 rounded-md bg-white hover:bg-rose-50 text-rose-700 border border-slate-200 text-[11px] font-semibold transition cursor-pointer"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!filteredModules.length">
                                <td :colspan="can_manage ? 8 : 7" class="py-8 text-center text-slate-400 text-xs">
                                    No modules found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add / Edit Module Modal -->
        <Modal :show="isModalOpen" @close="isModalOpen = false" max-width="lg">
            <div class="p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <h2 class="text-base font-bold text-slate-900">
                        {{ form.pk_module_id ? 'Edit Module' : 'Add New Module' }}
                    </h2>
                    <button @click="isModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Module Name *</label>
                        <input v-model="form.module_name" type="text" class="w-full rounded-lg border-slate-300 text-xs" placeholder="e.g. Modules Management" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Module Key *</label>
                        <input v-model="form.module_key" type="text" class="w-full rounded-lg border-slate-300 text-xs font-mono" placeholder="e.g. modules_manager" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Group</label>
                        <input v-model="form.module_group" type="text" class="w-full rounded-lg border-slate-300 text-xs" placeholder="e.g. Administration" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Sort Order</label>
                        <input v-model.number="form.sort_order" type="number" class="w-full rounded-lg border-slate-300 text-xs font-mono" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Navbar URL *</label>
                        <input v-model="form.nav_url" type="text" class="w-full rounded-lg border-slate-300 text-xs font-mono" placeholder="/modules" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Match Path *</label>
                        <input v-model="form.match_path" type="text" class="w-full rounded-lg border-slate-300 text-xs font-mono" placeholder="/modules" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">FontAwesome Icon Class</label>
                        <input v-model="form.icon_class" type="text" class="w-full rounded-lg border-slate-300 text-xs font-mono" placeholder="fa-solid fa-cubes" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Default Stage Scope</label>
                        <select v-model="form.default_stage_scope" class="w-full rounded-lg border-slate-300 text-xs">
                            <option value="all_orders">All Orders</option>
                            <option value="assigned_to_me">Assigned to Me</option>
                            <option value="assigned_to_dept">Assigned to Dept</option>
                            <option value="assigned_to_team">Assigned to Team</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center gap-6 pt-1 text-xs">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.show_in_nav" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                        <span class="font-semibold text-slate-700">Show in Navbar / Sidebar</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300 text-indigo-600" />
                        <span class="font-semibold text-slate-700">Module Active</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-3">
                    <SecondaryButton @click="isModalOpen = false">Cancel</SecondaryButton>
                    <PrimaryButton :disabled="isSaving" @click="saveModule">
                        {{ isSaving ? 'Saving...' : 'Save Module' }}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
