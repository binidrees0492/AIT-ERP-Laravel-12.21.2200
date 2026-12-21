<script setup>
import Modal from '@/Components/Modal.vue';
import Button from '@/Components/Button.vue';
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);

// Matches the reference Core PHP app default filter pattern:
// /^[0-9]{6,7}-[0-9]{2}-PO-.*\.(xlsm|xlsx)$/i
const PO_FILE_PATTERN = /^[0-9]{6,7}-[0-9]{2}-PO-.*\.(xlsm|xlsx|xls|csv)$/i;
const ALLOWED_EXTENSIONS = ['.xlsx', '.xls', '.xlsm', '.csv'];
const MAX_FILE_BYTES = 50 * 1024 * 1024;

const fileInputRef = ref(null);
const folderInputRef = ref(null);
const isDragging = ref(false);
const isScanning = ref(false);
const isUploading = ref(false);
const uploadError = ref('');

// Staged entries: { id, file, name, relativePath, folder, size, matchesPoPattern, selected }
const stagedEntries = ref([]);
const searchQuery = ref('');
const poPatternOnly = ref(true);

const getExt = (name) => {
    const idx = name.lastIndexOf('.');
    return idx >= 0 ? name.slice(idx).toLowerCase() : '';
};

const formatFileSize = (bytes) => {
    if (!bytes) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`;
};

const extractFolder = (relPath) => {
    const normalized = (relPath || '').replace(/\\/g, '/');
    const idx = normalized.lastIndexOf('/');
    return idx >= 0 ? normalized.slice(0, idx) : '';
};

const buildEntry = (file, relPathOverride = '') => {
    const relativePath = (relPathOverride || file.webkitRelativePath || file.name).replace(/\\/g, '/');
    const matchesPoPattern = PO_FILE_PATTERN.test(file.name);
    return {
        id: `${relativePath}::${file.size}::${file.lastModified}`,
        file,
        name: file.name,
        relativePath,
        folder: extractFolder(relativePath),
        size: file.size,
        matchesPoPattern,
        selected: true,
    };
};

const addFiles = (rawItems) => {
    uploadError.value = '';
    const existingIds = new Set(stagedEntries.value.map(e => e.id));
    const skippedOversize = [];
    const added = [];

    for (const item of rawItems) {
        const file = item.file || item;
        const relPath = item.relativePath || file.webkitRelativePath || file.name;
        const ext = getExt(file.name);
        if (!ALLOWED_EXTENSIONS.includes(ext)) continue;
        if (file.size > MAX_FILE_BYTES) {
            skippedOversize.push(file.name);
            continue;
        }
        const entry = buildEntry(file, relPath);
        if (existingIds.has(entry.id)) continue;
        existingIds.add(entry.id);
        added.push(entry);
    }

    if (added.length) {
        // Keep sorted by relative directory path + filename
        stagedEntries.value = [...stagedEntries.value, ...added].sort((a, b) =>
            a.relativePath.localeCompare(b.relativePath)
        );
    }

    if (skippedOversize.length) {
        uploadError.value = `Skipped ${skippedOversize.length} file(s) exceeding 50MB limit: ${skippedOversize.slice(0, 3).join(', ')}`;
    } else if (!added.length && rawItems.length && !stagedEntries.value.length) {
        uploadError.value = 'No supported spreadsheet files (.xlsx, .xlsm, .xls, .csv) found in the selection.';
    }
};

// Recursively traverse dropped folders via FileSystemEntry API
const readEntryRecursive = (entry, parentPath = '') => {
    return new Promise((resolve) => {
        if (entry.isFile) {
            entry.file(
                (file) => resolve([{ file, relativePath: parentPath ? `${parentPath}/${file.name}` : file.name }]),
                () => resolve([])
            );
        } else if (entry.isDirectory) {
            const reader = entry.createReader();
            const dirPath = parentPath ? `${parentPath}/${entry.name}` : entry.name;
            const collected = [];
            const readBatch = () => {
                reader.readEntries(async (entries) => {
                    if (!entries.length) {
                        resolve(collected);
                        return;
                    }
                    for (const child of entries) {
                        const childFiles = await readEntryRecursive(child, dirPath);
                        collected.push(...childFiles);
                    }
                    readBatch();
                }, () => resolve(collected));
            };
            readBatch();
        } else {
            resolve([]);
        }
    });
};

const handleFolderChange = (e) => {
    if (!e.target.files?.length) return;
    isScanning.value = true;
    try {
        addFiles(Array.from(e.target.files));
    } finally {
        isScanning.value = false;
        e.target.value = '';
    }
};

const handleFileChange = (e) => {
    if (!e.target.files?.length) return;
    addFiles(Array.from(e.target.files));
    e.target.value = '';
};

const handleDrop = async (e) => {
    if (isUploading.value) return;
    isDragging.value = false;
    uploadError.value = '';

    const items = e.dataTransfer?.items;
    if (items && items.length && typeof items[0].webkitGetAsEntry === 'function') {
        isScanning.value = true;
        try {
            const collected = [];
            const entries = [];
            for (const item of items) {
                const entry = item.webkitGetAsEntry();
                if (entry) entries.push(entry);
            }
            for (const entry of entries) {
                const found = await readEntryRecursive(entry, '');
                collected.push(...found);
            }
            addFiles(collected);
        } finally {
            isScanning.value = false;
        }
    } else if (e.dataTransfer?.files?.length) {
        addFiles(Array.from(e.dataTransfer.files));
    }
};

const poMatchCount = computed(() => stagedEntries.value.filter(e => e.matchesPoPattern).length);

const filteredEntries = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return stagedEntries.value.filter((entry) => {
        if (poPatternOnly.value && !entry.matchesPoPattern) return false;
        if (q) {
            return (
                entry.name.toLowerCase().includes(q) ||
                entry.relativePath.toLowerCase().includes(q) ||
                entry.folder.toLowerCase().includes(q)
            );
        }
        return true;
    });
});

const selectedUploadEntries = computed(() =>
    filteredEntries.value.filter(e => e.selected)
);

const allVisibleSelected = computed(() =>
    filteredEntries.value.length > 0 && filteredEntries.value.every(e => e.selected)
);

const toggleSelectAllVisible = () => {
    const target = !allVisibleSelected.value;
    filteredEntries.value.forEach(e => {
        e.selected = target;
    });
};

const removeEntry = (id) => {
    stagedEntries.value = stagedEntries.value.filter(e => e.id !== id);
};

const clearAll = () => {
    stagedEntries.value = [];
    searchQuery.value = '';
    uploadError.value = '';
};

const handleUpload = () => {
    const toUpload = selectedUploadEntries.value;
    if (!toUpload.length) {
        uploadError.value = 'Please select at least one spreadsheet file to upload.';
        return;
    }

    isUploading.value = true;
    uploadError.value = '';

    const formData = new FormData();
    for (let i = 0; i < toUpload.length; i++) {
        formData.append('files[]', toUpload[i].file);
    }

    router.post(route('imports.upload'), formData, {
        forceFormData: true,
        onSuccess: () => {
            isUploading.value = false;
            clearAll();
            emit('close');
        },
        onError: (errors) => {
            isUploading.value = false;
            uploadError.value = Object.values(errors).flat().join(' ') || 'Upload failed.';
        },
        onFinish: () => {
            isUploading.value = false;
        },
    });
};

const handleGenerateSample = () => {
    isUploading.value = true;
    router.post(route('imports.sample'), {}, {
        onSuccess: () => {
            isUploading.value = false;
            emit('close');
        },
        onFinish: () => {
            isUploading.value = false;
        },
    });
};
</script>

<template>
    <Modal :show="show" @close="$emit('close')" max-width="3xl">
        <div class="p-6 bg-white text-slate-800 border border-slate-200 rounded-2xl relative select-none shadow-2xl">
            <!-- Header -->
            <div class="flex items-center justify-between pb-4 border-b border-slate-200">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 text-teal-600 flex items-center justify-center text-sm shrink-0">
                        <i class="fa-solid fa-folder-open"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 tracking-tight">Import Purchase Order Spreadsheets</h3>
                        <p class="text-xs text-slate-500">Browse a folder (recursively scans all subdirectories) or select individual Excel/CSV files</p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="$emit('close')"
                    class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors cursor-pointer"
                >
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Upload Body -->
            <div class="mt-5 space-y-4">
                <!-- Dropzone + Folder/File Pickers -->
                <div
                    @dragover.prevent="isDragging = true"
                    @dragleave.prevent="isDragging = false"
                    @drop.prevent="handleDrop"
                    :class="[
                        'rounded-2xl border-2 border-dashed p-5 text-center transition-all',
                        isDragging
                            ? 'border-teal-500 bg-teal-50/70'
                            : 'border-slate-300 bg-slate-50/70 hover:border-teal-400',
                    ]"
                >
                    <div class="flex flex-col items-center gap-3">
                        <div class="w-11 h-11 rounded-2xl bg-white border border-slate-200 text-teal-600 flex items-center justify-center text-lg shadow-xs">
                            <i :class="isScanning ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-cloud-arrow-up'"></i>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-slate-800">
                                {{ isScanning ? 'Scanning directory & all subdirectories...' : 'Drag & drop folders or spreadsheets here' }}
                            </p>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Default PO filter matches <code class="font-mono bg-white px-1 py-0.5 rounded border border-slate-200 text-teal-700">######-##-PO-*.xlsx/.xlsm</code> (toggle below to view all files)
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                            <button
                                type="button"
                                :disabled="isUploading || isScanning"
                                @click="folderInputRef?.click()"
                                class="px-3.5 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                            >
                                <i class="fa-solid fa-folder-tree text-[11px]"></i>
                                <span>Browse Folder (All Subdirs)</span>
                            </button>
                            <button
                                type="button"
                                :disabled="isUploading || isScanning"
                                @click="fileInputRef?.click()"
                                class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                            >
                                <i class="fa-solid fa-file-excel text-emerald-600 text-[11px]"></i>
                                <span>Browse Files</span>
                            </button>
                        </div>
                    </div>

                    <input
                        ref="folderInputRef"
                        type="file"
                        webkitdirectory
                        directory
                        multiple
                        class="hidden"
                        @change="handleFolderChange"
                    />
                    <input
                        ref="fileInputRef"
                        type="file"
                        accept=".xlsx,.xls,.xlsm,.csv"
                        multiple
                        class="hidden"
                        @change="handleFileChange"
                    />
                </div>

                <!-- Search & PO Pattern Filter Controls -->
                <div v-if="stagedEntries.length" class="space-y-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                        <div class="relative flex-1">
                            <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Search file name or folder path across all subdirectories..."
                                class="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                            />
                        </div>

                        <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer whitespace-nowrap">
                            <input
                                v-model="poPatternOnly"
                                type="checkbox"
                                class="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                            />
                            <span>PO Pattern Only</span>
                            <span class="px-1.5 py-0.5 rounded-full bg-slate-900 text-white font-mono text-[10px] font-bold">
                                {{ poMatchCount }}/{{ stagedEntries.length }}
                            </span>
                        </label>
                    </div>

                    <!-- Staged Files List -->
                    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-[11px] text-slate-600">
                            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                                <input
                                    type="checkbox"
                                    :checked="allVisibleSelected"
                                    @change="toggleSelectAllVisible"
                                    class="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                                />
                                <span>
                                    Showing {{ filteredEntries.length }} of {{ stagedEntries.length }} spreadsheet(s)
                                    ({{ selectedUploadEntries.length }} selected)
                                </span>
                            </label>
                            <button
                                type="button"
                                @click="clearAll"
                                class="text-rose-600 hover:text-rose-700 font-bold cursor-pointer"
                            >
                                Clear All
                            </button>
                        </div>

                        <div class="max-h-56 overflow-y-auto divide-y divide-slate-100">
                            <div
                                v-for="entry in filteredEntries"
                                :key="entry.id"
                                class="px-3 py-2 flex items-center gap-2.5 hover:bg-slate-50 transition-colors text-xs"
                            >
                                <input
                                    v-model="entry.selected"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-teal-600 focus:ring-teal-500 shrink-0"
                                />
                                <i class="fa-solid fa-file-excel text-emerald-600 shrink-0"></i>
                                <div class="min-w-0 flex-1">
                                    <div class="font-semibold text-slate-800 truncate">{{ entry.name }}</div>
                                    <div v-if="entry.folder" class="text-[10px] text-slate-400 font-mono truncate">
                                        <i class="fa-regular fa-folder mr-1"></i>{{ entry.folder }}
                                    </div>
                                </div>
                                <span
                                    v-if="entry.matchesPoPattern"
                                    class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-700 border border-teal-200 shrink-0"
                                >
                                    PO
                                </span>
                                <span class="text-[10px] font-mono text-slate-500 shrink-0">{{ formatFileSize(entry.size) }}</span>
                                <button
                                    type="button"
                                    @click="removeEntry(entry.id)"
                                    class="text-slate-400 hover:text-rose-600 px-1 cursor-pointer shrink-0"
                                    title="Remove"
                                >
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>

                            <div v-if="!filteredEntries.length" class="p-4 text-center text-xs text-slate-500">
                                <span v-if="poPatternOnly && poMatchCount === 0">
                                    No files matched the default PO pattern (<code class="font-mono">######-##-PO-*</code>).
                                    <button type="button" @click="poPatternOnly = false" class="text-teal-600 font-bold underline ml-1 cursor-pointer">
                                        Show all {{ stagedEntries.length }} files
                                    </button>
                                </span>
                                <span v-else>No files match your search filter.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="uploadError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-center gap-2">
                    <i class="fa-solid fa-circle-exclamation text-rose-500 shrink-0"></i>
                    <span>{{ uploadError }}</span>
                </div>

                <!-- Instant 1-Click Sample Generator Box -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center text-xs shrink-0">
                            <i class="fa-solid fa-bolt"></i>
                        </div>
                        <div>
                            <div class="text-xs font-bold text-slate-900">Need test data?</div>
                            <div class="text-[11px] text-slate-500">Instantly generate a realistic industrial order with custom specs & BOM attributes</div>
                        </div>
                    </div>

                    <Button
                        variant="secondary"
                        size="xs"
                        :loading="isUploading"
                        @click="handleGenerateSample"
                        icon="fa-solid fa-wand-magic-sparkles"
                    >
                        Generate Sample
                    </Button>
                </div>
            </div>

            <!-- Actions Footer -->
            <div class="mt-5 pt-4 border-t border-slate-200 flex items-center justify-between">
                <Button variant="ghost" size="sm" @click="$emit('close')">
                    Cancel
                </Button>

                <Button
                    variant="primary"
                    size="sm"
                    :loading="isUploading"
                    :disabled="!selectedUploadEntries.length"
                    @click="handleUpload"
                    icon="fa-solid fa-file-import"
                >
                    {{ isUploading ? 'Processing File Ingestion...' : `Start Ingestion (${selectedUploadEntries.length})` }}
                </Button>
            </div>
        </div>
    </Modal>
</template>
