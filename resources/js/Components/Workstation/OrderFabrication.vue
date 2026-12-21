<script setup>
import { computed } from 'vue';

const props = defineProps({
    stitchingItems: {
        type: Array,
        default: () => [],
    },
    bomItems: {
        type: Array,
        default: () => [],
    },
    hideFinancials: {
        type: Boolean,
        default: false,
    },
    isSaving: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['save-fabrication']);

const totalStitchingCost = computed(() => {
    return props.stitchingItems.reduce((acc, it) => acc + (parseFloat(it.cost_amount) || 0), 0);
});

const handleTypeChange = (item) => {
    item.unit_rate = item.cover_type === 'oversized' ? 1320 : 660;
    item.cost_amount = item.unit_rate * (item.qty || 1);
};

const submitFabrication = () => {
    emit('save-fabrication', {
        items: props.stitchingItems,
    });
};
</script>

<template>
    <div class="space-y-4">
        <!-- Header -->
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-xs flex flex-wrap items-center justify-between gap-3">
            <div>
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-scissors text-indigo-600"></i>
                    Fabrication, Stitching &amp; Materials Cost Validation
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Industrial sewing calculations, standard vs oversized cover lengths, and fabrication rates.
                </p>
            </div>

            <button 
                type="button" 
                @click="submitFabrication"
                :disabled="isSaving"
                class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl transition shadow-xs flex items-center gap-1.5 active:scale-95 cursor-pointer"
            >
                <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                <i v-else class="fa-solid fa-floppy-disk text-xs"></i>
                <span>Save Fabrication</span>
            </button>
        </div>

        <!-- Stitching Items Table -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <div class="p-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                    Stitching Line Items ({{ stitchingItems.length }})
                </span>
                <span v-if="!hideFinancials" class="text-xs font-mono font-bold text-indigo-700">
                    Total: PKR {{ totalStitchingCost.toLocaleString() }}
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50/50 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3">Item / SKU</th>
                            <th class="py-2.5 px-3 text-center">Qty</th>
                            <th class="py-2.5 px-3">Cover Length (in)</th>
                            <th class="py-2.5 px-3">Type</th>
                            <th v-if="!hideFinancials" class="py-2.5 px-3">Unit Rate</th>
                            <th v-if="!hideFinancials" class="py-2.5 px-3 text-right">Cost (PKR)</th>
                            <th class="py-2.5 px-3">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="stitchingItems.length === 0">
                            <td colspan="7" class="p-6 text-center text-slate-400">
                                No stitching line items available for this order.
                            </td>
                        </tr>
                        <tr 
                            v-for="(item, idx) in stitchingItems" 
                            :key="item.item_id || idx"
                            class="hover:bg-slate-50 transition"
                        >
                            <td class="py-2.5 px-3">
                                <div class="font-bold text-slate-900 text-xs">{{ item.product_name }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">{{ item.sku }}</div>
                            </td>

                            <td class="py-2.5 px-3 text-center font-bold text-slate-700">
                                {{ item.qty || 1 }}
                            </td>

                            <td class="py-2.5 px-3">
                                <input 
                                    v-model.number="item.cover_length"
                                    type="number" 
                                    step="0.5" 
                                    class="w-24 text-xs py-1 px-2 bg-slate-50 border border-slate-200 rounded-lg font-mono font-bold text-slate-800"
                                />
                            </td>

                            <td class="py-2.5 px-3">
                                <select 
                                    v-model="item.cover_type"
                                    @change="handleTypeChange(item)"
                                    class="text-xs py-1 px-2 bg-slate-50 border border-slate-200 rounded-lg font-bold text-slate-800 cursor-pointer"
                                >
                                    <option value="standard">Standard (&lt; 72")</option>
                                    <option value="oversized">Oversized (&ge; 72")</option>
                                </select>
                            </td>

                            <td v-if="!hideFinancials" class="py-2.5 px-3 font-mono text-slate-700">
                                PKR {{ item.unit_rate }}
                            </td>

                            <td v-if="!hideFinancials" class="py-2.5 px-3 text-right font-mono font-black text-slate-900">
                                PKR {{ (item.cost_amount || 0).toLocaleString() }}
                            </td>

                            <td class="py-2.5 px-3">
                                <input 
                                    v-model="item.notes"
                                    type="text" 
                                    placeholder="Stitching notes..."
                                    class="w-full text-xs py-1 px-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-700"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
