<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    kpis: Object,
    items: Object,
    categories: Array,
    filters: Object,
});

const toast = useToast();

const searchQuery = ref(props.filters?.search || '');
const categoryFilter = ref(props.filters?.category_id || '');
const defaultFilter = ref(props.filters?.is_default ?? '');

const showItemModal = ref(false);
const editingItem = ref(null);
const itemForm = ref({
    sku: '',
    material_label: '',
    material_description: '',
    vendor_name: '',
    vendor_sku: '',
    lot_number: '',
    unit_cost: 0,
    unit_cost_pkr: 0,
    calc_type: 'fixed',
    uom: 'ea',
    item_type: 'Raw Material',
    fk_category_id: '',
    is_default: 0,
    is_active: 1,
    stock_quantity: 0,
    reorder_level: 0,
    warehouse_location: '',
    notes: '',
});

const showDeleteConfirm = ref(false);
const itemToDelete = ref(null);
const isSaving = ref(false);

function applyFilters() {
    router.get(route('items_catalog.index'), {
        search: searchQuery.value,
        category_id: categoryFilter.value,
        is_default: defaultFilter.value,
    }, { preserveState: true, replace: true });
}

function openAddItemModal() {
    editingItem.value = null;
    itemForm.value = {
        sku: 'SKU-' + Math.floor(100000 + Math.random() * 900000),
        material_label: '',
        material_description: '',
        vendor_name: '',
        vendor_sku: '',
        lot_number: '',
        unit_cost: 0,
        unit_cost_pkr: 0,
        calc_type: 'fixed',
        uom: 'ea',
        item_type: 'Raw Material',
        fk_category_id: props.categories[0]?.pk_category_id || '',
        is_default: 0,
        is_active: 1,
        stock_quantity: 0,
        reorder_level: 0,
        warehouse_location: '',
        notes: '',
    };
    showItemModal.value = true;
}

function editItem(item) {
    editingItem.value = item;
    itemForm.value = {
        ...item,
        id: item.pk_catalog_item_id,
    };
    showItemModal.value = true;
}

async function saveItem() {
    if (!itemForm.value.sku || !itemForm.value.material_label) {
        toast.error('Please enter SKU and Material Label.');
        return;
    }

    isSaving.value = true;
    try {
        const res = await axios.post(route('api.items_catalog.save'), itemForm.value);
        if (res.data?.success) {
            toast.success(res.data.message || 'Item saved successfully.');
            showItemModal.value = false;
            router.reload({ only: ['items', 'kpis'] });
        } else {
            toast.error(res.data?.message || 'Failed to save item.');
        }
    } catch (e) {
        toast.error(e.response?.data?.message || 'Error saving item.');
    } finally {
        isSaving.value = false;
    }
}

async function setAsDefault(item) {
    try {
        const res = await axios.post(route('api.items_catalog.set_default', item.pk_catalog_item_id));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['items', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to set default SKU.');
    }
}

function promptDelete(item) {
    itemToDelete.value = item;
    showDeleteConfirm.value = true;
}

async function executeDelete() {
    if (!itemToDelete.value) return;
    try {
        const res = await axios.delete(route('api.items_catalog.delete', itemToDelete.value.pk_catalog_item_id));
        if (res.data?.success) {
            toast.success(res.data.message);
            router.reload({ only: ['items', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to delete item.');
    } finally {
        showDeleteConfirm.value = false;
        itemToDelete.value = null;
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Items Catalog & SKU Engine" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            
            <!-- Compact Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-tr from-indigo-700 via-indigo-600 to-violet-600 text-white flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">Items Catalog &amp; SKU Engine</h1>
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-emerald-50 text-emerald-800 border border-emerald-200">
                                Multi-Vendor &amp; Lot
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 font-medium mt-0.5">
                            Pick material values, auto-generate unique SKUs, manage vendor/lot variants &amp; assign default SKUs
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Link :href="route('catalog_rules.index')" class="px-3 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-sliders text-indigo-600 text-[11px]"></i>
                        <span>Catalog &amp; Rules</span>
                    </Link>
                    <button type="button" @click="openAddItemModal" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-plus text-[11px]"></i>
                        <span>Generate SKU Item</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:bg-indigo-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Catalog SKUs</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-700 flex items-center justify-center text-xs"><i class="fa-solid fa-barcode"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ kpis?.total_skus || 0 }}</span>
                        <span class="text-[10px] text-indigo-600 font-medium">Master items</span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-emerald-600 shadow-xs flex flex-col justify-between hover:bg-emerald-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Active SKUs</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs"><i class="fa-solid fa-check"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-emerald-700 font-mono tracking-tight">{{ kpis?.active_skus || 0 }}</span>
                        <span class="text-[10px] text-emerald-600 font-medium">Production ready</span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-teal-600 shadow-xs flex flex-col justify-between hover:bg-teal-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Default SKUs</span>
                        <div class="w-6 h-6 rounded bg-teal-50 text-teal-600 flex items-center justify-center text-xs"><i class="fa-solid fa-star"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-teal-700 font-mono tracking-tight">{{ kpis?.default_skus || 0 }}</span>
                        <span class="text-[10px] text-teal-600 font-medium">BOM standard</span>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-purple-600 shadow-xs flex flex-col justify-between hover:bg-purple-50/20 transition group">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Active Suppliers</span>
                        <div class="w-6 h-6 rounded bg-purple-50 text-purple-600 flex items-center justify-center text-xs"><i class="fa-solid fa-building"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-purple-700 font-mono tracking-tight">{{ kpis?.vendor_count || 0 }}</span>
                        <span class="text-[10px] text-purple-600 font-medium">Profiles</span>
                    </div>
                </div>
            </div>

            <!-- Compact Filter Bar -->
            <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-2.5">
                <div class="flex items-center gap-2 flex-1 w-full flex-wrap font-mono">
                    <div class="relative flex-1 min-w-[200px]">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input type="text" v-model="searchQuery" placeholder="Search SKU, label, vendor, lot..."
                               @keydown.enter="applyFilters"
                               class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition" />
                    </div>
                    <select v-model="categoryFilter" @change="applyFilters" class="py-1 px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white">
                        <option value="">All Categories</option>
                        <option v-for="c in categories" :key="c.pk_category_id" :value="c.pk_category_id">{{ c.category_name }}</option>
                    </select>
                    <select v-model="defaultFilter" @change="applyFilters" class="py-1 px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white">
                        <option value="">All Defaults</option>
                        <option value="1">Default Only (Cost Validated)</option>
                        <option value="0">Non-Default Variants</option>
                    </select>
                    <button type="button" @click="applyFilters" class="px-3 py-1 bg-indigo-600 text-white rounded-lg text-xs font-bold shadow-2xs">
                        Filter
                    </button>
                </div>
            </div>

            <!-- Items Table (Dense py-1.5 px-3 rows) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] font-bold uppercase tracking-wider text-slate-600 font-mono">
                                <th class="py-2 px-3">SKU Code</th>
                                <th class="py-2 px-3">Material Label &amp; Description</th>
                                <th class="py-2 px-3">Category</th>
                                <th class="py-2 px-3">Vendor &amp; Lot</th>
                                <th class="py-2 px-3 text-right">Cost (USD)</th>
                                <th class="py-2 px-3 text-center">Cost Standard</th>
                                <th class="py-2 px-3 text-center">Status</th>
                                <th class="py-2 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700 font-mono">
                            <tr v-if="!items?.data?.length">
                                <td colspan="8" class="text-center py-8 text-slate-400">No items found matching criteria</td>
                            </tr>
                            <tr v-for="item in items?.data" :key="item.pk_catalog_item_id" class="hover:bg-slate-50/80 transition">
                                <td class="py-1.5 px-3">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono text-[10.5px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-1.5 py-0.2 rounded">
                                            {{ item.sku }}
                                        </span>
                                        <span v-if="item.is_default" class="px-1 py-0.2 rounded text-[8.5px] font-black uppercase bg-teal-100 text-teal-800 border border-teal-300" title="Default SKU for this material label">
                                            Default
                                        </span>
                                    </div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <div class="font-bold text-slate-900 text-xs">{{ item.material_label }}</div>
                                    <div class="text-[10px] text-slate-400 truncate max-w-sm">{{ item.material_description || item.full_description }}</div>
                                </td>
                                <td class="py-1.5 px-3">
                                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ item.category_name || 'General' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3">
                                    <div class="font-bold text-slate-800 text-xs">{{ item.vendor_name || '—' }}</div>
                                    <div v-if="item.lot_number" class="text-[10px] text-slate-400 font-mono">Lot: {{ item.lot_number }}</div>
                                </td>
                                <td class="py-1.5 px-3 text-right font-bold text-slate-900 tabular-nums text-xs">
                                    ${{ Number(item.unit_cost || 0).toFixed(2) }}
                                </td>
                                <td class="py-1.5 px-3 text-center">
                                    <button v-if="!item.is_default" type="button" @click="setAsDefault(item)" class="px-1.5 py-0.5 text-[9.5px] font-bold rounded border border-slate-300 hover:border-teal-500 hover:text-teal-700 hover:bg-teal-50 transition" title="Make this SKU the default for Cost Validation">
                                        Set Default
                                    </button>
                                    <span v-else class="text-teal-600 font-bold text-[10.5px] flex items-center justify-center gap-1">
                                        <i class="fa-solid fa-star text-[10px]"></i> Active Default
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-center">
                                    <span :class="['px-1.5 py-0.2 rounded-full text-[9.5px] font-bold uppercase', item.is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200']">
                                        {{ item.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right space-x-1">
                                    <button type="button" @click="editItem(item)" class="p-1 text-slate-500 hover:text-indigo-600 transition"><i class="fa-solid fa-pen-to-square text-xs"></i></button>
                                    <button type="button" @click="promptDelete(item)" class="p-1 text-slate-500 hover:text-rose-600 transition"><i class="fa-solid fa-trash-can text-xs"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="items?.links?.length" class="px-3 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 font-mono">
                    <div>Showing {{ items.from }} to {{ items.to }} of {{ items.total }} items</div>
                    <div class="flex items-center gap-1">
                        <Link v-for="l in items.links" :key="l.label" :href="l.url || '#'" v-html="l.label"
                              :class="['px-2 py-0.5 rounded border text-[11px] font-bold transition', l.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100', !l.url ? 'opacity-40 pointer-events-none' : '']" />
                    </div>
                </div>
            </div>

        </div>

        <!-- Add/Edit SKU Item Modal -->
        <div v-if="showItemModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-xl w-full border border-slate-200 overflow-hidden max-h-[92vh] flex flex-col">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ editingItem ? 'Edit SKU Item' : 'Pick Values & Generate SKU' }}</h3>
                    <button type="button" @click="showItemModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="p-6 overflow-y-auto space-y-4 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Generated SKU Code *</label>
                            <input type="text" v-model="itemForm.sku" class="w-full font-mono font-bold uppercase rounded-xl border border-slate-300 p-2 text-indigo-700 bg-indigo-50/40" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Category</label>
                            <select v-model="itemForm.fk_category_id" class="w-full font-semibold rounded-xl border border-slate-300 p-2">
                                <option v-for="c in categories" :key="c.pk_category_id" :value="c.pk_category_id">{{ c.category_name }}</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Material Label / Noun Phrase *</label>
                        <input type="text" v-model="itemForm.material_label" placeholder="e.g. 18oz Coated Vinyl - Black" class="w-full font-semibold rounded-xl border border-slate-300 p-2" />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Full Description / Spec</label>
                        <textarea v-model="itemForm.material_description" rows="2" placeholder="Full material specifications..." class="w-full font-medium rounded-xl border border-slate-300 p-2"></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Vendor Name</label>
                            <input type="text" v-model="itemForm.vendor_name" placeholder="Supplier..." class="w-full font-semibold rounded-xl border border-slate-300 p-2" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Lot / Batch Number</label>
                            <input type="text" v-model="itemForm.lot_number" placeholder="e.g. LOT-2026-X" class="w-full font-mono font-semibold rounded-xl border border-slate-300 p-2" />
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Unit Cost ($)</label>
                            <input type="number" step="0.01" v-model="itemForm.unit_cost" class="w-full font-bold tabular-nums rounded-xl border border-slate-300 p-2" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">UOM</label>
                            <input type="text" v-model="itemForm.uom" placeholder="yd, m, ea" class="w-full font-semibold rounded-xl border border-slate-300 p-2" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Calc Type</label>
                            <select v-model="itemForm.calc_type" class="w-full font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="fixed">Fixed</option>
                                <option value="area">Area (sq ft)</option>
                                <option value="perimeter">Perimeter (linear)</option>
                            </select>
                        </div>
                    </div>

                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between">
                        <div>
                            <div class="font-bold text-slate-800">Default SKU for Cost Validation</div>
                            <div class="text-[10.5px] text-slate-500">Auto-assigned when this material is calculated</div>
                        </div>
                        <input type="checkbox" v-model="itemForm.is_default" :true-value="1" :false-value="0" class="w-4 h-4 text-teal-600 rounded cursor-pointer" />
                    </div>
                </div>

                <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showItemModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveItem" :disabled="isSaving" class="px-5 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl flex items-center gap-2">
                        <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                        <span>Save SKU Item</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Confirm Delete Modal -->
        <ConfirmModal 
            :show="showDeleteConfirm" 
            title="Delete Catalog Item" 
            message="Are you sure you want to remove this SKU item from the catalog?" 
            type="danger" 
            confirm-text="Delete Item" 
            @confirm="executeDelete" 
            @cancel="showDeleteConfirm = false" 
        />

    </AuthenticatedLayout>
</template>
