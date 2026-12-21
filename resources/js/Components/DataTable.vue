<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
    rows: {
        type: Array,
        default: () => [],
    },
    columns: {
        type: Array,
        required: true, // [{ key, label, sortable, align, width }]
    },
    rowKey: {
        type: String,
        default: 'id',
    },
    initialSortKey: {
        type: String,
        default: '',
    },
    initialSortDir: {
        type: String,
        default: 'asc',
    },
    defaultPerPage: {
        type: Number,
        default: 15,
    },
    perPageOptions: {
        type: Array,
        default: () => [10, 15, 25, 50, 100],
    },
    searchPlaceholder: {
        type: String,
        default: 'Search table records...',
    },
    showSearch: {
        type: Boolean,
        default: true,
    },
    showPagination: {
        type: Boolean,
        default: true,
    },
    allowReorder: {
        type: Boolean,
        default: true,
    },
    selectable: {
        type: Boolean,
        default: false,
    },
    emptyText: {
        type: String,
        default: 'No matching records found.',
    },
});

const emit = defineEmits(['row-click', 'update:selected']);

const selectedKeys = ref([]);

const searchQuery = ref('');
const sortKey = ref(props.initialSortKey);
const sortDir = ref(props.initialSortDir);
const currentPage = ref(1);
const perPage = ref(props.defaultPerPage);

// Column Reordering state
const orderedColumnKeys = ref(props.columns.map(c => c.key));
const draggedColKey = ref(null);
const dragOverColKey = ref(null);

watch(() => props.columns, (cols) => {
    const newKeys = cols.map(c => c.key);
    const existing = orderedColumnKeys.value.filter(k => newKeys.includes(k));
    const added = newKeys.filter(k => !existing.includes(k));
    orderedColumnKeys.value = [...existing, ...added];
}, { deep: true });

const orderedColumns = computed(() => {
    const map = Object.fromEntries(props.columns.map(c => [c.key, c]));
    return orderedColumnKeys.value.map(k => map[k]).filter(Boolean);
});

const isReordered = computed(() => {
    const orig = props.columns.map(c => c.key);
    return JSON.stringify(orig) !== JSON.stringify(orderedColumnKeys.value);
});

const resetColumnOrder = () => {
    orderedColumnKeys.value = props.columns.map(c => c.key);
};

const onDragStart = (key) => {
    if (!props.allowReorder) return;
    draggedColKey.value = key;
};

const onDragOver = (e, key) => {
    if (!props.allowReorder || !draggedColKey.value || draggedColKey.value === key) return;
    e.preventDefault();
    dragOverColKey.value = key;
};

const onDrop = (targetKey) => {
    if (!props.allowReorder || !draggedColKey.value || draggedColKey.value === targetKey) {
        draggedColKey.value = null;
        dragOverColKey.value = null;
        return;
    }
    const list = [...orderedColumnKeys.value];
    const fromIdx = list.indexOf(draggedColKey.value);
    const toIdx = list.indexOf(targetKey);
    if (fromIdx !== -1 && toIdx !== -1) {
        list.splice(fromIdx, 1);
        list.splice(toIdx, 0, draggedColKey.value);
        orderedColumnKeys.value = list;
    }
    draggedColKey.value = null;
    dragOverColKey.value = null;
};

const toggleSort = (col) => {
    if (col.sortable === false) return;
    if (sortKey.value === col.key) {
        if (sortDir.value === 'asc') {
            sortDir.value = 'desc';
        } else {
            sortKey.value = '';
            sortDir.value = 'asc';
        }
    } else {
        sortKey.value = col.key;
        sortDir.value = 'asc';
    }
    currentPage.value = 1;
};

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.rows;
    return props.rows.filter(row => {
        return props.columns.some(col => {
            const val = row[col.key];
            if (val === null || val === undefined) return false;
            return String(val).toLowerCase().includes(q);
        });
    });
});

const sortedRows = computed(() => {
    if (!sortKey.value) return filteredRows.value;
    const key = sortKey.value;
    const dir = sortDir.value === 'desc' ? -1 : 1;

    return [...filteredRows.value].sort((a, b) => {
        const va = a[key];
        const vb = b[key];
        if (va === vb) return 0;
        if (va === null || va === undefined) return 1;
        if (vb === null || vb === undefined) return -1;

        const na = Number(va);
        const nb = Number(vb);
        if (!Number.isNaN(na) && !Number.isNaN(nb) && va !== '' && vb !== '') {
            return (na - nb) * dir;
        }
        return String(va).localeCompare(String(vb), undefined, { numeric: true, sensitivity: 'base' }) * dir;
    });
});

const totalPages = computed(() => {
    if (!props.showPagination) return 1;
    return Math.max(1, Math.ceil(sortedRows.value.length / perPage.value));
});

watch([filteredRows, perPage], () => {
    if (currentPage.value > totalPages.value) {
        currentPage.value = 1;
    }
});

const paginatedRows = computed(() => {
    if (!props.showPagination) return sortedRows.value;
    const start = (currentPage.value - 1) * perPage.value;
    return sortedRows.value.slice(start, start + perPage.value);
});

const showingFrom = computed(() => {
    if (sortedRows.value.length === 0) return 0;
    return props.showPagination ? (currentPage.value - 1) * perPage.value + 1 : 1;
});

const showingTo = computed(() => {
    if (!props.showPagination) return sortedRows.value.length;
    return Math.min(currentPage.value * perPage.value, sortedRows.value.length);
});

const visiblePages = computed(() => {
    const total = totalPages.value;
    const curr = currentPage.value;
    const pages = [];
    const start = Math.max(1, curr - 2);
    const end = Math.min(total, curr + 2);
    for (let i = start; i <= end; i++) pages.push(i);
    return pages;
});

const selectedRows = computed(() => {
    const set = new Set(selectedKeys.value);
    return props.rows.filter(r => set.has(r[props.rowKey]));
});

const allPageSelected = computed(() => {
    if (!paginatedRows.value.length) return false;
    return paginatedRows.value.every(r => selectedKeys.value.includes(r[props.rowKey]));
});

const toggleSelectAllPage = () => {
    const pageKeys = paginatedRows.value.map(r => r[props.rowKey]);
    if (allPageSelected.value) {
        selectedKeys.value = selectedKeys.value.filter(k => !pageKeys.includes(k));
    } else {
        const merged = new Set([...selectedKeys.value, ...pageKeys]);
        selectedKeys.value = Array.from(merged);
    }
    emit('update:selected', selectedRows.value);
};

const toggleSelectRow = (row) => {
    const key = row[props.rowKey];
    const idx = selectedKeys.value.indexOf(key);
    if (idx !== -1) {
        selectedKeys.value.splice(idx, 1);
    } else {
        selectedKeys.value.push(key);
    }
    emit('update:selected', selectedRows.value);
};

const clearSelection = () => {
    selectedKeys.value = [];
    emit('update:selected', []);
};
</script>

<template>
    <div class="bg-white border border-slate-200/90 rounded-2xl shadow-sm overflow-hidden">
        <!-- Toolbar -->
        <div
            v-if="showSearch || showPagination || $slots['toolbar-right'] || isReordered"
            class="p-3.5 sm:p-4 border-b border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div class="flex items-center gap-2.5 flex-wrap">
                <div v-if="showSearch" class="relative w-full sm:w-72">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input
                        v-model="searchQuery"
                        type="text"
                        :placeholder="searchPlaceholder"
                        class="w-full pl-8 pr-7 py-1.5 text-xs bg-white border border-slate-300 rounded-xl text-slate-800 placeholder-slate-400 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 shadow-2xs"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div v-if="showPagination" class="flex items-center gap-1.5 text-xs text-slate-600">
                    <span class="hidden sm:inline">Show</span>
                    <select
                        v-model.number="perPage"
                        class="bg-white border border-slate-300 rounded-lg px-2 py-1 text-xs font-semibold text-slate-700 focus:outline-none focus:border-indigo-500"
                    >
                        <option v-for="opt in perPageOptions" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                </div>

                <button
                    v-if="isReordered"
                    type="button"
                    @click="resetColumnOrder"
                    class="px-2.5 py-1 text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition cursor-pointer"
                    title="Reset column order"
                >
                    <i class="fa-solid fa-rotate-left mr-1"></i> Reset Columns
                </button>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <slot name="toolbar-right" />
                <span class="text-xs font-mono text-slate-500">
                    {{ sortedRows.length }} records
                </span>
            </div>
        </div>

        <!-- Bulk Actions Bar -->
        <div
            v-if="selectable && selectedKeys.length > 0"
            class="px-4 py-2.5 bg-indigo-50 border-b border-indigo-200 flex flex-wrap items-center justify-between gap-3 text-xs"
        >
            <div class="flex items-center gap-2.5">
                <span class="px-2.5 py-0.5 rounded-full bg-indigo-600 text-white font-bold text-[11px]">
                    {{ selectedKeys.length }} selected
                </span>
                <button
                    type="button"
                    @click="clearSelection"
                    class="text-xs font-semibold text-indigo-700 hover:text-indigo-900 underline cursor-pointer"
                >
                    Clear selection
                </button>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <slot name="bulk-actions" :selected="selectedRows" :selected-keys="selectedKeys" :clear="clearSelection" />
            </div>
        </div>

        <!-- Desktop Table (>= md) with Zebra Alternating Row Colors & Reorderable/Sortable Headers -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100/80 border-b border-slate-200 text-slate-600 font-bold uppercase tracking-wider text-[11px]">
                        <th v-if="selectable" class="py-3 px-3.5 w-10 text-center">
                            <input
                                type="checkbox"
                                :checked="allPageSelected"
                                @change="toggleSelectAllPage"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                title="Select all on page"
                            />
                        </th>
                        <th
                            v-for="col in orderedColumns"
                            :key="col.key"
                            :draggable="allowReorder"
                            @dragstart="onDragStart(col.key)"
                            @dragover="onDragOver($event, col.key)"
                            @drop="onDrop(col.key)"
                            @dragend="draggedColKey = null; dragOverColKey = null"
                            @click="toggleSort(col)"
                            :class="[
                                'py-3 px-3.5 select-none transition-colors whitespace-nowrap',
                                col.sortable !== false ? 'cursor-pointer hover:bg-slate-200/60 hover:text-slate-900' : '',
                                col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : 'text-left',
                                dragOverColKey === col.key ? 'bg-indigo-100/70 border-l-2 border-l-indigo-500' : '',
                            ]"
                            :title="allowReorder ? 'Click to sort • Drag to reorder column' : 'Click to sort'"
                        >
                            <div
                                class="inline-flex items-center gap-1.5"
                                :class="col.align === 'right' ? 'flex-row-reverse' : ''"
                            >
                                <i v-if="allowReorder" class="fa-solid fa-grip-vertical text-[9px] text-slate-400/70"></i>
                                <span>{{ col.label }}</span>
                                <span v-if="col.sortable !== false" class="text-[10px]">
                                    <i v-if="sortKey === col.key && sortDir === 'asc'" class="fa-solid fa-sort-up text-indigo-600"></i>
                                    <i v-else-if="sortKey === col.key && sortDir === 'desc'" class="fa-solid fa-sort-down text-indigo-600"></i>
                                    <i v-else class="fa-solid fa-sort text-slate-300"></i>
                                </span>
                            </div>
                        </th>
                        <th v-if="$slots.actions" class="py-3 px-3.5 text-right whitespace-nowrap">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70">
                    <tr
                        v-for="(row, rIdx) in paginatedRows"
                        :key="row[rowKey] ?? rIdx"
                        @click="emit('row-click', row)"
                        class="odd:bg-white even:bg-slate-50/75 hover:bg-teal-50/40 transition-colors cursor-pointer"
                        :class="selectable && selectedKeys.includes(row[rowKey]) ? '!bg-indigo-50/60' : ''"
                    >
                        <td v-if="selectable" class="py-2.5 px-3.5 text-center" @click.stop>
                            <input
                                type="checkbox"
                                :checked="selectedKeys.includes(row[rowKey])"
                                @change="toggleSelectRow(row)"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                            />
                        </td>
                        <td
                            v-for="col in orderedColumns"
                            :key="col.key"
                            :class="[
                                'py-2.5 px-3.5 text-slate-700',
                                col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : 'text-left',
                            ]"
                        >
                            <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                                {{ row[col.key] ?? '—' }}
                            </slot>
                        </td>
                        <td v-if="$slots.actions" class="py-2.5 px-3.5 text-right whitespace-nowrap" @click.stop>
                            <slot name="actions" :row="row" />
                        </td>
                    </tr>

                    <tr v-if="paginatedRows.length === 0">
                        <td :colspan="orderedColumns.length + ($slots.actions ? 1 : 0) + (selectable ? 1 : 0)" class="py-10 text-center text-slate-400">
                            <i class="fa-regular fa-folder-open text-2xl mb-2 block opacity-50"></i>
                            {{ emptyText }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Mobile Card View (< md) -->
        <div class="md:hidden divide-y divide-slate-200">
            <template v-for="(row, rIdx) in paginatedRows" :key="'mob-' + (row[rowKey] ?? rIdx)">
                <slot name="mobile-card" :row="row">
                    <!-- Default Responsive Card with Header (Main Info + Actions) -->
                    <div
                        @click="emit('row-click', row)"
                        class="p-3.5 space-y-2.5 odd:bg-white even:bg-slate-50/60"
                    >
                        <div class="flex items-start justify-between gap-2 pb-2 border-b border-slate-100">
                            <div class="min-w-0 font-bold text-slate-900 text-xs">
                                <slot :name="`cell-${orderedColumns[0]?.key}`" :row="row" :value="row[orderedColumns[0]?.key]">
                                    {{ row[orderedColumns[0]?.key] ?? 'Record' }}
                                </slot>
                            </div>
                            <div v-if="$slots.actions" class="shrink-0" @click.stop>
                                <slot name="actions" :row="row" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-[11px]">
                            <div v-for="col in orderedColumns.slice(1)" :key="col.key" class="min-w-0">
                                <span class="text-[10px] font-semibold uppercase text-slate-400 block">{{ col.label }}</span>
                                <div class="text-slate-700 font-medium truncate">
                                    <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                                        {{ row[col.key] ?? '—' }}
                                    </slot>
                                </div>
                            </div>
                        </div>
                    </div>
                </slot>
            </template>

            <div v-if="paginatedRows.length === 0" class="py-10 text-center text-slate-400 text-xs">
                {{ emptyText }}
            </div>
        </div>

        <!-- Pagination Footer -->
        <div
            v-if="showPagination && sortedRows.length > 0"
            class="px-4 py-3 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row items-center justify-between gap-2.5 text-xs text-slate-600"
        >
            <div class="font-mono text-[11px]">
                Showing <strong>{{ showingFrom }}</strong> to <strong>{{ showingTo }}</strong> of <strong>{{ sortedRows.length }}</strong> entries
            </div>

            <div class="flex items-center gap-1">
                <button
                    type="button"
                    :disabled="currentPage === 1"
                    @click="currentPage--"
                    class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed transition text-xs font-semibold"
                >
                    Prev
                </button>
                <button
                    v-for="p in visiblePages"
                    :key="p"
                    type="button"
                    @click="currentPage = p"
                    :class="p === currentPage
                        ? 'bg-indigo-600 text-white border-indigo-600'
                        : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'"
                    class="px-2.5 py-1 rounded-lg border text-xs font-bold transition"
                >
                    {{ p }}
                </button>
                <button
                    type="button"
                    :disabled="currentPage === totalPages"
                    @click="currentPage++"
                    class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed transition text-xs font-semibold"
                >
                    Next
                </button>
            </div>
        </div>
    </div>
</template>
