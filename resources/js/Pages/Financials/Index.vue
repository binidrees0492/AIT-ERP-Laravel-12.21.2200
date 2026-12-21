<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    costs: { type: Array, default: () => [] },
    can_manage: { type: Boolean, default: false },
});

const toast = useToast();
const activeTab = ref('costs'); // 'costs' | 'categories'
const searchQuery = ref('');
const isProcessing = ref(false);

// Modals
const showCategoryModal = ref(false);
const showCostModal = ref(false);
const showDeleteConfirm = ref(false);
const deleteTarget = ref({ type: '', id: null, name: '' });

// Forms
const categoryForm = ref({
    pk_category_id: null,
    category_code: '',
    category_name: '',
    cost_type: 'item',
    is_active: 1,
    display_order: 1,
    description: '',
});

const costForm = ref({
    pk_production_cost_id: null,
    fk_cost_category_id: '',
    cost_code: '',
    cost_name: '',
    cost_type: 'item',
    cost_behavior: 'fixed',
    unit_cost: 0,
    uom: 'each',
    is_active: 1,
    is_default: false,
    notes: '',
});

const filteredCategories = computed(() => {
    if (!searchQuery.value.trim()) return props.categories;
    const q = searchQuery.value.toLowerCase();
    return props.categories.filter(c =>
        c.category_name?.toLowerCase().includes(q) ||
        c.category_code?.toLowerCase().includes(q)
    );
});

const filteredCosts = computed(() => {
    if (!searchQuery.value.trim()) return props.costs;
    const q = searchQuery.value.toLowerCase();
    return props.costs.filter(c =>
        c.cost_name?.toLowerCase().includes(q) ||
        c.cost_code?.toLowerCase().includes(q) ||
        c.category_name?.toLowerCase().includes(q)
    );
});

const stats = computed(() => ({
    total_categories: props.categories.length,
    total_costs: props.costs.length,
    default_costs: props.costs.filter(c => c.is_default).length,
    item_costs: props.costs.filter(c => c.cost_type === 'item').length,
    order_costs: props.costs.filter(c => c.cost_type === 'order').length,
}));

// Handlers
const openAddCategory = () => {
    categoryForm.value = {
        pk_category_id: null,
        category_code: '',
        category_name: '',
        cost_type: 'item',
        is_active: 1,
        display_order: props.categories.length + 1,
        description: '',
    };
    showCategoryModal.value = true;
};

const openEditCategory = (cat) => {
    categoryForm.value = { ...cat };
    showCategoryModal.value = true;
};

const submitCategory = async () => {
    isProcessing.value = true;
    try {
        const res = await axios.post('/api/financials/categories/save', categoryForm.value);
        toast.success(res.data.message || 'Category saved.');
        showCategoryModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to save category.');
    } finally {
        isProcessing.value = false;
    }
};

const openAddCost = () => {
    costForm.value = {
        pk_production_cost_id: null,
        fk_cost_category_id: props.categories[0]?.pk_category_id || '',
        cost_code: '',
        cost_name: '',
        cost_type: 'item',
        cost_behavior: 'fixed',
        unit_cost: 0,
        uom: 'each',
        is_active: 1,
        is_default: false,
        notes: '',
    };
    showCostModal.value = true;
};

const openEditCost = (cost) => {
    costForm.value = {
        pk_production_cost_id: cost.pk_production_cost_id,
        fk_cost_category_id: cost.fk_cost_category_id,
        cost_code: cost.cost_code,
        cost_name: cost.cost_name,
        cost_type: cost.cost_type,
        cost_behavior: cost.cost_behavior,
        unit_cost: cost.unit_cost,
        uom: cost.uom,
        is_active: cost.is_active,
        is_default: Boolean(cost.is_default),
        notes: cost.notes || '',
    };
    showCostModal.value = true;
};

const submitCost = async () => {
    isProcessing.value = true;
    try {
        const res = await axios.post('/api/financials/costs/save', costForm.value);
        toast.success(res.data.message || 'Cost item saved.');
        showCostModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Failed to save cost item.');
    } finally {
        isProcessing.value = false;
    }
};

const confirmDelete = (type, id, name) => {
    deleteTarget.value = { type, id, name };
    showDeleteConfirm.value = true;
};

const executeDelete = async () => {
    isProcessing.value = true;
    try {
        const url = deleteTarget.value.type === 'category'
            ? `/api/financials/categories/${deleteTarget.value.id}`
            : `/api/financials/costs/${deleteTarget.value.id}`;
        const res = await axios.delete(url);
        toast.success(res.data.message || 'Item deleted.');
        showDeleteConfirm.value = false;
        router.reload({ preserveScroll: true });
    } catch (e) {
        toast.error(e.response?.data?.message || 'Delete operation failed.');
    } finally {
        isProcessing.value = false;
    }
};
</script>

<template>
    <Head title="Production Cost Master Data" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-lg font-bold text-slate-900 tracking-tight flex items-center gap-2">
                        <i class="fa-solid fa-coins text-teal-600"></i>
                        <span>Production Cost Master Data</span>
                    </h1>
                    <p class="text-[11px] text-slate-500">Configure cost categories, standard calculation rates, behavior tiers & valuation parameters</p>
                </div>
                <div v-if="can_manage" class="flex gap-2">
                    <button
                        v-if="activeTab === 'costs'"
                        @click="openAddCost"
                        class="px-3 py-1 bg-teal-600 hover:bg-teal-700 text-white rounded font-medium text-xs flex items-center gap-1.5 shadow-2xs"
                    >
                        <i class="fa-solid fa-plus text-[10px]"></i> New Cost Item
                    </button>
                    <button
                        v-if="activeTab === 'categories'"
                        @click="openAddCategory"
                        class="px-3 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded font-medium text-xs flex items-center gap-1.5 shadow-2xs"
                    >
                        <i class="fa-solid fa-plus text-[10px]"></i> New Category
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-3 max-w-[1600px] mx-auto pb-8">
            <!-- Compact Standard KPI Tiles -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-indigo-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Categories</span>
                    <span class="text-base font-extrabold text-indigo-700 font-mono">{{ stats.total_categories }}</span>
                </div>
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-teal-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Cost Items</span>
                    <span class="text-base font-extrabold text-teal-700 font-mono">{{ stats.total_costs }}</span>
                </div>
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-emerald-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Default Active Rules</span>
                    <span class="text-base font-extrabold text-emerald-700 font-mono">{{ stats.default_costs }}</span>
                </div>
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-sky-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Item-Level Costs</span>
                    <span class="text-base font-extrabold text-sky-700 font-mono">{{ stats.item_costs }}</span>
                </div>
                <div class="p-2.5 rounded-lg bg-white border-l-4 border-l-amber-500 border border-slate-200 shadow-xs flex flex-col justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Order-Level Costs</span>
                    <span class="text-base font-extrabold text-amber-700 font-mono">{{ stats.order_costs }}</span>
                </div>
            </div>

            <!-- Tab Switcher & Search Bar -->
            <div class="p-2 bg-white rounded-lg border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-1">
                    <button
                        @click="activeTab = 'costs'"
                        class="px-3 py-1 rounded font-semibold text-xs transition flex items-center gap-1.5"
                        :class="activeTab === 'costs' ? 'bg-teal-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    >
                        <i class="fa-solid fa-dollar-sign"></i> Cost Items ({{ costs.length }})
                    </button>
                    <button
                        @click="activeTab = 'categories'"
                        class="px-3 py-1 rounded font-semibold text-xs transition flex items-center gap-1.5"
                        :class="activeTab === 'categories' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    >
                        <i class="fa-solid fa-tags"></i> Categories ({{ categories.length }})
                    </button>
                </div>

                <div class="relative min-w-[240px]">
                    <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search items or codes..."
                        class="w-full pl-8 pr-3 py-1 text-xs rounded border border-slate-300 focus:ring-1 focus:ring-teal-500"
                    />
                </div>
            </div>

            <!-- TAB 1: PRODUCTION COSTS TABLE -->
            <div v-if="activeTab === 'costs'" class="bg-white rounded-lg border border-slate-200 overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-100/80 border-b border-slate-200 text-slate-600 font-semibold uppercase text-[10px] tracking-wider font-mono">
                                <th class="py-2 px-3">Cost Code</th>
                                <th class="py-2 px-3">Item / Description</th>
                                <th class="py-2 px-3">Category</th>
                                <th class="py-2 px-2 text-center">Cost Type</th>
                                <th class="py-2 px-2 text-center">Behavior</th>
                                <th class="py-2 px-2 text-right">Standard Rate</th>
                                <th class="py-2 px-2 text-center">Status</th>
                                <th v-if="can_manage" class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-sans">
                            <tr
                                v-for="cost in filteredCosts"
                                :key="cost.pk_production_cost_id"
                                class="hover:bg-teal-50/20 transition-colors"
                            >
                                <td class="py-1.5 px-3 font-mono font-bold text-teal-700">
                                    {{ cost.cost_code }}
                                    <span v-if="cost.is_default" class="ml-1 text-[9px] bg-emerald-100 text-emerald-800 px-1 rounded uppercase font-sans font-semibold">Default</span>
                                </td>
                                <td class="py-1.5 px-3">
                                    <div class="font-medium text-slate-900">{{ cost.cost_name }}</div>
                                    <div v-if="cost.notes" class="text-[10px] text-slate-500 italic truncate max-w-[200px]">{{ cost.notes }}</div>
                                </td>
                                <td class="py-1.5 px-3 font-medium text-slate-700">
                                    {{ cost.category_name || 'Uncategorized' }}
                                </td>
                                <td class="py-1.5 px-2 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] uppercase font-semibold font-mono" :class="cost.cost_type === 'item' ? 'bg-blue-50 text-blue-700' : 'bg-purple-50 text-purple-700'">
                                        {{ cost.cost_type }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-2 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold" :class="{
                                        'bg-emerald-50 text-emerald-700': cost.cost_behavior === 'fixed',
                                        'bg-amber-50 text-amber-700': cost.cost_behavior === 'variable',
                                        'bg-indigo-50 text-indigo-700': cost.cost_behavior === 'percentage',
                                    }">
                                        {{ cost.cost_behavior }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-2 text-right font-mono font-bold text-slate-900">
                                    <span v-if="cost.cost_behavior === 'percentage'">{{ cost.unit_cost }}%</span>
                                    <span v-else>${{ Number(cost.unit_cost).toFixed(2) }} / {{ cost.uom }}</span>
                                </td>
                                <td class="py-1.5 px-2 text-center">
                                    <span class="w-2 h-2 inline-block rounded-full" :class="cost.is_active ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                                </td>
                                <td v-if="can_manage" class="py-1.5 px-3 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <button @click="openEditCost(cost)" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-[11px] font-medium">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                        <button @click="confirmDelete('cost', cost.pk_production_cost_id, cost.cost_name)" class="px-2 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded text-[11px] font-medium">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!filteredCosts.length">
                                <td colspan="8" class="py-6 text-center text-slate-400">No production cost items found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 2: CATEGORIES TABLE -->
            <div v-if="activeTab === 'categories'" class="bg-white rounded-lg border border-slate-200 overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-100/80 border-b border-slate-200 text-slate-600 font-semibold uppercase text-[10px] tracking-wider font-mono">
                                <th class="py-2 px-3">Order</th>
                                <th class="py-2 px-3">Category Code</th>
                                <th class="py-2 px-3">Category Name</th>
                                <th class="py-2 px-2 text-center">Cost Scope</th>
                                <th class="py-2 px-2 text-center">Linked Items</th>
                                <th class="py-2 px-2 text-center">Status</th>
                                <th v-if="can_manage" class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-sans">
                            <tr
                                v-for="cat in filteredCategories"
                                :key="cat.pk_category_id"
                                class="hover:bg-indigo-50/20 transition-colors"
                            >
                                <td class="py-1.5 px-3 font-mono text-slate-400">{{ cat.display_order }}</td>
                                <td class="py-1.5 px-3 font-mono font-bold text-indigo-700">{{ cat.category_code }}</td>
                                <td class="py-1.5 px-3 font-medium text-slate-900">{{ cat.category_name }}</td>
                                <td class="py-1.5 px-2 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] uppercase font-semibold font-mono" :class="cat.cost_type === 'item' ? 'bg-blue-50 text-blue-700' : 'bg-purple-50 text-purple-700'">
                                        {{ cat.cost_type }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-2 text-center font-mono font-bold text-slate-700">{{ cat.cost_items_count || 0 }}</td>
                                <td class="py-1.5 px-2 text-center">
                                    <span class="w-2 h-2 inline-block rounded-full" :class="cat.is_active ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                                </td>
                                <td v-if="can_manage" class="py-1.5 px-3 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <button @click="openEditCategory(cat)" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-[11px] font-medium">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                        <button @click="confirmDelete('category', cat.pk_category_id, cat.category_name)" class="px-2 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded text-[11px] font-medium">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!filteredCategories.length">
                                <td colspan="7" class="py-6 text-center text-slate-400">No categories found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add/Edit Category Modal -->
        <Modal :show="showCategoryModal" @close="showCategoryModal = false" maxWidth="md">
            <div class="p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-tags text-indigo-600"></i>
                        {{ categoryForm.pk_category_id ? 'Edit Category' : 'New Cost Category' }}
                    </h3>
                    <button @click="showCategoryModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="space-y-2 text-xs">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Category Code</label>
                        <TextInput v-model="categoryForm.category_code" placeholder="e.g. MATERIAL, TRANSPORT" class="w-full text-xs font-mono uppercase" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Category Name</label>
                        <TextInput v-model="categoryForm.category_name" placeholder="e.g. Material Costs" class="w-full text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Cost Type</label>
                            <select v-model="categoryForm.cost_type" class="w-full rounded border border-slate-300 text-xs py-1.5">
                                <option value="item">Item Level</option>
                                <option value="order">Order Level</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Display Order</label>
                            <TextInput v-model="categoryForm.display_order" type="number" class="w-full text-xs" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Description</label>
                        <textarea v-model="categoryForm.description" rows="2" class="w-full rounded border border-slate-300 p-2 text-xs"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showCategoryModal = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <PrimaryButton @click="submitCategory" :disabled="isProcessing">Save Category</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- Add/Edit Cost Item Modal -->
        <Modal :show="showCostModal" @close="showCostModal = false" maxWidth="md">
            <div class="p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                        <i class="fa-solid fa-dollar-sign text-teal-600"></i>
                        {{ costForm.pk_production_cost_id ? 'Edit Cost Item' : 'New Cost Item' }}
                    </h3>
                    <button @click="showCostModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="space-y-2 text-xs">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Cost Category</label>
                        <select v-model="costForm.fk_cost_category_id" class="w-full rounded border border-slate-300 text-xs py-1.5">
                            <option v-for="c in categories" :key="c.pk_category_id" :value="c.pk_category_id">{{ c.category_name }} ({{ c.category_code }})</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Cost Code</label>
                            <TextInput v-model="costForm.cost_code" placeholder="e.g. FAB_STANDARD" class="w-full text-xs font-mono uppercase" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Cost Name</label>
                            <TextInput v-model="costForm.cost_name" placeholder="e.g. Standard Fabrication" class="w-full text-xs" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Cost Type</label>
                            <select v-model="costForm.cost_type" class="w-full rounded border border-slate-300 text-xs py-1.5">
                                <option value="item">Item Level</option>
                                <option value="order">Order Level</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Behavior</label>
                            <select v-model="costForm.cost_behavior" class="w-full rounded border border-slate-300 text-xs py-1.5">
                                <option value="fixed">Fixed</option>
                                <option value="variable">Variable</option>
                                <option value="percentage">Percentage</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Unit Cost / Rate</label>
                            <TextInput v-model="costForm.unit_cost" type="number" step="0.0001" class="w-full text-xs font-mono" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">UOM (Unit of Measure)</label>
                            <TextInput v-model="costForm.uom" placeholder="each, sq_in, order" class="w-full text-xs font-mono" />
                        </div>
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <label class="flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                            <input v-model="costForm.is_default" type="checkbox" class="rounded border-slate-300 text-teal-600" />
                            <span>Default Active Calculation Rule</span>
                        </label>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-0.5">Notes / Guidance</label>
                        <textarea v-model="costForm.notes" rows="2" class="w-full rounded border border-slate-300 p-2 text-xs"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showCostModal = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <PrimaryButton @click="submitCost" :disabled="isProcessing">Save Cost Item</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- Delete Confirmation Modal -->
        <Modal :show="showDeleteConfirm" @close="showDeleteConfirm = false" maxWidth="sm">
            <div class="p-4 space-y-3">
                <div class="flex items-center gap-2 text-rose-600 font-bold text-sm">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>Confirm Eradication</span>
                </div>
                <p class="text-xs text-slate-600">
                    Are you sure you want to permanently delete <strong class="text-slate-900">{{ deleteTarget.name }}</strong>?
                </p>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <SecondaryButton @click="showDeleteConfirm = false" :disabled="isProcessing">Cancel</SecondaryButton>
                    <button
                        @click="executeDelete"
                        :disabled="isProcessing"
                        class="px-3 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded font-medium text-xs shadow-xs"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
