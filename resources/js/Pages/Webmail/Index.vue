<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useToast } from '@/Composables/useToast';
import axios from 'axios';

const props = defineProps({
    initial_emails: {
        type: Array,
        default: () => [],
    },
    folder_counts: {
        type: Object,
        default: () => ({
            inbox: 0,
            sent: 0,
            drafts: 0,
            archive: 0,
            flagged: 0,
            trash: 0,
        }),
    },
    tags: {
        type: Array,
        default: () => [],
    },
    dashboard: {
        type: Object,
        default: () => ({
            total_emails: 0,
            unread_count: 0,
            flagged_count: 0,
            notify_alert_count: 0,
            tag_distribution: [],
            alert_emails: [],
        }),
    },
    current_folder: {
        type: String,
        default: 'inbox',
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    can_send: {
        type: Boolean,
        default: true,
    },
});

const toast = useToast();
const emails = ref([...props.initial_emails]);
const folderCounts = ref({ ...props.folder_counts });
const tagsList = ref([...props.tags]);
const dashboardData = ref({ ...props.dashboard });

const activeFolder = ref(props.current_folder || 'inbox');
const selectedTagId = ref(props.filters.tag_id || null);
const activeFilterTab = ref(props.filters.filter || 'all');
const searchQuery = ref(props.filters.search || '');
const selectedEmail = ref(emails.value[0] || null);

const showDashboard = ref(true);
const isLoading = ref(false);

// Compose Modal
const showComposeModal = ref(false);
const isSending = ref(false);
const composeForm = ref({
    to_address: '',
    cc_address: '',
    subject: '',
    body: '',
    priority: 'Normal',
    tag_ids: [],
});

// Quick Reply State
const quickReplyText = ref('');
const isReplying = ref(false);

// Tag Manager Modal
const showTagModal = ref(false);
const isSavingTag = ref(false);
const tagForm = ref({
    id: null,
    tag_name: '',
    tag_color: '#0284c7',
    tag_bg: '#e0f2fe',
    icon: 'fa-solid fa-tag',
    is_notify_alert: true,
    description: '',
});

// Preset Colors for Tags
const PRESET_TAG_COLORS = [
    { label: 'Red / Alert', color: '#e11d48', bg: '#ffe4e6' },
    { label: 'Amber / Urgent', color: '#d97706', bg: '#fef3c7' },
    { label: 'Blue / Info', color: '#0284c7', bg: '#e0f2fe' },
    { label: 'Indigo / Orders', color: '#4f46e5', bg: '#e0e7ff' },
    { label: 'Purple / VIP', color: '#7c3aed', bg: '#ede9fe' },
    { label: 'Emerald / Approved', color: '#059669', bg: '#d1fae5' },
    { label: 'Rose / Escalation', color: '#be123c', bg: '#ffe4e6' },
    { label: 'Slate / General', color: '#475569', bg: '#f1f5f9' },
];

const selectPresetColor = (preset) => {
    tagForm.value.tag_color = preset.color;
    tagForm.value.tag_bg = preset.bg;
};

// Folders definitions matching Outlook
const FOLDERS = [
    { key: 'inbox', label: 'Inbox', icon: 'fa-solid fa-inbox', badgeKey: 'inbox' },
    { key: 'sent', label: 'Sent Items', icon: 'fa-solid fa-paper-plane', badgeKey: 'sent' },
    { key: 'drafts', label: 'Drafts', icon: 'fa-solid fa-file-pen', badgeKey: 'drafts' },
    { key: 'flagged', label: 'Flagged', icon: 'fa-solid fa-flag text-rose-500', badgeKey: 'flagged' },
    { key: 'archive', label: 'Archive', icon: 'fa-solid fa-box-archive', badgeKey: 'archive' },
    { key: 'trash', label: 'Deleted Items', icon: 'fa-solid fa-trash-can', badgeKey: 'trash' },
];

// Fetch Emails via AJAX
const fetchEmails = async () => {
    isLoading.value = true;
    try {
        const res = await axios.get(route('webmail.emails'), {
            params: {
                folder: activeFolder.value,
                filter: activeFilterTab.value,
                search: searchQuery.value || undefined,
                tag_id: selectedTagId.value || undefined,
            }
        });
        if (res.data?.success) {
            emails.value = res.data.emails || [];
            folderCounts.value = res.data.counts || folderCounts.value;
            // Retain selected email if still in list, else select first
            if (selectedEmail.value) {
                const found = emails.value.find(e => e.id === selectedEmail.value.id);
                selectedEmail.value = found || emails.value[0] || null;
            } else {
                selectedEmail.value = emails.value[0] || null;
            }
        }
    } catch (e) {
        toast.error('Failed to load emails.');
    } finally {
        isLoading.value = false;
    }
};

const selectFolder = (fKey) => {
    activeFolder.value = fKey;
    selectedTagId.value = null;
    fetchEmails();
};

const selectTag = (tId) => {
    selectedTagId.value = selectedTagId.value === tId ? null : tId;
    fetchEmails();
};

const setFilterTab = (tab) => {
    activeFilterTab.value = tab;
    fetchEmails();
};

const handleSearch = () => {
    fetchEmails();
};

const selectEmailItem = (email) => {
    selectedEmail.value = email;
    if (!email.is_read) {
        toggleReadStatus(email, true);
    }
};

// Email Actions
const toggleReadStatus = async (email, markAs = null) => {
    const newStatus = markAs !== null ? markAs : !email.is_read;
    email.is_read = newStatus;
    try {
        const res = await axios.post(route('webmail.read', { id: email.id }), { is_read: newStatus });
        if (res.data?.success) {
            if (activeFolder.value === 'inbox') {
                folderCounts.value.inbox = Math.max(0, folderCounts.value.inbox + (newStatus ? -1 : 1));
            }
        }
    } catch (e) {
        // revert on fail
        email.is_read = !newStatus;
    }
};

const toggleFlagStatus = async (email) => {
    const newStatus = !email.is_flagged;
    email.is_flagged = newStatus;
    try {
        const res = await axios.post(route('webmail.flag', { id: email.id }));
        if (res.data?.success) {
            folderCounts.value.flagged = Math.max(0, folderCounts.value.flagged + (newStatus ? 1 : -1));
            toast.success(newStatus ? 'Flagged for follow-up.' : 'Unflagged.');
        }
    } catch (e) {
        email.is_flagged = !newStatus;
    }
};

const moveEmail = async (email, targetFolder) => {
    try {
        const res = await axios.post(route('webmail.move', { id: email.id }), { folder: targetFolder });
        if (res.data?.success) {
            toast.success(res.data.message);
            emails.value = emails.value.filter(e => e.id !== email.id);
            selectedEmail.value = emails.value[0] || null;
            refreshDashboard();
        }
    } catch (e) {
        toast.error('Failed to move email.');
    }
};

const refreshDashboard = async () => {
    try {
        const res = await axios.get(route('webmail.dashboard'));
        if (res.data?.success) {
            dashboardData.value = res.data.dashboard;
        }
    } catch (e) {
        // silent
    }
};

// Send Compose
const sendEmail = async () => {
    if (!composeForm.value.to_address.trim()) {
        toast.warning('Recipient email is required.');
        return;
    }
    if (!composeForm.value.subject.trim()) {
        toast.warning('Subject line is required.');
        return;
    }

    isSending.value = true;
    try {
        const res = await axios.post(route('webmail.send'), composeForm.value);
        if (res.data?.success) {
            toast.success('Email dispatched successfully via Outlook SMTP bridge.');
            showComposeModal.value = false;
            composeForm.value = {
                to_address: '',
                cc_address: '',
                subject: '',
                body: '',
                priority: 'Normal',
                tag_ids: [],
            };
            if (activeFolder.value === 'sent') {
                fetchEmails();
            }
            refreshDashboard();
        }
    } catch (e) {
        toast.error(e.response?.data?.error || 'Failed to send email.');
    } finally {
        isSending.value = false;
    }
};

// Quick Reply
const sendQuickReply = async () => {
    if (!quickReplyText.value.trim() || !selectedEmail.value) return;

    isReplying.value = true;
    try {
        const payload = {
            to_address: selectedEmail.value.from_email || selectedEmail.value.to_address,
            subject: 'Re: ' + selectedEmail.value.subject.replace(/^Re:\s*/i, ''),
            body: quickReplyText.value,
            priority: 'Normal',
            tag_ids: (selectedEmail.value.tags || []).map(t => t.id),
        };
        const res = await axios.post(route('webmail.send'), payload);
        if (res.data?.success) {
            toast.success('Reply sent successfully.');
            quickReplyText.value = '';
            refreshDashboard();
        }
    } catch (e) {
        toast.error('Failed to send reply.');
    } finally {
        isReplying.value = false;
    }
};

// Open Tag Form
const openTagModal = (tag = null) => {
    if (tag) {
        tagForm.value = {
            id: tag.id,
            tag_name: tag.tag_name,
            tag_color: tag.tag_color || '#0284c7',
            tag_bg: tag.tag_bg || '#e0f2fe',
            icon: tag.icon || 'fa-solid fa-tag',
            is_notify_alert: Boolean(tag.is_notify_alert),
            description: tag.description || '',
        };
    } else {
        tagForm.value = {
            id: null,
            tag_name: '',
            tag_color: '#0284c7',
            tag_bg: '#e0f2fe',
            icon: 'fa-solid fa-tag',
            is_notify_alert: true,
            description: '',
        };
    }
    showTagModal.value = true;
};

const saveTag = async () => {
    if (!tagForm.value.tag_name.trim()) {
        toast.warning('Tag name is required.');
        return;
    }

    isSavingTag.value = true;
    try {
        const res = await axios.post(route('webmail.tags.save'), tagForm.value);
        if (res.data?.success) {
            toast.success(res.data.message);
            showTagModal.value = false;
            // Update local tags
            const updated = res.data.tag;
            const idx = tagsList.value.findIndex(t => t.id === updated.id);
            if (idx > -1) {
                tagsList.value[idx] = updated;
            } else {
                tagsList.value.push(updated);
            }
            refreshDashboard();
        }
    } catch (e) {
        toast.error('Failed to save tag.');
    } finally {
        isSavingTag.value = false;
    }
};

// Jump directly to an alert email from the dashboard
const openAlertEmail = (alertItem) => {
    activeFolder.value = alertItem.folder || 'inbox';
    selectedEmail.value = alertItem;
    if (!alertItem.is_read) {
        toggleReadStatus(alertItem, true);
    }
    fetchEmails();
};

const getInitials = (name) => {
    if (!name) return 'U';
    return name.split(' ').map(p => p[0]).slice(0, 2).join('').toUpperCase();
};

const formatDate = (dateStr) => {
    if (!dateStr) return '';
    try {
        const d = new Date(dateStr);
        const today = new Date();
        if (d.toDateString() === today.toDateString()) {
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }
        return d.toLocaleDateString([], { month: 'short', day: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};

const formatFullDate = (dateStr) => {
    if (!dateStr) return '';
    try {
        return new Date(dateStr).toLocaleString([], {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return dateStr;
    }
};
</script>

<template>
    <Head title="Outlook Webmail Suite & Alert Center" />

    <AuthenticatedLayout>
        <div class="space-y-2.5 max-w-[2000px] mx-auto pb-6">

            <!-- ======================================================== -->
            <!-- TOP BAR: OUTLOOK COMMAND RIBBON & DASHBOARD TOGGLE       -->
            <!-- ======================================================== -->
            <div class="bg-white border border-slate-200 rounded-2xl p-3 shadow-xs flex flex-wrap items-center justify-between gap-3">
                
                <!-- Left: Outlook Brand & Status -->
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-sky-600 to-blue-700 text-white flex items-center justify-center text-lg shadow-sm shrink-0">
                        <i class="fa-solid fa-envelope-open-text"></i>
                    </div>
                    <div>
                        <h1 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                            <span>AIT Outlook 365 Webmail Suite</span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-black bg-sky-50 text-sky-700 border border-sky-200 uppercase tracking-wider">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Connected
                            </span>
                        </h1>
                        <p class="text-[11px] text-slate-500">
                            Enterprise communications, urgent tag alerts &amp; customer order notification center
                        </p>
                    </div>
                </div>

                <!-- Right: Actions & Dashboard View Toggle -->
                <div class="flex items-center gap-2">
                    <button 
                        type="button" 
                        @click="showDashboard = !showDashboard"
                        :class="showDashboard ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                        class="px-3 py-1.5 rounded-xl border text-xs font-bold transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                    >
                        <i class="fa-solid fa-chart-pie text-xs" :class="showDashboard ? 'text-indigo-600' : 'text-slate-500'"></i>
                        <span>Email Alerts Dashboard</span>
                        <span v-if="dashboardData.notify_alert_count > 0" class="min-w-[16px] h-4 px-1 rounded-full text-[9px] font-black bg-rose-500 text-white flex items-center justify-center animate-pulse">
                            {{ dashboardData.notify_alert_count }}
                        </span>
                    </button>

                    <button 
                        type="button" 
                        @click="openTagModal()"
                        class="px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition flex items-center gap-1.5 cursor-pointer shadow-2xs"
                    >
                        <i class="fa-solid fa-tags text-xs text-sky-600"></i>
                        <span>Create Tag</span>
                    </button>

                    <button 
                        type="button" 
                        @click="showComposeModal = true"
                        class="px-4 py-1.5 rounded-xl bg-gradient-to-r from-sky-600 to-blue-600 hover:from-sky-700 hover:to-blue-700 text-white font-extrabold text-xs transition flex items-center gap-2 shadow-xs cursor-pointer active:scale-98"
                    >
                        <i class="fa-solid fa-pen-to-square"></i>
                        <span>New Message</span>
                    </button>
                </div>
            </div>

            <!-- ======================================================== -->
            <!-- NOTIFICATION & EMAIL DATA DASHBOARD (Expandable)         -->
            <!-- ======================================================== -->
            <div v-if="showDashboard" class="bg-gradient-to-br from-slate-900 via-slate-900 to-indigo-950 rounded-2xl p-4 text-white border border-slate-800 shadow-md space-y-3.5 transition-all">
                
                <div class="flex items-center justify-between border-b border-white/10 pb-2">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-bell text-rose-400 text-sm"></i>
                        <span class="text-xs font-black uppercase tracking-wider text-rose-200">
                            Tag-Based Notification &amp; Priority Alerts Center
                        </span>
                        <span class="text-[10px] text-slate-400 font-normal">
                            (Live feed of emails tagged with alert rules)
                        </span>
                    </div>
                    <span class="text-[11px] font-mono text-slate-400">
                        {{ dashboardData.notify_alert_count }} Active Alert(s)
                    </span>
                </div>

                <!-- KPI Tiles Strip -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    
                    <!-- Total Inbound -->
                    <div class="p-3 rounded-xl bg-white/5 border border-white/10 flex items-center justify-between">
                        <div>
                            <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Total Mail Flow</div>
                            <div class="text-xl font-extrabold text-white font-mono mt-0.5">{{ dashboardData.total_emails || 0 }}</div>
                        </div>
                        <div class="w-8 h-8 rounded-lg bg-sky-500/20 text-sky-400 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-inbox"></i>
                        </div>
                    </div>

                    <!-- Unread Messages -->
                    <div class="p-3 rounded-xl bg-white/5 border border-white/10 flex items-center justify-between">
                        <div>
                            <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Unread Inbound</div>
                            <div class="text-xl font-extrabold text-sky-400 font-mono mt-0.5">{{ dashboardData.unread_count || 0 }}</div>
                        </div>
                        <div class="w-8 h-8 rounded-lg bg-sky-500/20 text-sky-400 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-envelope"></i>
                        </div>
                    </div>

                    <!-- Important / Notify Tag Alerts -->
                    <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 flex items-center justify-between">
                        <div>
                            <div class="text-[10px] font-bold text-rose-300 uppercase tracking-wider flex items-center gap-1">
                                <span>Tag Alerts (Urgent)</span>
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-ping"></span>
                            </div>
                            <div class="text-xl font-extrabold text-rose-400 font-mono mt-0.5">{{ dashboardData.notify_alert_count || 0 }}</div>
                        </div>
                        <div class="w-8 h-8 rounded-lg bg-rose-500/20 text-rose-400 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                    </div>

                    <!-- Flagged Follow-ups -->
                    <div class="p-3 rounded-xl bg-white/5 border border-white/10 flex items-center justify-between">
                        <div>
                            <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Flagged Follow-ups</div>
                            <div class="text-xl font-extrabold text-amber-400 font-mono mt-0.5">{{ dashboardData.flagged_count || 0 }}</div>
                        </div>
                        <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-400 flex items-center justify-center text-sm">
                            <i class="fa-solid fa-flag"></i>
                        </div>
                    </div>
                </div>

                <!-- Live Tag Alerts Carousel / Cards Strip -->
                <div v-if="dashboardData.alert_emails && dashboardData.alert_emails.length > 0" class="space-y-1.5">
                    <div class="text-[11px] font-bold text-slate-300 flex items-center justify-between">
                        <span>Urgent Notification Items Requiring Immediate Attention:</span>
                        <span class="text-[10px] text-slate-400">Click to read in workspace</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">
                        <div 
                            v-for="alertItem in dashboardData.alert_emails.slice(0, 6)" 
                            :key="alertItem.id"
                            @click="openAlertEmail(alertItem)"
                            class="p-2.5 rounded-xl bg-white/10 hover:bg-white/15 border border-white/15 cursor-pointer transition flex items-start gap-2.5 group"
                        >
                            <div class="w-8 h-8 rounded-lg bg-rose-500/30 text-rose-300 font-bold flex items-center justify-center shrink-0 text-xs border border-rose-500/40">
                                <i class="fa-solid fa-bell animate-bounce text-[11px]"></i>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-bold text-white truncate">{{ alertItem.from_name }}</span>
                                    <span class="text-[10px] font-mono text-slate-400">{{ formatDate(alertItem.received_at) }}</span>
                                </div>
                                <div class="text-xs font-semibold text-sky-200 truncate group-hover:text-white transition">
                                    {{ alertItem.subject }}
                                </div>
                                <div class="flex items-center gap-1 mt-1 flex-wrap">
                                    <span 
                                        v-for="tag in alertItem.tags" 
                                        :key="tag.id"
                                        class="px-1.5 py-0.2 rounded text-[9px] font-bold"
                                        :style="{ backgroundColor: tag.tag_bg || '#ffe4e6', color: tag.tag_color || '#be123c' }"
                                    >
                                        {{ tag.tag_name }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else class="p-3 rounded-xl bg-white/5 text-center text-xs text-slate-400">
                    <i class="fa-solid fa-check-circle text-emerald-400 mr-1.5"></i>
                    No high-priority tag alerts pending at this time. All notifications satisfied.
                </div>
            </div>

            <!-- ======================================================== -->
            <!-- 3-PANE OUTLOOK WORKSPACE CONTAINER                       -->
            <!-- ======================================================== -->
            <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden flex flex-col lg:flex-row h-[780px]">
                
                <!-- PANE 1: LEFT NAVIGATION RAIL (Folders & Tags) -->
                <div class="w-full lg:w-64 border-r border-slate-200 bg-slate-50/70 p-3 flex flex-col justify-between shrink-0 overflow-y-auto custom-scroll">
                    
                    <div class="space-y-4">
                        <!-- Folders Group -->
                        <div class="space-y-1">
                            <div class="px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-slate-400 flex items-center justify-between">
                                <span>Mail Folders</span>
                                <i class="fa-solid fa-folder-tree text-[9px]"></i>
                            </div>

                            <button 
                                v-for="folder in FOLDERS" 
                                :key="folder.key"
                                type="button"
                                @click="selectFolder(folder.key)"
                                :class="[
                                    activeFolder === folder.key && selectedTagId === null
                                        ? 'bg-sky-100/70 text-sky-900 font-bold border-l-4 border-sky-600' 
                                        : 'text-slate-600 hover:bg-slate-200/50 hover:text-slate-900'
                                ]"
                                class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs transition text-left cursor-pointer select-none"
                            >
                                <div class="flex items-center gap-2.5">
                                    <i :class="[folder.icon, 'text-xs w-4 text-center']"></i>
                                    <span>{{ folder.label }}</span>
                                </div>

                                <span 
                                    v-if="folderCounts[folder.badgeKey] > 0"
                                    :class="folder.key === 'inbox' ? 'bg-sky-600 text-white' : 'bg-slate-200 text-slate-700'"
                                    class="min-w-[18px] h-[18px] px-1 rounded-full text-[10px] font-bold flex items-center justify-center font-mono"
                                >
                                    {{ folderCounts[folder.badgeKey] }}
                                </span>
                            </button>
                        </div>

                        <!-- Tags / Categories Group -->
                        <div class="space-y-1 pt-2 border-t border-slate-200">
                            <div class="px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-slate-400 flex items-center justify-between">
                                <span>Tags &amp; Rules</span>
                                <button type="button" @click="openTagModal()" class="text-sky-600 hover:text-sky-800 text-[11px] font-bold cursor-pointer" title="Add Tag">
                                    <i class="fa-solid fa-plus"></i>
                                </button>
                            </div>

                            <div v-if="tagsList.length === 0" class="px-3 py-2 text-xs text-slate-400 italic">
                                No tags defined yet.
                            </div>

                            <div v-else class="space-y-0.5">
                                <button 
                                    v-for="t in tagsList" 
                                    :key="t.id"
                                    type="button"
                                    @click="selectTag(t.id)"
                                    :class="selectedTagId === t.id ? 'bg-slate-200 text-slate-900 font-bold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                                    class="w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs transition text-left cursor-pointer select-none group"
                                >
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: t.tag_color || '#0284c7' }"></span>
                                        <span class="truncate">{{ t.tag_name }}</span>
                                        <i v-if="t.is_notify_alert" class="fa-solid fa-bell text-[9px] text-rose-500 shrink-0" title="Alert Tag"></i>
                                    </div>

                                    <div class="flex items-center gap-1">
                                        <span class="text-[10px] font-mono text-slate-400">{{ t.emails_count || 0 }}</span>
                                        <i @click.stop="openTagModal(t)" class="fa-solid fa-pen-to-square text-[9px] text-slate-400 opacity-0 group-hover:opacity-100 hover:text-slate-700 transition ml-1" title="Edit Tag"></i>
                                    </div>
                                </button>
                            </div>
                        </div>

                    </div>

                    <!-- Left Rail Footer: Storage & Settings -->
                    <div class="pt-3 border-t border-slate-200 space-y-1 text-slate-500 text-[11px]">
                        <div class="flex items-center justify-between px-1">
                            <span>Storage Usage</span>
                            <span class="font-bold text-slate-700 font-mono">1.2 GB / 50 GB</span>
                        </div>
                        <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                            <div class="bg-sky-600 h-full w-[2.4%]"></div>
                        </div>
                        <div class="text-[10px] text-slate-400 pt-1 text-center font-mono">
                            Exchange Online 365 Bridge
                        </div>
                    </div>
                </div>

                <!-- PANE 2: MIDDLE EMAIL LIST COLUMN -->
                <div class="w-full lg:w-96 border-r border-slate-200 flex flex-col shrink-0 bg-white">
                    
                    <!-- Search & Filter Controls -->
                    <div class="p-3 border-b border-slate-200 space-y-2 bg-slate-50/50">
                        <div class="relative">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-xs text-slate-400"></i>
                            <input 
                                v-model="searchQuery"
                                @keyup.enter="handleSearch"
                                type="text"
                                placeholder="Search sender, subject, body..."
                                class="w-full text-xs pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl focus:ring-1 focus:ring-sky-500"
                            />
                        </div>

                        <!-- Filter Tab Pills -->
                        <div class="flex items-center gap-1 text-[11px] font-bold overflow-x-auto pb-0.5">
                            <button 
                                type="button" 
                                @click="setFilterTab('all')"
                                :class="activeFilterTab === 'all' ? 'bg-sky-600 text-white' : 'bg-slate-200/70 text-slate-700 hover:bg-slate-200'"
                                class="px-2.5 py-0.5 rounded-lg transition whitespace-nowrap cursor-pointer"
                            >
                                All
                            </button>
                            <button 
                                type="button" 
                                @click="setFilterTab('unread')"
                                :class="activeFilterTab === 'unread' ? 'bg-sky-600 text-white' : 'bg-slate-200/70 text-slate-700 hover:bg-slate-200'"
                                class="px-2.5 py-0.5 rounded-lg transition whitespace-nowrap cursor-pointer"
                            >
                                Unread
                            </button>
                            <button 
                                type="button" 
                                @click="setFilterTab('flagged')"
                                :class="activeFilterTab === 'flagged' ? 'bg-sky-600 text-white' : 'bg-slate-200/70 text-slate-700 hover:bg-slate-200'"
                                class="px-2.5 py-0.5 rounded-lg transition whitespace-nowrap cursor-pointer"
                            >
                                Flagged
                            </button>
                            <button 
                                type="button" 
                                @click="setFilterTab('urgent')"
                                :class="activeFilterTab === 'urgent' ? 'bg-rose-600 text-white' : 'bg-slate-200/70 text-slate-700 hover:bg-slate-200'"
                                class="px-2.5 py-0.5 rounded-lg transition whitespace-nowrap cursor-pointer"
                            >
                                Urgent
                            </button>
                        </div>
                    </div>

                    <!-- Email Items Scroll List -->
                    <div class="flex-1 overflow-y-auto divide-y divide-slate-100 custom-scroll">
                        <div v-if="isLoading" class="p-8 text-center text-xs text-slate-400">
                            <i class="fa-solid fa-spinner fa-spin text-base text-sky-500 mb-2"></i>
                            <div>Loading mail folder...</div>
                        </div>

                        <div v-else-if="emails.length === 0" class="p-10 text-center text-slate-400">
                            <i class="fa-solid fa-envelope-open text-2xl text-slate-300 mb-2"></i>
                            <div class="text-xs font-bold text-slate-600">No emails found</div>
                            <div class="text-[11px] text-slate-400 mt-1">This folder or filter has no matching messages.</div>
                        </div>

                        <div 
                            v-else
                            v-for="email in emails" 
                            :key="email.id"
                            @click="selectEmailItem(email)"
                            :class="[
                                selectedEmail?.id === email.id ? 'bg-sky-50/80 border-l-4 border-sky-600' : 'hover:bg-slate-50',
                                !email.is_read ? 'bg-slate-50/50' : ''
                            ]"
                            class="p-3 transition cursor-pointer select-none relative group"
                        >
                            <!-- Top row: Unread dot + Sender + Date -->
                            <div class="flex items-center justify-between gap-1">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span v-if="!email.is_read" class="w-2 h-2 rounded-full bg-sky-600 shrink-0" title="Unread"></span>
                                    <span :class="!email.is_read ? 'font-black text-slate-900' : 'font-bold text-slate-700'" class="text-xs truncate">
                                        {{ email.from_name || email.from_email }}
                                    </span>
                                </div>
                                <span class="text-[10px] font-mono text-slate-400 shrink-0">
                                    {{ formatDate(email.received_at) }}
                                </span>
                            </div>

                            <!-- Subject line -->
                            <div :class="!email.is_read ? 'font-bold text-slate-900' : 'font-medium text-slate-700'" class="text-xs truncate mt-0.5">
                                {{ email.subject }}
                            </div>

                            <!-- Snippet preview -->
                            <p class="text-[11px] text-slate-500 line-clamp-1 mt-0.5 leading-snug">
                                {{ email.snippet || email.body }}
                            </p>

                            <!-- Bottom Row: Badges & Quick Action Icons -->
                            <div class="flex items-center justify-between gap-2 mt-2">
                                <div class="flex items-center gap-1 flex-wrap">
                                    <span 
                                        v-if="email.priority === 'High' || email.priority === 'Urgent'"
                                        class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-100 text-rose-700 uppercase"
                                    >
                                        {{ email.priority }}
                                    </span>
                                    <span 
                                        v-for="tag in email.tags" 
                                        :key="tag.id"
                                        class="px-1.5 py-0.2 rounded text-[9px] font-bold"
                                        :style="{ backgroundColor: tag.tag_bg || '#e0f2fe', color: tag.tag_color || '#0284c7' }"
                                    >
                                        {{ tag.tag_name }}
                                    </span>
                                </div>

                                <div class="flex items-center gap-1.5 opacity-0 group-hover:opacity-100 transition shrink-0">
                                    <button 
                                        type="button" 
                                        @click.stop="toggleFlagStatus(email)"
                                        class="text-slate-400 hover:text-rose-500 transition cursor-pointer"
                                        :title="email.is_flagged ? 'Remove Flag' : 'Flag Email'"
                                    >
                                        <i class="fa-solid fa-flag text-xs" :class="email.is_flagged ? 'text-rose-500' : ''"></i>
                                    </button>
                                    <button 
                                        type="button" 
                                        @click.stop="toggleReadStatus(email)"
                                        class="text-slate-400 hover:text-sky-600 transition cursor-pointer"
                                        :title="email.is_read ? 'Mark as Unread' : 'Mark as Read'"
                                    >
                                        <i class="fa-solid" :class="email.is_read ? 'fa-envelope' : 'fa-envelope-open'"></i>
                                    </button>
                                    <button 
                                        type="button" 
                                        @click.stop="moveEmail(email, 'trash')"
                                        class="text-slate-400 hover:text-rose-600 transition cursor-pointer"
                                        title="Delete"
                                    >
                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PANE 3: RIGHT READING PANE -->
                <div class="flex-1 flex flex-col bg-white overflow-hidden">
                    <template v-if="selectedEmail">
                        
                        <!-- Reading Toolbar -->
                        <div class="p-2.5 sm:px-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-1">
                                <button 
                                    type="button"
                                    @click="quickReplyText = 'Thank you for your update. Processing now...'; "
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-reply text-sky-600 text-[11px]"></i>
                                    <span>Reply</span>
                                </button>
                                <button 
                                    type="button"
                                    @click="toggleFlagStatus(selectedEmail)"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-flag text-[11px]" :class="selectedEmail.is_flagged ? 'text-rose-500' : 'text-slate-400'"></i>
                                    <span>{{ selectedEmail.is_flagged ? 'Flagged' : 'Flag' }}</span>
                                </button>
                                <button 
                                    type="button"
                                    @click="toggleReadStatus(selectedEmail)"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-envelope text-[11px] text-sky-600"></i>
                                    <span>Unread</span>
                                </button>
                                <button 
                                    type="button"
                                    @click="moveEmail(selectedEmail, 'archive')"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-box-archive text-[11px] text-slate-500"></i>
                                    <span>Archive</span>
                                </button>
                                <button 
                                    type="button"
                                    @click="moveEmail(selectedEmail, 'trash')"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-rose-50 text-rose-600 border border-slate-200 text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-trash-can text-[11px]"></i>
                                    <span>Delete</span>
                                </button>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <span class="text-[10px] text-slate-400 font-mono">{{ formatFullDate(selectedEmail.received_at) }}</span>
                            </div>
                        </div>

                        <!-- Email Header Body -->
                        <div class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-4 custom-scroll">
                            
                            <!-- Subject Header -->
                            <div class="space-y-1.5 border-b border-slate-100 pb-3">
                                <h2 class="text-base sm:text-lg font-black text-slate-900 leading-snug">
                                    {{ selectedEmail.subject }}
                                </h2>

                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span 
                                        v-if="selectedEmail.priority === 'High' || selectedEmail.priority === 'Urgent'"
                                        class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700 uppercase"
                                    >
                                        {{ selectedEmail.priority }} Priority
                                    </span>
                                    <span 
                                        v-for="tag in selectedEmail.tags" 
                                        :key="tag.id"
                                        class="px-2 py-0.5 rounded text-[10px] font-bold flex items-center gap-1"
                                        :style="{ backgroundColor: tag.tag_bg || '#e0f2fe', color: tag.tag_color || '#0284c7' }"
                                    >
                                        <i v-if="tag.is_notify_alert" class="fa-solid fa-bell text-[9px]"></i>
                                        <span>{{ tag.tag_name }}</span>
                                    </span>
                                </div>
                            </div>

                            <!-- Sender / Recipient Card -->
                            <div class="flex items-center justify-between gap-3 bg-slate-50/70 p-3 rounded-xl border border-slate-200">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-gradient-to-tr from-sky-600 to-indigo-600 text-white font-bold flex items-center justify-center text-xs shrink-0 shadow-xs">
                                        {{ getInitials(selectedEmail.from_name || selectedEmail.from_email) }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs font-extrabold text-slate-900">{{ selectedEmail.from_name }}</div>
                                        <div class="text-[11px] text-slate-500 font-mono">{{ selectedEmail.from_email }}</div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">
                                            To: <span class="text-slate-600 font-mono">{{ selectedEmail.to_address }}</span>
                                            <span v-if="selectedEmail.cc_address"> &bull; Cc: <span class="text-slate-600 font-mono">{{ selectedEmail.cc_address }}</span></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right shrink-0">
                                    <span class="text-[11px] font-bold text-slate-500 font-mono">{{ formatDate(selectedEmail.received_at) }}</span>
                                </div>
                            </div>

                            <!-- Attachments Strip (If present) -->
                            <div v-if="selectedEmail.attachments && selectedEmail.attachments.length > 0" class="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                                <div class="text-[11px] font-bold text-slate-700 flex items-center gap-1.5">
                                    <i class="fa-solid fa-paperclip text-sky-600"></i>
                                    <span>Attachments ({{ selectedEmail.attachments.length }})</span>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <div 
                                        v-for="(att, aIdx) in selectedEmail.attachments" 
                                        :key="aIdx"
                                        class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-xs font-semibold text-slate-800 flex items-center gap-2 shadow-2xs hover:bg-slate-100 transition cursor-pointer"
                                    >
                                        <i class="fa-solid fa-file-pdf text-rose-500"></i>
                                        <span>{{ att.filename || att.name || 'Specification_Sheet.pdf' }}</span>
                                        <i class="fa-solid fa-download text-slate-400 text-[10px]"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Full Email Message Body -->
                            <div class="text-xs text-slate-800 leading-relaxed font-sans whitespace-pre-line p-2">
                                {{ selectedEmail.body }}
                            </div>

                            <!-- Quick In-line Reply Box -->
                            <div class="pt-4 border-t border-slate-200 space-y-2">
                                <div class="text-xs font-bold text-slate-700 flex items-center gap-1.5">
                                    <i class="fa-solid fa-reply text-sky-600"></i>
                                    <span>Quick Reply to {{ selectedEmail.from_name }}</span>
                                </div>

                                <textarea 
                                    v-model="quickReplyText"
                                    rows="3"
                                    placeholder="Type your response here..."
                                    class="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-1 focus:ring-sky-500"
                                ></textarea>

                                <div class="flex items-center justify-end gap-2">
                                    <button 
                                        type="button" 
                                        @click="sendQuickReply"
                                        :disabled="isReplying || !quickReplyText.trim()"
                                        class="px-4 py-1.5 bg-sky-600 hover:bg-sky-700 disabled:opacity-40 text-white font-bold text-xs rounded-xl transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                                    >
                                        <i v-if="isReplying" class="fa-solid fa-spinner fa-spin"></i>
                                        <i v-else class="fa-solid fa-paper-plane text-[10px]"></i>
                                        <span>Send Reply</span>
                                    </button>
                                </div>
                            </div>

                        </div>
                    </template>

                    <!-- Empty Reading State -->
                    <div v-else class="flex-1 flex flex-col items-center justify-center p-12 text-slate-400">
                        <i class="fa-regular fa-envelope-open text-4xl text-slate-300 mb-3"></i>
                        <h3 class="text-sm font-bold text-slate-700">Select an item to read</h3>
                        <p class="text-xs text-slate-400 mt-1">Nothing is selected in your reading pane.</p>
                    </div>
                </div>

            </div>

        </div>

        <!-- ======================================================== -->
        <!-- COMPOSE MESSAGE MODAL (Outlook Style)                    -->
        <!-- ======================================================== -->
        <Modal :show="showComposeModal" @close="showComposeModal = false" max-width="2xl">
            <div class="bg-white rounded-2xl overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-5 py-3.5 bg-gradient-to-r from-sky-600 to-blue-700 text-white flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-pen-to-square text-base"></i>
                        <h3 class="text-sm font-extrabold">New Message &bull; Outlook Dispatch</h3>
                    </div>
                    <button @click="showComposeModal = false" class="text-white/80 hover:text-white transition">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                <form @submit.prevent="sendEmail" class="p-5 space-y-3.5 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">To: *</label>
                        <input 
                            v-model="composeForm.to_address" 
                            type="email" 
                            required 
                            placeholder="customer@domain.com, supplier@domain.com"
                            class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500 font-mono"
                        />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Cc:</label>
                        <input 
                            v-model="composeForm.cc_address" 
                            type="text" 
                            placeholder="team@ait.com"
                            class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500 font-mono"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Subject: *</label>
                            <input 
                                v-model="composeForm.subject" 
                                type="text" 
                                required 
                                placeholder="Order Status Update / QC Notice"
                                class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500 font-semibold"
                            />
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Priority:</label>
                            <select 
                                v-model="composeForm.priority"
                                class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500 font-bold"
                            >
                                <option value="Normal">Normal</option>
                                <option value="High">High Priority</option>
                                <option value="Urgent">Urgent / Immediate Action</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Attach Categorization Tags:</label>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span 
                                v-for="tag in tagsList" 
                                :key="tag.id"
                                @click="composeForm.tag_ids.includes(tag.id) ? composeForm.tag_ids = composeForm.tag_ids.filter(id => id !== tag.id) : composeForm.tag_ids.push(tag.id)"
                                :class="composeForm.tag_ids.includes(tag.id) ? 'ring-2 ring-sky-500 shadow-2xs font-black' : 'opacity-70'"
                                class="px-2 py-1 rounded-lg text-xs cursor-pointer select-none transition"
                                :style="{ backgroundColor: tag.tag_bg || '#e0f2fe', color: tag.tag_color || '#0284c7' }"
                            >
                                <i v-if="composeForm.tag_ids.includes(tag.id)" class="fa-solid fa-check mr-1 text-[10px]"></i>
                                {{ tag.tag_name }}
                            </span>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Message Body:</label>
                        <textarea 
                            v-model="composeForm.body" 
                            rows="6"
                            placeholder="Write your email here..."
                            class="w-full text-xs p-3 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500 font-sans"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-slate-200">
                        <span class="text-slate-400 text-[11px] font-mono">
                            Sent securely via Microsoft Exchange Online
                        </span>

                        <div class="flex items-center gap-2">
                            <SecondaryButton type="button" @click="showComposeModal = false">
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton type="submit" :disabled="isSending" class="bg-sky-600 hover:bg-sky-700 text-white font-bold flex items-center gap-1.5">
                                <i v-if="isSending" class="fa-solid fa-spinner fa-spin"></i>
                                <i v-else class="fa-solid fa-paper-plane"></i>
                                <span>Send Message</span>
                            </PrimaryButton>
                        </div>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ======================================================== -->
        <!-- TAG & ALERT RULE MANAGER MODAL                           -->
        <!-- ======================================================== -->
        <Modal :show="showTagModal" @close="showTagModal = false" max-width="md">
            <div class="bg-white rounded-2xl overflow-hidden shadow-2xl border border-slate-200">
                <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-tag text-sky-400 text-sm"></i>
                        <h3 class="text-sm font-extrabold">{{ tagForm.id ? 'Edit Tag Rule' : 'Create Custom Tag & Alert' }}</h3>
                    </div>
                    <button @click="showTagModal = false" class="text-slate-400 hover:text-white transition">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>

                <form @submit.prevent="saveTag" class="p-5 space-y-3.5 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tag Name *</label>
                        <input 
                            v-model="tagForm.tag_name" 
                            type="text" 
                            required
                            placeholder="e.g. VIP Client, Urgent Order, QC Defect"
                            class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500 font-bold"
                        />
                    </div>

                    <!-- Preset Palette Picker -->
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Color Palette:</label>
                        <div class="grid grid-cols-4 gap-1.5">
                            <button 
                                v-for="(preset, pIdx) in PRESET_TAG_COLORS" 
                                :key="pIdx"
                                type="button"
                                @click="selectPresetColor(preset)"
                                class="px-2 py-1 rounded-lg text-[10px] font-bold border transition text-center truncate cursor-pointer"
                                :style="{ backgroundColor: preset.bg, color: preset.color, borderColor: preset.color + '40' }"
                            >
                                {{ preset.label }}
                            </button>
                        </div>
                    </div>

                    <!-- Notification Alert Checkbox -->
                    <div class="p-3 rounded-xl bg-amber-50/60 border border-amber-200/80 space-y-1">
                        <label class="flex items-start gap-2.5 cursor-pointer select-none">
                            <input 
                                v-model="tagForm.is_notify_alert" 
                                type="checkbox"
                                class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500 mt-0.5"
                            />
                            <div>
                                <span class="font-bold text-slate-900 block">Trigger High-Priority Notification Alert</span>
                                <span class="text-[11px] text-slate-600 leading-snug block">
                                    When emails receive this tag, automatically surface them in the Email Alerts Dashboard and the navbar alert badge.
                                </span>
                            </div>
                        </label>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Description / Usage Guidance</label>
                        <input 
                            v-model="tagForm.description" 
                            type="text" 
                            placeholder="Used for flagging escalated orders..."
                            class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 bg-white focus:ring-1 focus:ring-sky-500"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
                        <SecondaryButton type="button" @click="showTagModal = false">
                            Cancel
                        </SecondaryButton>
                        <PrimaryButton type="submit" :disabled="isSavingTag" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold">
                            <i v-if="isSavingTag" class="fa-solid fa-spinner fa-spin mr-1"></i>
                            <span>Save Tag Rule</span>
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>

    </AuthenticatedLayout>
</template>

<style scoped>
.custom-scroll::-webkit-scrollbar {
    width: 5px;
    height: 5px;
}
.custom-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scroll::-webkit-scrollbar-thumb {
    background: rgba(148, 163, 184, 0.4);
    border-radius: 9999px;
}
.custom-scroll::-webkit-scrollbar-thumb:hover {
    background: rgba(100, 116, 139, 0.6);
}
</style>
