<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import axios from 'axios';
import ToastContainer from '@/Components/ToastContainer.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import ThemeFontModal from '@/Components/ThemeFontModal.vue';
import TimezoneModal from '@/Components/TimezoneModal.vue';
import EmployeeAvatar from '@/Components/EmployeeAvatar.vue';
import { useToast } from '@/Composables/useToast';

const page = usePage();
const toast = useToast();

// Automatically surface Laravel session flash messages as modern toasts
watch(() => page.props.flash, (flash) => {
    if (flash?.success) toast.success(flash.success);
    if (flash?.error) toast.error(flash.error);
    if (flash?.warning) toast.warning(flash.warning);
    if (flash?.info) toast.info(flash.info);
}, { deep: true, immediate: true });

const appSettings = computed(() => page.props.app_settings || {});
const companyLogo = computed(() => appSettings.value.logo ? `/${appSettings.value.logo}` : '/uploads/core/logo_1791015813.jpg');
const appName = computed(() => appSettings.value.name || 'AIT ERP v.12.19.1500');
const user = computed(() => page.props.auth?.user || {});
const isAdmin = computed(() => user.value?.is_admin || user.value?.is_super_admin);

// Timezone clock state
const activeTz = ref(appSettings.value.timezone || 'Asia/Karachi');
const activeTzShort = ref(appSettings.value.timezone_short || 'PKT');
const clockTimeStr = ref('--:-- --');
const clockHour = ref('--');
const clockMinute = ref('--');
let clockInterval = null;

function updateClock() {
    try {
        const d = new Date();
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: activeTz.value,
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true,
        }).formatToParts(d);

        let hour = '', minute = '', second = '', dayPeriod = '';
        parts.forEach(p => {
            if (p.type === 'hour') hour = p.value;
            if (p.type === 'minute') minute = p.value;
            if (p.type === 'second') second = p.value;
            if (p.type === 'dayPeriod') dayPeriod = p.value.toUpperCase();
        });
        clockHour.value = hour;
        clockMinute.value = minute;
        clockTimeStr.value = `${hour}:${minute}:${second} ${dayPeriod}`;
    } catch (e) {
        const now = new Date();
        let h = now.getHours();
        const m = now.getMinutes();
        const s = now.getSeconds();
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        clockHour.value = h < 10 ? '0' + h : String(h);
        clockMinute.value = m < 10 ? '0' + m : String(m);
        clockTimeStr.value = `${h}:${m < 10 ? '0' + m : m}:${s < 10 ? '0' + s : s} ${ampm}`;
    }
}

onMounted(() => {
    updateClock();
    clockInterval = setInterval(updateClock, 1000);
    fetchNotificationFeed();
    fetchWebmailTelemetry();

    // Ensure body data attributes are set from initial props
    if (appSettings.value.theme) {
        document.body.setAttribute('data-theme', appSettings.value.theme);
    }
    if (appSettings.value.font) {
        document.body.setAttribute('data-font', appSettings.value.font);
    }
});

onUnmounted(() => {
    if (clockInterval) clearInterval(clockInterval);
});

// Notifications Popover State
const showNotifPopover = ref(false);
const unreadNotifCount = ref(0);
const notifItems = ref([]);
const isNotifLoading = ref(false);

async function fetchNotificationFeed() {
    isNotifLoading.value = true;
    try {
        const res = await axios.get(route('api.notifications.feed'));
        if (res.data?.success) {
            unreadNotifCount.value = res.data.unread_count || 0;
            notifItems.value = res.data.notifications || [];
        }
    } catch (e) {
        // silent fail
    } finally {
        isNotifLoading.value = false;
    }
}

async function markAllNotificationsRead() {
    try {
        await axios.post(route('api.notifications.mark_read'), { id: 'all' });
        unreadNotifCount.value = 0;
        notifItems.value.forEach(n => n.is_read = 1);
        toast.success('All notifications marked as read.');
    } catch (e) {
        toast.error('Failed to mark notifications read.');
    }
}

async function archiveReadNotifications() {
    try {
        await axios.post(route('api.notifications.archive'), { id: 'all' });
        notifItems.value = notifItems.value.filter(n => !n.is_read);
        toast.success('Read notifications archived.');
    } catch (e) {
        toast.error('Failed to archive notifications.');
    }
}

// Modals State
const showThemeModal = ref(false);
const showTimezoneModal = ref(false);
const showLogoutConfirm = ref(false);
const showProfileFlyout = ref(false);
const isMobileMenuOpen = ref(false);
const activeDropdown = ref(null);

function toggleDropdown(groupKey) {
    activeDropdown.value = activeDropdown.value === groupKey ? null : groupKey;
}

function closeDropdowns() {
    activeDropdown.value = null;
    showNotifPopover.value = false;
    showProfileFlyout.value = false;
}

function handleTimezoneUpdated(data) {
    activeTz.value = data.timezone;
    activeTzShort.value = data.short_code;
    updateClock();
}

function confirmLogout() {
    showLogoutConfirm.value = true;
}

function executeLogout() {
    showLogoutConfirm.value = false;
    try {
        router.post(route('logout'), {}, {
            onFinish: () => {
                window.location.href = '/login';
            },
            onError: () => {
                window.location.href = '/login';
            }
        });
    } catch (e) {
        window.location.href = '/login';
    }
    setTimeout(() => {
        window.location.href = '/login';
    }, 1200);
}

// User Permissions & Dynamic Module Gatekeeper
const userPermissions = computed(() => page.props.auth?.permissions || {});

const canAccess = (moduleKey) => {
    if (!moduleKey) return true;
    if (user.value?.is_super_admin) return true;
    const perm = userPermissions.value[moduleKey];
    if (perm !== undefined && perm !== null) {
        return Boolean(perm.can_view);
    }
    // Strict Zero-Trust: If not explicitly authorized for this individual user, access is 403 (hidden)
    return false;
};

// Webmail telemetry state
const webmailAlertCount = ref(0);
async function fetchWebmailTelemetry() {
    if (!canAccess('webmail')) return;
    try {
        const res = await axios.get(route('webmail.dashboard'));
        if (res.data?.success && res.data?.dashboard) {
            webmailAlertCount.value = res.data.dashboard.notify_alert_count || 0;
        }
    } catch (e) {
        // silent fail
    }
}

// User Initials (Always 2 characters)
const userInitials = computed(() => {
    const clean = (user.value.name || '').trim();
    if (!clean) return 'US';
    const parts = clean.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }
    return clean.substring(0, 2).toUpperCase();
});

// Navigation Menu Structure (Faithfully grouped and strictly filtered by permissions)
const navMenus = computed(() => {
    const list = [
        {
            key: 'operations',
            label: 'Operations',
            icon: 'fa-solid fa-cubes-stacked',
            active: route().current('imports.*') || route().current('cost_validation.*') || route().current('catalog_rules.*') || route().current('items_catalog.*') || route().current('order_deletion.*') || route().current('printables.*'),
            items: [
                { name: 'Import Orders', module: 'xl_imports', route: 'imports.index', icon: 'fa-solid fa-file-import', desc: 'Excel order importer & validator', active: route().current('imports.*') },
                { name: 'Cost Validation', module: 'cost_validation', route: 'cost_validation.index', icon: 'fa-solid fa-scale-balanced', desc: 'Commercial quotation & charges audit ($)', active: route().current('cost_validation.*') },
                { name: 'Catalog & Rules Manager', module: 'catalog_rules', route: 'catalog_rules.index', icon: 'fa-solid fa-sliders', desc: 'Materials, rules & mapping engine', active: route().current('catalog_rules.*') },
                { name: 'Items Catalog & SKUs', module: 'items_catalog', route: 'items_catalog.index', icon: 'fa-solid fa-boxes-stacked', desc: 'SKU generator & vendor variants', active: route().current('items_catalog.*') },
                { name: 'Purchase Order (Print)', module: 'printables_po', route: 'printables.po', icon: 'fa-solid fa-file-invoice-dollar', desc: 'Printable PO with specs & signatures', active: route().current('printables.po*') },
                { name: 'Package Slip (Print)', module: 'printables_slip', route: 'printables.ps', icon: 'fa-solid fa-box-open', desc: 'Printable shipping checklist & slip', active: route().current('printables.ps*') },
                { name: 'Order Deletion & Purge', module: 'order_deletion', route: 'order_deletion.index', icon: 'fa-solid fa-trash-can', desc: 'Cascade clean-up with audit log', active: route().current('order_deletion.*'), show: isAdmin.value },
            ],
        },
        {
            key: 'production',
            label: 'Production',
            icon: 'fa-solid fa-industry',
            active: route().current('production.*') || route().current('materials.*'),
            items: [
                { name: 'Planning Phase', module: 'planning', route: 'production.planning', icon: 'fa-solid fa-clipboard-list', desc: 'Order planning & timeline', active: route().current('production.planning') },
                { name: 'Product Cost & BOM', module: 'materials', route: 'materials.index', icon: 'fa-solid fa-calculator', desc: 'Shop-floor BOM, wastage & store requisitions (Rs.)', active: route().current('materials.*') },
                { name: 'Drawing Section', module: 'drawing', route: 'production.drawing', icon: 'fa-solid fa-pen-ruler', desc: 'CAD design & nesting specs', active: route().current('production.drawing') },
                { name: 'Fabrication', module: 'fabrication', route: 'production.fabrication', icon: 'fa-solid fa-scissors', desc: 'Material cut & prep station', active: route().current('production.fabrication') },
                { name: 'Heat Weld', module: 'heatweld', route: 'production.heatweld', icon: 'fa-solid fa-fire-flame-curved', desc: 'High-frequency weld tracking', active: route().current('production.heatweld') },
                { name: 'Stitching', module: 'stitching', route: 'production.stitching', icon: 'fa-solid fa-vest-patches', desc: 'Assembly sewing workstations', active: route().current('production.stitching') },
                { name: 'Inspection & QC', module: 'inspection', route: 'production.inspection', icon: 'fa-solid fa-clipboard-check', desc: 'Quality audit pass/fail check', active: route().current('production.inspection') },
                { name: 'Shipments', module: 'shipments', route: 'production.shipments', icon: 'fa-solid fa-truck-ramp-box', desc: 'Packing slips & logistics handoff', active: route().current('production.shipments') },
                { name: 'All Production Orders', module: 'production', route: 'production.index', icon: 'fa-solid fa-industry', desc: 'Central production reconciliation', active: route().current('production.index') },
            ],
        },
        {
            key: 'logistics',
            label: 'Logistics',
            icon: 'fa-solid fa-truck-fast',
            active: route().current('logistics.*') || route().current('requisition_lifecycle.*'),
            items: [
                { name: 'Logistics & Store 2.0', module: 'logistics_mod', route: 'logistics.index', icon: 'fa-solid fa-boxes-stacked', desc: 'Inventory command workbench', active: route().current('logistics.index') },
                { name: 'Warehouse & Inventory', module: 'logistics_mod', route: 'logistics.index', params: { tab: 'warehouse' }, icon: 'fa-solid fa-warehouse', desc: 'Physical bin locations & stock', active: false },
                { name: 'Requisition & Fulfillment', module: 'requisition_lifecycle', route: 'requisition_lifecycle.index', icon: 'fa-solid fa-dolly-flatbed', desc: 'Live 9-step fulfillment lifecycle', active: route().current('requisition_lifecycle.*') },
                { name: 'Material Procurement (PO)', module: 'logistics_mod', route: 'logistics.index', params: { tab: 'orders' }, icon: 'fa-solid fa-file-invoice-dollar', desc: 'Vendor purchase orders', active: false },
                { name: 'Stock Movements & Audit', module: 'logistics_mod', route: 'logistics.index', params: { tab: 'transactions' }, icon: 'fa-solid fa-list-check', desc: 'Real-time ledger audit trail', active: false },
                { name: 'Suppliers Directory', module: 'logistics_mod', route: 'logistics.index', params: { tab: 'suppliers' }, icon: 'fa-solid fa-address-book', desc: 'Approved vendor catalog', active: false },
            ],
        },
        {
            key: 'finance',
            label: 'Finance',
            icon: 'fa-solid fa-scale-balanced',
            active: route().current('accounts.*') || route().current('financials.*') || route().current('history.*'),
            items: [
                { name: 'Financial Ledger & Reconciliation', module: 'ledger', route: 'accounts.index', icon: 'fa-solid fa-scale-balanced', desc: 'Settlements, revenue materialization & disputes', active: route().current('accounts.*') },
                { name: 'Production Cost Master Data', module: 'ledger', route: 'financials.index', icon: 'fa-solid fa-coins', desc: 'Cost categories, behaviors & standard rates', active: route().current('financials.*') },
                { name: 'Audit History Log', module: 'history', route: 'history.index', icon: 'fa-solid fa-receipt', desc: 'Stage transitions & chronological activity', active: route().current('history.*') },
            ],
        },
        {
            key: 'admin',
            label: 'Administration & IT',
            icon: 'fa-solid fa-shield-halved',
            active: route().current('users.*') || route().current('employees.*') || route().current('access.*') || route().current('modules.*') || route().current('stages.*') || route().current('module_stages.*') || route().current('events.*') || route().current('update_log.*') || route().current('settings.*') || route().current('diagnostics.*'),
            items: [
                { name: 'User Authorizations (RBAC)', module: 'users', route: 'users.index', icon: 'fa-solid fa-user-shield', desc: 'Individual user module permissions', active: route().current('users.index') },
                { name: 'Role Templates & Presets', module: 'users', route: 'access.roles', icon: 'fa-solid fa-layer-group', desc: 'Role-level permission templates', active: route().current('access.roles') },
                { name: 'Modal Tools & Buttons RBAC', module: 'users', route: 'access.tools', icon: 'fa-solid fa-sliders', desc: 'Per-modal workstation tool rights', active: route().current('access.tools') },
                { name: 'Employee Directory', module: 'users', route: 'employees.index', icon: 'fa-solid fa-users', desc: 'Add, edit, and manage staff accounts', active: route().current('employees.index') },
                { name: 'Modules Management', module: 'settings', route: 'modules.index', icon: 'fa-solid fa-cubes', desc: 'CRUD modules & navbar visibility', active: route().current('modules.*'), show: isAdmin.value },
                { name: 'Module Stages & Scope', module: 'module_stages', route: 'module_stages.index', icon: 'fa-solid fa-diagram-project', desc: 'Per-module stages & order scopes', active: route().current('module_stages.*') },
                { name: 'Workflow Stage Pipeline', module: 'stages_manager', route: 'stages.index', icon: 'fa-solid fa-route', desc: 'Workflow steps, colors & icons', active: route().current('stages.*') },
                { name: 'Live Event Stream', module: 'events', route: 'events.index', icon: 'fa-solid fa-tower-broadcast', desc: 'Real-time activity audit feed', active: route().current('events.*') },
                { name: 'System Diagnostics & Health', module: 'settings', route: 'diagnostics.index', icon: 'fa-solid fa-stethoscope', desc: 'Database, route & runtime health audit', active: route().current('diagnostics.*'), show: isAdmin.value },
                { name: 'Update Log', module: 'update_log', route: 'update_log.index', icon: 'fa-solid fa-history', desc: 'Prompt iterations & changelog', active: route().current('update_log.*') },
                { name: 'Company Settings', module: 'settings', route: 'settings.index', icon: 'fa-solid fa-gear', desc: 'Branding, timezone & defaults', active: route().current('settings.*'), show: isAdmin.value },
            ],
        },
    ];

    // Filter items based on canAccess(item.module), sys_modules visibility, and remove empty groups
    const navModules = page.props.nav_modules || {};
    return list.map(menu => {
        const filteredItems = menu.items.filter(item => {
            if (item.show === false) return false;
            if (item.module) {
                const modCfg = navModules[item.module];
                if (modCfg && (!modCfg.is_active || !modCfg.show_in_nav)) {
                    return false;
                }
                if (!canAccess(item.module)) return false;
            }
            return true;
        });
        return {
            ...menu,
            items: filteredItems,
            show: menu.show !== false && filteredItems.length > 0,
        };
    }).filter(menu => menu.show !== false && menu.items.length > 0);
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 flex flex-col font-sans transition-colors duration-200">
        
        <!-- ============================================================ -->
        <!-- TOP STICKY NAVBAR (#mainNavbar)                             -->
        <!-- ============================================================ -->
        <header id="mainNavbar" class="sticky top-0 z-50 w-full transition-all duration-200" style="background: var(--navbar-bg, #091720); border-bottom: 1px solid var(--navbar-border, rgba(20, 184, 166, 0.22)); box-shadow: var(--navbar-shadow, 0 4px 20px rgba(0, 0, 0, 0.45));">
            <div class="w-full px-3 sm:px-6">
                <div class="flex items-center justify-between h-14 gap-3">
                    
                    <!-- Left: Brand + Responsive Grouped Nav Links -->
                    <div class="flex items-center gap-2 sm:gap-4 min-w-0 flex-1">
                        
                        <!-- Brand Logo -->
                        <Link :href="route('taskboard.index')" class="flex items-center gap-2 shrink-0 text-white font-extrabold tracking-wide hover:opacity-90 transition">
                            <div class="w-8 h-8 rounded-lg overflow-hidden flex items-center justify-center p-0.5" style="background: var(--navbar-brand-gradient, linear-gradient(135deg, #0d9488, #06b6d4)); box-shadow: 0 2px 8px rgba(13, 148, 136, 0.4);">
                                <img v-if="companyLogo" :src="companyLogo" :alt="appName" class="w-full h-full object-contain" />
                                <i v-else class="fa-solid fa-layer-group text-white text-xs"></i>
                            </div>
                            <span class="tracking-wider uppercase text-sm font-black text-white truncate max-w-[110px] xl:max-w-none hidden sm:inline">
                                {{ appName }}
                            </span>
                        </Link>

                        <!-- Desktop/Tablet Navigation Tracks (Icons visible on md+, labels expand on xl+) -->
                        <nav class="hidden md:flex items-center gap-1 h-full pl-1 min-w-0">
                            
                            <!-- Standalone Activity Board (Default Landing / Merged Dashboard) -->
                            <Link :href="route('taskboard.index')" 
                                  title="Activity Board"
                                  :class="[
                                      'inline-flex items-center gap-2 px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold transition-all whitespace-nowrap h-8 shrink-0',
                                      route().current('dashboard') || route().current('taskboard.*') 
                                          ? 'font-bold text-teal-300 bg-teal-500/15 shadow-xs border-b-2 border-teal-400' 
                                          : 'text-slate-300 hover:text-white hover:bg-white/10'
                                  ]">
                                <i class="fa-solid fa-gauge-high text-xs text-teal-400"></i>
                                <span class="hidden xl:inline">Activity Board</span>
                            </Link>

                            <!-- Standalone Webmail Suite & Alert Center -->
                            <Link v-if="canAccess('webmail')" :href="route('webmail.index')" 
                                  title="Webmail"
                                  :class="[
                                      'inline-flex items-center gap-2 px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold transition-all whitespace-nowrap h-8 relative shrink-0',
                                      route().current('webmail.*') 
                                          ? 'font-bold text-teal-300 bg-teal-500/15 shadow-xs border-b-2 border-teal-400' 
                                          : 'text-slate-300 hover:text-white hover:bg-white/10'
                                  ]">
                                <i class="fa-solid fa-envelope text-xs text-sky-400"></i>
                                <span class="hidden xl:inline">Webmail</span>
                                <span v-if="webmailAlertCount > 0" 
                                      class="min-w-[16px] h-4 px-1 rounded-full text-[9px] font-black bg-rose-500 text-white flex items-center justify-center animate-pulse"
                                      title="Important / Notify Alert Emails">
                                    {{ webmailAlertCount }}
                                </span>
                            </Link>

                            <!-- Grouped Menus -->
                            <template v-for="menu in navMenus" :key="menu.key">
                                <div v-if="menu.show !== false" class="relative group h-full flex items-center shrink-0">
                                    <button type="button" 
                                            @click="toggleDropdown(menu.key)"
                                            :title="menu.label"
                                            :class="[
                                                'inline-flex items-center gap-1.5 px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold transition-all whitespace-nowrap h-8 cursor-pointer select-none',
                                                menu.active
                                                    ? 'font-bold text-teal-300 bg-teal-500/15 shadow-xs border-b-2 border-teal-400' 
                                                    : 'text-slate-300 hover:text-white hover:bg-white/10'
                                            ]">
                                        <i :class="[menu.icon, 'text-xs opacity-90']"></i>
                                        <span class="hidden xl:inline">{{ menu.label }}</span>
                                        <i class="fa-solid fa-chevron-down text-[9px] opacity-60 ml-0.5 transition-transform duration-200 group-hover:rotate-180 hidden xl:inline"></i>
                                    </button>

                                    <!-- Dropdown Menu Flyout -->
                                    <div class="absolute left-0 top-full pt-1.5 hidden group-hover:block transition-all duration-150 z-[100] min-w-[270px]">
                                        <div class="rounded-xl p-2 shadow-2xl border backdrop-blur-md animate-scale-up"
                                             style="background: var(--navbar-dropdown-bg, #08131b); border-color: var(--navbar-dropdown-border, rgba(20, 184, 166, 0.28));">
                                            
                                            <div class="px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-teal-400/80 border-b border-white/5 mb-1">
                                                {{ menu.label }} Options
                                            </div>

                                            <div class="space-y-0.5">
                                                <template v-for="sub in menu.items" :key="sub.name">
                                                    <Link v-if="sub.show !== false" 
                                                          :href="route(sub.route, sub.params || {})"
                                                          :class="[
                                                              'flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold transition-all group/item',
                                                              sub.active 
                                                                  ? 'bg-teal-500/20 text-teal-300 font-bold' 
                                                                  : 'text-slate-300 hover:bg-white/10 hover:text-white'
                                                          ]">
                                                        <div class="w-6 h-6 rounded-md bg-white/5 flex items-center justify-center shrink-0 text-slate-400 group-hover/item:text-teal-300 group-hover/item:bg-white/10 transition">
                                                            <i :class="[sub.icon, 'text-xs']"></i>
                                                        </div>
                                                        <div class="min-w-0 flex-1">
                                                            <div class="truncate text-xs">{{ sub.name }}</div>
                                                            <div v-if="sub.desc" class="text-[10px] text-slate-400 font-normal truncate">{{ sub.desc }}</div>
                                                        </div>
                                                    </Link>
                                                </template>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                            </template>

                        </nav>
                    </div>

                    <!-- Right Controls: Notifications Bell, Flutter Clock (left of DP), User Profile Pill -->
                    <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">

                        <!-- Notifications Bell & Popover -->
                        <div class="relative">
                            <button type="button"
                                    @click="showNotifPopover = !showNotifPopover"
                                    class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-300 hover:text-white hover:bg-white/10 transition relative cursor-pointer"
                                    title="Notifications Feed">
                                <i class="fa-regular fa-bell text-sm"></i>
                                <span v-if="unreadNotifCount > 0" 
                                      class="absolute -top-1 -right-1 min-w-[16px] h-[16px] px-1 bg-rose-500 text-white rounded-full text-[9px] font-black flex items-center justify-center shadow-xs">
                                    {{ unreadNotifCount > 99 ? '99+' : unreadNotifCount }}
                                </span>
                            </button>

                            <!-- Notifications Popover Card -->
                            <div v-if="showNotifPopover" 
                                 class="absolute right-0 top-full mt-2 w-80 sm:w-96 rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden z-[100] animate-scale-up text-slate-800">
                                <div class="p-3.5 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800">
                                    <div class="flex items-center gap-2">
                                        <i class="fa-solid fa-bell text-sky-400 text-xs"></i>
                                        <span class="text-xs font-bold uppercase tracking-wider">Notifications Feed</span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[11px]">
                                        <button type="button" @click="markAllNotificationsRead" class="text-slate-400 hover:text-sky-300 transition">Mark Read</button>
                                        <span class="text-slate-600">•</span>
                                        <button type="button" @click="archiveReadNotifications" class="text-slate-400 hover:text-rose-400 transition">Archive</button>
                                    </div>
                                </div>

                                <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 custom-scrollbar">
                                    <div v-if="isNotifLoading" class="p-6 text-center text-xs text-slate-400">
                                        <i class="fa-solid fa-circle-notch fa-spin text-base text-indigo-500 mb-1"></i>
                                        <div>Loading notifications...</div>
                                    </div>
                                    <div v-else-if="notifItems.length === 0" class="p-8 text-center text-slate-400">
                                        <i class="fa-solid fa-bell-slash text-2xl text-slate-300 mb-2"></i>
                                        <p class="text-xs font-semibold">No notifications right now</p>
                                    </div>
                                    <div v-else v-for="notif in notifItems" :key="notif.pk_notification_id"
                                         :class="['p-3 hover:bg-slate-50 transition cursor-pointer text-left', !notif.is_read ? 'bg-sky-50/50 border-l-4 border-sky-500' : '']">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="font-bold text-xs text-slate-900">{{ notif.title }}</div>
                                            <span class="text-[10px] text-slate-400 whitespace-nowrap">{{ notif.created_at }}</span>
                                        </div>
                                        <p class="text-[11.5px] text-slate-600 mt-1 line-clamp-2 leading-relaxed">{{ notif.message }}</p>
                                    </div>
                                </div>

                                <div class="p-2.5 bg-slate-50 border-t border-slate-100 text-center">
                                    <Link :href="route('notifications.index')" @click="showNotifPopover = false" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition flex items-center justify-center gap-1.5">
                                        <span>View Notifications & Event Log</span>
                                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                    </Link>
                                </div>
                            </div>
                        </div>

                        <!-- Flutter-Style Digital Clock Widget (immediately left of Profile DP) -->
                        <button
                            type="button"
                            @click="showTimezoneModal = true"
                            class="hidden sm:inline-flex items-center gap-2 px-2.5 py-1 rounded-xl bg-[#1f2227] border border-white/10 shadow-[0_4px_14px_rgba(0,0,0,0.4),inset_0_1px_0_rgba(255,255,255,0.06)] hover:border-cyan-400/40 hover:bg-[#252930] active:scale-[0.97] transition-all duration-150 cursor-pointer select-none"
                            :title="`Active Timezone: ${activeTz} (${activeTzShort}) — Click to switch`"
                        >
                            <span class="text-[20px] font-bold text-white tabular-nums tracking-tight leading-none">
                                {{ clockHour }}
                            </span>
                            <div class="flex flex-col items-start justify-center leading-none gap-0.5">
                                <span class="text-[10.5px] font-semibold text-slate-100 tabular-nums leading-none">
                                    {{ clockMinute }}
                                </span>
                                <span class="text-[8.5px] font-extrabold tracking-wider uppercase text-cyan-400 leading-none">
                                    {{ activeTzShort }}
                                </span>
                            </div>
                        </button>

                        <!-- User Profile Pill & Flyout Card -->
                        <div class="relative">
                            <div @click="showProfileFlyout = !showProfileFlyout"
                                 class="flex items-center gap-2 p-1 pl-1.5 rounded-full hover:bg-white/10 transition cursor-pointer select-none">
                                <EmployeeAvatar :name="user.name" :src="user.profile_image" size="md" ring-class="ring-1 ring-teal-400/80" />
                                <div class="hidden sm:flex flex-col text-left leading-tight pr-1.5">
                                    <span class="text-xs font-bold text-white truncate max-w-[120px]">{{ user.name }}</span>
                                    <span class="text-[10px] text-slate-400 font-semibold truncate max-w-[120px]">{{ user.role_name || 'Staff' }}</span>
                                </div>
                            </div>

                            <!-- Hover Flyout Card -->
                            <div v-if="showProfileFlyout" 
                                 class="absolute right-0 top-full mt-2 w-72 rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden z-[100] animate-scale-up text-slate-800">
                                
                                <div class="p-4 border-b border-slate-100 flex items-center gap-3 bg-slate-50">
                                    <EmployeeAvatar :name="user.name" :src="user.profile_image" size="xl" ring-class="ring-2 ring-teal-500" />
                                    <div class="min-w-0 flex-1">
                                        <div class="text-sm font-extrabold text-slate-900 truncate">{{ user.name }}</div>
                                        <div class="text-[11px] text-slate-500 truncate">{{ user.email }}</div>
                                    </div>
                                </div>

                                <div class="p-3 space-y-1.5 text-xs text-slate-600 border-b border-slate-100 bg-white">
                                    <div class="flex items-center justify-between">
                                        <span class="text-slate-400 font-medium">Role:</span>
                                        <span class="font-bold text-slate-800 bg-slate-100 px-2 py-0.5 rounded">{{ user.role_name || 'Staff' }}</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-slate-400 font-medium">Department:</span>
                                        <span class="font-bold text-slate-800 bg-slate-100 px-2 py-0.5 rounded">{{ user.department || 'Operations' }}</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-slate-400 font-medium">Timezone:</span>
                                        <span class="font-bold text-teal-700 bg-teal-50 px-2 py-0.5 rounded">{{ activeTzShort }}</span>
                                    </div>
                                </div>

                                <div class="p-2 space-y-1 bg-white">
                                    <Link :href="route('notifications.index')" @click="showProfileFlyout = false" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">
                                        <i class="fa-solid fa-bell text-sky-500 w-4"></i>
                                        <span>Notifications Center</span>
                                    </Link>
                                    <button type="button" @click="showTimezoneModal = true; showProfileFlyout = false" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-100 transition text-left cursor-pointer">
                                        <i class="fa-solid fa-clock text-sky-500 w-4"></i>
                                        <span>Switch Timezone</span>
                                    </button>
                                    <button type="button" @click="showThemeModal = true; showProfileFlyout = false" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-100 transition text-left cursor-pointer">
                                        <i class="fa-solid fa-palette text-purple-500 w-4"></i>
                                        <span>Theme & Fonts</span>
                                    </button>
                                    <Link v-if="isAdmin" :href="route('settings.index')" @click="showProfileFlyout = false" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">
                                        <i class="fa-solid fa-gear text-indigo-500 w-4"></i>
                                        <span>Company Settings</span>
                                    </Link>
                                    <button type="button" @click="confirmLogout(); showProfileFlyout = false" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-bold text-rose-600 hover:bg-rose-50 transition text-left cursor-pointer border-t border-slate-100 pt-2">
                                        <i class="fa-solid fa-arrow-right-from-bracket text-rose-500 w-4"></i>
                                        <span>Sign Out</span>
                                    </button>
                                </div>

                            </div>
                        </div>

                        <!-- Mobile Hamburger Toggle -->
                        <button type="button" 
                                @click="isMobileMenuOpen = !isMobileMenuOpen"
                                class="md:hidden w-8 h-8 rounded-lg flex items-center justify-center text-slate-300 hover:text-white hover:bg-white/10 transition cursor-pointer">
                            <i :class="[isMobileMenuOpen ? 'fa-solid fa-xmark' : 'fa-solid fa-bars', 'text-base']"></i>
                        </button>

                    </div>

                </div>
            </div>

            <!-- Responsive Mobile Drawer Navigation -->
            <div v-if="isMobileMenuOpen" class="md:hidden bg-slate-900 border-t border-white/10 max-h-[85vh] overflow-y-auto custom-scrollbar p-3 space-y-3 animate-fade-in text-white">
                
                <div class="flex items-center justify-between p-3 rounded-xl bg-white/5">
                    <div class="flex items-center gap-2.5">
                        <EmployeeAvatar :name="user.name" :src="user.profile_image" size="lg" ring-class="ring-1 ring-teal-400" />
                        <div>
                            <div class="font-bold text-sm text-white">{{ user.name }}</div>
                            <div class="text-[11px] text-slate-400">{{ user.role_name || 'Staff' }} • {{ activeTzShort }}</div>
                        </div>
                    </div>
                    <button type="button" @click="confirmLogout" class="px-2.5 py-1 text-xs font-bold text-rose-400 bg-rose-500/10 rounded-lg">
                        Logout
                    </button>
                </div>

                <div class="flex gap-2">
                    <button type="button" @click="showTimezoneModal = true; isMobileMenuOpen = false" class="flex-1 py-2 px-3 rounded-lg bg-white/5 text-xs font-bold text-sky-400 flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-clock"></i> Timezone ({{ activeTzShort }})
                    </button>
                    <button type="button" @click="showThemeModal = true; isMobileMenuOpen = false" class="flex-1 py-2 px-3 rounded-lg bg-white/5 text-xs font-bold text-purple-400 flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-palette"></i> Theme & Font
                    </button>
                </div>

                <div class="space-y-1">
                    <Link :href="route('taskboard.index')" @click="isMobileMenuOpen = false" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-xs font-bold text-teal-300 bg-teal-500/15">
                        <i class="fa-solid fa-gauge-high"></i> Activity Board
                    </Link>

                    <Link v-if="canAccess('webmail')" :href="route('webmail.index')" @click="isMobileMenuOpen = false" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-bold text-sky-300 bg-sky-500/15">
                        <div class="flex items-center gap-2.5">
                            <i class="fa-solid fa-envelope"></i> Webmail Suite
                        </div>
                        <span v-if="webmailAlertCount > 0" class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white">
                            {{ webmailAlertCount }}
                        </span>
                    </Link>

                    <template v-for="menu in navMenus" :key="menu.key">
                        <div v-if="menu.show !== false" class="pt-2">
                            <div class="px-3 py-1 text-[10px] font-black uppercase tracking-wider text-teal-400">
                                <i :class="[menu.icon, 'mr-1']"></i> {{ menu.label }}
                            </div>
                            <div class="space-y-0.5 mt-1 pl-2">
                                <template v-for="sub in menu.items" :key="sub.name">
                                    <Link v-if="sub.show !== false"
                                          :href="route(sub.route, sub.params || {})"
                                          @click="isMobileMenuOpen = false"
                                          class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs text-slate-300 hover:text-white hover:bg-white/5">
                                        <i :class="[sub.icon, 'text-xs text-slate-400 w-4']"></i>
                                        <span>{{ sub.name }}</span>
                                    </Link>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

            </div>
        </header>

        <!-- ============================================================ -->
        <!-- MAIN PAGE CONTAINER                                          -->
        <!-- ============================================================ -->
        <main class="flex-1 w-full max-w-[2000px] mx-auto p-3 sm:p-5 lg:p-6 transition-all duration-200">
            <slot />
        </main>

        <!-- Global Modals & Notifications Container -->
        <ThemeFontModal :show="showThemeModal" @close="showThemeModal = false" />
        <TimezoneModal :show="showTimezoneModal" :current-timezone="activeTz" @close="showTimezoneModal = false" @timezone-updated="handleTimezoneUpdated" />
        <ConfirmModal 
            :show="showLogoutConfirm" 
            title="Sign Out of AITCovers ERP" 
            message="Are you sure you want to end your current session and sign out?" 
            confirm-text="Sign Out" 
            cancel-text="Stay Logged In" 
            type="danger" 
            @confirm="executeLogout" 
            @cancel="showLogoutConfirm = false" 
            @close="showLogoutConfirm = false" 
        />
        <!-- Global Composable-driven Confirm Modal for useConfirm() -->
        <ConfirmModal />
        <ToastContainer />

    </div>
</template>

<style scoped>
@keyframes scaleUp {
    from {
        opacity: 0;
        transform: scale(0.96) translateY(-4px);
    }
    to {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}
.animate-scale-up {
    animation: scaleUp 0.15s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
.animate-fade-in {
    animation: fadeIn 0.15s ease-out forwards;
}
@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}
</style>
