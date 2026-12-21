<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    heatweldItems: {
        type: Array,
        default: () => [],
    },
    heatweldRate: {
        type: Number,
        default: 12.0,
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

const emit = defineEmits(['save-heatweld']);

const localRate = ref(props.heatweldRate || 12.0);
const allUnlocked = ref(false);

const toggleAllUnlock = () => {
    allUnlocked.value = !allUnlocked.value;
};

const totalHeatWeldCost = computed(() => {
    return props.heatweldItems.reduce((acc, it) => acc + (parseFloat(it.cost_amount) || 0), 0);
});

const submitHeatWeld = () => {
    emit('save-heatweld', {
        items: props.heatweldItems,
        rate: localRate.value,
    });
};
</script>

<template>
    <div class="space-y-4">
        <!-- Header -->
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-xs flex flex-wrap items-center justify-between gap-3">
            <div>
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-fire-burner text-amber-500"></i>
                    Heat Welding Seams &amp; Sealing Specifications
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Configure thermal seam welding lengths, weld station unit rates, and automated cost calculations.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <button 
                    type="button" 
                    @click="toggleAllUnlock"
                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition flex items-center gap-1.5 cursor-pointer"
                    :class="allUnlocked 
                        ? 'bg-amber-50 text-amber-800 border-amber-300' 
                        : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-200'"
                >
                    <i :class="allUnlocked ? 'fa-solid fa-lock-open text-amber-600' : 'fa-solid fa-lock text-slate-400'"></i>
                    <span>{{ allUnlocked ? 'Locked Fields Open' : 'Unlock Override' }}</span>
                </button>

                <button 
                    type="button" 
                    @click="submitHeatWeld"
                    :disabled="isSaving"
                    class="px-4 py-1.5 bg-amber-600 hover:bg-amber-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl transition shadow-xs flex items-center gap-1.5 active:scale-95 cursor-pointer"
                >
                    <i v-if="isSaving" class="fa-solid fa-spinner fa-spin"></i>
                    <i v-else class="fa-solid fa-floppy-disk text-xs"></i>
                    <span>Save Heat Weld</span>
                </button>
            </div>
        </div>

        <!-- Table of Heat Weld Items -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="py-2.5 px-3">Item / SKU</th>
                            <th class="py-2.5 px-3 text-center">Qty</th>
                            <th class="py-2.5 px-3">Weld Length (in)</th>
                            <th v-if="!hideFinancials" class="py-2.5 px-3">Unit Rate</th>
                            <th v-if="!hideFinancials" class="py-2.5 px-3 text-right">Cost Total</th>
                            <th class="py-2.5 px-3">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="heatweldItems.length === 0">
                            <td colspan="6" class="p-6 text-center text-slate-400">
                                No heat welding line items found for this order.
                            </td>
                        </tr>
                        <tr 
                            v-for="(item, idx) in heatweldItems" 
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
                                    v-model.number="item.weld_length"
                                    type="number" 
                                    step="0.1" 
                                    :disabled="!allUnlocked"
                                    class="w-24 text-xs py-1 px-2 bg-slate-50 border border-slate-200 rounded-lg font-mono font-bold text-slate-800 disabled:opacity-70"
                                />
                            </td>

                            <td v-if="!hideFinancials" class="py-2.5 px-3 font-mono text-slate-700">
                                ${{ localRate }} / in
                            </td>

                            <td v-if="!hideFinancials" class="py-2.5 px-3 text-right font-mono font-black text-slate-900">
                                ${{ (item.cost_amount || 0).toFixed(2) }}
                            </td>

                            <td class="py-2.5 px-3">
                                <input 
                                    v-model="item.notes"
                                    type="text" 
                                    placeholder="Heat weld notes..."
                                    class="w-full text-xs py-1 px-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-700"
                                />
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="!hideFinancials && heatweldItems.length > 0" class="bg-slate-50/80 border-t border-slate-200 font-bold">
                        <tr>
                            <td colspan="4" class="py-2.5 px-3 text-right text-xs uppercase text-slate-600 font-black">
                                Total Heat Welding Cost:
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-black text-amber-700 text-sm">
                                ${{ totalHeatWeldCost.toFixed(2) }}
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</template>
