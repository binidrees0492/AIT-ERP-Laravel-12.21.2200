<script setup>
import { ref, watch, computed } from 'vue';

const props = defineProps({
    order: {
        type: Object,
        default: () => ({}),
    },
    isSaving: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['save-logistics']);

const form = ref({
    carrier: props.order?.carrier || '',
    tracking_number: props.order?.tracking_number || '',
    shipment_date: props.order?.shipment_date || '',
    estimated_delivery: props.order?.estimated_delivery || '',
    order_status: props.order?.order_status || '',
    notes: '',
});

watch(() => props.order, (o) => {
    if (o) {
        form.value.carrier = o.carrier || '';
        form.value.tracking_number = o.tracking_number || '';
        form.value.shipment_date = o.shipment_date || '';
        form.value.estimated_delivery = o.estimated_delivery || '';
        form.value.order_status = o.order_status || '';
    }
}, { immediate: true });

const trackingUrl = computed(() => {
    const num = form.value.tracking_number?.trim();
    if (!num) return null;
    const c = (form.value.carrier || '').toLowerCase();
    if (c.includes('fedex')) return `https://www.fedex.com/fedextrack/?trknbr=${num}`;
    if (c.includes('ups')) return `https://www.ups.com/track?tracknum=${num}`;
    if (c.includes('usps')) return `https://tools.usps.com/go/TrackConfirmAction?tLabels=${num}`;
    if (c.includes('dhl')) return `https://www.dhl.com/en/express/tracking.html?AWB=${num}`;
    return null;
});

const submitLogistics = () => {
    emit('save-logistics', { ...form.value });
};
</script>

<template>
    <div class="space-y-4">
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs space-y-4 max-w-3xl">
            <div class="border-b border-slate-100 pb-2">
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-truck-fast text-indigo-600"></i>
                    Shipment Information &amp; Delivery Logistics
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Record carrier courier service, tracking numbers, dispatch dates, and delivery estimates.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Carrier -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Shipping Carrier
                    </label>
                    <select 
                        v-model="form.carrier"
                        class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 cursor-pointer focus:bg-white focus:ring-1 focus:ring-indigo-500"
                    >
                        <option value="">— Select Carrier —</option>
                        <option value="FedEx">FedEx</option>
                        <option value="UPS">UPS</option>
                        <option value="USPS">USPS</option>
                        <option value="DHL">DHL Express</option>
                        <option value="Freight">Freight Logistics</option>
                        <option value="Local Courier">Local Courier</option>
                    </select>
                </div>

                <!-- Tracking Number -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                            Tracking Number
                        </label>
                        <a 
                            v-if="trackingUrl" 
                            :href="trackingUrl" 
                            target="_blank" 
                            class="text-[10px] text-indigo-600 font-bold hover:underline flex items-center gap-1"
                        >
                            <span>Track Package</span>
                            <i class="fa-solid fa-arrow-up-right-from-square text-[8px]"></i>
                        </a>
                    </div>
                    <div class="relative">
                        <input 
                            v-model="form.tracking_number"
                            type="text" 
                            placeholder="e.g. 782498214812"
                            class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-900 focus:bg-white focus:ring-1 focus:ring-indigo-500"
                        />
                        <i class="fa-solid fa-barcode absolute right-3 top-2.5 text-slate-400"></i>
                    </div>
                </div>

                <!-- Shipment Date -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Shipment Date
                    </label>
                    <input 
                        v-model="form.shipment_date"
                        type="date"
                        class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:bg-white focus:ring-1 focus:ring-indigo-500"
                    />
                </div>

                <!-- Estimated Delivery -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Estimated Delivery Date
                    </label>
                    <input 
                        v-model="form.estimated_delivery"
                        type="date"
                        class="w-full text-xs py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:bg-white focus:ring-1 focus:ring-indigo-500"
                    />
                </div>

                <!-- Shipping Address Snapshot -->
                <div class="md:col-span-2 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1">
                        Destination Shipping Address:
                    </span>
                    <div class="font-medium text-slate-800 leading-relaxed">
                        {{ order.shipping_address || 'No destination shipping address provided on order.' }}
                    </div>
                </div>

                <!-- Logistics Notes -->
                <div class="md:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Dispatch &amp; Handling Notes
                    </label>
                    <textarea 
                        v-model="form.notes"
                        rows="2"
                        placeholder="Packaging details, driver pickup instructions, priority tags..."
                        class="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-1 focus:ring-indigo-500"
                    ></textarea>
                </div>
            </div>

            <div class="pt-2 flex justify-end border-t border-slate-100">
                <button 
                    type="button" 
                    @click="submitLogistics" 
                    :disabled="isSaving"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl transition shadow-xs flex items-center gap-1.5 active:scale-95 cursor-pointer"
                >
                    <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                    <i v-else class="fa-solid fa-floppy-disk text-xs"></i>
                    <span>Save Shipment Information</span>
                </button>
            </div>
        </div>
    </div>
</template>
