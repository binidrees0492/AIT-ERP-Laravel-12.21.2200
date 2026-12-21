<script setup>
import { ref, onMounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    stats: Object,
    categories: Array,
    production_costs: Array,
    materials: Object,
    filters: Object,
});

const toast = useToast();
const activeTab = ref(props.filters?.tab || 'materials');

// Modals
const showCategoryRuleModal = ref(false);
const editingCategoryRule = ref(null);
const categoryRuleForm = ref({ fk_category_id: '', match_type: 'key', match_pattern: '', priority: 10, is_active: 1, description: '' });

const showCostRuleModal = ref(false);
const editingCostRule = ref(null);
const costRuleForm = ref({ fk_production_cost_id: '', match_type: 'regex', match_pattern: '', match_field: 'attribute_name', priority: 10, is_active: 1, description: '' });

const showLookupRuleModal = ref(false);
const editingLookupRule = ref(null);
const lookupRuleForm = ref({ target_pattern: '', source_pattern: '', source_type: 'material', fallback_value: 0, priority: 0, is_active: 1, description: '' });

const showFilterRuleModal = ref(false);
const editingFilterRule = ref(null);
const filterRuleForm = ref({ filter_pattern: '', filter_type: 'exclude', filter_on: 'value', is_active: 1, description: '' });

const showCategoryModal = ref(false);
const editingCategory = ref(null);
const categoryForm = ref({ category_code: '', category_name: '', category_description: '', display_order: 0, is_active: 1 });

const showDeleteConfirm = ref(false);
const deleteAction = ref(null);

// Rule lists loaded on demand
const categoryRules = ref([]);
const costRules = ref([]);
const lookupRules = ref([]);
const filterRules = ref([]);
const isRulesLoading = ref(false);

// Search & filter
const searchQuery = ref(props.filters?.search || '');
const categoryFilter = ref(props.filters?.category_id || '');

function switchTab(tab) {
    activeTab.value = tab;
    if (tab === 'category_rules' && categoryRules.value.length === 0) loadCategoryRules();
    if (tab === 'cost_rules' && costRules.value.length === 0) loadCostRules();
    if (tab === 'lookup_filter' && lookupRules.value.length === 0) loadLookupAndFilterRules();
}

onMounted(() => {
    if (activeTab.value !== 'materials') switchTab(activeTab.value);
});

// Category Rules
async function loadCategoryRules() {
    isRulesLoading.value = true;
    try {
        const res = await axios.get(route('api.catalog_rules.category_rules'), { params: { search: searchQuery.value } });
        if (res.data?.success) categoryRules.value = res.data.rules || [];
    } catch (e) {
        toast.error('Failed to load category rules.');
    } finally {
        isRulesLoading.value = false;
    }
}

function openAddCategoryRule() {
    editingCategoryRule.value = null;
    categoryRuleForm.value = { fk_category_id: props.categories[0]?.pk_category_id || '', match_type: 'key', match_pattern: '', priority: 10, is_active: 1, description: '' };
    showCategoryRuleModal.value = true;
}

function editCategoryRule(rule) {
    editingCategoryRule.value = rule;
    categoryRuleForm.value = { ...rule, is_active: Number(rule.is_active) ? 1 : 0, id: rule.pk_category_rule_id };
    showCategoryRuleModal.value = true;
}

async function saveCategoryRule() {
    if (!categoryRuleForm.value.match_pattern || !categoryRuleForm.value.fk_category_id) {
        toast.error('Please specify pattern and category.');
        return;
    }
    try {
        await axios.post(route('api.catalog_rules.category_rules.save'), categoryRuleForm.value);
        toast.success('Category rule saved.');
        showCategoryRuleModal.value = false;
        loadCategoryRules();
    } catch (e) {
        toast.error('Error saving rule.');
    }
}

function promptDeleteCategoryRule(rule) {
    deleteAction.value = async () => {
        await axios.delete(route('api.catalog_rules.category_rules.delete', rule.pk_category_rule_id));
        toast.success('Rule removed.');
        loadCategoryRules();
    };
    showDeleteConfirm.value = true;
}

// Cost Mapping Rules
async function loadCostRules() {
    isRulesLoading.value = true;
    try {
        const res = await axios.get(route('api.catalog_rules.cost_rules'), { params: { search: searchQuery.value } });
        if (res.data?.success) costRules.value = res.data.rules || [];
    } catch (e) {
        toast.error('Failed to load cost mapping rules.');
    } finally {
        isRulesLoading.value = false;
    }
}

function openAddCostRule() {
    editingCostRule.value = null;
    costRuleForm.value = { fk_production_cost_id: props.production_costs[0]?.pk_production_cost_id || '', match_type: 'regex', match_pattern: '', match_field: 'attribute_name', priority: 10, is_active: 1, description: '' };
    showCostRuleModal.value = true;
}

function editCostRule(rule) {
    editingCostRule.value = rule;
    costRuleForm.value = { ...rule, is_active: Number(rule.is_active) ? 1 : 0, id: rule.pk_rule_id };
    showCostRuleModal.value = true;
}

async function saveCostRule() {
    if (!costRuleForm.value.match_pattern || !costRuleForm.value.fk_production_cost_id) {
        toast.error('Please specify pattern and cost type.');
        return;
    }
    try {
        await axios.post(route('api.catalog_rules.cost_rules.save'), costRuleForm.value);
        toast.success('Cost mapping rule saved.');
        showCostRuleModal.value = false;
        loadCostRules();
    } catch (e) {
        toast.error('Error saving cost rule.');
    }
}

function promptDeleteCostRule(rule) {
    deleteAction.value = async () => {
        await axios.delete(route('api.catalog_rules.cost_rules.delete', rule.pk_rule_id));
        toast.success('Cost rule removed.');
        loadCostRules();
    };
    showDeleteConfirm.value = true;
}

// Lookup & Filter Rules
async function loadLookupAndFilterRules() {
    isRulesLoading.value = true;
    try {
        const [lRes, fRes] = await Promise.all([
            axios.get(route('api.catalog_rules.lookup_rules')),
            axios.get(route('api.catalog_rules.filter_rules')),
        ]);
        if (lRes.data?.success) lookupRules.value = lRes.data.rules || [];
        if (fRes.data?.success) filterRules.value = fRes.data.rules || [];
    } catch (e) {
        toast.error('Failed to load rules.');
    } finally {
        isRulesLoading.value = false;
    }
}

function openAddLookupRule() {
    editingLookupRule.value = null;
    lookupRuleForm.value = { target_pattern: '', source_pattern: '', source_type: 'material', fallback_value: 0, priority: 0, is_active: 1, description: '' };
    showLookupRuleModal.value = true;
}

function editLookupRule(rule) {
    editingLookupRule.value = rule;
    lookupRuleForm.value = { ...rule, is_active: Number(rule.is_active) ? 1 : 0, id: rule.pk_quantity_lookup_rule_id };
    showLookupRuleModal.value = true;
}

async function saveLookupRule() {
    if (!lookupRuleForm.value.target_pattern || !lookupRuleForm.value.source_pattern) {
        toast.error('Please specify both target and source patterns.');
        return;
    }
    try {
        await axios.post(route('api.catalog_rules.lookup_rules.save'), lookupRuleForm.value);
        toast.success('Quantity lookup rule saved.');
        showLookupRuleModal.value = false;
        loadLookupAndFilterRules();
    } catch (e) {
        toast.error('Error saving lookup rule.');
    }
}

function promptDeleteLookupRule(rule) {
    deleteAction.value = async () => {
        await axios.delete(route('api.catalog_rules.lookup_rules.delete', rule.pk_quantity_lookup_rule_id));
        toast.success('Lookup rule removed.');
        loadLookupAndFilterRules();
    };
    showDeleteConfirm.value = true;
}

function openAddFilterRule() {
    editingFilterRule.value = null;
    filterRuleForm.value = { filter_pattern: '', filter_type: 'exclude', filter_on: 'value', is_active: 1, description: '' };
    showFilterRuleModal.value = true;
}

function editFilterRule(rule) {
    editingFilterRule.value = rule;
    filterRuleForm.value = { ...rule, is_active: Number(rule.is_active) ? 1 : 0, id: rule.pk_filter_rule_id };
    showFilterRuleModal.value = true;
}

async function saveFilterRule() {
    if (!filterRuleForm.value.filter_pattern) {
        toast.error('Please specify a filter pattern.');
        return;
    }
    try {
        await axios.post(route('api.catalog_rules.filter_rules.save'), filterRuleForm.value);
        toast.success('Filter rule saved.');
        showFilterRuleModal.value = false;
        loadLookupAndFilterRules();
    } catch (e) {
        toast.error('Error saving filter rule.');
    }
}

function promptDeleteFilterRule(rule) {
    deleteAction.value = async () => {
        await axios.delete(route('api.catalog_rules.filter_rules.delete', rule.pk_filter_rule_id));
        toast.success('Filter rule removed.');
        loadLookupAndFilterRules();
    };
    showDeleteConfirm.value = true;
}

// Categories Master CRUD
function openAddCategory() {
    editingCategory.value = null;
    categoryForm.value = { category_code: '', category_name: '', category_description: '', display_order: (props.categories?.length || 0) + 1, is_active: 1 };
    showCategoryModal.value = true;
}

function editCategory(cat) {
    editingCategory.value = cat;
    categoryForm.value = { ...cat, is_active: Number(cat.is_active) ? 1 : 0, id: cat.pk_category_id };
    showCategoryModal.value = true;
}

async function saveCategory() {
    if (!categoryForm.value.category_code || !categoryForm.value.category_name) {
        toast.error('Please specify category code and name.');
        return;
    }
    try {
        await axios.post(route('api.catalog_rules.categories.save'), categoryForm.value);
        toast.success('Category saved.');
        showCategoryModal.value = false;
        router.reload({ only: ['categories', 'stats'], preserveState: true, preserveScroll: true });
    } catch (e) {
        toast.error('Error saving category.');
    }
}

function promptDeleteCategory(cat) {
    deleteAction.value = async () => {
        await axios.delete(route('api.catalog_rules.categories.delete', cat.pk_category_id));
        toast.success('Category removed.');
        router.reload({ only: ['categories', 'stats'], preserveState: true, preserveScroll: true });
    };
    showDeleteConfirm.value = true;
}

function executeDelete() {
    if (deleteAction.value) {
        deleteAction.value();
        deleteAction.value = null;
    }
    showDeleteConfirm.value = false;
}

function applyMaterialFilter() {
    router.get(route('catalog_rules.index'), {
        search: searchQuery.value,
        category_id: categoryFilter.value,
        tab: 'materials',
    }, { preserveState: true, replace: true });
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Catalog & Rules Manager" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            
            <!-- Compact Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-tr from-indigo-700 via-indigo-600 to-violet-600 text-white flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-sliders"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">Catalog &amp; Rules Manager</h1>
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-indigo-50 text-indigo-700 border border-indigo-200">
                                Master Rules
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 font-medium mt-0.5">
                            Materials library, classification rules &amp; production cost mapping engine
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Link :href="route('materials.index')" class="px-3 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-calculator text-indigo-600 text-[11px]"></i>
                        <span>Cost Validation</span>
                    </Link>
                    <Link :href="route('items_catalog.index')" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-boxes-stacked text-[11px]"></i>
                        <span>Items Catalog</span>
                    </Link>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles (Clickable to switch tabs) -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
                <div @click="switchTab('materials')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-teal-600 shadow-xs flex flex-col justify-between hover:bg-teal-50/20 transition cursor-pointer group', activeTab === 'materials' ? 'border-teal-500 ring-2 ring-teal-500/20 bg-teal-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Materials Library</span>
                        <div class="w-6 h-6 rounded bg-teal-50 text-teal-600 flex items-center justify-center text-xs"><i class="fa-solid fa-box-open"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ stats?.total_materials || 0 }}</span>
                        <span class="text-[10px] text-teal-600 font-medium">{{ stats?.active_materials || 0 }} Active</span>
                    </div>
                </div>

                <div @click="switchTab('category_rules')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-blue-600 shadow-xs flex flex-col justify-between hover:bg-blue-50/20 transition cursor-pointer group', activeTab === 'category_rules' ? 'border-blue-500 ring-2 ring-blue-500/20 bg-blue-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Category Rules</span>
                        <div class="w-6 h-6 rounded bg-blue-50 text-blue-600 flex items-center justify-center text-xs"><i class="fa-solid fa-tags"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ stats?.total_cat_rules || 0 }}</span>
                        <span class="text-[10px] text-blue-600 font-medium">Patterns</span>
                    </div>
                </div>

                <div @click="switchTab('cost_rules')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:bg-indigo-50/20 transition cursor-pointer group', activeTab === 'cost_rules' ? 'border-indigo-500 ring-2 ring-indigo-500/20 bg-indigo-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Cost Rules</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-coins"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ stats?.total_cost_rules || 0 }}</span>
                        <span class="text-[10px] text-indigo-600 font-medium">Formulas</span>
                    </div>
                </div>

                <div @click="switchTab('lookup_filter')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-amber-500 shadow-xs flex flex-col justify-between hover:bg-amber-50/20 transition cursor-pointer group', activeTab === 'lookup_filter' ? 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Quantity Lookups</span>
                        <div class="w-6 h-6 rounded bg-amber-50 text-amber-600 flex items-center justify-center text-xs"><i class="fa-solid fa-magnifying-glass-chart"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ stats?.total_lookup_rules || 0 }}</span>
                        <span class="text-[10px] text-amber-600 font-medium">Dimensions</span>
                    </div>
                </div>

                <div @click="switchTab('categories')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-purple-600 shadow-xs flex flex-col justify-between hover:bg-purple-50/20 transition cursor-pointer group', activeTab === 'categories' ? 'border-purple-500 ring-2 ring-purple-500/20 bg-purple-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Categories</span>
                        <div class="w-6 h-6 rounded bg-purple-50 text-purple-600 flex items-center justify-center text-xs"><i class="fa-solid fa-folder-tree"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ stats?.total_categories || 0 }}</span>
                        <span class="text-[10px] text-purple-600 font-medium">Master</span>
                    </div>
                </div>
            </div>

            <!-- Compact Tab Buttons Strip -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 border-b border-slate-200">
                <button type="button" @click="switchTab('materials')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 whitespace-nowrap', activeTab === 'materials' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-600 border border-slate-200']">
                    <i class="fa-solid fa-box-open text-[11px]"></i>
                    <span>Materials Library</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[9.5px] bg-white/20">{{ materials?.total || 0 }}</span>
                </button>

                <button type="button" @click="switchTab('category_rules')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 whitespace-nowrap', activeTab === 'category_rules' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-600 border border-slate-200']">
                    <i class="fa-solid fa-tags text-[11px]"></i>
                    <span>Category Rules</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[9.5px] bg-slate-200 text-slate-700">{{ stats?.total_cat_rules || 0 }}</span>
                </button>

                <button type="button" @click="switchTab('cost_rules')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 whitespace-nowrap', activeTab === 'cost_rules' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-600 border border-slate-200']">
                    <i class="fa-solid fa-coins text-[11px]"></i>
                    <span>Cost Mapping Rules</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[9.5px] bg-slate-200 text-slate-700">{{ stats?.total_cost_rules || 0 }}</span>
                </button>

                <button type="button" @click="switchTab('lookup_filter')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 whitespace-nowrap', activeTab === 'lookup_filter' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-600 border border-slate-200']">
                    <i class="fa-solid fa-filter text-[11px]"></i>
                    <span>Quantity &amp; Filter Rules</span>
                </button>

                <button type="button" @click="switchTab('categories')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 whitespace-nowrap', activeTab === 'categories' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-white hover:bg-slate-100 text-slate-600 border border-slate-200']">
                    <i class="fa-solid fa-folder-tree text-[11px]"></i>
                    <span>Categories Master</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[9.5px] bg-slate-200 text-slate-700">{{ categories?.length || 0 }}</span>
                </button>
            </div>

            <!-- TAB 1: MATERIALS LIBRARY -->
            <div v-if="activeTab === 'materials'" class="space-y-4">
                <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 flex-1 w-full">
                        <div class="relative flex-1">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="text" v-model="searchQuery" placeholder="Search by SKU, label, description, vendor..."
                                   @keydown.enter="applyMaterialFilter"
                                   class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition" />
                        </div>
                        <select v-model="categoryFilter" @change="applyMaterialFilter" class="py-2 px-3 text-xs font-semibold rounded-xl border border-slate-300 bg-white">
                            <option value="">All Categories</option>
                            <option v-for="c in categories" :key="c.pk_category_id" :value="c.pk_category_id">{{ c.category_name }}</option>
                        </select>
                        <button type="button" @click="applyMaterialFilter" class="px-3.5 py-2 bg-indigo-600 text-white rounded-xl text-xs font-bold shadow-xs">
                            Filter
                        </button>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600 font-mono">
                                    <th class="py-2 px-3">SKU / Code</th>
                                    <th class="py-2 px-3">Material Label &amp; Description</th>
                                    <th class="py-2 px-3">Category</th>
                                    <th class="py-2 px-3">Type</th>
                                    <th class="py-2 px-3">UOM</th>
                                    <th class="py-2 px-3 text-right">Unit Cost</th>
                                    <th class="py-2 px-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700 font-mono">
                                <tr v-if="!materials?.data?.length">
                                    <td colspan="7" class="text-center py-8 text-slate-400">No materials found</td>
                                </tr>
                                <tr v-for="m in materials?.data" :key="m.pk_catalog_item_id" class="hover:bg-slate-50/80 transition">
                                    <td class="py-1.5 px-3">
                                        <span class="font-mono text-[10.5px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-1.5 py-0.2 rounded">
                                            {{ m.sku }}
                                        </span>
                                    </td>
                                    <td class="py-1.5 px-3">
                                        <div class="font-bold text-slate-900 text-xs">{{ m.material_label || m.item_name }}</div>
                                        <div class="text-[10px] text-slate-400 truncate max-w-md">{{ m.material_description || m.full_description }}</div>
                                    </td>
                                    <td class="py-1.5 px-3">
                                        <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ m.category_name || 'General' }}
                                        </span>
                                    </td>
                                    <td class="py-1.5 px-3 text-slate-600 font-semibold text-xs">{{ m.item_type || 'Raw Material' }}</td>
                                    <td class="py-1.5 px-3 text-slate-500 font-mono text-[10.5px]">{{ m.uom || 'ea' }}</td>
                                    <td class="py-1.5 px-3 text-right font-bold text-slate-900 tabular-nums text-xs">
                                        ${{ Number(m.unit_cost || 0).toFixed(2) }}
                                    </td>
                                    <td class="py-1.5 px-3 text-center">
                                        <span :class="['px-1.5 py-0.2 rounded-full text-[9.5px] font-bold uppercase', m.is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200']">
                                            {{ m.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: CATEGORY RULES -->
            <div v-if="activeTab === 'category_rules'" class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] text-slate-500 font-medium">Automatic classification rules mapping item noun phrases to standard categories.</p>
                    <button type="button" @click="openAddCategoryRule" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-bold shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-plus text-[11px]"></i>
                        <span>Add Category Rule</span>
                    </button>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600 font-mono">
                                <th class="py-2 px-3">Priority</th>
                                <th class="py-2 px-3">Matching Pattern</th>
                                <th class="py-2 px-3">Match Type</th>
                                <th class="py-2 px-3">Target Category</th>
                                <th class="py-2 px-3">Description</th>
                                <th class="py-2 px-3 text-center">Status</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700 font-mono">
                            <tr v-if="!categoryRules.length">
                                <td colspan="7" class="text-center py-8 text-slate-400">Loading category rules...</td>
                            </tr>
                            <tr v-for="r in categoryRules" :key="r.pk_category_rule_id" class="hover:bg-slate-50/80 transition">
                                <td class="py-1.5 px-3 font-mono font-bold text-slate-500 text-xs">{{ r.priority }}</td>
                                <td class="py-1.5 px-3">
                                    <span class="font-mono text-[10.5px] font-bold text-blue-700 bg-blue-50 border border-blue-200 px-1.5 py-0.2 rounded">
                                        {{ r.match_pattern }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-slate-600 font-semibold text-xs">{{ r.match_type }}</td>
                                <td class="py-1.5 px-3">
                                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-slate-100 text-slate-800 border border-slate-200">
                                        {{ r.category_name }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-slate-500 text-xs">{{ r.description || '—' }}</td>
                                <td class="py-1.5 px-3 text-center">
                                    <span :class="['px-1.5 py-0.2 rounded-full text-[9.5px] font-bold uppercase', r.is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200']">
                                        {{ r.is_active ? 'Active' : 'Disabled' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right space-x-1">
                                    <button type="button" @click="editCategoryRule(r)" class="p-1 text-slate-500 hover:text-indigo-600 transition"><i class="fa-solid fa-pen-to-square text-xs"></i></button>
                                    <button type="button" @click="promptDeleteCategoryRule(r)" class="p-1 text-slate-500 hover:text-rose-600 transition"><i class="fa-solid fa-trash-can text-xs"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 3: COST MAPPING RULES -->
            <div v-if="activeTab === 'cost_rules'" class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] text-slate-500 font-medium">Rules connecting line item specifications with production cost categories.</p>
                    <button type="button" @click="openAddCostRule" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-bold shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-plus text-[11px]"></i>
                        <span>Add Cost Rule</span>
                    </button>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600 font-mono">
                                <th class="py-2 px-3">Priority</th>
                                <th class="py-2 px-3">Target Cost Head</th>
                                <th class="py-2 px-3">Field</th>
                                <th class="py-2 px-3">Regex / Pattern</th>
                                <th class="py-2 px-3">Description</th>
                                <th class="py-2 px-3 text-center">Status</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700 font-mono">
                            <tr v-if="!costRules.length">
                                <td colspan="7" class="text-center py-8 text-slate-400">Loading cost mapping rules...</td>
                            </tr>
                            <tr v-for="r in costRules" :key="r.pk_rule_id" class="hover:bg-slate-50/80 transition">
                                <td class="py-1.5 px-3 font-mono font-bold text-slate-500 text-xs">{{ r.priority }}</td>
                                <td class="py-1.5 px-3">
                                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">
                                        {{ r.cost_name }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 font-mono text-[10.5px] text-slate-600">{{ r.match_field }}</td>
                                <td class="py-1.5 px-3">
                                    <span class="font-mono text-[10.5px] font-bold text-slate-800 bg-slate-100 border border-slate-300 px-1.5 py-0.2 rounded">
                                        {{ r.match_pattern }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-slate-500 text-xs">{{ r.description || '—' }}</td>
                                <td class="py-1.5 px-3 text-center">
                                    <span :class="['px-1.5 py-0.2 rounded-full text-[9.5px] font-bold uppercase', r.is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200']">
                                        {{ r.is_active ? 'Active' : 'Disabled' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right space-x-1">
                                    <button type="button" @click="editCostRule(r)" class="p-1 text-slate-500 hover:text-indigo-600 transition"><i class="fa-solid fa-pen-to-square text-xs"></i></button>
                                    <button type="button" @click="promptDeleteCostRule(r)" class="p-1 text-slate-500 hover:text-rose-600 transition"><i class="fa-solid fa-trash-can text-xs"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 4: QUANTITY & FILTER RULES -->
            <div v-if="activeTab === 'lookup_filter'" class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <!-- Lookups Panel -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-xs uppercase tracking-wider text-slate-700 font-mono">Quantity Lookup Rules</span>
                            <span class="text-[11px] text-slate-400 font-mono">({{ lookupRules.length }})</span>
                        </div>
                        <button type="button" @click="openAddLookupRule" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-[11px] font-bold flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-plus text-[9px]"></i>
                            <span>Add Lookup</span>
                        </button>
                    </div>
                    <div v-if="!lookupRules.length" class="p-6 text-center text-xs text-slate-400">No quantity lookup rules defined.</div>
                    <div v-else class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                        <div v-for="l in lookupRules" :key="l.pk_quantity_lookup_rule_id" class="px-3 py-2 text-xs flex items-center justify-between gap-2 font-mono hover:bg-slate-50">
                            <div class="min-w-0">
                                <div class="flex items-center flex-wrap gap-1.5">
                                    <span class="font-bold text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">{{ l.target_pattern }}</span>
                                    <span class="text-slate-400">➔</span>
                                    <span class="text-slate-700">{{ l.source_pattern }}</span>
                                </div>
                                <div class="text-[10px] text-slate-400 mt-0.5">
                                    Type: {{ l.source_type || 'material' }} &bull; Fallback: {{ l.fallback_value }} &bull; Priority: {{ l.priority }}
                                    <span v-if="!Number(l.is_active)" class="ml-1 text-rose-600 font-bold">(Disabled)</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button" @click="editLookupRule(l)" class="p-1 text-slate-500 hover:text-indigo-600 transition cursor-pointer" title="Edit rule"><i class="fa-solid fa-pen-to-square text-xs"></i></button>
                                <button type="button" @click="promptDeleteLookupRule(l)" class="p-1 text-slate-500 hover:text-rose-600 transition cursor-pointer" title="Delete rule"><i class="fa-solid fa-trash-can text-xs"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Exclusion Filters Panel -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-xs uppercase tracking-wider text-slate-700 font-mono">Exclusion Filter Rules</span>
                            <span class="text-[11px] text-slate-400 font-mono">({{ filterRules.length }})</span>
                        </div>
                        <button type="button" @click="openAddFilterRule" class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-[11px] font-bold flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-plus text-[9px]"></i>
                            <span>Add Filter</span>
                        </button>
                    </div>
                    <div v-if="!filterRules.length" class="p-6 text-center text-xs text-slate-400">No exclusion filter rules defined.</div>
                    <div v-else class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                        <div v-for="f in filterRules" :key="f.pk_filter_rule_id" class="px-3 py-2 text-xs flex items-center justify-between gap-2 font-mono hover:bg-slate-50">
                            <div class="min-w-0">
                                <div class="flex items-center flex-wrap gap-1.5">
                                    <span class="font-bold text-rose-700 bg-rose-50 px-1.5 py-0.2 rounded border border-rose-200">{{ f.filter_pattern }}</span>
                                    <span class="text-[10px] text-slate-500">({{ f.filter_on }})</span>
                                    <span class="text-[9.5px] font-bold uppercase px-1.5 py-0.2 rounded bg-slate-100 text-slate-600">{{ f.filter_type }}</span>
                                    <span v-if="!Number(f.is_active)" class="text-[9.5px] font-bold text-rose-600">(Disabled)</span>
                                </div>
                                <div v-if="f.description" class="text-[10px] text-slate-400 mt-0.5 truncate">{{ f.description }}</div>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button" @click="editFilterRule(f)" class="p-1 text-slate-500 hover:text-indigo-600 transition cursor-pointer" title="Edit rule"><i class="fa-solid fa-pen-to-square text-xs"></i></button>
                                <button type="button" @click="promptDeleteFilterRule(f)" class="p-1 text-slate-500 hover:text-rose-600 transition cursor-pointer" title="Delete rule"><i class="fa-solid fa-trash-can text-xs"></i></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 5: CATEGORIES MASTER -->
            <div v-if="activeTab === 'categories'" class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] text-slate-500 font-medium">Master categories used by category mapping rules (e.g. <code class="font-mono text-indigo-700">qty_based_material</code>, <code class="font-mono text-indigo-700">instructions</code>, <code class="font-mono text-indigo-700">dimensions</code>).</p>
                    <button type="button" @click="openAddCategory" class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white rounded-lg text-xs font-bold shadow-2xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plus text-[11px]"></i>
                        <span>Add Category</span>
                    </button>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600 font-mono">
                                <th class="py-2 px-3">Order</th>
                                <th class="py-2 px-3">Category Code</th>
                                <th class="py-2 px-3">Category Name</th>
                                <th class="py-2 px-3">Description</th>
                                <th class="py-2 px-3 text-center">Status</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700 font-mono">
                            <tr v-for="c in categories" :key="c.pk_category_id" class="hover:bg-slate-50/80 transition">
                                <td class="py-1.5 px-3 font-mono font-bold text-slate-500 text-xs">{{ c.display_order }}</td>
                                <td class="py-1.5 px-3">
                                    <span class="font-mono font-bold text-purple-700 bg-purple-50 border border-purple-200 px-1.5 py-0.2 rounded text-xs">
                                        {{ c.category_code }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 font-bold text-slate-900 text-xs">{{ c.category_name }}</td>
                                <td class="py-1.5 px-3 text-slate-500 text-xs">{{ c.category_description || '—' }}</td>
                                <td class="py-1.5 px-3 text-center">
                                    <span :class="['px-1.5 py-0.2 rounded-full text-[9.5px] font-bold uppercase', c.is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200']">
                                        {{ c.is_active ? 'Active' : 'Disabled' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right space-x-1">
                                    <button type="button" @click="editCategory(c)" class="p-1 text-slate-500 hover:text-indigo-600 transition cursor-pointer"><i class="fa-solid fa-pen-to-square text-xs"></i></button>
                                    <button type="button" @click="promptDeleteCategory(c)" class="p-1 text-slate-500 hover:text-rose-600 transition cursor-pointer"><i class="fa-solid fa-trash-can text-xs"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Add/Edit Category Rule Modal -->
        <div v-if="showCategoryRuleModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ editingCategoryRule ? 'Edit Category Rule' : 'Add Category Rule' }}</h3>
                    <button type="button" @click="showCategoryRuleModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="p-5 space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Target Category</label>
                        <select v-model="categoryRuleForm.fk_category_id" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2">
                            <option v-for="c in categories" :key="c.pk_category_id" :value="c.pk_category_id">{{ c.category_name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Matching Pattern</label>
                        <input type="text" v-model="categoryRuleForm.match_pattern" placeholder="e.g. tarpaulin|canvas" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Match Type</label>
                            <select v-model="categoryRuleForm.match_type" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="key">Attribute Key (Name)</option>
                                <option value="value">Attribute Value</option>
                                <option value="both">Key or Value (Separate)</option>
                                <option value="any">Key, Value, or Combined</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Priority (Lower runs first)</label>
                            <input type="number" v-model="categoryRuleForm.priority" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" :checked="Boolean(Number(categoryRuleForm.is_active))" @change="categoryRuleForm.is_active = $event.target.checked ? 1 : 0" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                        <span>Active Rule</span>
                    </label>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Description</label>
                        <textarea v-model="categoryRuleForm.description" rows="2" class="w-full text-xs font-medium rounded-xl border border-slate-300 p-2" placeholder="Optional rationale"></textarea>
                    </div>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showCategoryRuleModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveCategoryRule" class="px-4 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl">Save Rule</button>
                </div>
            </div>
        </div>

        <!-- Add/Edit Cost Rule Modal -->
        <div v-if="showCostRuleModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ editingCostRule ? 'Edit Cost Rule' : 'Add Cost Mapping Rule' }}</h3>
                    <button type="button" @click="showCostRuleModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="p-5 space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Target Production Cost Head</label>
                        <select v-model="costRuleForm.fk_production_cost_id" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2">
                            <option v-for="c in production_costs" :key="c.pk_production_cost_id" :value="c.pk_production_cost_id">{{ c.cost_name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Matching Field</label>
                        <input type="text" v-model="costRuleForm.match_field" placeholder="e.g. attribute_name, item_name" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Regex Pattern</label>
                        <input type="text" v-model="costRuleForm.match_pattern" placeholder="e.g. /weld|heat/i" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Priority</label>
                        <input type="number" v-model="costRuleForm.priority" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Description</label>
                        <textarea v-model="costRuleForm.description" rows="2" class="w-full text-xs font-medium rounded-xl border border-slate-300 p-2" placeholder="Optional rationale"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" :checked="Boolean(Number(costRuleForm.is_active))" @change="costRuleForm.is_active = $event.target.checked ? 1 : 0" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                        <span>Active Rule</span>
                    </label>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showCostRuleModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveCostRule" class="px-4 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl">Save Rule</button>
                </div>
            </div>
        </div>

        <!-- Add/Edit Quantity Lookup Rule Modal -->
        <div v-if="showLookupRuleModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ editingLookupRule ? 'Edit Quantity Lookup Rule' : 'Add Quantity Lookup Rule' }}</h3>
                    <button type="button" @click="showLookupRuleModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="p-5 space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Target Pattern (Regex)</label>
                        <input type="text" v-model="lookupRuleForm.target_pattern" placeholder="e.g. ^Inflatable.Air.Bags|Inflatable Air Bags:" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Source Pattern (Regex)</label>
                        <input type="text" v-model="lookupRuleForm.source_pattern" placeholder="e.g. ^Bag Count|Bag Count:" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Source Type</label>
                            <select v-model="lookupRuleForm.source_type" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="material">Material</option>
                                <option value="dimension">Dimension</option>
                                <option value="attribute">Attribute</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Fallback</label>
                            <input type="number" step="0.01" v-model="lookupRuleForm.fallback_value" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Priority</label>
                            <input type="number" v-model="lookupRuleForm.priority" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Description</label>
                        <textarea v-model="lookupRuleForm.description" rows="2" class="w-full text-xs font-medium rounded-xl border border-slate-300 p-2" placeholder="Optional notes"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" :checked="Boolean(Number(lookupRuleForm.is_active))" @change="lookupRuleForm.is_active = $event.target.checked ? 1 : 0" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                        <span>Active Rule</span>
                    </label>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showLookupRuleModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveLookupRule" class="px-4 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl">Save Rule</button>
                </div>
            </div>
        </div>

        <!-- Add/Edit Exclusion Filter Rule Modal -->
        <div v-if="showFilterRuleModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ editingFilterRule ? 'Edit Exclusion Filter Rule' : 'Add Exclusion Filter Rule' }}</h3>
                    <button type="button" @click="showFilterRuleModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="p-5 space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Filter Pattern (Regex)</label>
                        <input type="text" v-model="filterRuleForm.filter_pattern" placeholder="e.g. ^No$ or Bag Count:|Bag Count" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Filter Type</label>
                            <select v-model="filterRuleForm.filter_type" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="exclude">Exclude</option>
                                <option value="include">Include</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Apply On</label>
                            <select v-model="filterRuleForm.filter_on" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="value">Attribute Value</option>
                                <option value="key">Attribute Key (Name)</option>
                                <option value="both">Both Key &amp; Value</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Description</label>
                        <textarea v-model="filterRuleForm.description" rows="2" class="w-full text-xs font-medium rounded-xl border border-slate-300 p-2" placeholder="Optional notes"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" :checked="Boolean(Number(filterRuleForm.is_active))" @change="filterRuleForm.is_active = $event.target.checked ? 1 : 0" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500" />
                        <span>Active Filter</span>
                    </label>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showFilterRuleModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveFilterRule" class="px-4 py-2 text-xs font-bold bg-rose-600 text-white rounded-xl">Save Filter</button>
                </div>
            </div>
        </div>

        <!-- Add/Edit Category Master Modal -->
        <div v-if="showCategoryModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ editingCategory ? 'Edit Category' : 'Add Category' }}</h3>
                    <button type="button" @click="showCategoryModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="p-5 space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Category Code (snake_case)</label>
                        <input type="text" v-model="categoryForm.category_code" placeholder="e.g. qty_based_material" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Category Name</label>
                        <input type="text" v-model="categoryForm.category_name" placeholder="e.g. Qty Based Material" class="w-full text-xs font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Display Order</label>
                        <input type="number" v-model="categoryForm.display_order" class="w-full text-xs font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Description</label>
                        <textarea v-model="categoryForm.category_description" rows="2" class="w-full text-xs font-medium rounded-xl border border-slate-300 p-2" placeholder="Optional description"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" :checked="Boolean(Number(categoryForm.is_active))" @change="categoryForm.is_active = $event.target.checked ? 1 : 0" class="rounded border-slate-300 text-purple-600 focus:ring-purple-500" />
                        <span>Active Category</span>
                    </label>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showCategoryModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveCategory" class="px-4 py-2 text-xs font-bold bg-purple-600 text-white rounded-xl">Save Category</button>
                </div>
            </div>
        </div>

        <!-- Confirm Delete Modal -->
        <ConfirmModal 
            :show="showDeleteConfirm" 
            title="Confirm Rule Removal" 
            message="Are you sure you want to remove this mapping rule? This cannot be undone." 
            type="danger" 
            confirm-text="Delete Rule" 
            @confirm="executeDelete" 
            @cancel="showDeleteConfirm = false" 
        />

    </AuthenticatedLayout>
</template>
