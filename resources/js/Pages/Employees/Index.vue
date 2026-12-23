<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useToast } from '@/Composables/useToast';
import { useConfirm } from '@/Composables/useConfirm';
import axios from 'axios';

const props = defineProps({
    employees: {
        type: Array,
        default: () => [],
    },
    roles: {
        type: Array,
        default: () => [],
    },
    departments: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    can_manage: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();
const { ask: askConfirm } = useConfirm();

const searchQuery = ref(props.filters.search || '');
const selectedDept = ref(props.filters.department || '');
const selectedRole = ref(props.filters.role || '');
const selectedUserIds = ref([]);
const isDeletingUsers = ref(false);

const isSuperAdminUser = (emp) => {
    if (!emp) return false;
    return emp.role_id === 1 || (emp.email || '').toLowerCase() === 'ishtiaque.meyo@gmail.com';
};

const isAllSelected = computed(() => {
    const selectable = props.employees.filter(e => !isSuperAdminUser(e));
    return selectable.length > 0 && selectedUserIds.value.length === selectable.length;
});

const toggleSelectAll = () => {
    if (isAllSelected.value) {
        selectedUserIds.value = [];
    } else {
        selectedUserIds.value = props.employees.filter(e => !isSuperAdminUser(e)).map(e => e.id);
    }
};

const applyFilters = () => {
    router.get(route('employees.index'), {
        search: searchQuery.value || undefined,
        department: selectedDept.value || undefined,
        role: selectedRole.value || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const clearFilters = () => {
    searchQuery.value = '';
    selectedDept.value = '';
    selectedRole.value = '';
    applyFilters();
};

const isUserModalOpen = ref(false);
const isSubmittingUser = ref(false);
const userForm = ref({
    id: null,
    name: '',
    email: '',
    employee_code: '',
    department_id: '',
    role_id: '',
    password: '',
});

const openUserModal = (emp = null) => {
    if (emp) {
        userForm.value = {
            id: emp.id,
            name: emp.name,
            email: emp.email,
            employee_code: emp.employee_code,
            department_id: emp.department_id || '',
            role_id: emp.role_id || '',
            password: '',
        };
    } else {
        userForm.value = {
            id: null,
            name: '',
            email: '',
            employee_code: '',
            department_id: props.departments[0]?.id || '',
            role_id: props.roles.find(r => r.name === 'Staff')?.id || props.roles[0]?.id || '',
            password: '',
        };
    }
    isUserModalOpen.value = true;
};

const submitUserForm = async () => {
    if (!userForm.value.name || !userForm.value.email) {
        toast.warning('Name and Email are required.');
        return;
    }
    isSubmittingUser.value = true;
    try {
        const res = await axios.post(route('users.save'), userForm.value);
        if (res.data.success) {
            toast.success(res.data.message);
            isUserModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save employee.');
    } finally {
        isSubmittingUser.value = false;
    }
};

const deleteSingleUser = async (emp) => {
    if (!emp || isSuperAdminUser(emp)) {
        toast.error('The Super Admin account cannot be deleted.');
        return;
    }
    const ok = await askConfirm({
        title: `Delete User: ${emp.name}?`,
        message: `Permanently delete "${emp.name}" (${emp.email})? This cannot be undone.`,
        confirmText: 'Delete User',
        variant: 'danger',
    });
    if (!ok) return;

    isDeletingUsers.value = true;
    try {
        const res = await axios.delete(`/users/${emp.id}`);
        if (res.data.success) {
            toast.success(res.data.message || 'User deleted.');
            selectedUserIds.value = selectedUserIds.value.filter(id => id !== emp.id);
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error deleting user.');
    } finally {
        isDeletingUsers.value = false;
    }
};

const bulkDeleteSelected = async () => {
    if (!selectedUserIds.value.length) return;
    const count = selectedUserIds.value.length;
    const ok = await askConfirm({
        title: `Delete ${count} Selected Users?`,
        message: `Permanently delete ${count} selected employee accounts? This cannot be undone.`,
        confirmText: `Delete ${count} Users`,
        variant: 'danger',
    });
    if (!ok) return;

    isDeletingUsers.value = true;
    try {
        const res = await axios.post('/users/bulk-delete', { ids: selectedUserIds.value });
        if (res.data.success) {
            toast.success(res.data.message || `Deleted ${count} users.`);
            selectedUserIds.value = [];
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error deleting users.');
    } finally {
        isDeletingUsers.value = false;
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Employee Directory" />

        <div class="p-3.5 space-y-3.5 max-w-[1650px] mx-auto font-mono">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-slate-800 to-indigo-700 text-white flex items-center justify-center text-base shadow-sm shrink-0">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            <span>Employee Directory</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                {{ employees.length }}
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Add, edit, or remove staff accounts and jump directly to their access settings
                        </p>
                    </div>
                </div>

                <div v-if="can_manage" class="flex items-center gap-2">
                    <button
                        v-if="selectedUserIds.length"
                        type="button"
                        @click="bulkDeleteSelected"
                        :disabled="isDeletingUsers"
                        class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs rounded-lg transition cursor-pointer"
                    >
                        Delete Selected ({{ selectedUserIds.length }})
                    </button>
                    <button
                        type="button"
                        @click="openUserModal()"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg shadow-2xs transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <i class="fa-solid fa-user-plus text-[11px]"></i>
                        <span>Add Employee</span>
                    </button>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white p-3 rounded-xl border border-slate-200 shadow-xs flex flex-wrap items-center justify-between gap-2.5 text-xs">
                <div class="flex items-center gap-2 flex-1 min-w-[220px] max-w-md">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input
                            v-model="searchQuery"
                            @keyup.enter="applyFilters"
                            type="text"
                            placeholder="Search by name, code, or email..."
                            class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs"
                        />
                    </div>
                    <button @click="applyFilters" class="px-3 py-1.5 bg-slate-800 text-white rounded-lg font-bold hover:bg-slate-900 cursor-pointer">
                        Filter
                    </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <select v-model="selectedDept" @change="applyFilters" class="py-1.5 px-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs">
                        <option value="">All Departments</option>
                        <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <select v-model="selectedRole" @change="applyFilters" class="py-1.5 px-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs">
                        <option value="">All Roles</option>
                        <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                    </select>
                    <button @click="clearFilters" class="px-2 py-1.5 text-slate-500 hover:bg-slate-100 rounded-lg cursor-pointer" title="Reset">
                        <i class="fa-solid fa-rotate-right text-xs"></i>
                    </button>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                                <th class="py-2.5 px-3 w-8 text-center">
                                    <input type="checkbox" :checked="isAllSelected" @change="toggleSelectAll" class="rounded border-slate-300 text-indigo-600 cursor-pointer" />
                                </th>
                                <th class="py-2.5 px-3">Employee</th>
                                <th class="py-2.5 px-3">Role &amp; Level</th>
                                <th class="py-2.5 px-3">Department</th>
                                <th class="py-2.5 px-3 text-center">Status</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="emp in employees" :key="emp.id" :class="selectedUserIds.includes(emp.id) ? 'bg-indigo-50/70' : 'hover:bg-slate-50'">
                                <td class="py-2 px-3 text-center">
                                    <input v-if="!isSuperAdminUser(emp)" type="checkbox" :value="emp.id" v-model="selectedUserIds" class="rounded border-slate-300 text-indigo-600 cursor-pointer" />
                                    <i v-else class="fa-solid fa-shield-halved text-amber-600 text-[10px]" title="Protected Super Admin"></i>
                                </td>
                                <td class="py-2 px-3 flex items-center gap-2.5">
                                    <div class="w-7 h-7 rounded-full bg-slate-800 text-white font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ (emp.name || 'U').substring(0, 2).toUpperCase() }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900 truncate">{{ emp.name }}</div>
                                        <div class="text-[10px] text-slate-400 truncate">{{ emp.email }} &bull; {{ emp.employee_code }}</div>
                                    </div>
                                </td>
                                <td class="py-2 px-3">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        {{ emp.role_name }} ({{ emp.hierarchy_level }})
                                    </span>
                                </td>
                                <td class="py-2 px-3">
                                    <StatusBadge :label="emp.department_name" :color="emp.department_color" />
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span :class="emp.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'" class="px-2 py-0.5 rounded-full text-[10px] font-bold border">
                                        {{ emp.is_active ? 'Active' : 'Suspended' }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <Link
                                            :href="route('users.index', { employee: emp.id })"
                                            class="px-2 py-1 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg text-[10px] font-bold transition"
                                        >
                                            Permissions
                                        </Link>
                                        <Link
                                            :href="route('access.tools', { type: 'user', id: emp.id })"
                                            class="px-2 py-1 text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg text-[10px] font-bold transition"
                                        >
                                            Modal RBAC
                                        </Link>
                                        <button
                                            v-if="can_manage"
                                            @click="openUserModal(emp)"
                                            class="px-2 py-1 text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 rounded-lg text-[10px] font-bold transition cursor-pointer"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            v-if="can_manage && !isSuperAdminUser(emp)"
                                            @click="deleteSingleUser(emp)"
                                            class="px-2 py-1 text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg text-[10px] font-bold transition cursor-pointer"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!employees.length">
                                <td colspan="6" class="py-8 text-center text-slate-400">No employees found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add / Edit Employee Modal -->
        <Modal :show="isUserModalOpen" @close="isUserModalOpen = false" max-width="lg">
            <div class="p-5 space-y-4 font-mono">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <h2 class="text-base font-bold text-slate-900">
                        {{ userForm.id ? 'Edit Employee' : 'Add Employee' }}
                    </h2>
                    <button @click="isUserModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Full Name *</label>
                        <input v-model="userForm.name" type="text" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Email *</label>
                        <input v-model="userForm.email" type="email" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Employee Code</label>
                        <input v-model="userForm.employee_code" type="text" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Department</label>
                        <select v-model="userForm.department_id" class="w-full rounded-lg border-slate-300 text-xs">
                            <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Role *</label>
                        <select v-model="userForm.role_id" class="w-full rounded-lg border-slate-300 text-xs">
                            <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">{{ userForm.id ? 'New Password (optional)' : 'Password' }}</label>
                        <input v-model="userForm.password" type="password" class="w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-3">
                    <SecondaryButton @click="isUserModalOpen = false">Cancel</SecondaryButton>
                    <PrimaryButton :disabled="isSubmittingUser" @click="submitUserForm">
                        {{ isSubmittingUser ? 'Saving...' : 'Save Employee' }}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
