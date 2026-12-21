<script setup>
import { ref, computed, watch } from 'vue';
import { useVoiceRecorder } from '@/Composables/useVoiceRecorder';
import { useClipboardPaste } from '@/Composables/useClipboardPaste';

const props = defineProps({
    orderNumber: {
        type: String,
        required: true,
    },
    replyingTo: {
        type: Object,
        default: null,
    },
    submitting: {
        type: Boolean,
        default: false,
    },
    totalEntries: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['post-note', 'cancel-reply']);

const MAX_FILE_SIZE_BYTES = 20 * 1024 * 1024; // 20 MB frontend limit
const fileSizeError = ref('');

const newNote = ref('');
const attachmentFiles = ref([]);
const fileInputRef = ref(null);
const commentTextareaRef = ref(null);

// Voice Recorder Composable
const {
    isSupported: isVoiceSupported,
    isSpeechSupported,
    isRecording,
    recordingTime,
    maxDuration,
    limitReached,
    formattedTime,
    liveTranscript,
    interimTranscript,
    fullTranscript,
    audioBlob,
    audioUrl,
    audioFile,
    selectedLang,
    recordingError,
    startRecording,
    stopRecording,
    cancelRecording,
    resetAudio,
} = useVoiceRecorder();

// When live transcription changes, auto-append or insert into newNote if empty or user wants
watch(fullTranscript, (text) => {
    if (text && !newNote.value.includes(text)) {
        // Keep live transcript synchronized or displayed
    }
});

// When voice recording finishes and produces an audio file, automatically queue it into attachmentFiles
watch(audioFile, (file) => {
    if (file) {
        // If not already in attachments
        const exists = attachmentFiles.value.some((f) => f.name === file.name);
        if (!exists) {
            attachmentFiles.value.push(file);
        }
        // If newNote is empty, prefill with transcript
        if (!newNote.value.trim() && fullTranscript.value.trim()) {
            newNote.value = fullTranscript.value.trim();
        }
    }
});

const addValidatedFiles = (files) => {
    const rejected = [];
    files.forEach((file) => {
        if (file.size > MAX_FILE_SIZE_BYTES) {
            rejected.push(`${file.name} (${formatFileSize(file.size)})`);
            return;
        }
        attachmentFiles.value.push(file);
    });
    if (rejected.length > 0) {
        fileSizeError.value = `File size limit is 20 MB. Skipped: ${rejected.join(', ')}`;
    } else {
        fileSizeError.value = '';
    }
};

// Clipboard Paste Composable (Supports direct pasting of copied screenshots/images & files)
const { handlePaste, handleDrop, formatFileSize } = useClipboardPaste((newFiles) => {
    if (newFiles && newFiles.length > 0) {
        addValidatedFiles(newFiles);
    }
});

const handleFilesChosen = (e) => {
    const files = Array.from(e.target.files || []);
    addValidatedFiles(files);
    if (fileInputRef.value) fileInputRef.value.value = '';
};

const removeChosenFile = (idx) => {
    const removed = attachmentFiles.value[idx];
    if (removed && audioFile.value && removed.name === audioFile.value.name) {
        resetAudio();
    }
    attachmentFiles.value.splice(idx, 1);
};

const toggleVoiceRecording = async () => {
    if (isRecording.value) {
        stopRecording();
    } else {
        await startRecording();
    }
};

const discardRecordedVoice = () => {
    if (audioFile.value) {
        const idx = attachmentFiles.value.findIndex((f) => f.name === audioFile.value.name);
        if (idx !== -1) attachmentFiles.value.splice(idx, 1);
    }
    resetAudio();
};

const submitComment = () => {
    const noteText = newNote.value.trim() || fullTranscript.value.trim();
    if (!noteText && attachmentFiles.value.length === 0) return;

    emit('post-note', {
        notes: noteText,
        transcript: fullTranscript.value.trim() || null,
        files: [...attachmentFiles.value],
        replyTo: props.replyingTo ? props.replyingTo.changed_by_name : null,
        parentId: props.replyingTo ? props.replyingTo.id : null,
        onSuccess: () => {
            newNote.value = '';
            attachmentFiles.value = [];
            resetAudio();
        },
    });
};

const isImageFile = (file) => {
    return file && (file.type?.startsWith('image/') || /\.(png|jpe?g|gif|webp|bmp|svg)$/i.test(file.name));
};

const getFilePreviewUrl = (file) => {
    if (file instanceof Blob || file instanceof File) {
        return URL.createObjectURL(file);
    }
    return '';
};
</script>

<template>
    <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs space-y-2.5">
        <!-- Header (inline with stage controls when provided via slot) -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
            <div class="min-w-0">
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-comments text-indigo-600"></i>
                    <span>Design Instructions, Comments &amp; Voice Guidance</span>
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5 truncate">
                    Voice notes max 1 min · Files max 20 MB · Paste (Ctrl+V) screenshots directly.
                </p>
            </div>
            <div class="flex items-center gap-1.5 flex-wrap shrink-0">
                <slot name="header-controls" />
                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200 font-mono whitespace-nowrap">
                    {{ totalEntries }} Entries
                </span>
            </div>
        </div>

        <!-- Composer Box -->
        <div 
            class="space-y-2 bg-slate-50/70 p-2.5 rounded-xl border border-slate-200 transition focus-within:border-indigo-400 focus-within:bg-white"
            @dragover.prevent
            @drop="handleDrop"
        >
            <!-- Reply Banner (If replying to thread) -->
            <div 
                v-if="replyingTo" 
                class="p-2 rounded-lg bg-indigo-50 border border-indigo-200 flex items-center justify-between text-xs text-indigo-900"
            >
                <div class="flex items-center gap-1.5 min-w-0">
                    <i class="fa-solid fa-reply text-indigo-600 text-xs shrink-0"></i>
                    <span class="truncate">
                        Replying to <strong>@{{ replyingTo.changed_by_name || 'Team' }}</strong>: 
                        <span class="text-indigo-700 italic">"{{ replyingTo.description?.substring(0, 60) }}..."</span>
                    </span>
                </div>
                <button 
                    type="button" 
                    @click="emit('cancel-reply')" 
                    class="text-indigo-500 hover:text-indigo-800 text-xs font-bold ml-2 shrink-0 flex items-center gap-1 cursor-pointer"
                >
                    <i class="fa-solid fa-xmark"></i> Cancel
                </button>
            </div>

            <!-- Full-width Textarea with Paste Handler for Copied Images & Files -->
            <div class="relative">
                <textarea
                    ref="commentTextareaRef"
                    v-model="newNote"
                    @paste="handlePaste"
                    rows="3"
                    :placeholder="replyingTo 
                        ? `Write your reply to @${replyingTo.changed_by_name}... (Paste Ctrl+V images or record voice)` 
                        : 'Add design guidance, QC notes, or technician comments... (Paste Ctrl+V screenshots or record voice)'"
                    class="w-full text-xs p-2.5 bg-white border border-slate-200 rounded-xl focus:ring-1 focus:ring-indigo-500 transition shadow-2xs resize-y min-h-[72px]"
                ></textarea>

                <!-- Voice Recording Indicator Overlay inside textarea when recording -->
                <div 
                    v-if="isRecording" 
                    class="absolute bottom-2.5 right-2.5 flex items-center gap-2 bg-rose-50 border border-rose-200 px-2.5 py-1 rounded-lg text-rose-700 text-xs font-bold animate-pulse shadow-xs"
                >
                    <span class="w-2 h-2 rounded-full bg-rose-600 animate-ping"></span>
                    <i class="fa-solid fa-microphone text-rose-600 text-xs"></i>
                    <span>Recording... {{ formattedTime }} / 01:00</span>
                </div>
            </div>

            <!-- Real-time Voice Live Transcript Bubble (When speaking or transcribed) -->
            <div 
                v-if="isRecording || fullTranscript" 
                class="p-2.5 rounded-xl bg-amber-50/90 border border-amber-200/80 space-y-1.5 text-xs text-amber-950 animate-in fade-in duration-150"
            >
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-1.5 font-bold text-amber-800 text-[11px] uppercase tracking-wider">
                        <i class="fa-solid fa-wand-magic-sparkles text-amber-600"></i>
                        <span>Live Audio Transcript &amp; Speech-to-Text:</span>
                    </div>

                    <!-- Language selector for speech recognition -->
                    <div class="flex items-center gap-1 text-[10px]">
                        <span class="text-amber-700 font-semibold">Language:</span>
                        <select 
                            v-model="selectedLang" 
                            :disabled="isRecording"
                            class="text-[10px] py-0.5 px-1.5 bg-white border border-amber-300 rounded font-bold text-amber-900 cursor-pointer disabled:opacity-60"
                        >
                            <option value="en-US">English (US)</option>
                            <option value="ur-PK">Urdu (Pakistan)</option>
                            <option value="en-GB">English (UK)</option>
                            <option value="es-ES">Spanish</option>
                            <option value="ar-SA">Arabic</option>
                        </select>
                    </div>
                </div>

                <p class="text-xs font-mono bg-white/80 p-2 rounded-lg border border-amber-200/60 text-slate-800 leading-relaxed min-h-[32px]">
                    <span v-if="liveTranscript">{{ liveTranscript }}</span>
                    <span v-if="interimTranscript" class="text-slate-400 italic"> {{ interimTranscript }}</span>
                    <span v-if="!liveTranscript && !interimTranscript && isRecording" class="text-slate-400 italic">
                        Listening... Speak into microphone.
                    </span>
                </p>

                <!-- Audio Playback Preview when stopped -->
                <div v-if="audioUrl && !isRecording" class="flex items-center justify-between gap-2 pt-1 border-t border-amber-200/60">
                    <div class="flex items-center gap-2 flex-1">
                        <audio :src="audioUrl" controls class="h-7 w-full max-w-sm rounded"></audio>
                        <span class="text-[10px] font-mono text-amber-800 font-bold">({{ formattedTime }})</span>
                    </div>
                    <button 
                        type="button" 
                        @click="discardRecordedVoice" 
                        class="px-2 py-0.5 text-[10px] font-bold text-rose-600 hover:text-rose-800 bg-white hover:bg-rose-50 border border-rose-200 rounded-md transition cursor-pointer"
                        title="Discard this voice recording"
                    >
                        <i class="fa-solid fa-trash-can mr-1"></i> Discard Audio
                    </button>
                </div>
            </div>

            <!-- Recording limit reached info banner -->
            <div v-if="limitReached && !isRecording" class="p-2 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800 flex items-center justify-between">
                <span><i class="fa-solid fa-clock mr-1.5 text-amber-600"></i>Recording automatically stopped at the 1-minute (01:00) maximum limit.</span>
                <button type="button" @click="limitReached = false" class="text-amber-700 hover:text-amber-900 font-bold ml-2 cursor-pointer">Dismiss</button>
            </div>

            <!-- File size error banner -->
            <div v-if="fileSizeError" class="p-2 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-700 flex items-center justify-between">
                <span><i class="fa-solid fa-circle-exclamation mr-1.5"></i>{{ fileSizeError }}</span>
                <button type="button" @click="fileSizeError = ''" class="text-rose-500 hover:text-rose-800 font-bold ml-2 cursor-pointer">Dismiss</button>
            </div>

            <!-- Error banner if mic access blocked -->
            <div v-if="recordingError" class="p-2 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-700 flex items-center justify-between">
                <span>{{ recordingError }}</span>
                <button type="button" @click="recordingError = null" class="text-rose-500 hover:text-rose-800 font-bold ml-2">Dismiss</button>
            </div>

            <!-- Attached Files & Pasted Screenshots Chips -->
            <div v-if="attachmentFiles.length > 0" class="space-y-1.5 pt-0.5">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">
                    Queued Attachments &amp; Pasted Media ({{ attachmentFiles.length }}):
                </span>
                <div class="flex flex-wrap gap-2">
                    <div 
                        v-for="(f, fIdx) in attachmentFiles" 
                        :key="fIdx"
                        class="inline-flex items-center gap-2 p-1.5 rounded-lg bg-white border border-slate-200 text-xs text-slate-800 shadow-2xs group hover:border-indigo-300 transition"
                    >
                        <!-- Image Thumbnail Preview if Image -->
                        <div v-if="isImageFile(f)" class="w-8 h-8 rounded overflow-hidden bg-slate-100 border border-slate-200 shrink-0">
                            <img :src="getFilePreviewUrl(f)" class="w-full h-full object-cover" />
                        </div>
                        <div v-else-if="f.name?.includes('voice_note') || f.type?.startsWith('audio/')" class="w-8 h-8 rounded bg-indigo-50 border border-indigo-200 flex items-center justify-center text-indigo-600 shrink-0">
                            <i class="fa-solid fa-microphone-lines text-xs"></i>
                        </div>
                        <div v-else class="w-8 h-8 rounded bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-500 shrink-0">
                            <i class="fa-solid fa-file text-xs"></i>
                        </div>

                        <div class="min-w-0 pr-1">
                            <div class="font-bold truncate max-w-[140px] text-[11px]">{{ f.name }}</div>
                            <div class="text-[9.5px] text-slate-400 font-mono">{{ formatFileSize(f.size) }}</div>
                        </div>

                        <button 
                            type="button" 
                            @click="removeChosenFile(fIdx)" 
                            class="text-slate-400 hover:text-rose-600 transition p-1 rounded hover:bg-rose-50 cursor-pointer"
                            title="Remove attachment"
                        >
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Single-line Action Bar: Microphone Button (1 min max), File Attach (20 MB max), Paste Hint, Submit -->
            <div class="flex items-center justify-between flex-nowrap gap-2 pt-1.5 border-t border-slate-200/80 overflow-x-auto">
                <div class="flex items-center flex-nowrap gap-1.5 shrink-0">
                    <!-- Voice Recording Button -->
                    <button
                        type="button"
                        @click="toggleVoiceRecording"
                        :class="isRecording 
                            ? 'bg-rose-600 hover:bg-rose-700 text-white shadow-xs animate-pulse ring-2 ring-rose-400' 
                            : 'bg-white hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 border border-slate-200'"
                        class="h-8 px-2.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer shadow-2xs whitespace-nowrap shrink-0"
                        :title="isRecording ? 'Stop voice recording (1 min max)' : 'Record voice note (max 1 min) with live transcription'"
                    >
                        <i :class="isRecording ? 'fa-solid fa-stop text-white' : 'fa-solid fa-microphone text-rose-500'"></i>
                        <span>{{ isRecording ? `Stop (${formattedTime}/01:00)` : 'Voice Note' }}</span>
                        <span v-if="!isRecording" class="text-[10px] font-mono text-slate-400 hidden xl:inline">(1m)</span>
                    </button>

                    <!-- File Picker Button -->
                    <input 
                        ref="fileInputRef" 
                        type="file" 
                        multiple 
                        @change="handleFilesChosen" 
                        class="hidden" 
                        :id="`wsAttachFiles_${orderNumber}`"
                    />
                    <label 
                        :for="`wsAttachFiles_${orderNumber}`"
                        class="h-8 px-2.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold cursor-pointer transition flex items-center gap-1.5 shadow-2xs whitespace-nowrap shrink-0"
                        title="Upload photos, documents or design files (max 20 MB per file)"
                    >
                        <i class="fa-solid fa-paperclip text-indigo-600 text-xs"></i>
                        <span>Attach Files</span>
                        <span class="text-[10px] font-mono text-slate-400 hidden xl:inline">(20MB)</span>
                        <span v-if="attachmentFiles.length > 0" class="px-1.5 py-0.2 rounded-full bg-indigo-600 text-white text-[10px] font-mono">
                            {{ attachmentFiles.length }}
                        </span>
                    </label>

                    <!-- Paste Clipboard Hint -->
                    <span class="text-[11px] text-slate-400 hidden lg:inline-flex items-center gap-1 font-mono whitespace-nowrap shrink-0">
                        <i class="fa-regular fa-clipboard"></i>
                        <span>Ctrl+V paste</span>
                    </span>
                </div>

                <!-- Submit Button -->
                <button 
                    type="button"
                    @click="submitComment"
                    :disabled="submitting || (!newNote.trim() && !fullTranscript.trim() && attachmentFiles.length === 0)"
                    class="h-8 px-3.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-45 text-white font-bold text-xs rounded-lg transition shadow-xs flex items-center gap-1.5 active:scale-95 cursor-pointer whitespace-nowrap shrink-0"
                >
                    <i v-if="submitting" class="fa-solid fa-spinner fa-spin"></i>
                    <i v-else-if="replyingTo" class="fa-solid fa-reply text-[10px]"></i>
                    <i v-else class="fa-solid fa-paper-plane text-[10px]"></i>
                    <span>{{ replyingTo ? 'Post Reply' : 'Post Guidance' }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
