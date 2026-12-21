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
        router.visit(route('printables.ps', { order_number: selectedOrderNumber.value }));
    }
};

const triggerPrint = () => {
    window.print();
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
    <Head :title="`Packing Slip ${order?.order_number || ''}`" />

    <AuthenticatedLayout>
        <!-- Top Toolbar (Hidden on print) -->
        <template #header>
            <div class="no-print flex items-center justify-between w-full">
                <div class="flex items-center gap-3">
                    <h1 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                        <i class="fa-solid fa-box-open text-teal-600"></i>
                        <span>Package & Shipping Packing Slip</span>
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
                        <i class="fa-solid fa-print"></i> Print Slip
                    </button>
                </div>
            </div>
        </template>

        <div class="max-w-[900px] mx-auto pb-12">
            <div v-if="order" class="print-document bg-white border border-slate-200 rounded-xl p-8 sm:p-10 shadow-sm text-slate-900 font-sans space-y-6">
                <!-- Header: Return Info & Packing Slip Title -->
                <div class="flex items-start justify-between border-b border-slate-200 pb-5">
                    <div>
                        <div class="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                            <i class="fa-solid fa-boxes-packing text-teal-600"></i>
                            <span>{{ order.company.name }}</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Logistics & Fulfillment Center<br>
                            {{ order.company.address }}
                        </p>
                    </div>

                    <div class="text-right">
                        <span class="inline-block px-3 py-1 bg-slate-900 text-white font-extrabold text-sm tracking-wider uppercase rounded">
                            PACKING SLIP
                        </span>
                        <div class="mt-2 text-xs font-mono">
                            <span class="text-slate-400">Order #: </span>
                            <span class="font-bold text-teal-700 text-sm">{{ order.order_number }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            Slip ID: PS-{{ order.order_number }}
                        </div>
                    </div>
                </div>

                <!-- Shipping Destination & Carrier Meta -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">DELIVERY ADDRESS (SHIP TO)</span>
                        <div class="font-bold text-slate-900 text-sm">{{ order.customer_name }}</div>
                        <div class="text-slate-700 text-xs whitespace-pre-line leading-relaxed">{{ order.shipping_address }}</div>
                        <div v-if="order.customer_phone" class="text-slate-500 font-mono text-[11px] pt-1">Tel: {{ order.customer_phone }}</div>
                    </div>

                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 space-y-1.5 font-mono text-xs">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block font-sans">SHIPMENT & ROUTING DETAILS</span>
                        <div class="flex justify-between border-b border-slate-200/60 pb-1">
                            <span class="text-slate-500">Shipping Date:</span>
                            <span class="font-bold text-slate-800">{{ formatDate(order.order_date) }}</span>
                        </div>
                        <div class="flex justify-between border-b border-slate-200/60 pb-1">
                            <span class="text-slate-500">Carrier / Service:</span>
                            <span class="font-bold text-slate-800">{{ order.carrier }} ({{ order.shipping_method }})</span>
                        </div>
                        <div class="flex justify-between border-b border-slate-200/60 pb-1">
                            <span class="text-slate-500">Tracking Code:</span>
                            <span class="font-bold text-teal-800">{{ order.tracking_number || 'TRK-' + order.order_number }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Shipping Priority:</span>
                            <span class="font-bold" :class="order.shipping_priority.includes('Rush') ? 'text-rose-600' : 'text-slate-800'">
                                {{ order.shipping_priority }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Package Items Checklist Table -->
                <div class="border border-slate-200 rounded-lg overflow-hidden">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-100/90 text-slate-600 uppercase text-[10px] tracking-wider font-mono border-b border-slate-200">
                                <th class="py-2.5 px-3 w-8 text-center">#</th>
                                <th class="py-2.5 px-3">SKU & Item Name</th>
                                <th class="py-2.5 px-3">Variant / Specifications</th>
                                <th class="py-2.5 px-2 text-center w-16">Ordered</th>
                                <th class="py-2.5 px-2 text-center w-16 bg-slate-200/50">Shipped</th>
                                <th class="py-2.5 px-2 text-center w-16">Backorder</th>
                                <th class="py-2.5 px-3 text-center w-14">Check</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-sans">
                            <tr v-for="(it, idx) in order.items" :key="it.id" class="align-top">
                                <td class="py-2.5 px-3 text-center font-mono text-slate-400 text-[11px]">{{ idx + 1 }}</td>
                                <td class="py-2.5 px-3">
                                    <div class="font-bold text-slate-900 text-[11px]">{{ it.name }}</div>
                                    <div class="text-[10px] font-mono text-teal-700 font-semibold">{{ it.sku }}</div>
                                </td>
                                <td class="py-2.5 px-3 text-[11px]">
                                    <div v-if="it.option" class="text-slate-700 font-medium">{{ it.option }}</div>
                                    <div v-if="it.attributes?.length" class="space-y-0.5 mt-0.5">
                                        <div v-for="att in it.attributes.slice(0, 3)" :key="att.name" class="flex gap-1 text-[10px] text-slate-500">
                                            <span>{{ att.name }}:</span>
                                            <span class="font-semibold text-slate-700">{{ att.value }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-2.5 px-2 text-center font-bold font-mono text-slate-700 text-sm">
                                    {{ it.qty_ordered }}
                                </td>
                                <td class="py-2.5 px-2 text-center font-extrabold font-mono text-emerald-800 text-sm bg-emerald-50/40">
                                    {{ it.qty_shipped || it.qty_ordered }}
                                </td>
                                <td class="py-2.5 px-2 text-center font-bold font-mono text-slate-400 text-xs">
                                    {{ it.qty_backordered }}
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    <div class="w-4 h-4 rounded border border-slate-400 inline-block"></div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Packaging Notes & Warehouse QC Signoff -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-4 border-t border-slate-200">
                    <div class="space-y-2 text-xs">
                        <span class="font-bold text-slate-700 block text-[11px]">Receiving & Inspection Notice:</span>
                        <p class="text-[11px] text-slate-600 leading-relaxed">
                            Please verify contents upon delivery. If any package damage or quantity discrepancy is noticed, please report within 48 hours referencing Order <strong class="font-mono text-slate-900">#{{ order.order_number }}</strong>.
                        </p>
                    </div>

                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-4 text-center">
                            <div class="border-t border-slate-300 pt-1">
                                <span class="text-[10px] text-slate-500 font-medium uppercase tracking-wider block">Packed & Verified By</span>
                                <span class="text-[11px] font-bold text-slate-800 font-mono">Store Dispatch Agent</span>
                            </div>
                            <div class="border-t border-slate-300 pt-1">
                                <span class="text-[10px] text-slate-500 font-medium uppercase tracking-wider block">Quality Signoff</span>
                                <span class="text-[11px] font-bold text-slate-800 font-mono">QC Passed ✓</span>
                            </div>
                        </div>

                        <!-- Barcode Simulation for logistics scanning -->
                        <div class="text-center pt-2">
                            <div class="inline-block tracking-[6px] font-mono font-extrabold text-lg text-slate-800 border-b border-t border-slate-800 px-4 py-0.5">
                                *{{ order.order_number }}*
                            </div>
                            <div class="text-[9px] text-slate-400 font-mono mt-0.5">AIT SCAN ID: {{ order.order_number }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else class="text-center py-16 text-slate-400">
                <i class="fa-solid fa-box-open text-3xl mb-2 block"></i>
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
