<script setup>
import { ref, computed, watch, onMounted } from 'vue';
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
    workstation_components: {
        type: Array,
        default: () => [],
    },
    stages: {
        type: Array,
        default: () => [],
    },
    module_configs: {
        type: Object,
        default: () => ({ modules: [], stages: [] }),
    },
    initial_tab: {
        type: String,
        default: 'workbench',
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    all_employees: {
        type: Array,
        default: () => [],
    },
    can_manage: {
        type: Boolean,
        default: true,
    },
    can_manage_stages: {
        type: Boolean,
        default: false,
    },
});

const toast = useToast();
const { ask: askConfirm } = useConfirm();

// Employees list for selection and management
const computedEmployees = computed(() => {
    return props.employees || [];
});

// Selection & Bulk deletion state
const selectedUserIds = ref([]);
const isDeletingUsers = ref(false);

const isSuperAdminUser = (emp) => {
    if (!emp) return false;
    return emp.role_id === 1 || (emp.email || '').toLowerCase() === 'ishtiaque.meyo@gmail.com';
};

const isAllSelected = computed(() => {
    const selectable = computedEmployees.value.filter(e => !isSuperAdminUser(e));
    return selectable.length > 0 && selectedUserIds.value.length === selectable.length;
});

const toggleSelectAll = () => {
    if (isAllSelected.value) {
        selectedUserIds.value = [];
    } else {
        selectedUserIds.value = computedEmployees.value
            .filter(e => !isSuperAdminUser(e))
            .map(e => e.id);
    }
};

const selectAll = () => {
    selectedUserIds.value = computedEmployees.value
        .filter(e => !isSuperAdminUser(e))
        .map(e => e.id);
};

const deselectAll = () => {
    selectedUserIds.value = [];
};

const deleteSingleUser = async (emp) => {
    if (!emp || isSuperAdminUser(emp)) {
        toast.error('The Super Admin account cannot be deleted.');
        return;
    }

    const ok = await askConfirm({
        title: `Delete User: ${emp.name}?`,
        message: `Are you sure you want to permanently delete "${emp.name}" (${emp.email})?\nAll module grants and assignment records will be cleaned up. This action cannot be undone.`,
        confirmText: 'Yes, Delete User',
        variant: 'danger',
    });
    if (!ok) return;

    isDeletingUsers.value = true;
    try {
        const res = await axios.delete(`/users/${emp.id}`);
        if (res.data.success) {
            toast.success(res.data.message || 'User deleted successfully.');
            selectedUserIds.value = selectedUserIds.value.filter(id => id !== emp.id);
            router.reload({ preserveScroll: true });
        } else {
            toast.error(res.data.message || 'Failed to delete user.');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error deleting user.');
    } finally {
        isDeletingUsers.value = false;
    }
};

const bulkDeleteSelected = async () => {
    if (!selectedUserIds.value.length) {
        toast.warning('Please select at least one user to delete.');
        return;
    }

    const count = selectedUserIds.value.length;
    const ok = await askConfirm({
        title: `Bulk Delete ${count} Selected Users?`,
        message: `Are you sure you want to permanently delete all ${count} selected users?\nOnly the Super Admin and your active session account are preserved. This action cannot be undone.`,
        confirmText: `Yes, Delete ${count} Users`,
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
        } else {
            toast.error(res.data.message || 'Failed to delete users.');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error performing bulk deletion.');
    } finally {
        isDeletingUsers.value = false;
    }
};

const getInitials = (name) => {
    if (!name) return '??';
    const parts = name.trim().split(/\s+/);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
};

// Main Workspace Tab: 'workbench' | 'module_stages' | 'stages' | 'directory'
const activeWorkspaceTab = ref(props.initial_tab || 'workbench');

// Synchronize tab with props.initial_tab if URL changes
watch(() => props.initial_tab, (newTab) => {
    if (newTab && activeWorkspaceTab.value !== newTab) {
        activeWorkspaceTab.value = newTab;
    }
});

// KPI Telemetry
const adminCount = computed(() => props.employees.filter(e => e.hierarchy_level >= 90).length);
const staffCount = computed(() => props.employees.filter(e => e.hierarchy_level < 90).length);

// ─────────────────────────────────────────────────────────────
// ─────────────────────────────────────────────────────────────
// WORKBENCH STATE: ZERO-TRUST USER & ROLE PERMISSIONS SYSTEM
// ─────────────────────────────────────────────────────────────
// 'user' = Individual User Direct Authorizations (Default 403)
// 'role' = Role Templates & Presets
const workbenchMode = ref('user');

const selectedRoleId = ref(props.roles[0]?.id || 2);
const roleGrants = ref([]);
const roleMetadata = ref(null);
const isLoadingRoleGrants = ref(false);
const grantsFilterText = ref('');
const grantsGroupFilter = ref('all');
const cloneSourceRoleId = ref('');
const isCloningGrants = ref(false);
const isBatchSaving = ref(false);

// Individual User State
const selectedEmployeeId = ref(props.all_employees?.[0]?.id || props.employees?.[0]?.id || 3);
const userGrants = ref([]);
const isLoadingUserGrants = ref(false);
const isBatchSavingUser = ref(false);

const activeWorkbenchRole = computed(() => {
    const fromProps = props.roles.find(r => r.id === Number(selectedRoleId.value));
    if (roleMetadata.value && Number(roleMetadata.value.id) === Number(selectedRoleId.value)) {
        return { ...fromProps, ...roleMetadata.value };
    }
    return fromProps || null;
});

const activeWorkbenchEmployee = computed(() => {
    const all = props.all_employees?.length ? props.all_employees : props.employees;
    return all.find(e => e.id === Number(selectedEmployeeId.value)) || props.employees[0] || null;
});

const roleEmployees = computed(() => {
    if (!selectedRoleId.value) return [];
    return computedEmployees.value.filter(e => Number(e.role_id || e.fk_role_id) === Number(selectedRoleId.value));
});

const authorizedCount = computed(() => {
    const list = workbenchMode.value === 'user' ? userGrants.value : roleGrants.value;
    return list.filter(g => g.can_view).length;
});

const restrictedCount = computed(() => {
    const list = workbenchMode.value === 'user' ? userGrants.value : roleGrants.value;
    return list.filter(g => !g.can_view).length;
});

const setWorkbenchMode = (mode) => {
    workbenchMode.value = mode;
    if (mode === 'user') {
        if (!userGrants.value.length && selectedEmployeeId.value) {
            loadGrantsForSelectedEmployee();
        }
    } else {
        if (!roleGrants.value.length && selectedRoleId.value) {
            loadGrantsForSelectedRole();
        }
    }
};

const loadGrantsForSelectedEmployee = async () => {
    if (!selectedEmployeeId.value) return;
    isLoadingUserGrants.value = true;
    try {
        const res = await axios.get(route('users.grants', { id: selectedEmployeeId.value }));
        if (res.data.success) {
            userGrants.value = res.data.grants;
        }
    } catch (e) {
        toast.error('Failed to load user module grants.');
    } finally {
        isLoadingUserGrants.value = false;
    }
};

// ─────────────────────────────────────────────────────────────
// WORKSTATION MODAL SUB-COMPONENTS & ACTION BUTTONS RBAC
// ─────────────────────────────────────────────────────────────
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
    { key: 'override_stage_tab_visibility', name: 'Show All Modal Tabs (Override Stage)', description: 'Show all authorized modal tabs regardless of the order\'s current stage.', icon: 'fa-layer-group' },
];

const allModalPermissionKeys = computed(() => [
    ...(props.workstation_components?.length ? props.workstation_components : defaultWorkstationComponents).map(c => c.key),
    ...modalActionButtons.map(b => b.key),
]);

const isWorkstationModalOpen = ref(false);
const workstationTargetType = ref('user'); // 'user' | 'role'
const workstationTargetId = ref(null);
const workstationTargetName = ref('');
const selectedWorkstationComponents = ref([]);
const isSavingWorkstationComponents = ref(false);

const openWorkstationComponentsModal = (type = 'user', id = null, name = '') => {
    workstationTargetType.value = type;
    if (type === 'user') {
        const targetId = id || selectedEmployeeId.value;
        workstationTargetId.value = targetId;
        const allList = props.all_employees?.length ? props.all_employees : props.employees;
        const emp = allList.find(e => e.id === Number(targetId)) || activeWorkbenchEmployee.value;
        workstationTargetName.value = name || emp?.name || 'Staff User';

        const fromGrants = userGrants.value.find(g => g.assignment_modal_permissions && g.assignment_modal_permissions.length > 0)?.assignment_modal_permissions;
        const fromEmp = emp?.assignment_modal_permissions || [];
        const resolved = Array.isArray(fromGrants) && fromGrants.length ? [...fromGrants] : [...fromEmp];
        selectedWorkstationComponents.value = resolved.length ? resolved : [...allModalPermissionKeys.value];
    } else {
        const targetId = id || selectedRoleId.value;
        workstationTargetId.value = targetId;
        const r = props.roles.find(role => role.id === Number(targetId)) || activeWorkbenchRole.value;
        workstationTargetName.value = name || r?.name || 'Role';

        const fromGrants = roleGrants.value.find(g => g.assignment_modal_permissions && g.assignment_modal_permissions.length > 0)?.assignment_modal_permissions;
        selectedWorkstationComponents.value = Array.isArray(fromGrants) && fromGrants.length ? [...fromGrants] : [...allModalPermissionKeys.value];
    }
    isWorkstationModalOpen.value = true;
};

const closeWorkstationComponentsModal = () => {
    isWorkstationModalOpen.value = false;
};

const toggleWorkstationComponent = (key) => {
    const idx = selectedWorkstationComponents.value.indexOf(key);
    if (idx !== -1) {
        selectedWorkstationComponents.value.splice(idx, 1);
    } else {
        selectedWorkstationComponents.value.push(key);
    }
};

const selectAllWorkstationComponents = () => {
    selectedWorkstationComponents.value = [...allModalPermissionKeys.value];
};

const revokeAllWorkstationComponents = () => {
    selectedWorkstationComponents.value = [];
};

const saveWorkstationComponents = async () => {
    if (!workstationTargetId.value) return;
    isSavingWorkstationComponents.value = true;
    try {
        const url = workstationTargetType.value === 'user'
            ? route('users.workstation_components.save', { id: workstationTargetId.value })
            : route('users.roles.workstation_components.save', { id: workstationTargetId.value });

        const res = await axios.post(url, {
            components: selectedWorkstationComponents.value,
        });

        if (res.data.success) {
            toast.success(res.data.message || 'Modal components & buttons authorization saved.');
            if (workstationTargetType.value === 'user') {
                const allList = props.all_employees?.length ? props.all_employees : props.employees;
                const emp = allList.find(e => e.id === Number(workstationTargetId.value));
                if (emp) emp.assignment_modal_permissions = [...selectedWorkstationComponents.value];
                userGrants.value.forEach(g => {
                    g.assignment_modal_permissions = [...selectedWorkstationComponents.value];
                });
            } else {
                roleGrants.value.forEach(g => {
                    g.assignment_modal_permissions = [...selectedWorkstationComponents.value];
                });
            }
            closeWorkstationComponentsModal();
        }
    } catch (e) {
        toast.error('Failed to save modal components & buttons authorization.');
    } finally {
        isSavingWorkstationComponents.value = false;
    }
};

const onSelectTargetEmployee = () => {
    loadGrantsForSelectedEmployee();
};

const switchToEmployeeWorkbench = (emp) => {
    selectedEmployeeId.value = Number(emp.id);
    workbenchMode.value = 'user';
    activeWorkspaceTab.value = 'workbench';
    loadGrantsForSelectedEmployee();
};

const loadGrantsForSelectedRole = async () => {
    if (!selectedRoleId.value) return;
    isLoadingRoleGrants.value = true;
    try {
        const res = await axios.get(route('users.roles.grants', { id: selectedRoleId.value }));
        if (res.data.success) {
            roleGrants.value = res.data.grants;
            roleMetadata.value = res.data.role;
        }
    } catch (e) {
        toast.error('Failed to load role module grants.');
    } finally {
        isLoadingRoleGrants.value = false;
    }
};

const onSelectTargetRole = () => {
    loadGrantsForSelectedRole();
};

const switchToRoleWorkbench = (roleId) => {
    selectedRoleId.value = Number(roleId);
    workbenchMode.value = 'role';
    activeWorkspaceTab.value = 'workbench';
    loadGrantsForSelectedRole();
};

const switchToEmployeeRoleWorkbench = (emp) => {
    const rId = emp.role_id || emp.fk_role_id || 6;
    switchToRoleWorkbench(rId);
};

onMounted(() => {
    if (selectedEmployeeId.value) {
        loadGrantsForSelectedEmployee();
    }
    if (selectedRoleId.value) {
        loadGrantsForSelectedRole();
    }
});

// Filtered Grants in Workbench
const filteredWorkbenchGrants = computed(() => {
    let list = workbenchMode.value === 'user' ? userGrants.value : roleGrants.value;
    if (grantsGroupFilter.value !== 'all') {
        list = list.filter(g => (g.module_group || '').toLowerCase() === grantsGroupFilter.value.toLowerCase());
    }
    if (grantsFilterText.value) {
        const q = grantsFilterText.value.toLowerCase();
        list = list.filter(g => 
            g.module_name.toLowerCase().includes(q) ||
            g.module_key.toLowerCase().includes(q) ||
            (g.module_group || '').toLowerCase().includes(q)
        );
    }
    return list;
});

const uniqueModuleGroups = computed(() => {
    const set = new Set();
    const list = workbenchMode.value === 'user' ? userGrants.value : roleGrants.value;
    list.forEach(g => {
        if (g.module_group) set.add(g.module_group);
    });
    return Array.from(set);
});

// Single Module Access Toggle (View / 403)
const toggleModuleAccess = async (g) => {
    const nextVal = !g.can_view;
    g.can_view = nextVal;
    g.is_authorized = nextVal;

    if (workbenchMode.value === 'user') {
        if (!selectedEmployeeId.value) return;
        if (!nextVal) {
            g.can_create = false;
            g.can_edit = false;
            g.can_delete = false;
        }
        try {
            const res = await axios.post(route('users.grants.save', { id: selectedEmployeeId.value }), {
                module_id: g.module_id,
                can_view: g.can_view,
                can_create: g.can_create,
                can_edit: g.can_edit,
                can_delete: g.can_delete,
                hide_financials: g.hide_financials,
            });
            if (res.data.success) {
                toast.success(`${g.module_name}: ${nextVal ? 'Authorized for User' : 'Restricted (403)'}`);
            }
        } catch (e) {
            g.can_view = !nextVal;
            g.is_authorized = !nextVal;
            toast.error(`Failed to update access for ${g.module_name}.`);
        }
    } else {
        if (!selectedRoleId.value) return;
        try {
            const res = await axios.post(route('users.roles.grants.save', { id: selectedRoleId.value }), {
                module_id: g.module_id,
                can_view: nextVal,
                is_authorized: nextVal,
            });
            if (res.data.success) {
                toast.success(`${g.module_name}: ${nextVal ? 'Authorized for Role' : 'Restricted for Role'}`);
            }
        } catch (e) {
            g.can_view = !nextVal;
            g.is_authorized = !nextVal;
            toast.error(`Failed to update access for ${g.module_name}.`);
        }
    }
};

// Toggle all CRUD permissions (View, Edit, Add, Delete) for a module row
async function toggleAllRowPermissions(g) {
    const target = !(g.can_view && g.can_edit && g.can_create && g.can_delete);
    g.can_view = target;
    g.can_edit = target;
    g.can_create = target;
    g.can_delete = target;
    if (workbenchMode.value === 'user' && selectedEmployeeId.value) {
        try {
            await axios.post(route('users.grants.save', { id: selectedEmployeeId.value }), {
                module_id: g.module_id,
                can_view: g.can_view,
                can_create: g.can_create,
                can_edit: g.can_edit,
                can_delete: g.can_delete,
                hide_financials: g.hide_financials,
            });
            toast.success(`${g.module_name}: ${target ? 'All permissions granted' : 'All permissions revoked'}`);
        } catch (err) {
            toast.error('Failed to update permissions.');
        }
    }
}

// Toggle granular user permissions: can_create, can_edit, can_delete, hide_financials
const toggleUserPermissionFlag = async (g, flag) => {
    if (!selectedEmployeeId.value) return;
    g[flag] = !g[flag];
    if (g[flag] && !g.can_view && flag !== 'hide_financials') {
        g.can_view = true;
    }
    try {
        await axios.post(route('users.grants.save', { id: selectedEmployeeId.value }), {
            module_id: g.module_id,
            can_view: g.can_view,
            can_create: g.can_create,
            can_edit: g.can_edit,
            can_delete: g.can_delete,
            hide_financials: g.hide_financials,
        });
        toast.success(`${g.module_name}: Updated ${flag.replace('can_', '')}.`);
    } catch (e) {
        g[flag] = !g[flag];
        toast.error('Failed to save permission change.');
    }
};

// Batch Authorize All
const authorizeAllModules = async () => {
    if (workbenchMode.value === 'user') {
        if (!selectedEmployeeId.value || !activeWorkbenchEmployee.value) return;
        if (!confirm(`Authorize ALL modules for user "${activeWorkbenchEmployee.value.name}"?`)) return;
        isBatchSavingUser.value = true;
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
            toast.success(`All modules authorized for user ${activeWorkbenchEmployee.value.name}.`);
        } catch (e) {
            toast.error('Failed to authorize modules for user.');
        } finally {
            isBatchSavingUser.value = false;
        }
    } else {
        if (!selectedRoleId.value || !activeWorkbenchRole.value) return;
        if (!confirm(`Authorize ALL modules for role "${activeWorkbenchRole.value.name}"?`)) return;
        isBatchSaving.value = true;
        try {
            roleGrants.value.forEach(g => {
                g.can_view = true;
                g.is_authorized = true;
            });
            await axios.post(route('users.roles.batch_save', { id: selectedRoleId.value }), {
                grants: roleGrants.value,
            });
            toast.success(`All modules authorized for role ${activeWorkbenchRole.value.name}.`);
        } catch (e) {
            toast.error('Failed to authorize modules.');
        } finally {
            isBatchSaving.value = false;
        }
    }
};

// Batch Revoke All
const revokeAllModules = async () => {
    if (workbenchMode.value === 'user') {
        if (!selectedEmployeeId.value || !activeWorkbenchEmployee.value) return;
        if (!confirm(`Revoke ALL module permissions (Strict 403 Default) for user "${activeWorkbenchEmployee.value.name}"?`)) return;
        isBatchSavingUser.value = true;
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
            toast.success(`All module permissions revoked (403 default) for ${activeWorkbenchEmployee.value.name}.`);
        } catch (e) {
            toast.error('Failed to revoke user permissions.');
        } finally {
            isBatchSavingUser.value = false;
        }
    } else {
        if (!selectedRoleId.value || !activeWorkbenchRole.value) return;
        if (!confirm(`Revoke access to ALL modules for role "${activeWorkbenchRole.value.name}"?`)) return;
        isBatchSaving.value = true;
        try {
            roleGrants.value.forEach(g => {
                g.can_view = false;
                g.is_authorized = false;
            });
            await axios.post(route('users.roles.batch_save', { id: selectedRoleId.value }), {
                grants: roleGrants.value,
            });
            toast.success(`All modules restricted for ${activeWorkbenchRole.value.name}.`);
        } catch (e) {
            toast.error('Failed to update modules.');
        } finally {
            isBatchSaving.value = false;
        }
    }
};

// Apply Role Preset Template to User
const applyRolePresetToSelectedUser = async () => {
    if (!selectedEmployeeId.value || !activeWorkbenchEmployee.value) return;
    const roleId = activeWorkbenchEmployee.value.role_id || activeWorkbenchEmployee.value.fk_role_id || 6;
    if (!confirm(`Apply the default role template permissions to "${activeWorkbenchEmployee.value.name}"? This will populate individual permissions based on their role baseline.`)) return;
    isBatchSavingUser.value = true;
    try {
        const res = await axios.post(route('users.apply_role_preset', { id: selectedEmployeeId.value }), {
            role_id: roleId,
        });
        if (res.data.success) {
            userGrants.value = res.data.grants;
            toast.success(`Applied role baseline permissions to ${activeWorkbenchEmployee.value.name}.`);
        }
    } catch (e) {
        toast.error('Failed to apply role preset to user.');
    } finally {
        isBatchSavingUser.value = false;
    }
};

// Clone from another role
const cloneGrantsFromRole = async () => {
    if (!cloneSourceRoleId.value || !selectedRoleId.value) {
        toast.warning('Please select a source role to clone from.');
        return;
    }
    isCloningGrants.value = true;
    try {
        const res = await axios.get(route('users.roles.grants', { id: cloneSourceRoleId.value }));
        if (res.data.success) {
            const sourceGrants = res.data.grants;
            const sourceRole = res.data.role;
            await axios.post(route('users.roles.batch_save', { id: selectedRoleId.value }), {
                grants: sourceGrants,
            });
            toast.success(`Successfully cloned module authorizations from ${sourceRole.name} to ${activeWorkbenchRole.value?.name}.`);
            cloneSourceRoleId.value = '';
            await loadGrantsForSelectedRole();
        }
    } catch (e) {
        toast.error('Failed to clone authorizations.');
    } finally {
        isCloningGrants.value = false;
    }
};

// ─────────────────────────────────────────────────────────────
// TAB 2: MODULE STAGES & ORDER SCOPE CONFIGURATION
// ─────────────────────────────────────────────────────────────
const moduleStagesSearch = ref('');
const showModuleStagePickerModal = ref(false);
const activeModuleForStages = ref(null);
const selectedScopeForModule = ref('all_orders');
const selectedStageIdsForModule = ref([]);
const isSavingModuleStages = ref(false);

const filteredModuleConfigs = computed(() => {
    const list = props.module_configs?.modules || [];
    if (!moduleStagesSearch.value) return list;
    const q = moduleStagesSearch.value.toLowerCase();
    return list.filter(m => 
        m.name.toLowerCase().includes(q) ||
        m.key.toLowerCase().includes(q) ||
        (m.group && m.group.toLowerCase().includes(q))
    );
});

const openModuleStagesConfig = (m) => {
    activeModuleForStages.value = m;
    selectedScopeForModule.value = m.default_scope || 'all_orders';
    selectedStageIdsForModule.value = m.stages ? m.stages.map(s => s.id) : [];
    showModuleStagePickerModal.value = true;
};

const selectAllStagesForModule = () => {
    selectedStageIdsForModule.value = (props.stages || []).map(s => s.id || s.pk_stage_id);
};

const clearAllStagesForModule = () => {
    selectedStageIdsForModule.value = [];
};

const saveModuleStagesConfig = async () => {
    if (!activeModuleForStages.value) return;
    isSavingModuleStages.value = true;
    try {
        const res = await axios.post(route('api.module_stages.save'), {
            module_id: activeModuleForStages.value.id,
            stage_ids: selectedStageIdsForModule.value,
            scope: selectedScopeForModule.value,
        });
        if (res.data?.success) {
            toast.success(res.data.message);
            showModuleStagePickerModal.value = false;
            router.reload({ preserveScroll: true });
        } else {
            toast.error(res.data?.message || 'Failed to save configuration.');
        }
    } catch (e) {
        toast.error('Error saving module stages configuration.');
    } finally {
        isSavingModuleStages.value = false;
    }
};

// ─────────────────────────────────────────────────────────────
// TAB 3: WORKFLOW STAGES PIPELINE MANAGEMENT
// ─────────────────────────────────────────────────────────────
const isStageModalOpen = ref(false);
const isSubmittingStage = ref(false);
const stageAssigneeSearch = ref('');
const stageForm = ref({
    id: null,
    name: '',
    color: '#6366f1',
    icon: 'fa-solid fa-circle',
    order: 0,
    group: 'Operations',
    default_employee_ids: [],
});

const selectableStaffList = computed(() => {
    return props.all_employees?.length ? props.all_employees : props.employees;
});

const filteredStaffForStage = computed(() => {
    const list = selectableStaffList.value || [];
    if (!stageAssigneeSearch.value.trim()) return list;
    const q = stageAssigneeSearch.value.toLowerCase();
    return list.filter(e => 
        (e.name && e.name.toLowerCase().includes(q)) ||
        (e.department_name && e.department_name.toLowerCase().includes(q)) ||
        (e.email && e.email.toLowerCase().includes(q))
    );
});

const toggleStageAssignee = (empId) => {
    const id = Number(empId);
    const idx = stageForm.value.default_employee_ids.indexOf(id);
    if (idx > -1) {
        stageForm.value.default_employee_ids.splice(idx, 1);
    } else {
        stageForm.value.default_employee_ids.push(id);
    }
};

const selectAllStageAssignees = () => {
    stageForm.value.default_employee_ids = filteredStaffForStage.value.map(e => Number(e.id));
};

const clearStageAssignees = () => {
    stageForm.value.default_employee_ids = [];
};

const openStageModal = (s = null) => {
    stageAssigneeSearch.value = '';
    if (s) {
        let defIds = [];
        if (Array.isArray(s.default_employee_ids)) {
            defIds = s.default_employee_ids.map(Number);
        } else if (Array.isArray(s.default_employee_ids_arr)) {
            defIds = s.default_employee_ids_arr.map(Number);
        } else if (typeof s.default_employee_ids === 'string') {
            try { 
                defIds = JSON.parse(s.default_employee_ids).map(Number); 
            } catch(e) { 
                defIds = s.default_employee_ids.split(',').map(x => Number(x.trim())).filter(x => x > 0); 
            }
        }
        if (s.fk_default_employee_id && !defIds.includes(Number(s.fk_default_employee_id))) {
            defIds.push(Number(s.fk_default_employee_id));
        }

        stageForm.value = {
            id: s.id || s.pk_stage_id,
            name: s.name || s.stage_name,
            color: s.color || s.color_code || '#6366f1',
            icon: s.icon || s.icon_class || 'fa-solid fa-circle',
            order: s.order || s.stage_order || 0,
            group: s.group || s.stage_group || 'Operations',
            default_employee_ids: defIds,
        };
    } else {
        stageForm.value = {
            id: null,
            name: '',
            color: '#6366f1',
            icon: 'fa-solid fa-circle',
            order: (props.stages?.length || 0) + 1,
            group: 'Operations',
            default_employee_ids: [],
        };
    }
    isStageModalOpen.value = true;
};

const submitStageForm = async () => {
    if (!stageForm.value.name) {
        toast.warning('Stage name is required.');
        return;
    }
    isSubmittingStage.value = true;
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
        isSubmittingStage.value = false;
    }
};

// ─────────────────────────────────────────────────────────────
// TAB 4: DIRECTORY FILTERS & EDIT USER MODAL
// ─────────────────────────────────────────────────────────────
const searchQuery = ref(props.filters.search || '');
const selectedDept = ref(props.filters.department || '');
const selectedRole = ref(props.filters.role || '');

const applyFilters = () => {
    router.get(route('users.index'), {
        search: searchQuery.value || undefined,
        department: selectedDept.value || undefined,
        role: selectedRole.value || undefined,
        tab: 'directory',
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
        const response = await axios.post(route('users.save'), userForm.value);
        if (response.data.success) {
            toast.success(response.data.message);
            isUserModalOpen.value = false;
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save employee.');
    } finally {
        isSubmittingUser.value = false;
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Access Control & Permissions Command Center" />

        <div class="p-3.5 space-y-3.5 max-w-[1650px] mx-auto font-mono">
            
            <!-- Compact Header Banner -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-700 via-indigo-600 to-violet-600 text-white flex items-center justify-center text-lg shadow-sm shrink-0">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none flex items-center gap-2">
                            <span>Access &amp; Permissions Command Center</span>
                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 uppercase tracking-wider border border-indigo-200">
                                Unified Governance
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Consolidated management for user permissions, operational tool buttons, module stages &amp; production workflow pipeline
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button 
                        v-if="activeWorkspaceTab === 'stages' && can_manage_stages"
                        @click="openStageModal()"
                        class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg shadow-2xs transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-plus text-[11px]"></i>
                        <span>Add Stage</span>
                    </button>

                    <button 
                        v-if="can_manage"
                        @click="openUserModal()"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg shadow-2xs transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-user-plus text-[11px]"></i>
                        <span>Add Employee</span>
                    </button>
                </div>
            </div>

            <!-- Unified Workspace Tabs Bar (All 4 in ONE place) -->
            <div class="flex items-center gap-2 border-b border-slate-200 pb-2 text-xs flex-wrap">
                <!-- Tab 1: Role-Based Access Management (RBAC) -->
                <button 
                    @click="activeWorkspaceTab = 'workbench'"
                    :class="activeWorkspaceTab === 'workbench' ? 'bg-indigo-600 text-white shadow-xs font-bold' : 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'"
                    class="px-4 py-2 rounded-xl transition flex items-center gap-2 cursor-pointer"
                >
                    <i class="fa-solid fa-shield-halved"></i>
                    <span>Role-Based Access Management (RBAC)</span>
                    <span v-if="activeWorkbenchRole" class="px-2 py-0.2 rounded-full text-[10px] bg-indigo-500/30 text-white font-bold">
                        {{ activeWorkbenchRole.name }}
                    </span>
                </button>

                <!-- Tab 2: Module Stages & Scope Rules -->
                <button 
                    @click="activeWorkspaceTab = 'module_stages'"
                    :class="activeWorkspaceTab === 'module_stages' ? 'bg-indigo-600 text-white shadow-xs font-bold' : 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'"
                    class="px-4 py-2 rounded-xl transition flex items-center gap-2 cursor-pointer"
                >
                    <i class="fa-solid fa-sliders"></i>
                    <span>Module Stages &amp; Scope Rules</span>
                    <span class="px-2 py-0.2 rounded-full text-[10px] bg-slate-200 text-slate-700">
                        {{ module_configs?.modules?.length || 0 }}
                    </span>
                </button>

                <!-- Tab 3: Workflow Stages Pipeline -->
                <button 
                    @click="activeWorkspaceTab = 'stages'"
                    :class="activeWorkspaceTab === 'stages' ? 'bg-indigo-600 text-white shadow-xs font-bold' : 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'"
                    class="px-4 py-2 rounded-xl transition flex items-center gap-2 cursor-pointer"
                >
                    <i class="fa-solid fa-route"></i>
                    <span>Workflow Stages Pipeline</span>
                    <span class="px-2 py-0.2 rounded-full text-[10px] bg-slate-200 text-slate-700">
                        {{ stages.length }}
                    </span>
                </button>

                <!-- Tab 4: Employee Directory -->
                <button 
                    @click="activeWorkspaceTab = 'directory'"
                    :class="activeWorkspaceTab === 'directory' ? 'bg-indigo-600 text-white shadow-xs font-bold' : 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'"
                    class="px-4 py-2 rounded-xl transition flex items-center gap-2 cursor-pointer"
                >
                    <i class="fa-solid fa-users"></i>
                    <span>Employee Directory ({{ employees.length }})</span>
                </button>
            </div>

                        <!-- ───────────────────────────────────────────────────────────── -->
            <!-- TAB 1: AUTHORIZED MODULE ACCESS SYSTEM                         -->
            <!-- ───────────────────────────────────────────────────────────── -->
            <div v-if="activeWorkspaceTab === 'workbench'" class="space-y-3.5">
                
                <!-- WORKBENCH MODE SWITCHER: USER vs ROLE -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <div class="flex items-center p-1 bg-slate-100 rounded-xl border border-slate-200">
                            <button 
                                type="button"
                                @click="setWorkbenchMode('user')"
                                :class="workbenchMode === 'user' ? 'bg-indigo-600 text-white font-bold shadow-xs' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                                class="px-3.5 py-1.5 rounded-lg text-xs transition flex items-center gap-2 cursor-pointer"
                            >
                                <i class="fa-solid fa-user-shield"></i>
                                <span>Individual User Authorizations</span>
                                <span class="px-1.5 py-0.2 rounded text-[9px] bg-white/20 font-bold uppercase tracking-wider">Default 403</span>
                            </button>
                            <button 
                                type="button"
                                @click="setWorkbenchMode('role')"
                                :class="workbenchMode === 'role' ? 'bg-indigo-600 text-white font-bold shadow-xs' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                                class="px-3.5 py-1.5 rounded-lg text-xs transition flex items-center gap-2 cursor-pointer"
                            >
                                <i class="fa-solid fa-layer-group"></i>
                                <span>Role Templates &amp; Presets</span>
                            </button>
                        </div>
                    </div>

                    <div class="text-[11.5px] text-slate-500 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-info text-indigo-500 text-xs"></i>
                        <span v-if="workbenchMode === 'user'">
                            <strong>Zero-Trust Security:</strong> Role-based access defaults to 403. Permissions must be explicitly granted per user.
                        </span>
                        <span v-else>
                            <strong>Role Baseline:</strong> Manage default templates that can be stamped onto users.
                        </span>
                    </div>
                </div>

                <!-- ═════════════════════════════════════════════════════════════ -->
                <!-- BANNER 1: INDIVIDUAL USER SELECTION & CONTROLS                -->
                <!-- ═════════════════════════════════════════════════════════════ -->
                <div v-if="workbenchMode === 'user'" class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs space-y-3.5">
                    
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5 flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-bold bg-indigo-50 text-indigo-700 uppercase tracking-wider border border-indigo-200 flex items-center gap-1">
                                <i class="fa-solid fa-user-lock"></i>
                                <span>Individual User Access Governance</span>
                            </span>
                            <span class="text-xs text-slate-500">
                                Authorize specific modules, data masking and workstation tools for individual staff accounts.
                            </span>
                        </div>

                        <!-- Fast Actions for User -->
                        <div class="flex items-center gap-2 flex-wrap">
                            <button 
                                type="button"
                                @click="openWorkstationComponentsModal('user', selectedEmployeeId, activeWorkbenchEmployee?.name)"
                                class="px-3 py-1.5 text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                                title="Configure modal sub-components & individual action buttons for this user"
                            >
                                <i class="fa-solid fa-shapes text-indigo-600"></i>
                                <span>Modal Tools &amp; Buttons</span>
                            </button>
                            <button 
                                type="button"
                                @click="applyRolePresetToSelectedUser"
                                :disabled="isBatchSavingUser"
                                class="px-3 py-1.5 text-xs font-bold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                                title="Pre-populate this user's permissions from their assigned role baseline"
                            >
                                <i v-if="isBatchSavingUser" class="fa-solid fa-spinner fa-spin"></i>
                                <i v-else class="fa-solid fa-wand-magic-sparkles text-amber-600"></i>
                                <span>Apply Role Template</span>
                            </button>
                            <button 
                                type="button"
                                @click="authorizeAllModules"
                                :disabled="isBatchSavingUser"
                                class="px-3 py-1.5 text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                                title="Authorize all modules and actions for this individual user"
                            >
                                <i v-if="isBatchSavingUser" class="fa-solid fa-spinner fa-spin"></i>
                                <i v-else class="fa-solid fa-check-double text-emerald-600"></i>
                                <span>Authorize All</span>
                            </button>
                            <button 
                                type="button"
                                @click="revokeAllModules"
                                :disabled="isBatchSavingUser"
                                class="px-3 py-1.5 text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                                title="Reset all modules to 403 Forbidden default for this user"
                            >
                                <i v-if="isBatchSavingUser" class="fa-solid fa-spinner fa-spin"></i>
                                <i v-else class="fa-solid fa-ban text-rose-600"></i>
                                <span>Revoke All (Default 403)</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-center">
                        <!-- Employee Selector Dropdown -->
                        <div class="lg:col-span-8">
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                <i class="fa-solid fa-user-check text-indigo-600"></i>
                                <span>Select Target Employee Account:</span>
                            </label>
                            <select 
                                v-model="selectedEmployeeId" 
                                @change="onSelectTargetEmployee"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border-2 border-indigo-200 focus:border-indigo-600 rounded-xl font-bold text-slate-900 shadow-2xs cursor-pointer"
                            >
                                <option v-for="emp in (all_employees?.length ? all_employees : employees)" :key="emp.id" :value="emp.id">
                                    {{ emp.name }} ({{ emp.email }}) — {{ emp.role_name || 'Staff' }} [{{ emp.department_name || 'General' }}]
                                </option>
                            </select>
                        </div>

                        <!-- Metrics Badges for User -->
                        <div class="lg:col-span-4 flex items-center justify-end gap-2 pt-4">
                            <span class="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-300 font-bold text-xs flex items-center gap-1.5 shadow-2xs">
                                <i class="fa-solid fa-circle-check text-emerald-600 text-xs"></i>
                                <span>{{ authorizedCount }} Authorized</span>
                            </span>
                            <span class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-800 border border-rose-200 font-bold text-xs flex items-center gap-1.5 shadow-2xs">
                                <i class="fa-solid fa-lock text-rose-500 text-xs"></i>
                                <span>{{ restrictedCount }} Restricted (403)</span>
                            </span>
                        </div>
                    </div>

                    <!-- Active User Summary Card -->
                    <div v-if="activeWorkbenchEmployee" class="pt-3 border-t border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3 bg-slate-50/50 p-3 rounded-xl border border-slate-100">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-slate-900 text-white font-bold text-sm flex items-center justify-center shrink-0 shadow-xs">
                                {{ (activeWorkbenchEmployee.name || 'U').substring(0, 2).toUpperCase() }}
                            </div>
                            <div>
                                <div class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                    <span>{{ activeWorkbenchEmployee.name }}</span>
                                    <span class="px-2 py-0.2 rounded text-[10px] bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">
                                        {{ activeWorkbenchEmployee.role_name || 'Staff' }}
                                    </span>
                                    <span v-if="isSuperAdminUser(activeWorkbenchEmployee)" class="px-2 py-0.2 rounded text-[10px] bg-amber-50 text-amber-800 border border-amber-300 font-bold">
                                        Super Admin Bypass
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-400">
                                    {{ activeWorkbenchEmployee.email }} • Code: <strong class="text-slate-600 font-mono">{{ activeWorkbenchEmployee.employee_code || ('EMP-' + activeWorkbenchEmployee.id) }}</strong> • Dept: <span class="text-indigo-600 font-bold">{{ activeWorkbenchEmployee.department_name || 'Operations' }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span 
                                :class="activeWorkbenchEmployee.can_jump_stage ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-slate-100 text-slate-500 border-slate-200'"
                                class="px-2.5 py-1 rounded-lg border text-[10.5px] font-bold flex items-center gap-1"
                            >
                                <i :class="activeWorkbenchEmployee.can_jump_stage ? 'fa-solid fa-forward-step text-emerald-600' : 'fa-solid fa-lock text-slate-400'"></i>
                                <span>{{ activeWorkbenchEmployee.can_jump_stage ? 'Stage Jumping Allowed' : 'Sequential Stages Only' }}</span>
                            </span>
                            <span 
                                :class="activeWorkbenchEmployee.hide_financials ? 'bg-amber-50 text-amber-800 border-amber-300' : 'bg-indigo-50 text-indigo-800 border-indigo-200'"
                                class="px-2.5 py-1 rounded-lg border text-[10.5px] font-bold flex items-center gap-1"
                            >
                                <i :class="activeWorkbenchEmployee.hide_financials ? 'fa-solid fa-eye-slash text-amber-600' : 'fa-solid fa-dollar-sign text-indigo-600'"></i>
                                <span>{{ activeWorkbenchEmployee.hide_financials ? 'Financials Masked' : 'Financials Visible' }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- ═════════════════════════════════════════════════════════════ -->
                <!-- BANNER 2: ROLE TEMPLATE SELECTION (PRESETS ONLY)              -->
                <!-- ═════════════════════════════════════════════════════════════ -->
                <div v-else class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs space-y-3.5">
                    
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5 flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-bold bg-indigo-50 text-indigo-700 uppercase tracking-wider border border-indigo-200 flex items-center gap-1">
                                <i class="fa-solid fa-shield-halved"></i>
                                <span>Role Template &amp; Baseline Configurator</span>
                            </span>
                            <span class="text-xs text-slate-500">
                                Configure role baselines to act as templates when onboarding or resetting user permissions.
                            </span>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <button 
                                type="button"
                                @click="openWorkstationComponentsModal('role', selectedRoleId, activeWorkbenchRole?.name)"
                                class="px-3 py-1.5 text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                                title="Configure modal sub-components & individual action buttons for this role"
                            >
                                <i class="fa-solid fa-shapes text-indigo-600"></i>
                                <span>Role Modal Tools &amp; Buttons</span>
                            </button>
                            <button 
                                type="button"
                                @click="authorizeAllModules"
                                :disabled="isBatchSaving"
                                class="px-3 py-1.5 text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                            >
                                <i v-if="isBatchSaving" class="fa-solid fa-spinner fa-spin"></i>
                                <i v-else class="fa-solid fa-check-double text-emerald-600"></i>
                                <span>Authorize All for Role</span>
                            </button>
                            <button 
                                type="button"
                                @click="revokeAllModules"
                                :disabled="isBatchSaving"
                                class="px-3 py-1.5 text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-300 rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                            >
                                <i v-if="isBatchSaving" class="fa-solid fa-spinner fa-spin"></i>
                                <i v-else class="fa-solid fa-ban text-rose-600"></i>
                                <span>Revoke All</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-center">
                        <div class="lg:col-span-6">
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                <i class="fa-solid fa-user-shield text-indigo-600"></i>
                                <span>Target System Role:</span>
                            </label>
                            <select 
                                v-model="selectedRoleId" 
                                @change="onSelectTargetRole"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border-2 border-indigo-200 focus:border-indigo-600 rounded-xl font-bold text-slate-900 shadow-2xs cursor-pointer"
                            >
                                <option v-for="role in roles" :key="role.id" :value="role.id">
                                    {{ role.name }} (Level {{ role.hierarchy_level }})
                                </option>
                            </select>
                        </div>

                        <div class="lg:col-span-6">
                            <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                <i class="fa-solid fa-copy text-amber-600"></i>
                                <span>Clone Authorizations From Another Role:</span>
                            </label>
                            <div class="flex items-center gap-1.5">
                                <select 
                                    v-model="cloneSourceRoleId"
                                    class="w-full text-xs py-1.5 px-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 font-medium cursor-pointer"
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
                                    @click="cloneGrantsFromRole" 
                                    :disabled="!cloneSourceRoleId || isCloningGrants"
                                    class="px-3.5 py-1.5 bg-amber-500 hover:bg-amber-600 disabled:opacity-50 text-white font-bold text-xs rounded-xl transition shrink-0 flex items-center gap-1.5 shadow-2xs cursor-pointer"
                                >
                                    <i v-if="isCloningGrants" class="fa-solid fa-spinner fa-spin"></i>
                                    <i v-else class="fa-solid fa-clone text-[11px]"></i>
                                    <span>Clone</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="activeWorkbenchRole" class="pt-3 border-t border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-slate-900 text-white font-bold text-sm flex items-center justify-center shrink-0 shadow-xs">
                                <i class="fa-solid fa-user-lock"></i>
                            </div>
                            <div>
                                <div class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                    <span>{{ activeWorkbenchRole.name }}</span>
                                    <span class="px-2 py-0.2 rounded text-[10px] bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">
                                        Hierarchy Level {{ activeWorkbenchRole.hierarchy_level }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-400">
                                    Role Key: <strong class="text-slate-600 font-mono">{{ activeWorkbenchRole.role_key || activeWorkbenchRole.name.toLowerCase().replace(/\s+/g, '_') }}</strong> • 
                                    <span class="text-indigo-600 font-bold">{{ roleEmployees.length }} Staff Member{{ roleEmployees.length === 1 ? '' : 's' }} Assigned</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span class="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-300 font-bold text-xs flex items-center gap-1.5 shadow-2xs">
                                <i class="fa-solid fa-circle-check text-emerald-600 text-xs"></i>
                                <span>{{ authorizedCount }} Authorized</span>
                            </span>
                            <span class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 border border-slate-200 font-bold text-xs flex items-center gap-1.5 shadow-2xs">
                                <i class="fa-solid fa-lock text-slate-400 text-xs"></i>
                                <span>{{ restrictedCount }} Restricted</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- ═════════════════════════════════════════════════════════════ -->
                <!-- MODULE AUTHORIZATION MATRIX TABLE                             -->
                <!-- ═════════════════════════════════════════════════════════════ -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    
                    <!-- Search, Filter & Counter Bar -->
                    <div class="p-3 bg-slate-50/90 border-b border-slate-200 flex flex-col md:flex-row items-center justify-between gap-2.5 text-xs">
                        <div class="flex items-center gap-2 w-full md:w-auto flex-1 max-w-lg">
                            <div class="relative flex-1">
                                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                <input 
                                    v-model="grantsFilterText" 
                                    type="text" 
                                    placeholder="Filter modules by name or key..."
                                    class="w-full pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs"
                                />
                            </div>

                            <select 
                                v-model="grantsGroupFilter"
                                class="py-1.5 px-2.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-700 cursor-pointer"
                            >
                                <option value="all">All Groups</option>
                                <option v-for="g in uniqueModuleGroups" :key="g" :value="g">{{ g }}</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-1 text-slate-500">
                            <span class="font-bold text-slate-700">{{ filteredWorkbenchGrants.length }}</span>
                            <span v-if="workbenchMode === 'user'">modules for <strong>{{ activeWorkbenchEmployee?.name }}</strong></span>
                            <span v-else>modules for <strong>{{ activeWorkbenchRole?.name }}</strong></span>
                        </div>
                    </div>

                    <!-- Authorization Table -->
                    <div class="overflow-x-auto max-h-[65vh] overflow-y-auto">
                        <div v-if="workbenchMode === 'user' ? isLoadingUserGrants : isLoadingRoleGrants" class="p-12 text-center text-slate-400 text-xs">
                            <i class="fa-solid fa-spinner fa-spin text-2xl mb-2 text-indigo-600"></i>
                            <p>Loading module authorizations...</p>
                        </div>

                        <table v-else class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50/95 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider sticky top-0 backdrop-blur-xs z-10">
                                    <th class="py-2.5 px-3">Module Name</th>
                                    <th class="py-2.5 px-3">System Key</th>
                                    <th class="py-2.5 px-3">Functional Group</th>
                                    <th v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">View</th>
                                    <th v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">Edit</th>
                                    <th v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">Add</th>
                                    <th v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">Delete</th>
                                    <th v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">All</th>
                                    <th class="py-2.5 px-3 text-center">Status</th>
                                    <th class="py-2.5 px-3 text-right">Access Control</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr 
                                    v-for="g in filteredWorkbenchGrants" 
                                    :key="g.module_id"
                                    :class="g.can_view ? 'bg-white hover:bg-slate-50/80' : 'bg-slate-50/50 hover:bg-slate-50'"
                                    class="transition"
                                >
                                    <!-- Module Name -->
                                    <td class="py-2.5 px-3">
                                        <div class="flex items-center gap-2.5">
                                            <div 
                                                class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 text-xs"
                                                :class="g.can_view ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-slate-100 text-slate-400 border border-slate-200'"
                                            >
                                                <i :class="['fa-solid', g.icon_class || g.module_icon || 'fa-cubes']"></i>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="font-bold text-slate-900 text-xs truncate flex items-center gap-1.5">
                                                    <span>{{ g.module_name }}</span>
                                                    <span v-if="g.is_locked" class="px-1.5 py-0.2 rounded text-[9.5px] bg-amber-50 text-amber-700 border border-amber-200 font-bold">
                                                        Core
                                                    </span>
                                                </div>
                                                <div class="text-[9.5px] text-slate-400 truncate">{{ g.module_desc || 'System operational module' }}</div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Module Key -->
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ g.module_key }}
                                        </span>
                                    </td>

                                    <!-- Functional Group -->
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                            {{ g.module_group || 'General' }}
                                        </span>
                                    </td>

                                    <!-- Granular Permissions (View, Edit, Add, Delete, All) -->
                                    <td v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">
                                        <input 
                                            type="checkbox" 
                                            :checked="g.can_view" 
                                            @change="toggleModuleAccess(g)"
                                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                                            title="Allow user to view this module"
                                        />
                                    </td>
                                    <td v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">
                                        <input 
                                            type="checkbox" 
                                            :checked="g.can_edit" 
                                            @change="toggleUserPermissionFlag(g, 'can_edit')"
                                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                            title="Allow user to edit records in this module"
                                        />
                                    </td>
                                    <td v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">
                                        <input 
                                            type="checkbox" 
                                            :checked="g.can_create" 
                                            @change="toggleUserPermissionFlag(g, 'can_create')"
                                            class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer"
                                            title="Allow user to add/create records in this module"
                                        />
                                    </td>
                                    <td v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">
                                        <input 
                                            type="checkbox" 
                                            :checked="g.can_delete" 
                                            @change="toggleUserPermissionFlag(g, 'can_delete')"
                                            class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                                            title="Allow user to delete records in this module"
                                        />
                                    </td>
                                    <td v-if="workbenchMode === 'user'" class="py-2.5 px-2 text-center">
                                        <input 
                                            type="checkbox" 
                                            :checked="g.can_view && g.can_edit && g.can_create && g.can_delete" 
                                            @change="toggleAllRowPermissions(g)"
                                            class="rounded border-slate-300 text-purple-600 focus:ring-purple-500 cursor-pointer"
                                            title="Toggle View, Edit, Add, and Delete together"
                                        />
                                    </td>

                                    <!-- Status Badge -->
                                    <td class="py-2.5 px-3 text-center">
                                        <span 
                                            :class="g.can_view ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold border"
                                        >
                                            <i :class="g.can_view ? 'fa-solid fa-circle-check text-emerald-600 text-[9px]' : 'fa-solid fa-lock text-rose-500 text-[9px]'"></i>
                                            <span>{{ g.can_view ? 'Authorized' : 'Restricted (403)' }}</span>
                                        </span>
                                    </td>

                                    <!-- Action Toggle Button -->
                                    <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                        <button 
                                            v-if="g.can_view"
                                            type="button"
                                            @click.stop="openWorkstationComponentsModal(workbenchMode, workbenchMode === 'user' ? selectedEmployeeId : selectedRoleId, workbenchMode === 'user' ? activeWorkbenchEmployee?.name : activeWorkbenchRole?.name)"
                                            class="px-2 py-1 rounded-lg text-[10.5px] font-bold transition inline-flex items-center gap-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 cursor-pointer mr-1.5 shadow-2xs"
                                            title="Configure modal sub-components & buttons"
                                        >
                                            <i class="fa-solid fa-shapes text-[9.5px]"></i>
                                            <span>Modal RBAC</span>
                                        </button>
                                        <button 
                                            type="button"
                                            @click="toggleModuleAccess(g)"
                                            :class="g.can_view 
                                                ? 'bg-emerald-600 hover:bg-rose-600 text-white shadow-2xs group' 
                                                : 'bg-slate-100 hover:bg-indigo-600 text-slate-700 hover:text-white border border-slate-200'"
                                            class="px-3 py-1 rounded-lg text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer"
                                        >
                                            <template v-if="g.can_view">
                                                <i class="fa-solid fa-check text-[10px] group-hover:hidden"></i>
                                                <i class="fa-solid fa-ban text-[10px] hidden group-hover:inline-block"></i>
                                                <span class="group-hover:hidden">Authorized</span>
                                                <span class="hidden group-hover:inline">Revoke (403)</span>
                                            </template>
                                            <template v-else>
                                                <i class="fa-solid fa-lock text-[10px]"></i>
                                                <span>Authorize Access</span>
                                            </template>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            <!-- ───────────────────────────────────────────────────────────── -->
            <!-- TAB 2: MODULE STAGES & DEPICTION SCOPE CONFIGURATION           -->
            <!-- ───────────────────────────────────────────────────────────── -->
            <div v-if="activeWorkspaceTab === 'module_stages'" class="space-y-3.5">
                
                <!-- Search & Counter Header -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 w-full sm:w-auto flex-1 max-w-md">
                        <div class="relative w-full">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input 
                                v-model="moduleStagesSearch" 
                                type="text" 
                                placeholder="Search modules by name, key, or group..."
                                class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"
                            />
                        </div>
                    </div>

                    <div class="flex items-center gap-2 text-xs">
                        <span class="font-bold text-slate-500 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200">
                            {{ filteredModuleConfigs.length }} Modules Configured
                        </span>
                    </div>
                </div>

                <!-- Module Stages Table -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                                    <th class="py-2.5 px-3">Module Name</th>
                                    <th class="py-2.5 px-3">System Key</th>
                                    <th class="py-2.5 px-3">Order Depiction Scope</th>
                                    <th class="py-2.5 px-3">Configured Stages Displayed on Index</th>
                                    <th class="py-2.5 px-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="m in filteredModuleConfigs" :key="m.id" class="hover:bg-slate-50/80 transition">
                                    <td class="py-2.5 px-3">
                                        <div class="font-bold text-slate-900 text-xs">{{ m.name }}</div>
                                        <div class="text-[9.5px] text-slate-400">{{ m.group }}</div>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ m.key }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span v-if="m.default_scope === 'all_orders'" class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            All Orders
                                        </span>
                                        <span v-else-if="m.default_scope === 'assigned_to_me'" class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            Assigned to Me
                                        </span>
                                        <span v-else-if="m.default_scope === 'assigned_to_dept'" class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                            Assigned to Dept
                                        </span>
                                        <span v-else class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Team Orders
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <div v-if="m.stages && m.stages.length > 0" class="flex flex-wrap gap-1 max-w-xl">
                                            <span 
                                                v-for="s in m.stages" 
                                                :key="s.id"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold border border-slate-200"
                                                :style="{ backgroundColor: (s.color || '#6366f1') + '15', color: s.color || '#6366f1' }"
                                            >
                                                <i :class="[s.icon || 'fa-solid fa-circle', 'text-[8.5px]']"></i>
                                                <span>{{ s.name }}</span>
                                            </span>
                                        </div>
                                        <span v-else class="text-[10px] text-slate-400 italic">No stages configured (Displays all active stages)</span>
                                    </td>
                                    <td class="py-2.5 px-3 text-right">
                                        <button 
                                            type="button" 
                                            @click="openModuleStagesConfig(m)"
                                            class="px-2.5 py-1 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer shadow-2xs"
                                        >
                                            <i class="fa-solid fa-sliders text-[10px]"></i>
                                            <span>Configure Scope &amp; Stages</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            <!-- ───────────────────────────────────────────────────────────── -->
            <!-- TAB 3: WORKFLOW STAGES PIPELINE MANAGEMENT                     -->
            <!-- ───────────────────────────────────────────────────────────── -->
            <div v-if="activeWorkspaceTab === 'stages'" class="space-y-3.5">
                
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex items-center justify-between">
                    <div>
                        <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-route text-indigo-600"></i>
                            <span>Production Workflow Stage Sequences</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Define stage order, brand color tokens, and FontAwesome visual indicators
                        </p>
                    </div>

                    <button 
                        v-if="can_manage_stages"
                        type="button" 
                        @click="openStageModal()"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                    >
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Register New Stage</span>
                    </button>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                                    <th class="py-2.5 px-3 w-16 text-center">Order</th>
                                    <th class="py-2.5 px-3">Stage Name</th>
                                    <th class="py-2.5 px-3">Visual Brand Token</th>
                                    <th class="py-2.5 px-3">Icon Token</th>
                                    <th class="py-2.5 px-3">Pipeline Group</th>
                                    <th class="py-2.5 px-3">Default Assignees (Auto-Added)</th>
                                    <th class="py-2.5 px-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="s in stages" :key="s.id || s.pk_stage_id" class="hover:bg-slate-50/80 transition">
                                    <td class="py-2.5 px-3 text-center">
                                        <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-700 font-bold text-xs inline-flex items-center justify-center border border-slate-200">
                                            {{ s.order || s.stage_order }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3 font-bold text-slate-900">
                                        <div class="flex items-center gap-2">
                                            <div class="w-3 h-3 rounded-full shrink-0" :style="{ backgroundColor: s.color || s.color_code }"></div>
                                            <span>{{ s.name || s.stage_name }}</span>
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold font-mono border" :style="{ borderColor: (s.color || s.color_code), color: (s.color || s.color_code) }">
                                            {{ s.color || s.color_code }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[10px] bg-slate-100 text-slate-700 border border-slate-200">
                                            <i :class="[s.icon || s.icon_class, 'text-[10px]']"></i>
                                            <span>{{ s.icon || s.icon_class }}</span>
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">
                                            {{ s.group || s.stage_group || 'Operations' }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <div v-if="s.default_employees && s.default_employees.length > 0" class="flex items-center gap-1.5 flex-wrap">
                                            <div 
                                                v-for="emp in s.default_employees" 
                                                :key="emp.id" 
                                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg bg-indigo-50/70 border border-indigo-200/70 text-[11px] font-bold text-slate-800"
                                                :title="emp.name + ' (' + emp.department_name + ')'"
                                            >
                                                <div v-if="emp.profile_image" class="w-4 h-4 rounded-full overflow-hidden shrink-0">
                                                    <img :src="emp.profile_image" class="w-full h-full object-cover" />
                                                </div>
                                                <div v-else class="w-4 h-4 rounded-full bg-indigo-200 text-indigo-800 font-bold text-[8px] flex items-center justify-center shrink-0">
                                                    {{ getInitials(emp.name) }}
                                                </div>
                                                <span>{{ emp.name }}</span>
                                            </div>
                                        </div>
                                        <div v-else-if="s.default_employee_ids && s.default_employee_ids.length > 0" class="text-[11px] font-mono text-indigo-600 font-bold">
                                            {{ s.default_employee_ids.length }} Staff
                                        </div>
                                        <div v-else class="text-[11px] text-slate-400 italic">
                                            None (open queue)
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3 text-right">
                                        <button 
                                            v-if="can_manage_stages"
                                            type="button" 
                                            @click="openStageModal(s)"
                                            class="px-2.5 py-1 text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 rounded-lg transition cursor-pointer"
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

            <!-- ───────────────────────────────────────────────────────────── -->
            <!-- TAB 4: EMPLOYEE DIRECTORY & PROFILES                           -->
            <!-- ───────────────────────────────────────────────────────────── -->
            <div v-if="activeWorkspaceTab === 'directory'" class="space-y-3.5">
                
                <!-- Filters Bar -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col md:flex-row items-center justify-between gap-3 text-xs">
                    <div class="flex items-center gap-2 w-full md:w-auto flex-1 max-w-md">
                        <div class="relative w-full">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input 
                                v-model="searchQuery" 
                                type="text" 
                                placeholder="Search employees by name, code, or email..."
                                @keyup.enter="applyFilters"
                                class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs"
                            />
                        </div>
                        <button 
                            @click="applyFilters" 
                            class="px-3 py-1.5 bg-slate-800 text-white rounded-lg font-bold hover:bg-slate-900 transition cursor-pointer"
                        >
                            Filter
                        </button>
                    </div>

                    <div class="flex items-center gap-2 w-full md:w-auto flex-wrap justify-end">
                        <select 
                            v-model="selectedDept" 
                            @change="applyFilters"
                            class="py-1.5 px-2 bg-slate-50 border border-slate-200 rounded-lg text-xs"
                        >
                            <option value="">All Departments</option>
                            <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>

                        <select 
                            v-model="selectedRole" 
                            @change="applyFilters"
                            class="py-1.5 px-2 bg-slate-50 border border-slate-200 rounded-lg text-xs"
                        >
                            <option value="">All Roles</option>
                            <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>

                        <button 
                            @click="clearFilters"
                            class="px-2 py-1 text-slate-600 hover:bg-slate-100 rounded-md transition cursor-pointer"
                            title="Reset filters"
                        >
                            <i class="fa-solid fa-rotate-right text-xs"></i>
                        </button>
                    </div>
                </div>

                <!-- Bulk Actions Toolbar -->
                <div v-if="can_manage" class="flex flex-wrap items-center justify-between gap-2.5 p-3 bg-slate-50 border border-slate-200 rounded-xl shadow-2xs">
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-2 font-bold text-xs text-slate-800 cursor-pointer">
                            <input 
                                type="checkbox" 
                                :checked="isAllSelected" 
                                @change="toggleSelectAll" 
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-4 h-4 cursor-pointer"
                            />
                            <span>Select All ({{ computedEmployees.length }})</span>
                        </label>

                        <div class="h-4 w-px bg-slate-200"></div>

                        <button 
                            type="button" 
                            @click="selectAll" 
                            class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer"
                        >
                            Select All
                        </button>
                        <button 
                            type="button" 
                            @click="deselectAll" 
                            class="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer"
                        >
                            Deselect All
                        </button>
                        <span v-if="selectedUserIds.length" class="px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[11px] font-bold">
                            {{ selectedUserIds.length }} Selected
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <button 
                            type="button" 
                            @click="bulkDeleteSelected"
                            :disabled="selectedUserIds.length === 0 || isDeletingUsers"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-2xs cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed bg-rose-600 hover:bg-rose-700 text-white"
                        >
                            <i v-if="isDeletingUsers" class="fa-solid fa-spinner fa-spin text-xs"></i>
                            <i v-else class="fa-solid fa-trash-can text-xs"></i>
                            <span>Delete Selected ({{ selectedUserIds.length }})</span>
                        </button>
                    </div>
                </div>

                <!-- Directory Table -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                                    <th class="py-2.5 px-3 w-8 text-center">
                                        <input 
                                            type="checkbox" 
                                            :checked="isAllSelected" 
                                            @change="toggleSelectAll" 
                                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-3.5 h-3.5 cursor-pointer"
                                            title="Select or Deselect All"
                                        />
                                    </th>
                                    <th class="py-2.5 px-3">Employee</th>
                                    <th class="py-2.5 px-3">Role &amp; Level</th>
                                    <th class="py-2.5 px-3">Department</th>
                                    <th class="py-2.5 px-3 text-center">Status</th>
                                    <th class="py-2.5 px-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr 
                                    v-for="emp in computedEmployees" 
                                    :key="emp.id" 
                                    :class="['transition', selectedUserIds.includes(emp.id) ? 'bg-indigo-50/70' : 'hover:bg-slate-50/80']"
                                >
                                    <td class="py-2 px-3 text-center">
                                        <input 
                                            v-if="!isSuperAdminUser(emp)"
                                            type="checkbox" 
                                            :value="emp.id" 
                                            v-model="selectedUserIds"
                                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-3.5 h-3.5 cursor-pointer"
                                        />
                                        <span v-else class="text-[10px] text-amber-600" title="Protected Super Admin account">
                                            <i class="fa-solid fa-shield-halved"></i>
                                        </span>
                                    </td>
                                    <td class="py-2 px-3 flex items-center gap-2.5">
                                        <div class="w-7 h-7 rounded-full bg-slate-800 text-white font-bold text-xs flex items-center justify-center shrink-0">
                                            {{ emp.name.substring(0, 2).toUpperCase() }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 text-xs truncate">{{ emp.name }}</div>
                                            <div class="text-[9.5px] text-slate-400 truncate">{{ emp.email }} • {{ emp.employee_code }}</div>
                                        </div>
                                    </td>
                                    <td class="py-2 px-3">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            {{ emp.role_name }}
                                            <span class="text-[9px] opacity-70">({{ emp.hierarchy_level }})</span>
                                        </span>
                                    </td>
                                    <td class="py-2 px-3">
                                        <StatusBadge :label="emp.department_name" :color="emp.department_color" />
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        <span 
                                            :class="emp.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                            class="px-1.5 py-0.2 rounded-full text-[9.5px] font-bold border"
                                        >
                                            {{ emp.is_active ? 'Active' : 'Suspended' }}
                                        </span>
                                    </td>
                                    <td class="py-2 px-3 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button 
                                                v-if="can_manage"
                                                @click="switchToEmployeeWorkbench(emp)"
                                                class="px-2.5 py-1 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg text-[10px] font-bold transition flex items-center gap-1 shadow-2xs cursor-pointer"
                                                title="Configure individual module permissions for this user (Default 403)"
                                            >
                                                <i class="fa-solid fa-user-shield text-[9px]"></i>
                                                <span>Permissions</span>
                                            </button>

                                            <button 
                                                v-if="can_manage"
                                                @click="switchToEmployeeRoleWorkbench(emp)"
                                                class="px-2.5 py-1 text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg text-[10px] font-bold transition flex items-center gap-1 shadow-2xs cursor-pointer"
                                                title="Open Role Template for this employee's role"
                                            >
                                                <i class="fa-solid fa-shield-halved text-[9px]"></i>
                                                <span>Role Template</span>
                                            </button>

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
                                                :disabled="isDeletingUsers"
                                                class="px-2 py-1 text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg text-[10px] font-bold transition cursor-pointer flex items-center gap-1"
                                                title="Delete this user"
                                            >
                                                <i class="fa-solid fa-trash-can text-[9px]"></i>
                                                <span>Delete</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </div>

        <!-- ───────────────────────────────────────────────────────────── -->
        <!-- MODAL: MODULE STAGES & SCOPES PICKER                          -->
        <!-- ───────────────────────────────────────────────────────────── -->
        <Modal :show="showModuleStagePickerModal" @close="showModuleStagePickerModal = false" max-width="lg">
            <div class="p-6 font-mono">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-sm">
                            <i class="fa-solid fa-sliders"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900">
                                Configure Stages &amp; Scope: {{ activeModuleForStages?.name }}
                            </h3>
                            <p class="text-[11px] text-slate-400">
                                Select visible index stages and order depiction scope for {{ activeModuleForStages?.key }}
                            </p>
                        </div>
                    </div>
                    <button @click="showModuleStagePickerModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <div class="space-y-4 text-xs">
                    <!-- Scope Selection -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase mb-2">Order Depiction Scope:</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label 
                                :class="selectedScopeForModule === 'all_orders' ? 'border-indigo-400 bg-indigo-50/50' : 'border-slate-200'"
                                class="p-2.5 rounded-xl border flex items-center gap-2 cursor-pointer transition"
                            >
                                <input type="radio" v-model="selectedScopeForModule" value="all_orders" class="text-indigo-600" />
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">All Orders</div>
                                    <div class="text-[9.5px] text-slate-400">Show all factory orders</div>
                                </div>
                            </label>

                            <label 
                                :class="selectedScopeForModule === 'assigned_to_me' ? 'border-amber-400 bg-amber-50/50' : 'border-slate-200'"
                                class="p-2.5 rounded-xl border flex items-center gap-2 cursor-pointer transition"
                            >
                                <input type="radio" v-model="selectedScopeForModule" value="assigned_to_me" class="text-amber-600" />
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">Assigned to Me</div>
                                    <div class="text-[9.5px] text-slate-400">Strict personal assignments</div>
                                </div>
                            </label>

                            <label 
                                :class="selectedScopeForModule === 'assigned_to_dept' ? 'border-sky-400 bg-sky-50/50' : 'border-slate-200'"
                                class="p-2.5 rounded-xl border flex items-center gap-2 cursor-pointer transition"
                            >
                                <input type="radio" v-model="selectedScopeForModule" value="assigned_to_dept" class="text-sky-600" />
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">Department Orders</div>
                                    <div class="text-[9.5px] text-slate-400">Orders in user's department</div>
                                </div>
                            </label>

                            <label 
                                :class="selectedScopeForModule === 'assigned_to_team' ? 'border-emerald-400 bg-emerald-50/50' : 'border-slate-200'"
                                class="p-2.5 rounded-xl border flex items-center gap-2 cursor-pointer transition"
                            >
                                <input type="radio" v-model="selectedScopeForModule" value="assigned_to_team" class="text-emerald-600" />
                                <div>
                                    <div class="font-bold text-slate-900 text-xs">Team Orders</div>
                                    <div class="text-[9.5px] text-slate-400">Shared workstation team</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Stages Picker -->
                    <div>
                        <div class="flex items-center justify-between pb-1.5 border-b border-slate-100 mb-2">
                            <label class="text-[11px] font-bold text-slate-700 uppercase">Configured Display Stages:</label>
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="selectAllStagesForModule" class="px-2 py-0.5 text-[10px] bg-indigo-50 text-indigo-700 rounded font-bold cursor-pointer">
                                    Select All
                                </button>
                                <button type="button" @click="clearAllStagesForModule" class="px-2 py-0.5 text-[10px] bg-slate-100 text-slate-600 rounded font-bold cursor-pointer">
                                    Clear All
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-1.5 max-h-56 overflow-y-auto">
                            <label 
                                v-for="s in stages" 
                                :key="s.id || s.pk_stage_id"
                                :class="selectedStageIdsForModule.includes(s.id || s.pk_stage_id) ? 'border-indigo-300 bg-indigo-50/40' : 'border-slate-200 bg-slate-50'"
                                class="p-2 rounded-lg border flex items-center gap-2 cursor-pointer transition select-none"
                            >
                                <input 
                                    type="checkbox" 
                                    :value="s.id || s.pk_stage_id" 
                                    v-model="selectedStageIdsForModule"
                                    class="rounded text-indigo-600" 
                                />
                                <div class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: s.color || s.color_code }"></div>
                                <span class="text-xs font-bold text-slate-800 truncate">{{ s.name || s.stage_name }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <SecondaryButton @click="showModuleStagePickerModal = false">Cancel</SecondaryButton>
                        <PrimaryButton @click="saveModuleStagesConfig" :disabled="isSavingModuleStages">
                            <i v-if="isSavingModuleStages" class="fa-solid fa-spinner fa-spin mr-1"></i>
                            <span>Save Scope &amp; Stages</span>
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- ───────────────────────────────────────────────────────────── -->
        <!-- MODAL: ADD / EDIT WORKFLOW STAGE                              -->
        <!-- ───────────────────────────────────────────────────────────── -->
        <Modal :show="isStageModalOpen" @close="isStageModalOpen = false" max-width="lg">
            <div class="p-6 font-mono">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-sm">
                            <i class="fa-solid fa-route"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900">
                                {{ stageForm.id ? 'Edit Workflow Stage' : 'Register New Workflow Stage' }}
                            </h3>
                            <p class="text-[11px] text-slate-400">Lifecycle sequence token, color swatch &amp; default auto-assignees</p>
                        </div>
                    </div>
                    <button @click="isStageModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <div class="space-y-3.5 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Stage Name:</label>
                        <input 
                            v-model="stageForm.name" 
                            type="text" 
                            placeholder="e.g. Planning Phase"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Order Sequence:</label>
                            <input 
                                v-model="stageForm.order" 
                                type="number" 
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Group:</label>
                            <input 
                                v-model="stageForm.group" 
                                type="text" 
                                placeholder="Operations"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Color Token (Hex):</label>
                            <div class="flex items-center gap-2">
                                <input 
                                    v-model="stageForm.color" 
                                    type="color" 
                                    class="w-8 h-8 rounded border border-slate-200 cursor-pointer p-0.5"
                                />
                                <input 
                                    v-model="stageForm.color" 
                                    type="text" 
                                    class="w-full text-xs py-2 px-2 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                                />
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">FontAwesome Icon:</label>
                            <input 
                                v-model="stageForm.icon" 
                                type="text" 
                                placeholder="fa-solid fa-circle"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                            />
                        </div>
                    </div>

                    <!-- Default Stage Assignees (Auto-Added on switch to stage) -->
                    <div class="pt-2 border-t border-slate-100">
                        <div class="flex items-center justify-between pb-1.5 mb-2">
                            <div>
                                <label class="text-[11px] font-bold text-slate-800 uppercase block">
                                    Default Stage Assignees:
                                </label>
                                <span class="text-[10px] text-slate-400 font-normal">
                                    Auto-added alongside existing assignees when an order moves to this stage
                                </span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                {{ stageForm.default_employee_ids.length }} Selected
                            </span>
                        </div>

                        <!-- Search input & quick buttons -->
                        <div class="flex items-center gap-2 mb-2">
                            <div class="relative flex-1">
                                <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-2 text-[11px] text-slate-400"></i>
                                <input 
                                    v-model="stageAssigneeSearch" 
                                    type="text" 
                                    placeholder="Filter team member..."
                                    class="w-full text-xs pl-7 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl"
                                />
                            </div>
                            <button 
                                type="button" 
                                @click="selectAllStageAssignees" 
                                class="px-2.5 py-1.5 text-[10px] bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-lg font-bold cursor-pointer shrink-0 transition"
                            >
                                Select All
                            </button>
                            <button 
                                type="button" 
                                @click="clearStageAssignees" 
                                class="px-2.5 py-1.5 text-[10px] bg-slate-100 text-slate-600 hover:bg-slate-200 rounded-lg font-bold cursor-pointer shrink-0 transition"
                            >
                                Clear
                            </button>
                        </div>

                        <!-- Staff Checkbox Grid -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-48 overflow-y-auto p-1.5 border border-slate-200 rounded-xl bg-slate-50/50">
                            <label 
                                v-for="emp in filteredStaffForStage" 
                                :key="emp.id"
                                :class="stageForm.default_employee_ids.includes(Number(emp.id)) ? 'border-indigo-300 bg-indigo-50/70 ring-1 ring-indigo-400/40' : 'border-slate-200 bg-white hover:border-slate-300'"
                                class="p-2 rounded-xl border flex items-center gap-2 cursor-pointer transition select-none shadow-2xs"
                            >
                                <input 
                                    type="checkbox" 
                                    :value="Number(emp.id)" 
                                    v-model="stageForm.default_employee_ids"
                                    class="rounded text-indigo-600 focus:ring-indigo-500 w-3.5 h-3.5" 
                                />
                                <div v-if="emp.profile_image" class="w-5 h-5 rounded-full overflow-hidden shrink-0">
                                    <img :src="emp.profile_image" class="w-full h-full object-cover" />
                                </div>
                                <div v-else class="w-5 h-5 rounded-full bg-slate-200 text-slate-700 font-bold text-[9px] flex items-center justify-center shrink-0">
                                    {{ getInitials(emp.name) }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs font-bold text-slate-800 truncate">{{ emp.name }}</div>
                                    <div class="text-[9.5px] text-slate-400 truncate">{{ emp.department_name || 'Staff' }}</div>
                                </div>
                            </label>
                            <div v-if="filteredStaffForStage.length === 0" class="col-span-2 py-4 text-center text-xs text-slate-400 italic">
                                No employees found matching search.
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-100">
                        <SecondaryButton @click="isStageModalOpen = false">Cancel</SecondaryButton>
                        <PrimaryButton @click="submitStageForm" :disabled="isSubmittingStage">
                            <i v-if="isSubmittingStage" class="fa-solid fa-spinner fa-spin mr-1"></i>
                            <span>Save Stage</span>
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- ───────────────────────────────────────────────────────────── -->
        <!-- MODAL: ADD / EDIT EMPLOYEE PROFILE                            -->
        <!-- ───────────────────────────────────────────────────────────── -->
        <Modal :show="isUserModalOpen" @close="isUserModalOpen = false" max-width="lg">
            <div class="p-6 font-mono">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-sm">
                            <i class="fa-solid fa-user-pen"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900">
                                {{ userForm.id ? 'Edit Employee Details' : 'Register New Employee' }}
                            </h3>
                            <p class="text-[11px] text-slate-400">Configure employee profile and assigned system role</p>
                        </div>
                    </div>
                    <button @click="isUserModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <div class="space-y-3 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Full Name:</label>
                        <input 
                            v-model="userForm.name" 
                            type="text" 
                            placeholder="e.g. Jane Doe"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Email:</label>
                            <input 
                                v-model="userForm.email" 
                                type="email" 
                                placeholder="name@aitcovers.com"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Emp Code:</label>
                            <input 
                                v-model="userForm.employee_code" 
                                type="text" 
                                placeholder="EMP-102"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Department:</label>
                            <select 
                                v-model="userForm.department_id"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                            >
                                <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Role (RBAC):</label>
                            <select 
                                v-model="userForm.role_id"
                                class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                            >
                                <option v-for="r in roles" :key="r.id" :value="r.id">
                                    {{ r.name }} (Lvl {{ r.hierarchy_level }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Password {{ userForm.id ? '(Leave blank to retain)' : '' }}:</label>
                        <input 
                            v-model="userForm.password" 
                            type="password" 
                            placeholder="••••••••"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl"
                        />
                    </div>

                    <!-- Role-Governed Permissions Notice -->
                    <div class="pt-3 border-t border-slate-100">
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl flex items-center gap-3 text-xs text-slate-600">
                            <i class="fa-solid fa-shield-halved text-indigo-600 text-lg shrink-0"></i>
                            <div>
                                <div class="font-bold text-slate-800">Role-Governed Module Access</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    Module access is managed strictly at the <strong>Role</strong> level. All users authorized for a module share standard operational workflows and tools.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-100">
                        <SecondaryButton @click="isUserModalOpen = false">Cancel</SecondaryButton>
                        <PrimaryButton @click="submitUserForm" :disabled="isSubmittingUser">
                            <i v-if="isSubmittingUser" class="fa-solid fa-spinner fa-spin mr-1"></i>
                            <span>Save Employee</span>
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- ───────────────────────────────────────────────────────────── -->
        <!-- MODAL: WORKSTATION SUB-COMPONENTS & BUTTONS ACCESS GOVERNANCE -->
        <!-- ───────────────────────────────────────────────────────────── -->
        <Modal :show="isWorkstationModalOpen" @close="closeWorkstationComponentsModal" max-width="3xl">
            <div class="p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center font-bold text-lg shadow-2xs">
                            <i class="fa-solid fa-shapes"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                                <span>Modal Sub-Components &amp; Action Buttons RBAC</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="workstationTargetType === 'user' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800'">
                                    {{ workstationTargetType === 'user' ? 'User Override' : 'Role Baseline' }}
                                </span>
                            </h3>
                            <p class="text-xs text-slate-500">
                                Target: <strong class="text-slate-800">{{ workstationTargetName }}</strong> &bull; Control each modal tab/sub-component and every action button.
                            </p>
                        </div>
                    </div>
                    <button @click="closeWorkstationComponentsModal" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition cursor-pointer">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 mb-4 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-1.5 text-slate-600">
                        <i class="fa-solid fa-shield-halved text-indigo-600"></i>
                        <span>Granular RBAC: Unchecked sub-components and buttons are hidden &amp; blocked.</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="selectAllWorkstationComponents" class="px-2.5 py-1 text-[11px] font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg transition cursor-pointer">
                            <i class="fa-solid fa-check-double mr-1"></i> Grant All
                        </button>
                        <button type="button" @click="revokeAllWorkstationComponents" class="px-2.5 py-1 text-[11px] font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg transition cursor-pointer">
                            <i class="fa-solid fa-ban mr-1"></i> Revoke All
                        </button>
                    </div>
                </div>

                <div class="space-y-5 max-h-[56vh] overflow-y-auto pr-1">
                    <!-- Section 1: 9 Modal Sub-Components -->
                    <div class="space-y-2">
                        <h4 class="text-[11px] font-black uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                            <i class="fa-solid fa-cubes text-indigo-500"></i>
                            Modal Sub-Components ({{ (props.workstation_components || defaultWorkstationComponents).length }})
                        </h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div
                                v-for="comp in (props.workstation_components || defaultWorkstationComponents)"
                                :key="comp.key"
                                @click="toggleWorkstationComponent(comp.key)"
                                class="p-2.5 rounded-xl border transition cursor-pointer flex items-center justify-between gap-2 shadow-2xs select-none"
                                :class="selectedWorkstationComponents.includes(comp.key) ? 'bg-indigo-50/70 border-indigo-300' : 'bg-white border-slate-200 hover:bg-slate-50'"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs shrink-0 border" :class="selectedWorkstationComponents.includes(comp.key) ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-400'">
                                        <i :class="['fa-solid', comp.icon || 'fa-cubes']"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-slate-900 truncate">{{ comp.name }}</div>
                                        <div class="text-[10px] font-mono text-slate-400 truncate">{{ comp.key }}</div>
                                    </div>
                                </div>
                                <input type="checkbox" :checked="selectedWorkstationComponents.includes(comp.key)" class="rounded border-slate-300 text-indigo-600 pointer-events-none" />
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: 11 Modal Action Buttons -->
                    <div class="space-y-2">
                        <h4 class="text-[11px] font-black uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                            <i class="fa-solid fa-toggle-on text-emerald-500"></i>
                            Modal Action Buttons ({{ modalActionButtons.length }})
                        </h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div
                                v-for="btn in modalActionButtons"
                                :key="btn.key"
                                @click="toggleWorkstationComponent(btn.key)"
                                class="p-2.5 rounded-xl border transition cursor-pointer flex items-center justify-between gap-2 shadow-2xs select-none"
                                :class="selectedWorkstationComponents.includes(btn.key) ? 'bg-emerald-50/70 border-emerald-300' : 'bg-white border-slate-200 hover:bg-slate-50'"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs shrink-0 border" :class="selectedWorkstationComponents.includes(btn.key) ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-400'">
                                        <i :class="['fa-solid', btn.icon || 'fa-bolt']"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-slate-900 truncate">{{ btn.name }}</div>
                                        <div class="text-[10px] font-mono text-slate-400 truncate">{{ btn.key }}</div>
                                    </div>
                                </div>
                                <input type="checkbox" :checked="selectedWorkstationComponents.includes(btn.key)" class="rounded border-slate-300 text-emerald-600 pointer-events-none" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-4 mt-4 border-t border-slate-100">
                    <span class="text-xs font-bold text-slate-500">
                        {{ selectedWorkstationComponents.length }} of {{ allModalPermissionKeys.length }} permissions authorized
                    </span>
                    <div class="flex items-center gap-2">
                        <SecondaryButton @click="closeWorkstationComponentsModal">Cancel</SecondaryButton>
                        <PrimaryButton @click="saveWorkstationComponents" :disabled="isSavingWorkstationComponents">
                            <i v-if="isSavingWorkstationComponents" class="fa-solid fa-spinner fa-spin mr-1.5"></i>
                            <i v-else class="fa-solid fa-floppy-disk mr-1.5"></i>
                            <span>Save Modal RBAC</span>
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>

    </AuthenticatedLayout>
</template>
