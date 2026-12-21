<script setup>
import Modal from '@/Components/Modal.vue';
import Button from '@/Components/Button.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import { usePage } from '@inertiajs/vue3';
import { useConfirm } from '@/Composables/useConfirm';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    orderNumber: {
        type: String,
        default: '',
    },
    stages: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close', 'stage-updated', 'order-deleted']);

const page = usePage();
const user = computed(() => page.props.auth?.user || {});
const { ask: askConfirm } = useConfirm();
const toast = useToast();

const loading = ref(false);
const orderData = ref(null);
const errorMessage = ref('');
const lightboxImage = ref(null);

const isRevisedOrder = computed(() => {
    const o = orderData.value?.order;
    if (!o) return false;
    if (Boolean(Number(o.is_revised))) return true;
    const str = String(o.pk_order_number || props.orderNumber || '');
    return /-(?!0+$)\d+$/.test(str) || /-R\d+$/i.test(str);
});

const loadOrder = async (orderNum) => {
    if (!orderNum) return;
    loading.value = true;
    errorMessage.value = '';
    orderData.value = null;

    try {
        const response = await axios.get(route('imports.show', orderNum));
        if (response.data && response.data.success) {
            orderData.value = response.data;
        } else {
            errorMessage.value = response.data.message || 'Failed to load order.';
        }
    } catch (e) {
        errorMessage.value = e.response?.data?.message || 'Error fetching order details.';
    } finally {
        loading.value = false;
    }
};

const formatCurrency = (val) => {
    const n = parseFloat(val) || 0;
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        return new Date(dateStr).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};

defineExpose({
    loadOrder,
});
</script>

<template>
    <Modal :show="show" @close="$emit('close')" max-width="4xl">
        <div class="p-6 bg-white text-slate-800 border border-slate-200 rounded-2xl relative select-none shadow-2xl">
            <!-- Header Bar -->
            <div class="flex items-center justify-between pb-4 border-b border-slate-200">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 text-teal-600 flex items-center justify-center text-sm shrink-0">
                        <i class="fa-solid fa-receipt"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-lg font-bold text-slate-900 font-mono">{{ orderNumber }}</h3>
                            <span
                                v-if="isRevisedOrder"
                                class="inline-flex items-center gap-1 h-6 px-2.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-300 shadow-2xs"
                                :title="orderData?.order?.revision_of ? `Revised from ${orderData.order.revision_of}` : 'Revised Order'"
                            >
                                <i class="fa-solid fa-code-branch text-[9px]"></i>
                                <span>Revised</span>
                            </span>
                            <StatusBadge v-if="orderData?.order" :status="orderData.order.shipping_priority" variant="priority" size="xs" />
                            <StatusBadge v-if="orderData?.order" :status="orderData.order.order_status" size="xs" />
                        </div>
                        <p class="text-xs text-slate-500">Order Manifest & Production Specification</p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="$emit('close')"
                    class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors cursor-pointer"
                >
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Loading Spinner -->
            <div v-if="loading" class="py-20 text-center flex flex-col items-center justify-center gap-3">
                <span class="w-8 h-8 border-3 border-teal-500/30 border-t-teal-600 rounded-full animate-spin"></span>
                <span class="text-xs text-slate-500 font-mono">Loading order telemetry...</span>
            </div>

            <!-- Error State -->
            <div v-else-if="errorMessage" class="py-12 text-center text-rose-600 text-xs">
                <i class="fa-solid fa-triangle-exclamation text-2xl mb-2"></i>
                <p>{{ errorMessage }}</p>
            </div>

            <!-- Order Content Body -->
            <div v-else-if="orderData && orderData.order" class="mt-6 space-y-6 max-h-[75vh] overflow-y-auto pr-1">
                <!-- Top Summary Strip -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- Customer Details -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider font-mono block mb-1">
                            <i class="fa-solid fa-user text-teal-600 mr-1"></i> Customer
                        </span>
                        <div class="text-sm font-bold text-slate-900">{{ orderData.order.customer_name || 'N/A' }}</div>
                        <div class="text-xs text-slate-500 mt-1 truncate">{{ orderData.order.customer_email || 'No email' }}</div>
                        <div class="text-xs text-slate-500 truncate">{{ orderData.order.customer_phone || 'No phone' }}</div>
                    </div>

                    <!-- Shipping Address -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider font-mono block mb-1">
                            <i class="fa-solid fa-location-dot text-cyan-600 mr-1"></i> Shipping Address
                        </span>
                        <div class="text-xs text-slate-700 whitespace-pre-line leading-relaxed">
                            {{ (orderData.order.shipping_address || 'N/A').replace(/\|/g, '\n') }}
                        </div>
                    </div>

                    <!-- Production Stage (Read-Only) -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-between">
                        <div>
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider font-mono block mb-1.5">
                                <i class="fa-solid fa-diagram-project text-amber-600 mr-1"></i> Current Stage
                            </span>
                            <div
                                class="inline-flex items-center gap-2 h-8 px-3 rounded-full border text-xs font-bold shadow-2xs"
                                :style="{
                                    backgroundColor: (orderData.order.stage_color || '#0d9488') + '18',
                                    borderColor: (orderData.order.stage_color || '#0d9488') + '50',
                                    color: orderData.order.stage_color || '#0f172a'
                                }"
                            >
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: orderData.order.stage_color || '#0d9488' }"></span>
                                <span>{{ orderData.order.stage_name || 'Unassigned' }}</span>
                            </div>
                        </div>
                        <div v-if="isRevisedOrder && orderData.order.revision_of" class="mt-3 text-[11px] font-mono text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5">
                            <i class="fa-solid fa-code-branch mr-1"></i> Revision of <strong>{{ orderData.order.revision_of }}</strong>
                        </div>
                    </div>
                </div>

                <!-- Line Items & Specifications Section -->
                <div>
                    <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider font-mono mb-3 flex items-center justify-between">
                        <span>Line Items ({{ orderData.items.length }})</span>
                        <span class="text-teal-700 font-normal">Fabrication Specifications Included</span>
                    </h4>

                    <div class="space-y-3">
                        <div
                            v-for="(item, idx) in orderData.items"
                            :key="item.pk_item_id"
                            class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3"
                        >
                            <!-- Item Header Row -->
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-200">
                                <div class="flex items-center gap-3">
                                    <div class="w-7 h-7 rounded-lg bg-white border border-slate-200 text-teal-700 font-mono text-xs font-bold flex items-center justify-center shrink-0 shadow-xs">
                                        {{ item.order_index || (idx + 1) }}
                                    </div>
                                    <div>
                                        <div class="text-sm font-bold text-slate-900">{{ item.product_name }}</div>
                                        <div class="text-[11px] font-mono text-cyan-700">SKU: {{ item.sku }}</div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-4 text-xs font-mono shrink-0">
                                    <div>
                                        <span class="text-slate-500">Qty: </span>
                                        <span class="text-slate-900 font-bold">{{ item.qty_ordered }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-500">Unit: </span>
                                        <span class="text-slate-700">{{ formatCurrency(item.unit_cost) }}</span>
                                    </div>
                                    <div class="text-emerald-600 font-bold">
                                        {{ formatCurrency(item.total_cost) }}
                                    </div>
                                </div>
                            </div>

                            <!-- Item Images Strip (if available) -->
                            <div v-if="item.images && item.images.length" class="flex items-center gap-2.5 flex-wrap pt-1">
                                <div
                                    v-for="img in item.images"
                                    :key="img.pk_image_id"
                                    @click="lightboxImage = img.path"
                                    class="relative group w-20 h-20 rounded-xl overflow-hidden border border-slate-200 bg-white cursor-pointer shadow-2xs hover:shadow-md transition"
                                    title="Click to preview image"
                                >
                                    <img :src="img.path" class="w-full h-full object-cover" />
                                    <span v-if="img.is_primary" class="absolute top-1 left-1 bg-emerald-600 text-white text-[8px] font-black px-1.5 py-0.5 rounded">Primary</span>
                                    <a :href="img.path" download @click.stop class="absolute bottom-1 right-1 w-5 h-5 rounded-full bg-slate-900/75 hover:bg-teal-600 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition" title="Download image">
                                        <i class="fa-solid fa-download text-[8px]"></i>
                                    </a>
                                </div>
                            </div>

                            <!-- Item Attributes Pills -->
                            <div v-if="item.attributes && item.attributes.length" class="space-y-1.5">
                                <span class="text-[10px] font-mono text-slate-500 uppercase tracking-wider">Specifications & Options:</span>
                                <div class="flex flex-wrap gap-2">
                                    <div
                                        v-for="attr in item.attributes"
                                        :key="attr.pk_item_attribute_id"
                                        class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] flex items-center gap-1.5 shadow-xs"
                                    >
                                        <span class="text-slate-500 font-medium">{{ attr.attribute_name }}:</span>
                                        <span class="text-teal-700 font-semibold">{{ attr.attribute_value }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Images Gallery (if any order-level images exist) -->
                <div v-if="orderData.images && orderData.images.length" class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                    <h4 class="text-xs font-bold text-slate-600 uppercase tracking-wider font-mono flex items-center gap-1.5">
                        <i class="fa-solid fa-images text-teal-600"></i>
                        <span>Order Photos &amp; Drawings ({{ orderData.images.length }})</span>
                    </h4>
                    <div class="flex flex-wrap gap-2.5">
                        <div
                            v-for="img in orderData.images"
                            :key="'gal-' + img.pk_image_id"
                            @click="lightboxImage = img.path"
                            class="relative group w-24 h-24 rounded-xl overflow-hidden border border-slate-200 bg-white cursor-pointer shadow-2xs hover:shadow-md transition"
                        >
                            <img :src="img.path" class="w-full h-full object-cover" />
                            <a :href="img.path" download @click.stop class="absolute bottom-1 right-1 w-6 h-6 rounded-full bg-slate-900/75 hover:bg-teal-600 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition" title="Download">
                                <i class="fa-solid fa-download text-[9px]"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Financial / Billing Breakdown -->
                <div class="flex flex-col sm:flex-row justify-between items-start gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500 space-y-1 font-mono">
                        <div><span class="text-slate-600 font-semibold">Source File:</span> {{ orderData.order.source_filename || 'Direct Order' }}</div>
                        <div><span class="text-slate-600 font-semibold">Order Date:</span> {{ formatDate(orderData.order.order_date) }}</div>
                        <div><span class="text-slate-600 font-semibold">Due Date:</span> {{ formatDate(orderData.order.due_date) }}</div>
                    </div>

                    <div class="w-full sm:w-64 space-y-1.5 text-xs font-mono text-slate-700">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Subtotal:</span>
                            <span>{{ formatCurrency(orderData.billing.Subtotal || 0) }}</span>
                        </div>
                        <div v-if="orderData.billing.Discount" class="flex justify-between text-rose-600 font-semibold">
                            <span>Discount:</span>
                            <span>-{{ formatCurrency(orderData.billing.Discount) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Tax:</span>
                            <span>{{ formatCurrency(orderData.billing.Tax || 0) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Shipping:</span>
                            <span>{{ formatCurrency(orderData.billing.Shipping || 0) }}</span>
                        </div>
                        <div class="pt-2 border-t border-slate-200 flex justify-between text-sm font-bold text-slate-900">
                            <span>Total Amount:</span>
                            <span class="text-emerald-600">{{ formatCurrency(orderData.billing.Total || 0) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Activity Timeline -->
                <div v-if="orderData.history && orderData.history.length">
                    <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider font-mono mb-2">Order History Audit</h4>
                    <div class="space-y-2 text-xs font-mono">
                        <div
                            v-for="h in orderData.history"
                            :key="h.pk_history_id"
                            class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between text-slate-700"
                        >
                            <div class="flex items-center gap-2">
                                <i class="fa-solid fa-clock-rotate-left text-teal-600 text-[10px]"></i>
                                <span class="text-slate-900 font-semibold">{{ h.action_name }}:</span>
                                <span>{{ h.description }}</span>
                            </div>
                            <span class="text-[10px] text-slate-400">{{ formatDate(h.changed_at) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Bar -->
            <div class="mt-6 pt-4 border-t border-slate-200 flex items-center justify-end">
                <Button variant="secondary" size="sm" @click="$emit('close')">
                    Close Details
                </Button>
            </div>
        </div>

        <!-- Simple Image Lightbox Preview -->
        <div
            v-if="lightboxImage"
            @click="lightboxImage = null"
            class="fixed inset-0 z-[10080] bg-slate-950/85 backdrop-blur-xs flex items-center justify-center p-6"
        >
            <img :src="lightboxImage" class="max-w-full max-h-[85vh] rounded-2xl shadow-2xl border border-white/20 object-contain" @click.stop />
            <button
                type="button"
                @click="lightboxImage = null"
                class="absolute top-5 right-5 w-10 h-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"
            >
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>
    </Modal>
</template>
