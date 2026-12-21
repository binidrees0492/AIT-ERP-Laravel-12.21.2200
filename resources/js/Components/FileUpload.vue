<script setup>
import { ref } from 'vue';

const props = defineProps({
    accept: {
        type: String,
        default: '.xlsx,.xls,.xlsm,.csv',
    },
    multiple: {
        type: Boolean,
        default: true,
    },
    maxSizeMb: {
        type: Number,
        default: 50,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    label: {
        type: String,
        default: 'Upload Spreadsheet Files',
    },
    helperText: {
        type: String,
        default: 'Supports Excel (.xlsx, .xls, .xlsm) and CSV files up to 50MB each',
    },
});

const emit = defineEmits(['update:files', 'files-selected']);

const fileInput = ref(null);
const isDragging = ref(false);
const stagedFiles = ref([]);
const errorMessage = ref('');

const formatFileSize = (bytes) => {
    if (bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

const validateFile = (file) => {
    const ext = '.' + file.name.split('.').pop().toLowerCase();
    const acceptedList = props.accept.split(',').map(a => a.trim().toLowerCase());
    
    if (props.accept && !acceptedList.includes(ext)) {
        return `File "${file.name}" has an unsupported format (${ext}). Expected: ${props.accept}`;
    }

    const maxBytes = props.maxSizeMb * 1024 * 1024;
    if (file.size > maxBytes) {
        return `File "${file.name}" exceeds the ${props.maxSizeMb}MB maximum limit.`;
    }

    return null;
};

const processFiles = (fileList) => {
    errorMessage.value = '';
    const newFiles = Array.from(fileList);

    for (const file of newFiles) {
        const error = validateFile(file);
        if (error) {
            errorMessage.value = error;
            return;
        }
    }

    if (props.multiple) {
        stagedFiles.value = [...stagedFiles.value, ...newFiles];
    } else {
        stagedFiles.value = newFiles.slice(0, 1);
    }

    emit('update:files', stagedFiles.value);
    emit('files-selected', stagedFiles.value);
};

const handleDrop = (e) => {
    if (props.disabled) return;
    isDragging.value = false;
    if (e.dataTransfer && e.dataTransfer.files) {
        processFiles(e.dataTransfer.files);
    }
};

const handleFileInputChange = (e) => {
    if (e.target.files) {
        processFiles(e.target.files);
    }
};

const removeFile = (index) => {
    stagedFiles.value.splice(index, 1);
    emit('update:files', stagedFiles.value);
    emit('files-selected', stagedFiles.value);
};

const clearAll = () => {
    stagedFiles.value = [];
    if (fileInput.value) fileInput.value.value = '';
    emit('update:files', []);
    emit('files-selected', []);
};

defineExpose({
    clearAll,
    stagedFiles,
});
</script>

<template>
    <div class="space-y-4">
        <!-- Hidden Native Input -->
        <input
            ref="fileInput"
            type="file"
            :accept="accept"
            :multiple="multiple"
            :disabled="disabled"
            @change="handleFileInputChange"
            class="hidden"
        />

        <!-- Dropzone Box -->
        <div
            @dragover.prevent="!disabled && (isDragging = true)"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="handleDrop"
            @click="!disabled && fileInput.click()"
            :class="[
                isDragging 
                    ? 'border-teal-500 bg-teal-50 ring-4 ring-teal-500/20' 
                    : 'border-slate-300 bg-slate-50 hover:bg-slate-100/80 hover:border-slate-400',
                disabled ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer'
            ]"
            class="border-2 border-dashed rounded-2xl p-8 text-center transition-all duration-200 select-none relative group"
        >
            <div class="flex flex-col items-center justify-center">
                <div class="w-14 h-14 rounded-2xl bg-teal-50 border border-teal-200 text-teal-600 flex items-center justify-center text-xl mb-4 transition-transform group-hover:scale-110">
                    <i class="fa-solid fa-cloud-arrow-up"></i>
                </div>

                <h4 class="text-sm sm:text-base font-bold text-slate-900 mb-1">
                    {{ label }}
                </h4>
                <p class="text-xs text-slate-500 mb-4 max-w-sm">
                    Drag and drop your spreadsheet here, or <span class="text-teal-600 font-semibold underline underline-offset-2">browse files</span>
                </p>

                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white text-[11px] text-slate-600 font-mono border border-slate-200 shadow-xs">
                    <i class="fa-solid fa-file-excel text-emerald-600"></i>
                    <span>{{ helperText }}</span>
                </div>
            </div>
        </div>

        <!-- Validation Error Alert -->
        <div v-if="errorMessage" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-500 shrink-0"></i>
            <span>{{ errorMessage }}</span>
        </div>

        <!-- Staged Files Preview List -->
        <div v-if="stagedFiles.length > 0" class="space-y-2">
            <div class="flex items-center justify-between text-xs font-mono text-slate-500 px-1">
                <span>Selected Files ({{ stagedFiles.length }})</span>
                <button
                    type="button"
                    @click="clearAll"
                    class="text-rose-600 hover:text-rose-700 font-medium transition-colors cursor-pointer"
                >
                    Clear All
                </button>
            </div>

            <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
                <div
                    v-for="(f, i) in stagedFiles"
                    :key="i"
                    class="flex items-center justify-between p-3 rounded-xl bg-white border border-slate-200 text-xs shadow-xs"
                >
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-600 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-file-excel text-sm"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 truncate max-w-[240px] sm:max-w-md">{{ f.name }}</div>
                            <div class="text-[10px] text-slate-500 font-mono">{{ formatFileSize(f.size) }}</div>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click.stop="removeFile(i)"
                        class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-rose-50 text-slate-500 hover:text-rose-600 flex items-center justify-center transition-colors cursor-pointer shrink-0"
                        title="Remove file"
                    >
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
