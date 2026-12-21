<script setup>
import { ref, computed, watch } from 'vue';
import KpiCapsule from '@/Components/KpiCapsule.vue';

const props = defineProps({
    items: {
        type: Array,
        default: () => [],
    },
    order: {
        type: Object,
        default: () => ({}),
    },
    attachments: {
        type: Array,
        default: () => [],
    },
    shippingCost: {
        type: Number,
        default: 0,
    },
    taxAmount: {
        type: Number,
        default: 0,
    },
    discountAmount: {
        type: Number,
        default: 0,
    },
    orderTotal: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['open-lightbox']);

const selectedIndex = ref(0);
const showAllDims = ref(false);
const activeInfoTab = ref('attributes');

watch(
    () => props.items,
    (list) => {
        if (!list?.length) {
            selectedIndex.value = 0;
            return;
        }
        if (selectedIndex.value >= list.length) selectedIndex.value = 0;
        pickDefaultInfoTab(list[selectedIndex.value]);
    },
    { immediate: true }
);

const activeItem = computed(() => props.items?.[selectedIndex.value] || null);

const selectItem = (idx) => {
    selectedIndex.value = idx;
    showAllDims.value = false;
    pickDefaultInfoTab(props.items[idx]);
};

function pickDefaultInfoTab(item) {
    if (!item) return;
    const cat = item.attributes_categorized || item.dimension_info || {};
    const cg = cat.category_groups || {};
    if (((item.images?.length || 0) + (props.attachments?.length || 0)) > 0) activeInfoTab.value = 'attachments';
    else if ((cg.attributes || []).length > 0) activeInfoTab.value = 'attributes';
    else if ((cg.dimensions || []).length > 0) activeInfoTab.value = 'dimensions';
    else if ((cat.instructions || cg.instructions || []).length > 0) activeInfoTab.value = 'instructions';
    else activeInfoTab.value = 'attributes';
};

const dimEntries = computed(() => {
    const item = activeItem.value;
    if (!item) return [];
    const raw = item.dimension_info?.dimensions_data || item.dimensions_data || {};
    const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    return Object.entries(raw).map(([label, val], idx) => ({
        letter: letters[idx] || String(idx + 1),
        label,
        value: val,
    }));
});

const visibleDims = computed(() => (showAllDims.value ? dimEntries.value : dimEntries.value.slice(0, 6)));
const hiddenDimsCount = computed(() => Math.max(0, dimEntries.value.length - 6));

const catGroups = computed(() => {
    const cat = activeItem.value?.attributes_categorized || activeItem.value?.dimension_info || {};
    return {
        instructions: cat.instructions || cat.category_groups?.instructions || [],
        attributes: cat.category_groups?.attributes || [],
        dimensions: cat.category_groups?.dimensions || [],
        other: [
            ...(cat.category_groups?.options || []),
            ...(cat.category_groups?.pricing || []),
            ...(cat.category_groups?.shipping || []),
        ],
        excluded: cat.excluded_attributes || [],
        uncategorized: cat.uncategorized || [],
    };
});

const totalAttachmentsCount = computed(() => (activeItem.value?.images?.length || 0) + (props.attachments?.length || 0));

const hasInfoTabs = computed(() => (
    catGroups.value.instructions.length +
    catGroups.value.attributes.length +
    catGroups.value.dimensions.length +
    catGroups.value.other.length +
    catGroups.value.excluded.length +
    catGroups.value.uncategorized.length +
    totalAttachmentsCount.value
) > 0);

const itemSubtotal = computed(() => {
    const item = activeItem.value;
    if (!item) return 0;
    return Number(item.source_total_cost ?? item.total_cost ?? 0);
});

const computedOrderSubtotal = computed(() => {
    return (props.items || []).reduce((sum, it) => sum + Number(it.source_total_cost ?? it.total_cost ?? 0), 0);
});

const computedOrderGrandTotal = computed(() => {
    if (props.orderTotal > 0) return props.orderTotal;
    return computedOrderSubtotal.value + props.shippingCost + props.taxAmount - props.discountAmount;
});

const fmt = (v) => '$' + (Number(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const isImg = (p) => /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(String(p || ''));
const isAudio = (p) => /\.(webm|wav|mp3|ogg|m4a|aac)$/i.test(String(p || '')) || String(p || '').includes('voice_note');
const isVideo = (p) => /\.(mp4|mov|mkv|avi)$/i.test(String(p || ''));
const isRush = computed(() => String(props.order?.shipping_priority || '').toLowerCase().includes('rush'));
</script>

<template>
    <div v-if="items.length === 0" class="p-8 text-center bg-white border border-slate-200 rounded-2xl text-slate-400 text-xs">
        No item specifications available for this order.
    </div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-start">
        <!-- LEFT MAIN COLUMN (Selected Item Detail Card matching Image 1 + Image 2) -->
        <div v-if="activeItem" class="lg:col-span-9 space-y-3 min-w-0">
            <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
                <!-- Item Header Banner -->
                <div class="px-4 py-3 bg-amber-50/60 border-b border-amber-200/70 flex flex-wrap items-center justify-between gap-2.5">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="w-7 h-7 rounded-lg bg-amber-700 text-white font-mono font-black text-xs flex items-center justify-center shrink-0 shadow-2xs">
                            #{{ selectedIndex + 1 }}
                        </span>
                        <div class="min-w-0">
                            <h5 class="font-black text-slate-900 text-sm truncate" :title="activeItem.product_name">
                                {{ activeItem.product_name }}
                            </h5>
                            <div v-if="activeItem.sku" class="text-[11px] font-mono text-slate-500 font-semibold">
                                SKU: {{ activeItem.sku }}
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 flex-wrap shrink-0">
                        <KpiCapsule
                            label="Qty"
                            :value="activeItem.qty_ordered || activeItem.qty || 1"
                            :numeric-value="Number(activeItem.qty_ordered || activeItem.qty || 1)"
                            variant="slate"
                        />
                        <KpiCapsule
                            v-if="isRush"
                            label="Rush Order"
                            icon="fa-solid fa-flag"
                            variant="rose"
                            :hide-when-zero="false"
                        />
                    </div>
                </div>

                <!-- Dimensions & Shape Formulation Pills -->
                <div v-if="dimEntries.length > 0" class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 space-y-2.5">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <span class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5 font-mono">
                            <i class="fa-solid fa-shapes text-indigo-600"></i>
                            Dimensions &amp; Shape Formulation ({{ dimEntries.length }} Side{{ dimEntries.length === 1 ? '' : 's' }})
                        </span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <KpiCapsule
                                :label="`${dimEntries.length} Sides Total`"
                                variant="violet"
                                :hide-when-zero="false"
                            />
                            <button
                                v-if="hiddenDimsCount > 0"
                                type="button"
                                @click="showAllDims = !showAllDims"
                                class="h-8 px-3 rounded-full bg-white hover:bg-slate-100 border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer shadow-2xs"
                            >
                                {{ showAllDims ? 'Show Less' : `+${hiddenDimsCount} More` }}
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div
                            v-for="dim in visibleDims"
                            :key="dim.label"
                            class="inline-flex items-center gap-1.5 h-8 px-3 py-1 rounded-full bg-amber-50 border border-amber-300 border-l-4 border-l-amber-600 text-xs font-bold text-amber-950 shadow-2xs"
                        >
                            <span class="w-4 h-4 rounded-full bg-amber-700 text-white font-mono text-[9.5px] font-black inline-flex items-center justify-center shrink-0">
                                {{ dim.letter }}
                            </span>
                            <span class="font-sans text-slate-700">{{ dim.label }}:</span>
                            <span class="font-mono font-black text-slate-950">{{ dim.value }}"</span>
                        </div>
                    </div>
                </div>

                <!-- Fabrication Specifications & Options Table (Read-Only, no delete buttons) -->
                <div class="overflow-x-auto">
                    <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <span class="text-xs font-black text-slate-800 uppercase tracking-wider font-mono flex items-center gap-1.5">
                            <i class="fa-solid fa-table-list text-indigo-600"></i>
                            Fabrication Specifications &amp; Options
                        </span>
                        <span class="text-[11px] font-mono text-slate-500">
                            {{ (activeItem.materials || []).length }} row(s)
                        </span>
                    </div>

                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-100/80 border-b border-slate-200 text-[10px] font-mono font-black uppercase text-slate-600">
                                <th class="py-2.5 px-4">Component / Accessory</th>
                                <th class="py-2.5 px-3">Specification</th>
                                <th class="py-2.5 px-3">Reference / Catalog Code</th>
                                <th class="py-2.5 px-3 text-right">Quantity</th>
                                <th class="py-2.5 px-3 text-right">Unit Cost</th>
                                <th class="py-2.5 px-4 text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="(m, mIdx) in (activeItem.materials || [])"
                                :key="mIdx"
                                class="hover:bg-slate-50/70 transition"
                            >
                                <td class="py-2.5 px-4 font-bold text-slate-900">{{ m.name }}</td>
                                <td class="py-2.5 px-3 text-slate-700">{{ m.value || '—' }}</td>
                                <td class="py-2.5 px-3 font-mono text-[11px] text-slate-500">{{ m.sku || '—' }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-800">
                                    {{ m.qty ?? 1 }} <span class="text-[10px] text-slate-400 font-normal">{{ m.uom || 'pcs' }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono text-slate-700">
                                    {{ Number(m.unit_cost) > 0 ? fmt(m.unit_cost) : 'Included' }}
                                </td>
                                <td class="py-2.5 px-4 text-right font-mono font-black text-slate-900">
                                    {{ fmt(m.total_cost || 0) }}
                                </td>
                            </tr>
                            <tr v-if="!activeItem.materials || activeItem.materials.length === 0">
                                <td colspan="6" class="py-6 text-center text-slate-400 italic">
                                    No fabrication components listed for this item.
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Table Footer Summary -->
                    <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-3 text-xs font-mono">
                        <span class="px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">
                            Subtotal ({{ activeItem.qty_ordered || activeItem.qty || 1 }} pcs): <strong class="text-emerald-950">{{ fmt(itemSubtotal) }}</strong>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Categorized Attributes / Dimensions / Photos & Attachments Pill Bar (Image 2 Style) -->
            <div v-if="hasInfoTabs" class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
                <div class="px-3 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
                    <button
                        v-if="catGroups.attributes.length > 0"
                        type="button"
                        @click="activeInfoTab = 'attributes'"
                        :class="[
                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                            activeInfoTab === 'attributes' ? 'bg-sky-100 text-sky-900 border-sky-400' : 'bg-sky-50/90 text-sky-800 border-sky-200 hover:bg-sky-100'
                        ]"
                    >
                        <span class="w-5 h-5 rounded-md bg-sky-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-palette"></i></span>
                        <span class="uppercase tracking-wide leading-none">Attributes</span>
                        <span class="w-px h-4 bg-sky-200"></span>
                        <span class="font-mono font-black leading-none">{{ catGroups.attributes.length }}</span>
                    </button>

                    <button
                        v-if="catGroups.dimensions.length > 0"
                        type="button"
                        @click="activeInfoTab = 'dimensions'"
                        :class="[
                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                            activeInfoTab === 'dimensions' ? 'bg-purple-100 text-purple-900 border-purple-400' : 'bg-purple-50/90 text-purple-800 border-purple-200 hover:bg-purple-100'
                        ]"
                    >
                        <span class="w-5 h-5 rounded-md bg-purple-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-ruler-combined"></i></span>
                        <span class="uppercase tracking-wide leading-none">Dimensions</span>
                        <span class="w-px h-4 bg-purple-200"></span>
                        <span class="font-mono font-black leading-none">{{ catGroups.dimensions.length }}</span>
                    </button>

                    <button
                        v-if="catGroups.instructions.length > 0"
                        type="button"
                        @click="activeInfoTab = 'instructions'"
                        :class="[
                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                            activeInfoTab === 'instructions' ? 'bg-indigo-100 text-indigo-900 border-indigo-400' : 'bg-indigo-50/90 text-indigo-800 border-indigo-200 hover:bg-indigo-100'
                        ]"
                    >
                        <span class="w-5 h-5 rounded-md bg-indigo-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-note-sticky"></i></span>
                        <span class="uppercase tracking-wide leading-none">Notes &amp; Files</span>
                        <span class="w-px h-4 bg-indigo-200"></span>
                        <span class="font-mono font-black leading-none">{{ catGroups.instructions.length }}</span>
                    </button>

                    <button
                        v-if="catGroups.other.length > 0"
                        type="button"
                        @click="activeInfoTab = 'other'"
                        :class="[
                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                            activeInfoTab === 'other' ? 'bg-slate-200 text-slate-900 border-slate-400' : 'bg-slate-50 text-slate-800 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        <span class="w-5 h-5 rounded-md bg-slate-700 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-tags"></i></span>
                        <span class="uppercase tracking-wide leading-none">Other</span>
                        <span class="w-px h-4 bg-slate-300"></span>
                        <span class="font-mono font-black leading-none">{{ catGroups.other.length }}</span>
                    </button>

                    <button
                        v-if="catGroups.uncategorized.length > 0"
                        type="button"
                        @click="activeInfoTab = 'uncategorized'"
                        :class="[
                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                            activeInfoTab === 'uncategorized' ? 'bg-amber-100 text-amber-900 border-amber-400' : 'bg-amber-50/90 text-amber-800 border-amber-200 hover:bg-amber-100'
                        ]"
                    >
                        <span class="w-5 h-5 rounded-md bg-amber-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-circle-question"></i></span>
                        <span class="uppercase tracking-wide leading-none">Unmatched</span>
                        <span class="w-px h-4 bg-amber-200"></span>
                        <span class="font-mono font-black leading-none">{{ catGroups.uncategorized.length }}</span>
                    </button>

                    <button
                        v-if="totalAttachmentsCount > 0"
                        type="button"
                        @click="activeInfoTab = 'attachments'"
                        :class="[
                            'ml-auto h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                            activeInfoTab === 'attachments' ? 'bg-teal-100 text-teal-900 border-teal-400' : 'bg-teal-50/90 text-teal-800 border-teal-200 hover:bg-teal-100'
                        ]"
                    >
                        <span class="w-5 h-5 rounded-md bg-teal-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-camera"></i></span>
                        <span class="uppercase tracking-wide leading-none">Photos &amp; Attachments</span>
                        <span class="w-px h-4 bg-teal-200"></span>
                        <span class="font-mono font-black leading-none">{{ totalAttachmentsCount }}</span>
                    </button>
                </div>

                <div class="p-3 text-xs">
                    <div v-if="activeInfoTab === 'attributes'" class="flex flex-wrap gap-2">
                        <div v-for="(entry, i) in catGroups.attributes" :key="i" class="px-2.5 py-1.5 rounded-lg bg-sky-50 border border-sky-200">
                            <span class="font-bold text-sky-800">{{ entry.name }}:</span>
                            <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                        </div>
                    </div>

                    <div v-else-if="activeInfoTab === 'dimensions'" class="flex flex-wrap gap-2">
                        <div v-for="(entry, i) in catGroups.dimensions" :key="i" class="px-2.5 py-1.5 rounded-lg bg-purple-50 border border-purple-200 font-mono">
                            <span class="font-bold text-purple-800">{{ entry.name }}:</span>
                            <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                        </div>
                    </div>

                    <div v-else-if="activeInfoTab === 'instructions'" class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <div v-for="(entry, i) in catGroups.instructions" :key="i" class="p-2.5 rounded-lg bg-indigo-50/70 border border-indigo-200">
                            <div class="text-[10px] font-bold uppercase text-indigo-700">{{ entry.name }}</div>
                            <div class="mt-0.5 text-slate-800 break-all whitespace-pre-wrap">{{ entry.value || '—' }}</div>
                        </div>
                    </div>

                    <div v-else-if="activeInfoTab === 'other'" class="flex flex-wrap gap-2">
                        <div v-for="(entry, i) in catGroups.other" :key="i" class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200">
                            <span class="font-bold text-slate-700">{{ entry.name }}:</span>
                            <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                        </div>
                    </div>

                    <div v-else-if="activeInfoTab === 'uncategorized'" class="flex flex-wrap gap-2">
                        <div v-for="(entry, i) in catGroups.uncategorized" :key="i" class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200">
                            <span class="font-bold text-amber-900">{{ entry.name }}:</span>
                            <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                        </div>
                    </div>

                    <div v-else-if="activeInfoTab === 'attachments'" class="space-y-3">
                        <div v-if="activeItem.images && activeItem.images.length" class="flex flex-wrap gap-2.5">
                            <div
                                v-for="(img, idx) in activeItem.images"
                                :key="idx"
                                class="relative group w-20 h-20 rounded-xl overflow-hidden border border-slate-200 bg-white shadow-2xs"
                            >
                                <img :src="img.path" @click="emit('open-lightbox', img.path)" class="w-full h-full object-cover cursor-pointer" />
                                <span v-if="img.is_primary" class="absolute top-1 left-1 bg-emerald-600 text-white text-[8px] font-black px-1 rounded">Primary</span>
                                <a :href="img.path" download @click.stop class="absolute bottom-1 right-1 w-5 h-5 rounded-full bg-slate-900/75 hover:bg-teal-600 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition">
                                    <i class="fa-solid fa-download text-[8px]"></i>
                                </a>
                            </div>
                        </div>

                        <div v-if="attachments.length" class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div v-for="(att, idx) in attachments" :key="idx" class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-slate-800 truncate">{{ att.name }}</div>
                                        <div class="text-[10px] text-slate-400">{{ att.changed_by_name }} <span v-if="att.stage_name">&bull; {{ att.stage_name }}</span></div>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <a :href="att.path" target="_blank" class="h-6 px-2 rounded-full bg-white hover:bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-700 inline-flex items-center gap-1">
                                            <i class="fa-solid fa-eye text-[9px]"></i> View
                                        </a>
                                        <a :href="att.path" download class="h-6 px-2 rounded-full bg-teal-600 hover:bg-teal-700 text-[10px] font-bold text-white inline-flex items-center gap-1">
                                            <i class="fa-solid fa-download text-[9px]"></i>
                                        </a>
                                    </div>
                                </div>
                                <audio v-if="isAudio(att.path || att.name)" :src="att.path" controls class="w-full h-8"></audio>
                                <video v-else-if="isVideo(att.path || att.name)" :src="att.path" controls class="w-full max-h-48 rounded-lg bg-slate-900"></video>
                                <img v-else-if="isImg(att.path || att.name)" :src="att.path" @click="emit('open-lightbox', att.path)" class="max-h-32 rounded-lg border border-slate-200 bg-white object-contain cursor-pointer" />
                                <div v-if="att.transcript && isAudio(att.path || att.name)" class="p-2 rounded-lg bg-white border border-slate-200 text-[11px] text-slate-700">
                                    <span class="text-[9px] font-bold uppercase text-teal-700 block mb-0.5">Transcript</span>
                                    <span class="whitespace-pre-wrap">{{ att.transcript }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR (Order Items Selector + Shipping & Order Summary) -->
        <div class="lg:col-span-3 space-y-3 lg:sticky lg:top-2">
            <!-- Order Items Selector -->
            <div class="bg-white border border-slate-200 rounded-2xl p-3 shadow-xs space-y-2">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <div>
                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                            <i class="fa-solid fa-list-check text-indigo-600"></i>
                            Order Items ({{ items.length }})
                        </h4>
                        <p class="text-[10px] text-slate-400 mt-0.5">Click to select item</p>
                    </div>
                </div>

                <div class="space-y-1.5 max-h-[300px] overflow-y-auto pr-0.5">
                    <button
                        v-for="(it, idx) in items"
                        :key="it.id || idx"
                        type="button"
                        @click="selectItem(idx)"
                        :class="[
                            'w-full text-left p-2.5 rounded-xl border transition cursor-pointer',
                            selectedIndex === idx ? 'bg-indigo-50/70 border-indigo-400 ring-1 ring-indigo-400/30 shadow-2xs' : 'bg-white border-slate-200 hover:bg-slate-50'
                        ]"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span
                                    :class="selectedIndex === idx ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-700'"
                                    class="w-5 h-5 rounded-md font-mono font-black text-[10px] flex items-center justify-center shrink-0"
                                >
                                    #{{ idx + 1 }}
                                </span>
                                <span class="text-xs font-bold text-slate-900 truncate">{{ it.product_name }}</span>
                            </div>
                            <span
                                v-if="it.saved_costing"
                                class="shrink-0 inline-flex items-center justify-center w-5 h-5 rounded-full bg-emerald-100 text-emerald-700 border border-emerald-200"
                                title="Costing validated & saved"
                            >
                                <i class="fa-solid fa-shield-check text-[10px]"></i>
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-1.5 mt-1.5 text-[10.5px] font-mono">
                            <span class="text-slate-500 shrink-0">Qty: {{ it.qty_ordered || it.qty || 1 }}</span>
                            <span
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[10px] font-bold truncate"
                                :class="
                                    (Number(it.source_total_cost || 0) > 0 && Math.abs(Number(it.source_total_cost || 0) - Number(it.total_cost || 0)) > 0.01)
                                        ? 'bg-rose-50 text-rose-800 border-rose-300'
                                        : (it.saved_costing
                                            ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                                            : 'bg-amber-50 text-amber-800 border-amber-300')
                                "
                                :title="
                                    (Number(it.source_total_cost || 0) > 0 && Math.abs(Number(it.source_total_cost || 0) - Number(it.total_cost || 0)) > 0.01)
                                        ? 'Cost conflict between Order price and Calculated cost'
                                        : (it.saved_costing ? 'Matches and saved' : 'Matches order price, pending save')
                                "
                            >
                                <i
                                    class="fa-solid text-[9px]"
                                    :class="
                                        (Number(it.source_total_cost || 0) > 0 && Math.abs(Number(it.source_total_cost || 0) - Number(it.total_cost || 0)) > 0.01)
                                            ? 'fa-circle-exclamation text-rose-600'
                                            : (it.saved_costing
                                                ? 'fa-circle-check text-emerald-600'
                                                : 'fa-circle-dot text-amber-600')
                                    "
                                ></i>
                                <span>Order: {{ fmt(it.source_total_cost ?? 0) }} | Calc: {{ fmt(it.total_cost ?? 0) }}</span>
                            </span>
                        </div>
                    </button>
                </div>
            </div>

            <!-- Shipping & Order Summary -->
            <div class="bg-white border border-slate-200 rounded-2xl p-3.5 shadow-xs space-y-2.5 text-xs">
                <h4 class="text-[11px] font-black text-slate-600 uppercase tracking-wider border-b border-slate-100 pb-2">
                    Shipping &amp; Order Summary
                </h4>
                <div class="space-y-0.5">
                    <div class="font-bold text-slate-900">{{ order?.customer_name || 'Customer' }}</div>
                    <div class="text-[11px] text-slate-500 whitespace-pre-line leading-relaxed">
                        {{ (order?.shipping_address || 'No shipping address').replace(/\|/g, '\n') }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 space-y-1 font-mono text-[11px]">
                    <div class="flex justify-between text-slate-600">
                        <span>Subtotal:</span>
                        <span class="font-bold text-slate-800">{{ fmt(computedOrderSubtotal) }}</span>
                    </div>
                    <div v-if="discountAmount > 0" class="flex justify-between text-rose-600">
                        <span>Discount:</span>
                        <span class="font-bold">-{{ fmt(discountAmount) }}</span>
                    </div>
                    <div v-if="shippingCost > 0" class="flex justify-between text-slate-600">
                        <span>Shipping:</span>
                        <span class="font-bold text-slate-800">{{ fmt(shippingCost) }}</span>
                    </div>
                    <div v-if="taxAmount > 0" class="flex justify-between text-slate-600">
                        <span>Tax:</span>
                        <span class="font-bold text-slate-800">{{ fmt(taxAmount) }}</span>
                    </div>
                    <div class="pt-1.5 border-t border-slate-200 flex justify-between text-sm font-black">
                        <span class="text-slate-900">Total:</span>
                        <span class="text-emerald-700">{{ fmt(computedOrderGrandTotal) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
