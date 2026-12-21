<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    order: { type: Object, default: null },
    orders_list: { type: Array, default: () => [] },
    selected_order_number: { type: String, default: '' },
});

const selectedOrderNumber = ref(props.selected_order_number || '');

const switchOrder = () => {
    if (selectedOrderNumber.value) {
        router.visit(route('printables.po', { order_number: selectedOrderNumber.value }));
    }
};

const triggerPrint = () => {
    window.print();
};

const formatCurrency = (val) => {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(val || 0);
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    } catch {
        return dateStr;
    }
};
</script>

<template>
    <Head :title="`Purchase Order ${order?.order_number || ''}`" />

    <AuthenticatedLayout>
        <!-- Top Toolbar (Hidden on print) -->
        <template #header>
            <div class="no-print flex items-center justify-between w-full">
                <div class="flex items-center gap-3">
                    <h1 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                        <i class="fa-solid fa-file-invoice-dollar text-teal-600"></i>
                        <span>Purchase Order Document</span>
                    </h1>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model="selectedOrderNumber"
                            @change="switchOrder"
                            class="rounded border border-slate-300 py-1 px-2 text-xs font-mono font-bold text-slate-800 bg-white"
                        >
                            <option v-for="o in orders_list" :key="o.order_number" :value="o.order_number">
                                {{ o.order_number }} — {{ o.customer_name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        @click="triggerPrint"
                        class="px-3 py-1 bg-teal-600 hover:bg-teal-700 text-white rounded text-xs font-semibold flex items-center gap-1.5 shadow-xs"
                    >
                        <i class="fa-solid fa-print"></i> Print Document
                    </button>
                </div>
            </div>
        </template>

        <div class="max-w-[900px] mx-auto pb-12">
            <!-- Printable Sheet Card -->
            <div v-if="order" class="print-document bg-white border border-slate-200 rounded-xl p-8 sm:p-10 shadow-sm text-slate-900 font-sans space-y-6">
                <!-- Header: Brand & Document Meta -->
                <div class="flex items-start justify-between border-b border-slate-200 pb-5">
                    <div>
                        <div class="text-xl font-extrabold text-teal-800 tracking-tight flex items-center gap-2">
                            <i class="fa-solid fa-layer-group text-teal-600"></i>
                            <span>{{ order.company.name }}</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            {{ order.company.address }}<br>
                            Tel: {{ order.company.phone }} • Email: {{ order.company.email }}
                        </p>
                    </div>

                    <div class="text-right">
                        <span class="inline-block px-3 py-1 bg-teal-50 border border-teal-200 text-teal-900 font-extrabold text-sm tracking-wider uppercase rounded">
                            PURCHASE ORDER
                        </span>
                        <div class="mt-2 text-xs font-mono">
                            <span class="text-slate-400">P.O. Number: </span>
                            <span class="font-bold text-slate-900 text-sm">PO-{{ order.order_number }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            Order Ref: #{{ order.order_number }}
                        </div>
                    </div>
                </div>

                <!-- Info Grid: Dates & Addresses -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-slate-50 p-3 rounded-lg border border-slate-200 text-xs font-mono">
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase block font-sans font-semibold">Order Date</span>
                        <span class="font-bold text-slate-800">{{ formatDate(order.order_date) }}</span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase block font-sans font-semibold">Target Due Date</span>
                        <span class="font-bold text-slate-800">{{ formatDate(order.due_date) }}</span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase block font-sans font-semibold">Priority</span>
                        <span class="font-bold" :class="order.shipping_priority.includes('Rush') ? 'text-rose-600' : 'text-slate-800'">
                            {{ order.shipping_priority }}
                        </span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase block font-sans font-semibold">Carrier / Method</span>
                        <span class="font-bold text-slate-800">{{ order.carrier }}</span>
                    </div>
                </div>

                <!-- Vendor vs Ship To Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div class="p-3 rounded-lg border border-slate-200">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider block mb-1">Vendor / Supplier</span>
                        <div class="font-bold text-slate-900 text-sm">{{ order.vendor_name }}</div>
                        <div class="text-slate-500 text-[11px] mt-0.5">Manufacturing & Fabrication Div.</div>
                    </div>

                    <div class="p-3 rounded-lg border border-slate-200">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider block mb-1">Ship To (Client Destination)</span>
                        <div class="font-bold text-slate-900 text-sm">{{ order.customer_name }}</div>
                        <div class="text-slate-600 text-[11px] whitespace-pre-line mt-0.5">{{ order.shipping_address }}</div>
                        <div v-if="order.customer_phone" class="text-slate-500 text-[10px] mt-0.5 font-mono">Phone: {{ order.customer_phone }}</div>
                    </div>
                </div>

                <!-- Items Specifications Table -->
                <div class="border border-slate-200 rounded-lg overflow-hidden">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-100/90 text-slate-600 uppercase text-[10px] tracking-wider font-mono border-b border-slate-200">
                                <th class="py-2.5 px-3 w-8 text-center">#</th>
                                <th class="py-2.5 px-3">SKU & Item Name</th>
                                <th class="py-2.5 px-3">Specs & Attributes</th>
                                <th class="py-2.5 px-2 text-center w-12">Qty</th>
                                <th class="py-2.5 px-3 text-right w-24">Unit Cost</th>
                                <th class="py-2.5 px-3 text-right w-24">Total Cost</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(it, idx) in order.items" :key="it.id" class="align-top">
                                <td class="py-2.5 px-3 text-center font-mono text-slate-400 text-[11px]">{{ idx + 1 }}</td>
                                <td class="py-2.5 px-3">
                                    <div class="font-bold text-slate-900 text-[11px]">{{ it.name }}</div>
                                    <div class="text-[10px] font-mono text-teal-700 font-semibold">{{ it.sku }}</div>
                                    <div v-if="it.option" class="text-[10px] text-slate-500 italic">{{ it.option }}</div>
                                </td>
                                <td class="py-2.5 px-3 text-[11px]">
                                    <div v-if="it.attributes?.length" class="space-y-0.5">
                                        <div v-for="att in it.attributes.slice(0, 5)" :key="att.name" class="flex gap-1 text-[10px]">
                                            <span class="text-slate-400 font-mono">{{ att.name }}:</span>
                                            <span class="font-medium text-slate-700">{{ att.value }}</span>
                                        </div>
                                    </div>
                                    <span v-else class="text-slate-400 italic text-[10px]">Standard Specifications</span>
                                </td>
                                <td class="py-2.5 px-2 text-center font-bold font-mono text-slate-900 text-sm">
                                    {{ it.qty_ordered }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono text-slate-700 text-[11px]">
                                    {{ formatCurrency(it.unit_cost) }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900 text-sm">
                                    {{ formatCurrency(it.total_cost) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Financial Totals & Signoff -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-2">
                    <div class="text-xs text-slate-500 space-y-2">
                        <div class="p-3 bg-slate-50 rounded border border-slate-200">
                            <span class="font-bold text-slate-700 block mb-0.5 text-[11px]">Order Instructions & Quality Notes:</span>
                            <p class="text-[10px] leading-relaxed italic text-slate-600">
                                {{ order.order_notes || 'All materials must strictly conform to marine-grade tensile specifications. Pre-inspection required prior to dispatch packaging.' }}
                            </p>
                        </div>

                        <!-- Authorized Signatures -->
                        <div class="pt-6 grid grid-cols-2 gap-4">
                            <div class="border-t border-slate-300 pt-1 text-center">
                                <span class="text-[10px] text-slate-500 font-medium uppercase tracking-wider block">Prepared By</span>
                                <span class="text-[11px] font-bold text-slate-800">Production Controller</span>
                            </div>
                            <div class="border-t border-slate-300 pt-1 text-center">
                                <span class="text-[10px] text-slate-500 font-medium uppercase tracking-wider block">Approved Authority</span>
                                <span class="text-[11px] font-bold text-slate-800">Operations Manager</span>
                            </div>
                        </div>
                    </div>

                    <!-- Right Totals -->
                    <div class="bg-slate-50 p-4 rounded-lg border border-slate-200 space-y-2 text-xs font-mono">
                        <div class="flex justify-between text-slate-600">
                            <span>Subtotal:</span>
                            <span class="font-bold text-slate-900">{{ formatCurrency(order.billing.subtotal) }}</span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Freight / Shipping:</span>
                            <span class="font-bold text-slate-900">{{ formatCurrency(order.billing.shipping) }}</span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Estimated Tax:</span>
                            <span class="font-bold text-slate-900">{{ formatCurrency(order.billing.tax) }}</span>
                        </div>
                        <div v-if="order.billing.discount > 0" class="flex justify-between text-emerald-700">
                            <span>Promotional Discount:</span>
                            <span class="font-bold">-{{ formatCurrency(order.billing.discount) }}</span>
                        </div>
                        <div class="border-t border-slate-300 pt-2 flex justify-between text-sm font-extrabold text-teal-800 font-mono">
                            <span>Total P.O. Amount:</span>
                            <span class="text-base">{{ formatCurrency(order.billing.total) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else class="text-center py-16 text-slate-400">
                <i class="fa-solid fa-file-excel text-3xl mb-2 block"></i>
                No order selected or found in the system.
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style>
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
    }
    .no-print, header, nav, #mainNavbar {
        display: none !important;
    }
    .print-document {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
    }
}
</style>
