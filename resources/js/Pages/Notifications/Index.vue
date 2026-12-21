<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
    kpis: Object,
    notifications: Object,
    filters: Object,
});

const toast = useToast();

const filterType = ref(props.filters?.filter_type || 'all');
const searchQuery = ref(props.filters?.search || '');

function setFilter(type) {
    filterType.value = type;
    applyFilters();
}

function applyFilters() {
    router.get(route('notifications.index'), {
        filter_type: filterType.value,
        search: searchQuery.value,
    }, { preserveState: true, replace: true });
}

async function markAllRead() {
    try {
        await axios.post(route('api.notifications.mark_read'), { id: 'all' });
        toast.success('All notifications marked as read.');
        router.reload({ only: ['notifications', 'kpis'] });
    } catch (e) {
        toast.error('Failed to mark read.');
    }
}

const isSuperAdmin = computed(() => Boolean(usePage().props.auth?.user?.is_super_admin));

async function archiveAllRead() {
    try {
        await axios.post(route('api.notifications.archive'), { id: 'all' });
        toast.success('Read notifications archived.');
        router.reload({ only: ['notifications', 'kpis'] });
    } catch (e) {
        toast.error('Failed to archive notifications.');
    }
}

async function markSingleRead(id) {
    try {
        await axios.post(route('api.notifications.mark_read'), { id });
        toast.success('Notification marked read.');
        router.reload({ only: ['notifications', 'kpis'] });
    } catch (e) {
        toast.error('Failed to update.');
    }
}

async function archiveSingle(id) {
    try {
        await axios.post(route('api.notifications.archive'), { id });
        toast.success('Notification archived.');
        router.reload({ only: ['notifications', 'kpis'] });
    } catch (e) {
        toast.error('Failed to archive.');
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Notifications & Subscribed Events Log" />

        <div class="p-3.5 space-y-3 max-w-[1600px] mx-auto">
            
            <!-- Compact Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-tr from-sky-500 to-indigo-600 text-white flex items-center justify-center text-base shadow-xs shrink-0">
                        <i class="fa-solid fa-bell"></i>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900 tracking-tight leading-none">Notifications &amp; Subscribed Events Log</h1>
                        <p class="text-[11px] text-slate-500 font-medium mt-0.5">
                            Order updates, team assignments, stage transfers &amp; system broadcasts
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="markAllRead" class="px-2.5 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-check-double text-sky-600 text-[11px]"></i>
                        <span>Mark All Read</span>
                    </button>
                    <button v-if="isSuperAdmin" type="button" @click="archiveAllRead" class="px-2.5 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-box-archive text-slate-500 text-[11px]"></i>
                        <span>Archive Read</span>
                    </button>
                    <button type="button" @click="applyFilters" class="px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow-2xs transition flex items-center gap-1.5">
                        <i class="fa-solid fa-rotate text-[11px]"></i>
                        <span>Refresh</span>
                    </button>
                </div>
            </div>

            <!-- Standard Compact Colorful KPI Tiles -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                <div @click="setFilter('all')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-indigo-600 shadow-xs flex flex-col justify-between hover:bg-indigo-50/20 transition cursor-pointer group', filterType === 'all' ? 'border-indigo-500 ring-2 ring-indigo-500/20 bg-indigo-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Updates</span>
                        <div class="w-6 h-6 rounded bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-bell"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-slate-900 font-mono tracking-tight">{{ Number(kpis?.total_count || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-slate-400 font-medium">All logged</span>
                    </div>
                </div>

                <div @click="setFilter('unread')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-sky-500 shadow-xs flex flex-col justify-between hover:bg-sky-50/20 transition cursor-pointer group', filterType === 'unread' ? 'border-sky-500 ring-2 ring-sky-500/20 bg-sky-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-sky-700 uppercase tracking-wider">Unread Broadcasts</span>
                        <div class="w-6 h-6 rounded bg-sky-50 text-sky-600 flex items-center justify-center text-xs"><i class="fa-solid fa-envelope-open-text"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-sky-600 font-mono tracking-tight">{{ Number(kpis?.unread_count || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-sky-600 font-medium">Attention</span>
                    </div>
                </div>

                <div @click="setFilter('stages')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-emerald-600 shadow-xs flex flex-col justify-between hover:bg-emerald-50/20 transition cursor-pointer group', filterType === 'stages' ? 'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-emerald-700 uppercase tracking-wider">Order &amp; Stage Updates</span>
                        <div class="w-6 h-6 rounded bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fa-solid fa-file-invoice"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-emerald-600 font-mono tracking-tight">{{ Number(kpis?.order_updates || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-emerald-600 font-medium">Transitions</span>
                    </div>
                </div>

                <div @click="setFilter('unassigned')" :class="['p-2.5 rounded-lg bg-white border border-l-4 border-l-rose-600 shadow-xs flex flex-col justify-between hover:bg-rose-50/20 transition cursor-pointer group', filterType === 'unassigned' ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/30' : 'border-slate-200']">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-rose-700 uppercase tracking-wider">Unassignments</span>
                        <div class="w-6 h-6 rounded bg-rose-50 text-rose-600 flex items-center justify-center text-xs"><i class="fa-solid fa-user-minus"></i></div>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-xl font-extrabold text-rose-600 font-mono tracking-tight">{{ Number(kpis?.unassigned_notices || 0).toLocaleString() }}</span>
                        <span class="text-[10px] text-rose-600 font-medium">Removed</span>
                    </div>
                </div>
            </div>

            <!-- Compact Filter Pills & Search Bar -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-2.5 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-2.5 font-mono">
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" @click="setFilter('all')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', filterType === 'all' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        All Activity
                    </button>
                    <button type="button" @click="setFilter('unread')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', filterType === 'unread' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Unread Only
                    </button>
                    <button type="button" @click="setFilter('assigned')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', filterType === 'assigned' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Assignments
                    </button>
                    <button type="button" @click="setFilter('stages')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', filterType === 'stages' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Stage Moves
                    </button>
                    <button type="button" @click="setFilter('unassigned')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition', filterType === 'unassigned' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700']">
                        Unassignments
                    </button>
                </div>

                <div class="relative w-full md:w-64">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" v-model="searchQuery" placeholder="Search notification or order..."
                           @keydown.enter="applyFilters"
                           class="w-full pl-8 pr-3 py-1 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold focus:outline-none focus:border-indigo-600 focus:bg-white transition" />
                </div>
            </div>

            <!-- Notifications List (Dense rows) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden divide-y divide-slate-100">
                <div v-if="!notifications?.data?.length" class="text-center py-10 text-slate-400">
                    <div class="w-9 h-9 rounded-xl bg-slate-100 flex items-center justify-center mx-auto mb-2 text-slate-400 text-sm">
                        <i class="fa-solid fa-bell-slash"></i>
                    </div>
                    <p class="font-bold text-slate-700 text-xs">No notifications found</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">You are all caught up on your subscribed order and team events.</p>
                </div>

                <div v-for="n in notifications?.data" :key="n.pk_notification_id"
                     :class="[
                         'p-2.5 sm:px-3 sm:py-2 flex items-start justify-between gap-3 transition hover:bg-slate-50/80',
                         !n.is_read ? 'bg-sky-50/40 border-l-4 border-sky-500' : ''
                     ]">
                    
                    <div class="flex items-start gap-2.5 flex-1 min-w-0">
                        <div :class="[
                            'w-7 h-7 rounded-lg flex items-center justify-center text-xs shrink-0 shadow-2xs mt-0.5',
                            n.notification_type === 'unassigned' ? 'bg-rose-50 text-rose-600 border border-rose-200' :
                            (n.notification_type === 'assignment' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' :
                            (n.notification_type === 'stage_change' ? 'bg-sky-50 text-sky-600 border border-sky-200' : 'bg-indigo-50 text-indigo-600 border border-indigo-200'))
                        ]">
                            <i :class="[
                                n.notification_type === 'unassigned' ? 'fa-solid fa-user-minus' :
                                (n.notification_type === 'assignment' ? 'fa-solid fa-user-check' :
                                (n.notification_type === 'stage_change' ? 'fa-solid fa-route' : 'fa-solid fa-bell'))
                            ]" class="text-[11px]"></i>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-bold text-xs text-slate-900">{{ n.title }}</span>
                                <span :class="[
                                    'px-1.5 py-0.2 rounded text-[9px] font-black uppercase',
                                    n.notification_type === 'unassigned' ? 'bg-rose-100 text-rose-700' :
                                    (n.notification_type === 'assignment' ? 'bg-emerald-100 text-emerald-700' :
                                    (n.notification_type === 'stage_change' ? 'bg-sky-100 text-sky-700' : 'bg-slate-100 text-slate-700'))
                                ]">
                                    {{ n.notification_type || 'Update' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">{{ n.message }}</p>
                            <div class="text-[10px] text-slate-400 mt-1 flex items-center gap-2 font-mono">
                                <span><i class="fa-regular fa-clock mr-1"></i>{{ n.created_at }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Row Actions -->
                    <div class="flex items-center gap-1 shrink-0">
                        <button v-if="!n.is_read" type="button" @click="markSingleRead(n.pk_notification_id)" class="px-2 py-0.5 text-[10px] font-bold text-sky-700 hover:bg-sky-50 rounded transition" title="Mark as Read">
                            Mark Read
                        </button>
                        <button v-if="isSuperAdmin" type="button" @click="archiveSingle(n.pk_notification_id)" class="p-1 text-slate-400 hover:text-slate-600 rounded transition" title="Archive">
                            <i class="fa-solid fa-box-archive text-[11px]"></i>
                        </button>
                    </div>

                </div>

                <!-- Pagination -->
                <div v-if="notifications?.links?.length" class="px-3 py-1.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 font-mono">
                    <div>Showing {{ notifications.from }} to {{ notifications.to }} of {{ notifications.total }} items</div>
                    <div class="flex items-center gap-1">
                        <Link v-for="l in notifications.links" :key="l.label" :href="l.url || '#'" v-html="l.label"
                              :class="['px-2.5 py-1 rounded-lg border text-xs font-bold transition', l.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100', !l.url ? 'opacity-40 pointer-events-none' : '']" />
                    </div>
                </div>
            </div>

        </div>

    </AuthenticatedLayout>
</template>
