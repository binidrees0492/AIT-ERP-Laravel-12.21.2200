<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    history: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['reply-to', 'open-image']);

const searchQuery = ref('');
const playingKey = ref(null);
const audioRefs = ref({});

const setAudioRef = (key, el) => {
    if (el) audioRefs.value[key] = el;
};

const togglePlayAudio = (key) => {
    const el = audioRefs.value[key];
    if (!el) return;
    if (playingKey.value === key && !el.paused) {
        el.pause();
        playingKey.value = null;
        return;
    }
    // Pause any other currently playing audio
    Object.entries(audioRefs.value).forEach(([k, a]) => {
        if (k !== key && a && !a.paused) a.pause();
    });
    el.play().then(() => {
        playingKey.value = key;
    }).catch(() => {});
};

const onAudioEnded = (key) => {
    if (playingKey.value === key) playingKey.value = null;
};

const onAudioPause = (key) => {
    if (playingKey.value === key) playingKey.value = null;
};

const getTranscriptText = (entry) => {
    if (entry?.transcript && String(entry.transcript).trim()) {
        return String(entry.transcript).trim();
    }
    const hasAudio = (entry?.attachments || []).some((a) => isAudioFile(a.path || a.name));
    if (hasAudio && entry?.description && entry.description.trim() !== '[Voice Note / Media Attachment]') {
        return entry.description.trim();
    }
    return '';
};

const filteredHistory = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.history;
    return props.history.filter((h) => {
        const fields = [
            h.description,
            h.transcript,
            h.changed_by_name,
            h.stage_name,
            getTranscriptText(h),
        ];
        return fields.some((f) => f && String(f).toLowerCase().includes(q));
    });
});

const isImageFile = (pathOrName) => {
    if (!pathOrName) return false;
    return /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(pathOrName);
};

const isAudioFile = (pathOrName) => {
    if (!pathOrName) return false;
    return /\.(webm|wav|mp3|ogg|m4a|aac)$/i.test(pathOrName) || pathOrName.includes('voice_note');
};

const getInitials = (name) => {
    if (!name) return '??';
    return name
        .split(' ')
        .map((p) => p[0])
        .join('')
        .substring(0, 2)
        .toUpperCase();
};

const formatTimeAgo = (dateStr) => {
    if (!dateStr) return 'recently';
    const d = new Date(dateStr);
    const now = new Date();
    const diffSec = Math.floor((now - d) / 1000);

    if (diffSec < 60) return 'just now';
    if (diffSec < 3600) return `${Math.floor(diffSec / 60)}m ago`;
    if (diffSec < 86400) return `${Math.floor(diffSec / 3600)}h ago`;
    return `${Math.floor(diffSec / 86400)}d ago`;
};
</script>

<template>
    <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs space-y-2">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-2">
            <div>
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-indigo-600"></i>
                    Guidance &amp; Handover Activity Feed
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Review operational timeline, stage handovers, voice notes, transcripts, and shared attachments.
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-[10px] absolute left-2.5 top-1/2 -translate-y-1/2"></i>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search notes &amp; transcripts..."
                        class="pl-7 pr-7 py-1 text-[11px] bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 w-48 sm:w-56"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="text-slate-400 hover:text-slate-600 absolute right-2 top-1/2 -translate-y-1/2 text-[10px] cursor-pointer"
                        title="Clear search"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200 font-mono">
                    {{ filteredHistory.length }} / {{ history.length }}
                </span>
            </div>
        </div>

        <div v-if="history.length === 0" class="py-6 text-center text-slate-400 text-xs">
            <i class="fa-regular fa-comment-dots text-xl mb-1 text-slate-300 block"></i>
            No guidance notes or activity recorded yet.
        </div>

        <div v-else-if="filteredHistory.length === 0" class="py-6 text-center text-slate-400 text-xs">
            <i class="fa-solid fa-magnifying-glass text-lg mb-1 text-slate-300 block"></i>
            No notes or transcripts match "{{ searchQuery }}".
        </div>

        <div v-else class="space-y-2 max-h-[580px] overflow-y-auto pr-1 custom-scroll">
            <div 
                v-for="h in filteredHistory" 
                :key="h.id"
                class="p-3 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-2 hover:border-slate-300 transition"
            >
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 rounded-full bg-slate-100 text-slate-700 font-bold text-[10px] flex items-center justify-center shrink-0 border border-slate-200">
                            {{ getInitials(h.changed_by_name) }}
                        </div>
                        <div>
                            <span class="font-black text-slate-800">{{ h.changed_by_name }}</span>
                            <span 
                                v-if="h.stage_name"
                                class="ml-1.5 px-1.5 py-0.2 rounded-full text-[10px] font-bold border"
                                :style="{ 
                                    backgroundColor: (h.stage_color || '#4f46e5') + '15', 
                                    color: h.stage_color || '#4f46e5', 
                                    borderColor: (h.stage_color || '#4f46e5') + '30' 
                                }"
                            >
                                {{ h.stage_name }}
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="text-[10px] text-slate-400 font-mono">{{ formatTimeAgo(h.changed_at) }}</span>
                        <button 
                            type="button" 
                            @click="emit('reply-to', h)" 
                            class="px-2 py-0.5 text-[10px] font-bold text-slate-500 hover:text-indigo-600 rounded-md hover:bg-indigo-50 transition flex items-center gap-1 cursor-pointer"
                            title="Reply to this comment in thread"
                        >
                            <i class="fa-solid fa-reply text-[9px]"></i>
                            <span>Reply</span>
                        </button>
                    </div>
                </div>

                <!-- Replying Quote Pill if threaded -->
                <div 
                    v-if="h.reply_to" 
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-100 text-[10px] font-semibold"
                >
                    <i class="fa-solid fa-reply text-[8px] text-indigo-500"></i>
                    <span>Replying to <strong>@{{ h.reply_to }}</strong></span>
                </div>

                <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-wrap">{{ h.description }}</p>

                <!-- Media Previews: Images, Audio Voice Notes, Documents -->
                <div v-if="h.attachments && h.attachments.length > 0" class="space-y-1.5 pt-0.5">
                    <div class="flex flex-wrap gap-2 items-center">
                        <div 
                            v-for="(att, aIdx) in h.attachments" 
                            :key="aIdx"
                            class="flex items-center"
                        >
                            <!-- Audio Voice Note Player with Play Button & Transcript -->
                            <div 
                                v-if="isAudioFile(att.path || att.name)"
                                class="flex flex-col gap-1.5 px-3 py-2 rounded-xl bg-indigo-50/80 border border-indigo-200 text-xs shadow-2xs w-full max-w-md"
                            >
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="togglePlayAudio(`${h.id}_${aIdx}`)"
                                        class="w-8 h-8 rounded-full bg-indigo-600 hover:bg-indigo-700 text-white flex items-center justify-center shrink-0 shadow-xs transition cursor-pointer"
                                        :title="playingKey === `${h.id}_${aIdx}` ? 'Pause voice note' : 'Play voice note'"
                                    >
                                        <i :class="playingKey === `${h.id}_${aIdx}` ? 'fa-solid fa-pause text-xs' : 'fa-solid fa-play text-xs ml-0.5'"></i>
                                    </button>
                                    <div class="flex-1 min-w-0">
                                        <div class="text-[10px] font-bold text-indigo-950 truncate mb-1 flex items-center justify-between">
                                            <span class="flex items-center gap-1">
                                                <i class="fa-solid fa-microphone-lines text-indigo-600"></i>
                                                <span>Voice Note</span>
                                            </span>
                                            <a :href="att.path" download class="text-[9px] text-indigo-600 hover:underline" title="Download audio">
                                                <i class="fa-solid fa-download"></i>
                                            </a>
                                        </div>
                                        <audio
                                            :ref="(el) => setAudioRef(`${h.id}_${aIdx}`, el)"
                                            :src="att.path"
                                            controls
                                            class="w-full h-7"
                                            @play="playingKey = `${h.id}_${aIdx}`"
                                            @pause="onAudioPause(`${h.id}_${aIdx}`)"
                                            @ended="onAudioEnded(`${h.id}_${aIdx}`)"
                                        ></audio>
                                    </div>
                                </div>

                                <!-- Searchable Voice Transcript -->
                                <div
                                    v-if="getTranscriptText(h)"
                                    class="p-2 rounded-lg bg-white/90 border border-indigo-200/70 text-[11px] text-slate-700 leading-relaxed"
                                >
                                    <span class="text-[9px] font-bold uppercase tracking-wider text-indigo-700 block mb-0.5">
                                        <i class="fa-solid fa-align-left mr-1"></i>Transcript
                                    </span>
                                    <span class="whitespace-pre-wrap">{{ getTranscriptText(h) }}</span>
                                </div>
                            </div>

                            <!-- Image Preview -->
                            <div 
                                v-else-if="isImageFile(att.path || att.name)"
                                @click="emit('open-image', att.path)"
                                class="group relative block w-14 h-14 rounded-lg overflow-hidden border border-slate-200 shadow-2xs hover:shadow-xs transition cursor-pointer"
                            >
                                <img :src="att.path" class="w-full h-full object-cover group-hover:scale-105 transition duration-200" />
                                <div class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 transition flex items-center justify-center text-white text-xs">
                                    <i class="fa-solid fa-magnifying-glass-plus"></i>
                                </div>
                            </div>

                            <!-- Other Files (PDF, docs) -->
                            <a 
                                v-else
                                :href="att.path" 
                                target="_blank"
                                class="px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 text-[10px] font-mono hover:text-indigo-600 flex items-center gap-1.5 shadow-2xs transition"
                            >
                                <i class="fa-solid fa-paperclip text-slate-400"></i>
                                <span class="truncate max-w-[150px]">{{ att.name || 'Attachment' }}</span>
                                <i class="fa-solid fa-arrow-up-right-from-square text-[8px] text-slate-400"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
