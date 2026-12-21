<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    allEmployees: {
        type: Array,
        default: () => [],
    },
    selectedAssigneeIds: {
        type: Array,
        default: () => [],
    },
    currentStage: {
        type: Object,
        default: null,
    },
    isSavingAssignees: {
        type: Boolean,
        default: false,
    },
    canAssign: {
        type: Boolean,
        default: true,
    },
    mode: {
        type: String,
        default: 'full', // 'full' | 'sidebar' | 'allocation'
    },
});

const emit = defineEmits([
    'save-assignees',
    'toggle-assignee',
    'remove-assignee',
    'select-all-staff',
    'clear-all-staff',
    'toggle-department',
]);

const assigneesSearchQuery = ref('');

const employeesByDepartment = computed(() => {
    const list = props.allEmployees || [];
    const q = assigneesSearchQuery.value.trim().toLowerCase();

    const deptsMap = {};
    list.forEach((emp) => {
        const empName = (emp.full_name || emp.name || '').toLowerCase();
        const deptName = emp.department_name || 'General';

        if (q && !empName.includes(q) && !deptName.toLowerCase().includes(q)) {
            return;
        }

        if (!deptsMap[deptName]) {
            deptsMap[deptName] = {
                name: deptName,
                employees: [],
            };
        }
        deptsMap[deptName].employees.push(emp);
    });

    return Object.values(deptsMap).sort((a, b) => a.name.localeCompare(b.name));
});

const getEmployeeInitials = (id) => {
    const emp = props.allEmployees.find((e) => Number(e.employee_id || e.id) === Number(id));
    if (!emp) return '??';
    const name = emp.full_name || emp.name || '';
    return name
        .split(' ')
        .map((p) => p[0])
        .join('')
        .substring(0, 2)
        .toUpperCase();
};

const getEmployeeName = (id) => {
    const emp = props.allEmployees.find((e) => Number(e.employee_id || e.id) === Number(id));
    return emp ? (emp.full_name || emp.name) : `Employee #${id}`;
};

const isStageDefaultEmployee = (id) => {
    if (!props.currentStage) return false;
    const defIds = props.currentStage.default_employee_ids || props.currentStage.default_employee_ids_arr || [];
    return defIds.map(Number).includes(Number(id));
};

const deptSelectedCount = (dept) => {
    return dept.employees.filter((e) => props.selectedAssigneeIds.includes(Number(e.employee_id || e.id))).length;
};

const isDeptFullySelected = (dept) => {
    if (!dept.employees.length) return false;
    return dept.employees.every((e) => props.selectedAssigneeIds.includes(Number(e.employee_id || e.id)));
};
</script>

<template>
    <div :class="mode === 'full' ? 'flex flex-col lg:flex-row gap-2.5 items-start' : 'w-full'">
        <!-- LEFT SIDEBAR: Assing / Unassign Grouped by Department -->
        <div
            v-if="mode === 'full' || mode === 'sidebar'"
            :class="[
                'bg-white border border-slate-200 rounded-xl p-3 shadow-xs space-y-2.5',
                mode === 'sidebar' ? 'w-full' : 'w-full lg:w-72 shrink-0',
            ]"
        >
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                <span class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                    <i class="fa-solid fa-users text-indigo-600"></i>
                    Assing / Unassign
                </span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono">
                    {{ selectedAssigneeIds.length }} Selected
                </span>
            </div>

            <!-- Search Input -->
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-xs text-slate-400"></i>
                <input
                    v-model="assigneesSearchQuery"
                    type="text"
                    placeholder="Search staff or dept..."
                    class="w-full text-xs pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-1 focus:ring-indigo-500"
                />
            </div>

            <!-- Quick Actions (Select All / Clear All) -->
            <div v-if="canAssign" class="flex items-center justify-between text-[11px] px-1">
                <button
                    type="button"
                    @click="emit('select-all-staff')"
                    class="text-indigo-600 hover:text-indigo-800 font-bold transition flex items-center gap-1 cursor-pointer"
                >
                    <i class="fa-solid fa-check-double text-[10px]"></i>
                    Select All
                </button>
                <button
                    type="button"
                    @click="emit('clear-all-staff')"
                    class="text-slate-400 hover:text-rose-600 font-semibold transition flex items-center gap-1 cursor-pointer"
                >
                    <i class="fa-solid fa-xmark text-[10px]"></i>
                    Clear All
                </button>
            </div>

            <!-- Grouped by Department List -->
            <div class="space-y-2 max-h-[520px] overflow-y-auto pr-1 custom-scroll">
                <div v-if="employeesByDepartment.length === 0" class="p-3 text-center text-xs text-slate-400">
                    No staff found matching "{{ assigneesSearchQuery }}".
                </div>

                <div
                    v-for="dept in employeesByDepartment"
                    :key="dept.name"
                    class="rounded-xl border border-slate-200 bg-slate-50/50 p-2 space-y-1.5 shadow-2xs"
                >
                    <!-- Department Header with 'Select Entire Dept' Toggle -->
                    <div class="flex items-center justify-between gap-1.5 px-1 py-0.5">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <i class="fa-solid fa-building-user text-indigo-600 text-xs shrink-0"></i>
                            <span class="text-xs font-black text-slate-800 truncate" :title="dept.name">{{ dept.name }}</span>
                            <span
                                class="text-[10px] font-mono px-1 py-0.2 rounded font-bold shrink-0"
                                :class="deptSelectedCount(dept) > 0 ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-600'"
                            >
                                {{ deptSelectedCount(dept) }}/{{ dept.employees.length }}
                            </span>
                        </div>

                        <!-- Select Entire Dept Button -->
                        <button
                            v-if="canAssign"
                            type="button"
                            @click.stop="emit('toggle-department', dept)"
                            class="px-2 py-0.5 rounded-lg text-[10px] font-bold transition flex items-center gap-1 cursor-pointer shrink-0 border"
                            :class="isDeptFullySelected(dept)
                                ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200'
                                : (deptSelectedCount(dept) > 0
                                    ? 'bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border-indigo-200'
                                    : 'bg-white hover:bg-slate-100 text-slate-600 border-slate-200')"
                            :title="isDeptFullySelected(dept) ? 'Deselect all in ' + dept.name : 'Select entire department (' + dept.name + ')'"
                        >
                            <i class="fa-solid" :class="isDeptFullySelected(dept) ? 'fa-square-minus text-rose-600' : (deptSelectedCount(dept) > 0 ? 'fa-plus-minus text-indigo-600' : 'fa-check-double text-slate-400')"></i>
                            <span>{{ isDeptFullySelected(dept) ? 'Unselect' : 'Select Dept' }}</span>
                        </button>
                    </div>

                    <!-- Department Staff Members List -->
                    <div class="space-y-1">
                        <div
                            v-for="emp in dept.employees"
                            :key="emp.employee_id || emp.id"
                            @click="canAssign ? emit('toggle-assignee', emp.employee_id || emp.id) : null"
                            class="flex items-center justify-between p-1.5 rounded-lg border transition select-none text-xs"
                            :class="[
                                canAssign ? 'cursor-pointer' : 'cursor-default',
                                selectedAssigneeIds.includes(Number(emp.employee_id || emp.id))
                                    ? 'bg-indigo-50 border-indigo-300 text-indigo-950 font-bold shadow-2xs'
                                    : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-100/70'
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <div
                                    class="w-4 h-4 rounded border flex items-center justify-center text-[9px] shrink-0 transition"
                                    :class="selectedAssigneeIds.includes(Number(emp.employee_id || emp.id)) ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-slate-300 bg-white'"
                                >
                                    <i v-if="selectedAssigneeIds.includes(Number(emp.employee_id || emp.id))" class="fa-solid fa-check"></i>
                                </div>

                                <div
                                    v-if="emp.profile_image"
                                    class="w-5 h-5 rounded-full overflow-hidden bg-slate-200 shrink-0 border border-slate-200"
                                >
                                    <img :src="emp.profile_image" class="w-full h-full object-cover" />
                                </div>
                                <div
                                    v-else
                                    class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 font-bold text-[9px] flex items-center justify-center shrink-0 border border-slate-200"
                                >
                                    {{ getEmployeeInitials(emp.employee_id || emp.id) }}
                                </div>

                                <span class="truncate">{{ emp.full_name || emp.name }}</span>
                            </div>

                            <span
                                v-if="isStageDefaultEmployee(emp.employee_id || emp.id)"
                                class="text-[9px] px-1 py-0.2 rounded bg-amber-100 text-amber-800 font-bold uppercase shrink-0"
                                title="Default assignee for current stage"
                            >
                                Default
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT MAIN PANEL: Workstation Personnel Allocation Card -->
        <div v-if="mode === 'full' || mode === 'allocation'" class="flex-1 w-full space-y-2.5 min-w-0">
            <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs space-y-2.5">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <div>
                        <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-users-gear text-indigo-600"></i>
                            Workstation Personnel Allocation
                        </h4>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Assign operators and technicians to the current active station (<strong>{{ currentStage?.name }}</strong>).
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono">
                            {{ selectedAssigneeIds.length }} Allocated
                        </span>
                        <button
                            v-if="canAssign"
                            type="button"
                            @click="emit('save-assignees')"
                            :disabled="isSavingAssignees"
                            class="px-3.5 py-1 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-bold text-xs transition shadow-2xs flex items-center gap-1.5 active:scale-95 cursor-pointer"
                        >
                            <i v-if="isSavingAssignees" class="fa-solid fa-spinner fa-spin text-[10px]"></i>
                            <i v-else class="fa-solid fa-floppy-disk text-[10px]"></i>
                            <span>Save Personnel</span>
                        </button>
                        <span v-else class="text-[11px] text-slate-400 font-bold flex items-center gap-1">
                            <i class="fa-solid fa-lock text-[9px]"></i>
                            <span>Allocation Restricted</span>
                        </span>
                    </div>
                </div>

                <!-- Currently Allocated Staff Chips -->
                <div class="space-y-1">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Currently Allocated Personnel:</span>
                    <div v-if="selectedAssigneeIds.length === 0" class="p-2.5 rounded-lg bg-amber-50/60 border border-dashed border-amber-200 text-xs text-amber-800">
                        <i class="fa-solid fa-circle-exclamation mr-1 text-amber-600"></i>
                        No operators allocated yet. Select staff or entire departments from the left sidebar to assign them.
                    </div>
                    <div v-else class="flex flex-wrap gap-1.5">
                        <div
                            v-for="empId in selectedAssigneeIds"
                            :key="empId"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-xs text-indigo-950 font-bold shadow-2xs"
                        >
                            <div class="w-5 h-5 rounded-full bg-indigo-200 text-indigo-800 text-[10px] flex items-center justify-center font-black">
                                {{ getEmployeeInitials(empId) }}
                            </div>
                            <span>{{ getEmployeeName(empId) }}</span>
                            <button
                                v-if="canAssign"
                                type="button"
                                @click="emit('remove-assignee', empId)"
                                class="text-indigo-400 hover:text-rose-600 transition ml-0.5 p-0.5 cursor-pointer"
                                title="Remove assignee"
                            >
                                <i class="fa-solid fa-xmark text-[10px]"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
