<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    kpis: Object,
    logs: Object,
    filters: Object,
});

const toast = useToast();

const searchQuery = ref(props.filters?.search || '');
const categoryFilter = ref(props.filters?.category || '');

const showAddModal = ref(false);
const logForm = ref({
    title: '',
    category: 'Feature',
    version_tag: props.kpis?.latest_version || 'v1.5.0',
    summary: '',
    details: '',
    files_modified: '',
});
const isSaving = ref(false);

function applyFilters() {
    router.get(route('update_log.index'), {
        search: searchQuery.value,
        category: categoryFilter.value,
    }, { preserveState: true, replace: true });
}

function setCategory(cat) {
    categoryFilter.value = cat;
    applyFilters();
}

async function saveLog() {
    if (!logForm.value.title || !logForm.value.summary) {
        toast.error('Please enter title and summary.');
        return;
    }

    isSaving.value = true;
    try {
        const res = await axios.post(route('api.update_log.create'), logForm.value);
        if (res.data?.success) {
            toast.success(res.data.message);
            showAddModal.value = false;
            router.reload({ only: ['logs', 'kpis'] });
        }
    } catch (e) {
        toast.error('Failed to save update log.');
    } finally {
        isSaving.value = false;
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Update Log & Changelog" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            
            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-tr from-indigo-700 via-indigo-600 to-violet-600 text-white flex items-center justify-center text-base shadow-inner shrink-0">
                        <i class="fa-solid fa-history"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight">Update Log &amp; Iterations</h1>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-indigo-100 text-indigo-700 border border-indigo-200">
                                {{ kpis?.latest_version || 'v1.5.0' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 font-medium mt-0.5">
                            Prompt-by-prompt chronological changelog tracking features, bug fixes, architecture, and modified files with date &amp; time.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="showAddModal = true" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow-xs transition flex items-center gap-2">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Log Iteration</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Ribbon -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-2.5">
                <div @click="setCategory('')" :class="['p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:bg-slate-50/60 transition cursor-pointer group', !categoryFilter ? 'ring-2 ring-indigo-500' : '']">
                    <div class="flex items-center justify-between text-xs font-bold text-slate-500">
                        <span>Total Prompts</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-terminal"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-slate-900 mt-1 font-mono">{{ kpis?.total_prompts || 0 }}</div>
                    <div class="text-[10px] text-slate-400 font-medium">Logged iterations</div>
                </div>

                <div @click="setCategory('Bug Fix')" :class="['p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-rose-500 shadow-xs flex flex-col justify-between hover:bg-slate-50/60 transition cursor-pointer group', categoryFilter === 'Bug Fix' ? 'ring-2 ring-rose-500' : '']">
                    <div class="flex items-center justify-between text-xs font-bold text-rose-700">
                        <span>Bug Fixes</span>
                        <div class="w-6 h-6 rounded bg-rose-50 text-rose-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-bug"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-rose-600 mt-1 font-mono">{{ kpis?.bug_fixes || 0 }}</div>
                    <div class="text-[10px] text-rose-600/70 font-medium">Issues resolved</div>
                </div>

                <div @click="setCategory('Feature')" :class="['p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-emerald-600 shadow-xs flex flex-col justify-between hover:bg-slate-50/60 transition cursor-pointer group', categoryFilter === 'Feature' ? 'ring-2 ring-emerald-500' : '']">
                    <div class="flex items-center justify-between text-xs font-bold text-emerald-700">
                        <span>Features Added</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-cube"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-emerald-600 mt-1 font-mono">{{ kpis?.features || 0 }}</div>
                    <div class="text-[10px] text-emerald-600/70 font-medium">New modules &amp; engines</div>
                </div>

                <div @click="setCategory('Architecture')" :class="['p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-cyan-600 shadow-xs flex flex-col justify-between hover:bg-slate-50/60 transition cursor-pointer group', categoryFilter === 'Architecture' ? 'ring-2 ring-cyan-500' : '']">
                    <div class="flex items-center justify-between text-xs font-bold text-cyan-700">
                        <span>Architecture</span>
                        <div class="w-6 h-6 rounded bg-cyan-50 text-cyan-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-cyan-600 mt-1 font-mono">{{ kpis?.architecture || 0 }}</div>
                    <div class="text-[10px] text-cyan-600/70 font-medium">RBAC &amp; state engines</div>
                </div>

                <div @click="setCategory('UI/UX')" :class="['p-2.5 rounded-lg bg-white border border-slate-200 border-l-4 border-l-purple-600 shadow-xs flex flex-col justify-between hover:bg-slate-50/60 transition cursor-pointer group', categoryFilter === 'UI/UX' ? 'ring-2 ring-purple-500' : '']">
                    <div class="flex items-center justify-between text-xs font-bold text-purple-700">
                        <span>UI / UX Polish</span>
                        <div class="w-6 h-6 rounded bg-purple-50 text-purple-600 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-palette"></i>
                        </div>
                    </div>
                    <div class="text-xl font-black text-purple-600 mt-1 font-mono">{{ kpis?.ui_ux || 0 }}</div>
                    <div class="text-[10px] text-purple-600/70 font-medium">Design &amp; layouts</div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-2.5 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" @click="setCategory('')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', !categoryFilter ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        All Iterations
                    </button>
                    <button type="button" @click="setCategory('Feature')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', categoryFilter === 'Feature' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Features
                    </button>
                    <button type="button" @click="setCategory('Bug Fix')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', categoryFilter === 'Bug Fix' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Bug Fixes
                    </button>
                    <button type="button" @click="setCategory('UI/UX')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', categoryFilter === 'UI/UX' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        UI / UX
                    </button>
                    <button type="button" @click="setCategory('Architecture')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', categoryFilter === 'Architecture' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Architecture
                    </button>
                </div>

                <div class="relative w-full md:w-72">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" v-model="searchQuery" placeholder="Search prompts, changelog, files..."
                           @keydown.enter="applyFilters"
                           class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition" />
                </div>
            </div>

            <!-- Timeline Entries -->
            <div class="space-y-2.5">
                <div v-if="!logs?.data?.length" class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-400">
                    <i class="fa-solid fa-code-commit text-2xl mb-2 text-slate-300 block"></i>
                    <p class="text-xs font-semibold">No changelog iterations found</p>
                </div>

                <div v-for="log in logs?.data" :key="log.pk_update_id" class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 transition hover:shadow-xs">
                    <div class="flex items-start justify-between gap-2.5 flex-wrap mb-1.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2 py-0.5 rounded-md text-xs font-mono font-black bg-indigo-50 text-indigo-700 border border-indigo-200">
                                Prompt #{{ log.prompt_number }}
                            </span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-100 text-slate-700">
                                {{ log.version_tag }}
                            </span>
                            <span :class="[
                                'px-2 py-0.5 rounded-full text-[10px] font-black uppercase',
                                log.category === 'Bug Fix' ? 'bg-rose-100 text-rose-800' :
                                (log.category === 'Feature' ? 'bg-emerald-100 text-emerald-800' :
                                (log.category === 'UI/UX' ? 'bg-purple-100 text-purple-800' : 'bg-sky-100 text-sky-800'))
                            ]">
                                {{ log.category }}
                            </span>
                        </div>

                        <div class="text-[11px] text-slate-400 font-mono flex items-center gap-2">
                            <span><i class="fa-solid fa-user-pen mr-1"></i>{{ log.author_name || 'Antigravity' }}</span>
                            <span>•</span>
                            <span><i class="fa-regular fa-clock mr-1"></i>{{ log.logged_at || log.created_at }}</span>
                        </div>
                    </div>

                    <h3 class="text-xs font-extrabold text-slate-900 tracking-tight mb-1">{{ log.title }}</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">{{ log.summary }}</p>

                    <div v-if="log.details" class="mt-2 p-2.5 rounded-lg bg-slate-50 border border-slate-100 text-[11px] text-slate-700 whitespace-pre-line leading-relaxed font-mono">
                        {{ log.details }}
                    </div>

                    <div v-if="log.files_modified" class="mt-2.5 pt-2 border-t border-slate-100 flex items-center gap-1.5 flex-wrap text-[10.5px]">
                        <span class="font-bold text-slate-400"><i class="fa-regular fa-file-code mr-1"></i>Files Modified:</span>
                        <span v-for="file in log.files_modified.split(',')" :key="file" class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                            {{ file.trim() }}
                        </span>
                    </div>
                </div>

                <!-- Pagination -->
                <div v-if="logs?.links?.length" class="p-2.5 bg-white rounded-xl border border-slate-200 flex items-center justify-between text-xs text-slate-500">
                    <div>Showing {{ logs.from }} to {{ logs.to }} of {{ logs.total }} prompts</div>
                    <div class="flex items-center gap-1">
                        <Link v-for="l in logs.links" :key="l.label" :href="l.url || '#'" v-html="l.label"
                              :class="['px-2.5 py-1 rounded-lg border text-xs font-bold transition', l.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100', !l.url ? 'opacity-40 pointer-events-none' : '']" />
                    </div>
                </div>
            </div>

        </div>

        <!-- Add Iteration Modal -->
        <div v-if="showAddModal" class="fixed inset-0 z-[10020] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-fade-in">
            <div class="bg-white rounded-2xl shadow-2xl max-w-xl w-full border border-slate-200 overflow-hidden flex flex-col max-h-[90vh]">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">Log New Prompt Iteration</h3>
                    <button type="button" @click="showAddModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="p-6 overflow-y-auto space-y-3.5 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Category</label>
                            <select v-model="logForm.category" class="w-full font-semibold rounded-xl border border-slate-300 p-2">
                                <option value="Feature">Feature Added</option>
                                <option value="Bug Fix">Bug Fix</option>
                                <option value="UI/UX">UI / UX Enhancement</option>
                                <option value="Architecture">Architecture & Security</option>
                                <option value="Optimization">Performance Optimization</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Version Tag</label>
                            <input type="text" v-model="logForm.version_tag" placeholder="v1.5.0" class="w-full font-mono font-bold rounded-xl border border-slate-300 p-2" />
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Iteration Title *</label>
                        <input type="text" v-model="logForm.title" placeholder="Brief summary title..." class="w-full font-bold rounded-xl border border-slate-300 p-2" />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Executive Summary *</label>
                        <textarea v-model="logForm.summary" rows="2" placeholder="High-level overview of accomplishments..." class="w-full font-medium rounded-xl border border-slate-300 p-2"></textarea>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Technical Details & Bullet Points</label>
                        <textarea v-model="logForm.details" rows="3" placeholder="Key implementations, algorithms, or fixes..." class="w-full font-mono rounded-xl border border-slate-300 p-2"></textarea>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Files Modified (Comma-separated)</label>
                        <input type="text" v-model="logForm.files_modified" placeholder="AuthenticatedLayout.vue, routes/web.php..." class="w-full font-mono rounded-xl border border-slate-300 p-2" />
                    </div>
                </div>

                <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" @click="showAddModal = false" class="px-4 py-2 text-xs font-bold bg-white border border-slate-300 rounded-xl">Cancel</button>
                    <button type="button" @click="saveLog" :disabled="isSaving" class="px-5 py-2 text-xs font-bold bg-indigo-600 text-white rounded-xl">Save Iteration</button>
                </div>
            </div>
        </div>

    </AuthenticatedLayout>
</template>
