<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    stages: {
        type: Array,
        default: () => [],
    },
    completedStageIds: {
        type: Array,
        default: () => [],
    },
    history: {
        type: Array,
        default: () => [],
    },
    orderNumber: {
        type: String,
        default: '',
    },
});

const filterType = ref('all');
const activeAttachmentEvent = ref(null);

const isImageFile = (p) => /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(String(p || ''));
const isAudioFile = (p) => /\.(webm|wav|mp3|ogg|m4a|aac)$/i.test(String(p || '')) || String(p || '').includes('voice_note');
const isVideoFile = (p) => /\.(mp4|mov|mkv|avi|webm)$/i.test(String(p || '')) && !String(p || '').includes('voice_note');

const auditEvents = computed(() => {
    const list = props.history || [];
    if (filterType.value === 'all') return list;
    if (filterType.value === 'stage') {
        return list.filter((h) => h.description?.toLowerCase().includes('stage') || h.stage_name);
    }
    if (filterType.value === 'note') {
        return list.filter((h) => !h.description?.toLowerCase().includes('stage transitioned'));
    }
    return list;
});

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    try {
        const d = new Date(dateStr);
        return d.toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });
    } catch (e) {
        return dateStr;
    }
};
</script>

<template>
    <div class="space-y-4">
        <!-- Header -->
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-xs flex flex-wrap items-center justify-between gap-3">
            <div>
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-shield-halved text-indigo-600"></i>
                    Order Audit Information &amp; Production Verification Trail
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Immutable security log of stage transitions, completed milestones, operators, and timestamps for Order #{{ orderNumber }}.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <select 
                    v-model="filterType"
                    class="text-xs py-1.5 px-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-700 cursor-pointer"
                >
                    <option value="all">All Audit Events</option>
                    <option value="stage">Stage Transitions</option>
                    <option value="note">Notes &amp; Media</option>
                </select>
            </div>
        </div>

        <!-- Audit Log History Table -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <div class="p-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                    Audit Log Trail ({{ auditEvents.length }} Events)
                </span>
                <span class="text-[10px] font-mono text-slate-500">
                    Order #{{ orderNumber }}
                </span>
            </div>

            <div class="overflow-x-auto max-h-[500px] overflow-y-auto custom-scroll">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50/70 border-b border-slate-200 text-[10px] font-bold text-slate-400 uppercase tracking-wider sticky top-0 z-10 backdrop-blur-xs">
                            <th class="py-2.5 px-3">Timestamp</th>
                            <th class="py-2.5 px-3">Actor / Employee</th>
                            <th class="py-2.5 px-3">Station</th>
                            <th class="py-2.5 px-3">Event Description</th>
                            <th class="py-2.5 px-3 text-center">Attachments</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="auditEvents.length === 0">
                            <td colspan="5" class="p-8 text-center text-slate-400">
                                No audit records match this filter.
                            </td>
                        </tr>
                        <tr 
                            v-for="ev in auditEvents" 
                            :key="ev.id"
                            class="hover:bg-slate-50 transition"
                        >
                            <td class="py-2.5 px-3 whitespace-nowrap font-mono text-[11px] text-slate-600">
                                {{ formatDate(ev.changed_at) }}
                            </td>

                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <div class="font-bold text-slate-900 text-xs">{{ ev.changed_by_name || 'System' }}</div>
                            </td>

                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <span 
                                    v-if="ev.stage_name"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                    :style="{ 
                                        backgroundColor: (ev.stage_color || '#4f46e5') + '15', 
                                        color: ev.stage_color || '#4f46e5', 
                                        borderColor: (ev.stage_color || '#4f46e5') + '30' 
                                    }"
                                >
                                    {{ ev.stage_name }}
                                </span>
                                <span v-else class="text-slate-400 text-[10px] font-mono">—</span>
                            </td>

                            <td class="py-2.5 px-3">
                                <div class="text-xs text-slate-700 max-w-md break-words">{{ ev.description }}</div>
                            </td>

                            <td class="py-2.5 px-3 text-center">
                                <button
                                    v-if="ev.attachments && ev.attachments.length > 0"
                                    type="button"
                                    @click="activeAttachmentEvent = ev"
                                    class="inline-flex items-center gap-1 h-7 px-2.5 rounded-full text-[11px] font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 transition cursor-pointer shadow-2xs"
                                    title="Preview, play, view transcript, or download attachments"
                                >
                                    <i class="fa-solid fa-paperclip text-[10px] text-indigo-600"></i>
                                    <span>{{ ev.attachments.length }} file(s)</span>
                                </button>
                                <span v-else class="text-slate-300 text-xs">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Audit Attachments Preview / Play / Transcript / Download Modal -->
        <div
            v-if="activeAttachmentEvent"
            class="fixed inset-0 z-[10060] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-xs"
            @click.self="activeAttachmentEvent = null"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-2xl w-full max-h-[85vh] overflow-hidden flex flex-col">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                    <div>
                        <h4 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center gap-2">
                            <i class="fa-solid fa-paperclip text-indigo-600"></i>
                            Attachments ({{ activeAttachmentEvent.attachments?.length || 0 }})
                        </h4>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            {{ activeAttachmentEvent.changed_by_name || 'System' }} &bull; {{ formatDate(activeAttachmentEvent.changed_at) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="activeAttachmentEvent = null"
                        class="w-8 h-8 rounded-full bg-white hover:bg-slate-200 border border-slate-200 text-slate-600 flex items-center justify-center cursor-pointer"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="p-4 overflow-y-auto space-y-3">
                    <!-- Transcript / Note Context -->
                    <div
                        v-if="activeAttachmentEvent.transcript || (activeAttachmentEvent.description && activeAttachmentEvent.description !== '[Voice Note / Media Attachment]')"
                        class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-200 text-xs text-slate-800"
                    >
                        <div class="text-[10px] font-bold uppercase tracking-wider text-indigo-700 mb-1">
                            <i class="fa-solid fa-align-left mr-1"></i>
                            {{ activeAttachmentEvent.transcript ? 'Audio Transcript' : 'Note' }}
                        </div>
                        <p class="whitespace-pre-wrap leading-relaxed">{{ activeAttachmentEvent.transcript || activeAttachmentEvent.description }}</p>
                    </div>

                    <div
                        v-for="(att, idx) in activeAttachmentEvent.attachments"
                        :key="idx"
                        class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800 truncate">{{ att.name || 'Attachment' }}</span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <a
                                    :href="att.path"
                                    target="_blank"
                                    class="h-7 px-2.5 rounded-full bg-white hover:bg-slate-100 border border-slate-200 text-[11px] font-bold text-slate-700 inline-flex items-center gap-1"
                                >
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i> View
                                </a>
                                <a
                                    :href="att.path"
                                    download
                                    class="h-7 px-2.5 rounded-full bg-indigo-600 hover:bg-indigo-700 text-[11px] font-bold text-white inline-flex items-center gap-1"
                                >
                                    <i class="fa-solid fa-download text-[9px]"></i> Download
                                </a>
                            </div>
                        </div>

                        <img v-if="isImageFile(att.path || att.name)" :src="att.path" class="max-h-72 rounded-lg border border-slate-200 bg-white object-contain" />
                        <audio v-else-if="isAudioFile(att.path || att.name)" :src="att.path" controls class="w-full h-9"></audio>
                        <video v-else-if="isVideoFile(att.path || att.name)" :src="att.path" controls class="w-full max-h-72 rounded-lg bg-slate-900"></video>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
