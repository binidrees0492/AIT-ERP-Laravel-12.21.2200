<script setup>
import { ref, watch, computed } from 'vue';
import axios from 'axios';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    orderNumber: {
        type: String,
        default: null,
    },
    stages: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'saved']);
const toast = useToast();

const isEdit = computed(() => Boolean(props.orderNumber));
const loading = ref(false);
const saving = ref(false);

const form = ref({
    order_number: '',
    customer_name: '',
    customer_email: '',
    customer_phone: '',
    vendor_name: 'AITCovers Direct',
    vendor_email: '',
    order_date: new Date().toISOString().substring(0, 10),
    due_date: new Date(Date.now() + 7 * 86400000).toISOString().substring(0, 10),
    shipping_priority: 'Standard',
    order_status: 'In Production',
    current_stage_id: 1,
    shipping_address: '',
    billing_address: '',
    shipping_method: 'Ground',
    carrier: 'UPS',
    tracking_number: '',
    order_notes: '',
    items: [],
});

const resetForm = () => {
    form.value = {
        order_number: 'ORD-' + Math.floor(100000 + Math.random() * 900000),
        customer_name: '',
        customer_email: '',
        customer_phone: '',
        vendor_name: 'AITCovers Direct',
        vendor_email: '',
        order_date: new Date().toISOString().substring(0, 10),
        due_date: new Date(Date.now() + 7 * 86400000).toISOString().substring(0, 10),
        shipping_priority: 'Standard',
        order_status: 'In Production',
        current_stage_id: props.stages[0]?.pk_stage_id || 1,
        shipping_address: '',
        billing_address: '',
        shipping_method: 'Ground',
        carrier: 'UPS',
        tracking_number: '',
        order_notes: '',
        items: [
            {
                sku: 'AIT-CUST-001',
                product_name: 'Custom Tailored Cover',
                product_option: 'Standard 600D / Charcoal Gray',
                qty_ordered: 1,
                unit_cost: 150.00,
                total_cost: 150.00,
            }
        ],
    };
};

const loadOrderData = async (ordNum) => {
    loading.value = true;
    try {
        const res = await axios.get(route('imports.manual.show', { orderNumber: ordNum }));
        if (res.data?.success && res.data?.order) {
            const o = res.data.order;
            form.value = {
                order_number: o.order_number,
                customer_name: o.customer_name || '',
                customer_email: o.customer_email || '',
                customer_phone: o.customer_phone || '',
                vendor_name: o.vendor_name || '',
                vendor_email: o.vendor_email || '',
                order_date: o.order_date || '',
                due_date: o.due_date || '',
                shipping_priority: o.shipping_priority || 'Standard',
                order_status: o.order_status || 'In Production',
                current_stage_id: o.current_stage_id || props.stages[0]?.pk_stage_id || 1,
                shipping_address: o.shipping_address || '',
                billing_address: o.billing_address || '',
                shipping_method: o.shipping_method || '',
                carrier: o.carrier || '',
                tracking_number: o.tracking_number || '',
                order_notes: o.order_notes || '',
                items: (o.items && o.items.length) ? o.items.map(it => ({
                    id: it.id,
                    sku: it.sku || '',
                    product_name: it.product_name || '',
                    product_option: it.product_option || '',
                    qty_ordered: Number(it.qty_ordered || 1),
                    unit_cost: Number(it.unit_cost || 0),
                    total_cost: Number(it.total_cost || 0),
                })) : [
                    {
                        sku: 'AIT-CUST-001',
                        product_name: 'Custom Fabric Cover',
                        product_option: '',
                        qty_ordered: 1,
                        unit_cost: 100,
                        total_cost: 100,
                    }
                ],
            };
        }
    } catch (e) {
        toast.error('Failed to load order for editing.');
        emit('close');
    } finally {
        loading.value = false;
    }
};

watch(() => props.show, (newVal) => {
    if (newVal) {
        if (props.orderNumber) {
            loadOrderData(props.orderNumber);
        } else {
            resetForm();
        }
    }
});

const addItemRow = () => {
    form.value.items.push({
        sku: 'AIT-' + Math.floor(1000 + Math.random() * 9000),
        product_name: '',
        product_option: '',
        qty_ordered: 1,
        unit_cost: 0,
        total_cost: 0,
    });
};

const removeItemRow = (idx) => {
    if (form.value.items.length <= 1) {
        toast.warning('At least one item is required in the order.');
        return;
    }
    form.value.items.splice(idx, 1);
};

const updateItemTotal = (item) => {
    const qty = Math.max(1, Number(item.qty_ordered) || 1);
    const cost = Math.max(0, Number(item.unit_cost) || 0);
    item.total_cost = Number((qty * cost).toFixed(2));
};

const grandTotalCost = computed(() => {
    return form.value.items.reduce((sum, it) => sum + (Number(it.total_cost) || 0), 0);
});

const grandTotalQty = computed(() => {
    return form.value.items.reduce((sum, it) => sum + (Number(it.qty_ordered) || 0), 0);
});

const saveOrder = async () => {
    if (!form.value.order_number.trim()) {
        toast.warning('Order number is required.');
        return;
    }
    if (!form.value.customer_name.trim()) {
        toast.warning('Customer name is required.');
        return;
    }
    if (!form.value.items.length) {
        toast.warning('Please add at least one line item.');
        return;
    }

    saving.value = true;
    try {
        const payload = {
            ...form.value,
            is_edit: isEdit.value,
        };
        const res = await axios.post(route('imports.manual.save'), payload);
        if (res.data?.success) {
            toast.success(res.data.message || 'Order saved successfully.');
            emit('saved', res.data);
            emit('close');
        } else {
            toast.error(res.data?.message || 'Failed to save order.');
        }
    } catch (e) {
        toast.error(e.response?.data?.message || e.response?.data?.error || 'Error saving order.');
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <Modal :show="show" @close="emit('close')" max-width="4xl">
        <div class="bg-white rounded-2xl overflow-hidden shadow-2xl border border-slate-200">
            <!-- Modal Header -->
            <div class="px-5 py-3.5 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-center justify-between border-b border-indigo-900/50">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-indigo-500/20 text-indigo-300 flex items-center justify-center border border-indigo-400/30">
                        <i :class="isEdit ? 'fa-solid fa-pen-to-square' : 'fa-solid fa-square-plus'" class="text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold tracking-tight">
                            {{ isEdit ? `Edit Order #${orderNumber} & Device State` : 'Direct Order Entry (Manual CRUD Fallback)' }}
                        </h3>
                        <p class="text-[11px] text-slate-300">
                            {{ isEdit ? 'Modify specifications, delivery requirements & stage state' : 'Create an active manufacturing order directly into the pipeline without importing files' }}
                        </p>
                    </div>
                </div>
                <button @click="emit('close')" class="w-7 h-7 rounded-lg text-slate-400 hover:text-white hover:bg-white/10 flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <div v-if="loading" class="p-12 text-center text-slate-400">
                <i class="fa-solid fa-spinner fa-spin text-2xl text-indigo-500 mb-2"></i>
                <p class="text-xs">Loading order data...</p>
            </div>

            <form v-else @submit.prevent="saveOrder" class="p-5 space-y-4 max-h-[80vh] overflow-y-auto custom-scroll text-xs">
                
                <!-- Section 1: Order Identity & State Management -->
                <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-200/80 pb-2">
                        <span class="font-bold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                            <i class="fa-solid fa-microchip text-indigo-600"></i>
                            Order Identification &amp; Workflow Device State
                        </span>
                        <span v-if="isEdit" class="text-[10px] px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 font-bold uppercase">
                            Edit Mode
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Order Number *</label>
                            <input 
                                v-model="form.order_number" 
                                type="text" 
                                :disabled="isEdit"
                                required
                                class="w-full text-xs font-mono font-bold px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white disabled:bg-slate-100 disabled:text-slate-500 focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Production Stage *</label>
                            <select 
                                v-model="form.current_stage_id"
                                class="w-full text-xs font-bold px-2.5 py-1.5 rounded-lg border border-indigo-300 bg-indigo-50/50 text-indigo-900 focus:ring-1 focus:ring-indigo-500"
                            >
                                <option v-for="s in stages" :key="s.pk_stage_id" :value="s.pk_stage_id">
                                    {{ s.stage_name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Shipping Priority *</label>
                            <select 
                                v-model="form.shipping_priority"
                                class="w-full text-xs font-bold px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            >
                                <option value="Standard">Standard</option>
                                <option value="Rush">Rush</option>
                                <option value="Urgent">Urgent / AOG</option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Status *</label>
                            <select 
                                v-model="form.order_status"
                                class="w-full text-xs font-bold px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            >
                                <option value="In Production">In Production</option>
                                <option value="Pending">Pending</option>
                                <option value="Completed">Completed</option>
                                <option value="Shipped">Shipped</option>
                                <option value="Delivered">Delivered</option>
                                <option value="On Hold">On Hold</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Customer & Commercial Information -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 space-y-3">
                    <div class="border-b border-slate-100 pb-2">
                        <span class="font-bold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                            <i class="fa-solid fa-user text-indigo-600"></i>
                            Customer &amp; Commercial Contacts
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Customer Name *</label>
                            <input 
                                v-model="form.customer_name" 
                                type="text" 
                                required
                                placeholder="e.g. John Doe / Aerospace Corp"
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Customer Email</label>
                            <input 
                                v-model="form.customer_email" 
                                type="email" 
                                placeholder="john@domain.com"
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Customer Phone</label>
                            <input 
                                v-model="form.customer_phone" 
                                type="text" 
                                placeholder="+1 555-0199"
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Vendor / Channel</label>
                            <input 
                                v-model="form.vendor_name" 
                                type="text" 
                                placeholder="AITCovers Direct, Amazon, B2B"
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Order Date</label>
                            <input 
                                v-model="form.order_date" 
                                type="date" 
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500 font-mono"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Target Due Date</label>
                            <input 
                                v-model="form.due_date" 
                                type="date" 
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500 font-mono"
                            />
                        </div>
                    </div>
                </div>

                <!-- Section 3: Shipping & Logistics Tracking -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 space-y-3">
                    <div class="border-b border-slate-100 pb-2">
                        <span class="font-bold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                            <i class="fa-solid fa-truck text-indigo-600"></i>
                            Logistics, Carrier &amp; Delivery Address
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Shipping Address</label>
                            <textarea 
                                v-model="form.shipping_address" 
                                rows="2" 
                                placeholder="Street, Suite, City, State, ZIP..."
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            ></textarea>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Order Notes &amp; Special Instructions</label>
                            <textarea 
                                v-model="form.order_notes" 
                                rows="2" 
                                placeholder="Special fabrication requirements, color matching notes..."
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            ></textarea>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Carrier</label>
                            <input 
                                v-model="form.carrier" 
                                type="text" 
                                placeholder="UPS, FedEx, DHL, Freight"
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tracking Number</label>
                            <input 
                                v-model="form.tracking_number" 
                                type="text" 
                                placeholder="1Z9999999999999999"
                                class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white focus:ring-1 focus:ring-indigo-500 font-mono"
                            />
                        </div>
                    </div>
                </div>

                <!-- Section 4: Line Items & Commercial Costing -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <span class="font-bold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                            <i class="fa-solid fa-boxes-stacked text-indigo-600"></i>
                            Order Line Items &amp; Commercial Pricing ({{ form.items.length }})
                        </span>
                        <button 
                            type="button" 
                            @click="addItemRow"
                            class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-xs flex items-center gap-1 transition"
                        >
                            <i class="fa-solid fa-plus text-[10px]"></i> Add Item
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold text-slate-500 uppercase font-mono">
                                    <th class="py-1.5 px-2">SKU</th>
                                    <th class="py-1.5 px-2">Product Name</th>
                                    <th class="py-1.5 px-2">Specifications / Options</th>
                                    <th class="py-1.5 px-2 w-16 text-center">Qty</th>
                                    <th class="py-1.5 px-2 w-24 text-right">Unit ($)</th>
                                    <th class="py-1.5 px-2 w-24 text-right">Total ($)</th>
                                    <th class="py-1.5 px-2 w-8 text-center"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono">
                                <tr v-for="(item, idx) in form.items" :key="idx" class="hover:bg-slate-50/50">
                                    <td class="py-1 px-2">
                                        <input 
                                            v-model="item.sku" 
                                            type="text" 
                                            class="w-full text-xs px-2 py-1 rounded border border-slate-200 bg-white"
                                            placeholder="SKU"
                                        />
                                    </td>
                                    <td class="py-1 px-2">
                                        <input 
                                            v-model="item.product_name" 
                                            type="text" 
                                            class="w-full text-xs px-2 py-1 rounded border border-slate-200 bg-white"
                                            placeholder="Item description"
                                        />
                                    </td>
                                    <td class="py-1 px-2">
                                        <input 
                                            v-model="item.product_option" 
                                            type="text" 
                                            class="w-full text-xs px-2 py-1 rounded border border-slate-200 bg-white"
                                            placeholder="Option / Size / Color"
                                        />
                                    </td>
                                    <td class="py-1 px-2 text-center">
                                        <input 
                                            v-model.number="item.qty_ordered" 
                                            type="number" 
                                            min="1"
                                            @input="updateItemTotal(item)"
                                            class="w-16 text-xs px-2 py-1 rounded border border-slate-200 bg-white text-center"
                                        />
                                    </td>
                                    <td class="py-1 px-2 text-right">
                                        <input 
                                            v-model.number="item.unit_cost" 
                                            type="number" 
                                            min="0"
                                            step="0.01"
                                            @input="updateItemTotal(item)"
                                            class="w-24 text-xs px-2 py-1 rounded border border-slate-200 bg-white text-right"
                                        />
                                    </td>
                                    <td class="py-1 px-2 text-right font-bold text-slate-800">
                                        ${{ Number(item.total_cost || 0).toFixed(2) }}
                                    </td>
                                    <td class="py-1 px-2 text-center">
                                        <button 
                                            type="button" 
                                            @click="removeItemRow(idx)"
                                            class="text-slate-400 hover:text-rose-600 transition"
                                            title="Delete item row"
                                        >
                                            <i class="fa-solid fa-trash-can text-xs"></i>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-800">
                                    <td colspan="3" class="py-2 px-2 text-right uppercase text-[11px]">Grand Totals:</td>
                                    <td class="py-2 px-2 text-center text-xs font-mono">{{ grandTotalQty }} pcs</td>
                                    <td class="py-2 px-2 text-right text-xs"></td>
                                    <td class="py-2 px-2 text-right text-xs font-mono text-emerald-700">${{ grandTotalCost.toFixed(2) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Footer Buttons -->
                <div class="flex items-center justify-between pt-3 border-t border-slate-200">
                    <span class="text-slate-400 text-[11px] font-mono">
                        Direct Database Sync &bull; Fallback CRUD Engine
                    </span>

                    <div class="flex items-center gap-2">
                        <SecondaryButton type="button" @click="emit('close')">
                            Cancel
                        </SecondaryButton>
                        <PrimaryButton type="submit" :disabled="saving" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold flex items-center gap-1.5">
                            <i v-if="saving" class="fa-solid fa-spinner fa-spin"></i>
                            <i v-else class="fa-solid fa-floppy-disk"></i>
                            <span>{{ isEdit ? 'Save Order & State' : 'Create Order' }}</span>
                        </PrimaryButton>
                    </div>
                </div>

            </form>
        </div>
    </Modal>
</template>
