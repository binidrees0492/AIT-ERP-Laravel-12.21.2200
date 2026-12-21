<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { usePage } from '@inertiajs/vue3';
import { useToast } from '@/Composables/useToast';
import { useConfirm } from '@/Composables/useConfirm';
import { useVoiceRecorder } from '@/Composables/useVoiceRecorder';
import { useClipboardPaste } from '@/Composables/useClipboardPaste';

// Sub-components
import OrderCommentsComposer from '@/Components/Workstation/OrderCommentsComposer.vue';
import OrderHistoryFeed from '@/Components/Workstation/OrderHistoryFeed.vue';
import OrderUserAssignments from '@/Components/Workstation/OrderUserAssignments.vue';
import KpiCapsule from '@/Components/KpiCapsule.vue';
import OrderItemDetails from '@/Components/Workstation/OrderItemDetails.vue';
import OrderFinancialInfo from '@/Components/Workstation/OrderFinancialInfo.vue';
import OrderHeatWelding from '@/Components/Workstation/OrderHeatWelding.vue';
import OrderFabrication from '@/Components/Workstation/OrderFabrication.vue';
import OrderShipmentInfo from '@/Components/Workstation/OrderShipmentInfo.vue';
import OrderAuditInfo from '@/Components/Workstation/OrderAuditInfo.vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    orderNumber: {
        type: String,
        default: '',
    },
    initialTab: {
        type: String,
        default: 'workflow', // 'workflow', 'materials', 'items', 'heatweld', 'fabrication', 'logistics', 'finance', 'audit'
    },
});

const emit = defineEmits(['close', 'updated']);

const toast = useToast();
const { ask: askConfirm } = useConfirm();

const pageProps = computed(() => usePage().props);
const authUser = computed(() => pageProps.value.auth?.user || null);
const isSuperAdmin = computed(() => Boolean(authUser.value?.is_super_admin || authUser.value?.email === 'ishtiaque.meyo@gmail.com'));
const userHideFinancials = computed(() => Boolean(authUser.value?.hide_financials));

const loading = ref(false);
const submitting = ref(false);
const details = ref(null);
const activeTab = ref(props.initialTab === 'assignees' ? 'workflow' : (props.initialTab || 'workflow'));

// Robust Authorization Helpers: Zero-Trust by default except Super Admin
const canPerform = (action) => {
    if (isSuperAdmin.value) return true;
    if (!details.value?.modal_permissions) return false;
    return Boolean(details.value.modal_permissions[action]);
};

const canAccessComponent = (componentKey) => {
    if (isSuperAdmin.value) return true;
    if (componentKey === 'comp_financial_info' && (details.value?.hide_financials || userHideFinancials.value)) {
        return false;
    }
    if (!details.value?.modal_permissions) return false;
    return Boolean(details.value.modal_permissions[componentKey]);
};

// Lightbox state for product images with carousel & keyboard navigation
const allOrderImages = computed(() => details.value?.all_images || []);
const currentLightboxIdx = ref(null);
const activeLightboxImage = computed(() => {
    if (currentLightboxIdx.value === null || !allOrderImages.value.length) return null;
    return allOrderImages.value[currentLightboxIdx.value] || null;
});

const openLightboxByIndex = (index) => {
    if (index >= 0 && index < allOrderImages.value.length) {
        currentLightboxIdx.value = index;
    }
};

const openLightboxByPath = (path) => {
    if (!path) return;
    const clean = path.replace(/%20/g, ' ');
    const idx = allOrderImages.value.findIndex(img => img.path === path || img.path?.replace(/%20/g, ' ') === clean);
    if (idx !== -1) {
        currentLightboxIdx.value = idx;
    } else {
        // Fallback: search across all items
        const flatImgs = [];
        (details.value?.items || []).forEach((it, iIdx) => {
            (it.images || []).forEach(img => {
                flatImgs.push({
                    global_index: flatImgs.length,
                    item_index: iIdx + 1,
                    item_name: it.product_name,
                    path: img.path,
                    is_primary: img.is_primary,
                });
            });
        });
        const fIdx = flatImgs.findIndex(img => img.path === path || img.path?.replace(/%20/g, ' ') === clean);
        if (fIdx !== -1) {
            currentLightboxIdx.value = fIdx;
        } else {
            currentLightboxIdx.value = 0;
        }
    }
};

const closeLightbox = () => {
    currentLightboxIdx.value = null;
};

const nextLightboxImage = () => {
    if (!allOrderImages.value.length) return;
    if (currentLightboxIdx.value < allOrderImages.value.length - 1) {
        currentLightboxIdx.value++;
    } else {
        currentLightboxIdx.value = 0;
    }
};

const prevLightboxImage = () => {
    if (!allOrderImages.value.length) return;
    if (currentLightboxIdx.value > 0) {
        currentLightboxIdx.value--;
    } else {
        currentLightboxIdx.value = allOrderImages.value.length - 1;
    }
};

const handleLightboxKey = (e) => {
    if (currentLightboxIdx.value === null) return;
    if (e.key === 'Escape') closeLightbox();
    else if (e.key === 'ArrowLeft') prevLightboxImage();
    else if (e.key === 'ArrowRight') nextLightboxImage();
};

onMounted(() => window.addEventListener('keydown', handleLightboxKey));
onUnmounted(() => window.removeEventListener('keydown', handleLightboxKey));

// Stage change form
const selectedTargetStageId = ref(null);
const stageNotes = ref('');
const markCurrentCompleted = ref(true);

// Assignees form
const selectedAssigneeIds = ref([]);
const assigneeSearchQuery = ref('');
const assignmentNotes = ref('');

// Logistics form
const logisticsForm = ref({
    carrier: '',
    tracking_number: '',
    shipment_date: '',
    estimated_delivery: '',
    order_status: '',
    notes: '',
});

// Finance form
const financeForm = ref({
    reconciliation_status: 'pending',
    materialized_amount: 0,
    payment_received: 0,
    dispute_reason: '',
    notes: '',
});

// Note & Attachment form
const newNote = ref('');
const attachmentFiles = ref([]);
const fileInputRef = ref(null);

// BOM state
const bomItems = ref([]);
const bomCosts = ref([]);
const isSavingBom = ref(false);

// Stitching & Fabrication state
const stitchingItems = ref([]);
const isSavingStitching = ref(false);

// Heat Weld state
const heatweldItems = ref([]);
const allHeatWeldUnlocked = ref(false);
const heatweldRate = ref(12.0);
const isSavingHeatweld = ref(false);

// Dynamic Tabs based on User Authorizations
const availableTabs = computed(() => {
    const tabs = [];

    // 1. Workflow Tab: shown if user can access user assignments, comments, history, audit info, or stage transition
    if (
        isSuperAdmin.value ||
        canAccessComponent('comp_user_assignments') ||
        canAccessComponent('comp_comments') ||
        canAccessComponent('comp_history') ||
        canAccessComponent('comp_audit_info') ||
        canPerform('btn_advance_stage') ||
        canPerform('btn_revert_stage')
    ) {
        tabs.push({
            id: 'workflow',
            label: 'Workflow & Handover',
            icon: 'fa-users-gear',
            count: selectedAssigneeIds.value?.length || 0,
        });
    }

    // Stage-aware tab gating: only show stage-specific tabs when the order is under that stage
    // (unless overridden by Super Admin or the 'override_stage_tab_visibility' RBAC permission)
    const overrideStageVisibility = isSuperAdmin.value || canPerform('override_stage_tab_visibility');
    const stageId = Number(details.value?.order?.current_stage_id || 0);
    const stageName = String(details.value?.order?.current_stage_name || details.value?.order?.stage_name || '').toLowerCase();

    const isCostValidationStage = overrideStageVisibility || [12, 31].includes(stageId) || stageName.includes('cost validation') || stageName.includes('material costing');
    const isHeatWeldStage = overrideStageVisibility || stageId === 29 || stageName.includes('heat weld');
    const isFabricationStage = overrideStageVisibility || stageId === 16 || stageName.includes('stitching') || stageName.includes('fabrication');
    const isLogisticsStage = overrideStageVisibility || [17, 18, 25, 26].includes(stageId) || stageName.includes('inspection') || stageName.includes('dispatch') || stageName.includes('shipped') || stageName.includes('delivered');
    const isFinanceStage = overrideStageVisibility || [22, 23, 24].includes(stageId) || stageName.includes('reconcil') || stageName.includes('materialized');

    // 2. Cost Validation Tab (Materials & BOM)
    if (
        isCostValidationStage && (
            isSuperAdmin.value ||
            canPerform('btn_materials') ||
            canPerform('btn_manage_materials_costs') ||
            canAccessComponent('comp_fabrication') ||
            canAccessComponent('comp_heat_welding')
        )
    ) {
        tabs.push({
            id: 'materials',
            label: 'Cost Validation',
            icon: 'fa-calculator',
            count: bomItems.value?.length || 0,
        });
    }

    // 3. Item Details & Specs Tab
    if (isSuperAdmin.value || canAccessComponent('comp_item_details') || canPerform('btn_details')) {
        tabs.push({
            id: 'items',
            label: 'Items & Specs',
            icon: 'fa-boxes-stacked',
            count: details.value?.items?.length || 0,
        });
    }

    // 4. Heat Welding Operations Tab
    if (isHeatWeldStage && (isSuperAdmin.value || canAccessComponent('comp_heat_welding') || canPerform('btn_save_heatweld'))) {
        tabs.push({
            id: 'heatweld',
            label: 'Heat Welding',
            icon: 'fa-fire-burner',
            count: heatweldItems.value?.length || 0,
        });
    }

    // 5. Fabrication & Stitching Tab
    if (isFabricationStage && (isSuperAdmin.value || canAccessComponent('comp_fabrication') || canPerform('btn_save_fabrication'))) {
        tabs.push({
            id: 'fabrication',
            label: 'Fabrication & Stitching',
            icon: 'fa-scissors',
            count: stitchingItems.value?.length || 0,
        });
    }

    // 6. Logistics & Shipping Tab
    if (isLogisticsStage && (isSuperAdmin.value || canAccessComponent('comp_shipment_info') || canPerform('btn_logistics'))) {
        tabs.push({
            id: 'logistics',
            label: 'Logistics & Tracking',
            icon: 'fa-truck-fast',
        });
    }

    // 7. Financials Tab (if authorized AND not masked)
    if (
        isFinanceStage &&
        (isSuperAdmin.value || canAccessComponent('comp_financial_info') || canPerform('btn_finance')) &&
        !details.value?.hide_financials &&
        !userHideFinancials.value
    ) {
        tabs.push({
            id: 'finance',
            label: 'Financials',
            icon: 'fa-file-invoice-dollar',
        });
    }

    // 8. Audit Information & System Trail Tab
    if (isSuperAdmin.value || canAccessComponent('comp_audit_info')) {
        tabs.push({
            id: 'audit',
            label: 'Audit & System Trail',
            icon: 'fa-shield-halved',
            count: details.value?.completed_stage_ids?.length || 0,
        });
    }

    return tabs;
});

// Automatically guard active tab to remain on an authorized tab
watch([availableTabs, () => details.value], ([tabs]) => {
    if (tabs && tabs.length > 0 && !tabs.some(t => t.id === activeTab.value)) {
        activeTab.value = tabs[0].id;
    }
});

// Fetch order package
const fetchOrderDetails = async () => {
    if (!props.orderNumber) return;
    loading.value = true;
    try {
        const res = await axios.get(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}`);
        if (res.data.success) {
            details.value = res.data.data;
            const o = details.value.order;
            selectedTargetStageId.value = o.current_stage_id;
            selectedAssigneeIds.value = (details.value.assignees || []).map(a => a.employee_id);

            // Populate logistics
            logisticsForm.value = {
                carrier: o.carrier || '',
                tracking_number: o.tracking_number || '',
                shipment_date: o.shipment_date || '',
                estimated_delivery: o.estimated_delivery || '',
                order_status: o.order_status || '',
                notes: '',
            };

            // Populate finance
            financeForm.value = {
                reconciliation_status: o.reconciliation_status || 'pending',
                materialized_amount: o.materialized_amount || 0,
                payment_received: o.payment_received || 0,
                dispute_reason: o.dispute_reason || '',
                notes: '',
            };

            // Populate BOM
            bomItems.value = (details.value.items || []).map(item => {
                const qty = parseInt(item.qty_ordered) || 1;
                const materials = (item.materials || []).map(m => {
                    const isArea = Boolean(m.is_area_based);
                    let uCost = parseFloat(m.unit_cost) || (isArea ? 0.0083 : 0);
                    if (isArea && uCost >= 0.1) {
                        uCost = Math.round((uCost / 144) * 10000) / 10000;
                    }
                    const mQty = parseFloat(m.qty) || (isArea ? (parseFloat(m.area_sq_in) || 0) : qty);
                    const tCost = isArea ? Math.round(mQty * qty * uCost * 100) / 100 : Math.round(mQty * uCost * 100) / 100;
                    return {
                        type: m.type || (isArea ? 'area_based_material' : 'qty_based_material'),
                        is_area_based: isArea,
                        name: m.name || m.label || 'Material Component',
                        value: m.value || '',
                        sku: m.sku || '',
                        area_sq_in: parseFloat(m.area_sq_in) || (isArea ? mQty : 0),
                        qty: mQty,
                        uom: m.uom || (isArea ? 'sq in' : 'each'),
                        unit_cost: uCost,
                        total_cost: tCost,
                        in_library: Boolean(m.in_library),
                        is_qty_overridden: false,
                    };
                });

                const bItem = {
                    id: item.id,
                    sku: item.sku,
                    product_name: item.product_name,
                    qty: qty,
                    source_unit_cost: parseFloat(item.source_unit_cost || item.unit_cost) || 0,
                    source_total_cost: parseFloat(item.source_total_cost || item.total_cost) || 0,
                    unit_cost: 0,
                    total_cost: 0,
                    materials: materials,
                    original_materials: JSON.parse(JSON.stringify(materials)),
                    selectedNewAccessoryId: '',
                    attributes: item.attributes_map || {},
                    attributes_categorized: item.attributes_categorized || item.dimension_info || {},
                    dimension_info: item.dimension_info || {},
                    dimensions_data: item.dimensions_data || item.dimension_info?.dimensions_data || {},
                    saved_costing: item.saved_costing || null,
                    images: item.images || [],
                    activeInfoTab: 'instructions',
                };

                const cat = bItem.attributes_categorized || {};
                const cg = cat.category_groups || {};
                if ((cat.instructions || cg.instructions || []).length) bItem.activeInfoTab = 'instructions';
                else if ((cg.attributes || []).length) bItem.activeInfoTab = 'attributes';
                else if ((cg.dimensions || []).length) bItem.activeInfoTab = 'dimensions';
                else if ((cg.options || []).length || (cg.pricing || []).length || (cg.shipping || []).length) bItem.activeInfoTab = 'other';
                else if ((cat.excluded_attributes || []).length) bItem.activeInfoTab = 'excluded';
                else if ((cat.uncategorized || []).length) bItem.activeInfoTab = 'uncategorized';

                initShapeCalculatorForItem(bItem);
                return bItem;
            });

            if ((activeAccordionIndex.value === null || activeAccordionIndex.value >= bomItems.value.length) && bomItems.value.length > 0) {
                activeAccordionIndex.value = 0;
            }

            bomCosts.value = (details.value.order_costs || []).map(c => ({
                id: c.id,
                category: c.category || 'shipping',
                name: c.name || 'Additional Cost',
                amount: parseFloat(c.amount) || 0,
                notes: c.notes || '',
            }));

            if (bomCosts.value.length === 0 && dbShippingCost.value > 0) {
                bomCosts.value.push({
                    category: 'shipping',
                    name: 'Shipping & Freight',
                    amount: dbShippingCost.value,
                    notes: 'Imported from Order Billing',
                });
            }

            // Populate Stitching
            stitchingItems.value = (details.value.items || []).map(item => {
                const saved = item.saved_stitching;
                const longestDim = item.dimension_info?.longest_dimension || 0;
                const defaultLen = saved ? saved.cover_length : longestDim;
                const coverType = saved ? saved.cover_type : (defaultLen >= 72 ? 'oversized' : 'standard');
                const unitRate = coverType === 'oversized' ? 1320 : 660;
                const qty = parseInt(item.qty_ordered) || 1;
                const costAmount = saved ? saved.cost_amount : (unitRate * qty);

                return {
                    item_id: item.id,
                    sku: item.sku,
                    product_name: item.product_name,
                    qty: qty,
                    longest_dimension: longestDim,
                    cover_length: defaultLen,
                    cover_type: coverType,
                    unit_rate: unitRate,
                    cost_amount: costAmount,
                    notes: saved?.notes || '',
                    images: item.images || [],
                    dimension_info: item.dimension_info || {},
                    attributes_categorized: item.attributes_categorized || item.dimension_info || {},
                };
            });

            // Populate Heat Weld
            heatweldRate.value = details.value.heatweld_rate || 12.0;
            heatweldItems.value = (details.value.items || []).map(item => {
                const saved = item.saved_heatweld;
                const geomDefault = item.dimension_info?.geometric_weld_length_ft || 2.0;
                const weldLen = saved ? saved.weld_length : geomDefault;
                const qty = parseInt(item.qty_ordered) || 1;
                const costAmount = saved ? saved.cost_amount : (weldLen * heatweldRate.value * qty);

                return {
                    item_id: item.id,
                    sku: item.sku,
                    product_name: item.product_name,
                    qty: qty,
                    geometric_default: geomDefault,
                    weld_length: weldLen,
                    cost_amount: costAmount,
                    is_unlocked: false,
                    notes: saved?.notes || '',
                    images: item.images || [],
                    dimension_info: item.dimension_info || {},
                    attributes_categorized: item.attributes_categorized || item.dimension_info || {},
                };
            });
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to fetch order details.');
    } finally {
        loading.value = false;
    }
};

watch(() => props.orderNumber, (newVal) => {
    if (newVal && props.show) {
        fetchOrderDetails();
    }
});

watch(() => props.show, (newVal) => {
    if (newVal && props.orderNumber) {
        if (props.initialTab) {
            activeTab.value = props.initialTab === 'assignees' ? 'workflow' : props.initialTab;
        }
        fetchOrderDetails();
    }
});

watch(() => props.initialTab, (newVal) => {
    if (newVal) {
        activeTab.value = newVal === 'assignees' ? 'workflow' : newVal;
    }
});

// ==========================================
// BOM & SHAPE CALCULATOR LOGIC & ACTIONS
// ==========================================
const SHAPE_CONFIG = {
    rectangular_open_box: { markers: ['W', 'L', 'H'], required: 3, label: 'Width (W) + Length (L) + Height (H)', name: '📦 Box (5 Sided)' },
    rectangular_closed_box: { markers: ['W', 'L', 'H'], required: 3, label: 'Width (W) + Length (L) + Height (H)', name: '📦 Box (6 Sided)' },
    cube: { markers: ['S'], required: 1, label: 'Side (S)', name: '🧊 Cube' },
    cylinder_open_end: { markers: ['H', 'D'], required: 2, label: 'Height (H) + Diameter (D)', name: '🧴 Cylinder (5 Sided)' },
    cylinder_closed: { markers: ['H', 'D'], required: 2, label: 'Height (H) + Diameter (D)', name: '🧴 Cylinder (6 Sided)' },
    rectangle_2d: { markers: ['W', 'L'], required: 2, label: 'Width (W) + Length (L)', name: '📐 Rectangle' },
    square_2d: { markers: ['S'], required: 1, label: 'Side (S)', name: '⬛ Square' },
    circle_2d: { markers: ['D'], required: 1, label: 'Diameter (D)', name: '⚪ Circle' },
};

// Interactive Modal States
const activeMarkerPopover = ref(null); // { item, itemIdx, dim, dimIdx }
const customDimModal = ref({
    isOpen: false,
    item: null,
    dim: null,
    newValue: 0,
});
const areaDetailsModal = ref({
    isOpen: false,
    item: null,
    overrideInputSqIn: 0,
});
const changesModal = ref({
    isOpen: false,
    item: null,
});
const itemPhotosModal = ref({
    isOpen: false,
    item: null,
    activeIdx: 0,
});
const quickAddLibraryModal = ref({
    isOpen: false,
    item: null,
    mat: null,
    label: '',
    sku: '',
    cost: 0,
    uom: 'each',
    type: 'accessory',
    saving: false,
});
const isSavingItem = ref({});
const activeAccordionIndex = ref(null);
const toggleAccordionItem = (idx) => {
    activeAccordionIndex.value = activeAccordionIndex.value === idx ? null : idx;
};
const isCostComparisonModalOpen = ref(false);

const getPriorityBadgeClass = (priority) => {
    const p = (priority || '').toLowerCase();
    if (p.includes('rush') || p.includes('urgent') || p.includes('express')) {
        return 'bg-rose-50 text-rose-800 border-rose-300';
    }
    if (p.includes('high')) {
        return 'bg-amber-50 text-amber-800 border-amber-300';
    }
    return 'bg-sky-50 text-sky-800 border-sky-300';
};

const totalOrderedCost = computed(() => {
    return bomItems.value.reduce((sum, item) => sum + (parseFloat(item.source_total_cost) || 0), 0);
});

const totalValidatedCost = computed(() => {
    return bomItems.value.reduce((sum, item) => sum + (parseFloat(item.total_cost) || 0), 0);
});

const costVariance = computed(() => {
    return Math.round((totalValidatedCost.value - totalOrderedCost.value) * 100) / 100;
});

const costVariancePct = computed(() => {
    if (totalOrderedCost.value <= 0) return 0;
    return Math.round((costVariance.value / totalOrderedCost.value) * 1000) / 10;
});

const allBomItemsSaved = computed(() => {
    return bomItems.value.length > 0 && bomItems.value.every(item => Boolean(item.saved_costing));
});

const savedItemsCount = computed(() => {
    return bomItems.value.filter(item => Boolean(item.saved_costing)).length;
});

const isDiameterDim = (l) => {
    const s = l.trim().replace(/:$/, '').toLowerCase();
    return s === 'd' || s === '(d)' || /\bdia(m)?(eter)?(s)?\b/i.test(s) || s.includes('diam') || s.includes('diameter');
};

const isHeightDim = (l) => {
    const s = l.trim().replace(/:$/, '').toLowerCase();
    return s === 'h' || s === '(h)' || s.includes('height') || /\bht\b/i.test(s) || (/\bh(s)?\b/i.test(s) && !s.includes('side'));
};

const isWidthDim = (l) => {
    const s = l.trim().replace(/:$/, '').toLowerCase();
    return s === 'w' || s === '(w)' || s.includes('width') || (/\bw(s)?\b/i.test(s) && !s.includes('side'));
};

const isLengthDim = (l) => {
    const s = l.trim().replace(/:$/, '').toLowerCase();
    return s === 'l' || s === '(l)' || s.includes('length') || /\blen(gth)?(s)?\b/i.test(s) || (/\bl(s)?\b/i.test(s) && !s.includes('side'));
};

const isSideDim = (l) => {
    const s = l.trim().replace(/:$/, '').toLowerCase();
    return s === 's' || s === '(s)' || s.includes('side');
};

const autoDetectShape = (item) => {
    // 1. Check if shape attribute from order attributes provides hints
    const attrShape = (item.attributes_categorized?.shape || '').toLowerCase().trim();
    if (attrShape.includes('box') || attrShape === 'c' || attrShape.includes('c-shape')) {
        return 'rectangular_open_box';
    }
    if (attrShape.includes('cylinder') || attrShape.includes('round') || attrShape.includes('column')) {
        return 'cylinder_open_end';
    }
    if (attrShape.includes('rectangle') || attrShape.includes('flat')) {
        return 'rectangle_2d';
    }
    if (attrShape.includes('square')) {
        return 'square_2d';
    }
    if (attrShape.includes('circle')) {
        return 'circle_2d';
    }

    const dims = item.dimension_items || [];
    const labels = dims.map(d => d.label.toLowerCase());
    const count = dims.length;
    if (count === 0) return 'rectangular_open_box';

    const hasDia = labels.some(l => isDiameterDim(l));
    const hasH = labels.some(l => isHeightDim(l));
    const hasW = labels.some(l => isWidthDim(l));
    const hasL = labels.some(l => isLengthDim(l));

    if (hasDia) {
        return count === 1 ? 'circle_2d' : 'cylinder_open_end';
    }
    if (count === 2 && hasH && !hasW && !hasL) {
        return 'cylinder_open_end';
    }
    if (count === 2 && hasW && hasL && !hasH) {
        return 'rectangle_2d';
    }
    return 'rectangular_open_box';
};

const refreshMarkerBadges = (item) => {
    (item.dimension_items || []).forEach(dim => {
        let foundMarker = null;
        let count = 0;
        for (const [marker, data] of Object.entries(item.markers || {})) {
            const labels = data?.labels || data?.dim_names || [];
            if (labels.includes(dim.label)) {
                foundMarker = marker;
                count = labels.length;
                break;
            }
        }
        dim.marker = foundMarker;
        dim.marker_count = count;
        dim.marker_source = item.marker_sources?.[dim.label] || (foundMarker ? 'auto' : 'none');
    });
};

const getMarkerBadgeClasses = (marker, source) => {
    const isUser = source === 'user';
    if (marker === 'H') {
        return isUser ? 'bg-amber-600 text-white ring-1 ring-amber-300 font-black' : 'bg-amber-700 text-white font-bold';
    }
    if (marker === 'W') {
        return isUser ? 'bg-blue-600 text-white ring-1 ring-blue-300 font-black' : 'bg-blue-700 text-white font-bold';
    }
    if (marker === 'L') {
        return isUser ? 'bg-emerald-600 text-white ring-1 ring-emerald-300 font-black' : 'bg-emerald-700 text-white font-bold';
    }
    if (marker === 'D') {
        return isUser ? 'bg-purple-600 text-white ring-1 ring-purple-300 font-black' : 'bg-purple-700 text-white font-bold';
    }
    if (marker === 'S') {
        return isUser ? 'bg-teal-600 text-white ring-1 ring-teal-300 font-black' : 'bg-teal-700 text-white font-bold';
    }
    return isUser ? 'bg-rose-600 text-white' : 'bg-indigo-600 text-white';
};

const getDimensionChipClasses = (dim) => {
    let base = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border text-xs font-bold cursor-pointer transition select-none shadow-2xs relative group ';
    if (dim.marker === 'H') {
        base += 'bg-amber-50 border-amber-300 text-amber-950 border-l-4 border-l-amber-600 ';
    } else if (dim.marker === 'W') {
        base += 'bg-blue-50 border-blue-300 text-blue-950 border-l-4 border-l-blue-600 ';
    } else if (dim.marker === 'L') {
        base += 'bg-emerald-50 border-emerald-300 text-emerald-950 border-l-4 border-l-emerald-600 ';
    } else if (dim.marker === 'D') {
        base += 'bg-purple-50 border-purple-300 text-purple-950 border-l-4 border-l-purple-600 ';
    } else if (dim.marker === 'S') {
        base += 'bg-teal-50 border-teal-300 text-teal-950 border-l-4 border-l-teal-600 ';
    } else {
        base += 'bg-white border-slate-300 text-slate-800 hover:border-indigo-400 hover:bg-indigo-50/30 ';
    }

    if (dim.is_custom) {
        base += 'ring-1 ring-amber-400 bg-amber-50/90 ';
    }
    return base;
};

const autoMarkDimensions = (item) => {
    item.markers = {};
    item.marker_sources = {};
    const shape = item.shape_type || 'rectangular_open_box';
    const cfg = SHAPE_CONFIG[shape] || SHAPE_CONFIG.rectangular_open_box;
    const allowed = cfg.markers;

    const assignedLabels = new Set();
    const assignedMarkers = new Set();
    const dims = item.dimension_items || [];

    // Pass 1: regex and keyword matching matching reference criteria
    for (const dim of dims) {
        if (assignedLabels.has(dim.label)) continue;
        const l = dim.label.toLowerCase().trim();
        let marker = null;

        if (isDiameterDim(l) || l.includes('diameter') || l.includes('dia') || l === '(d)') {
            if (allowed.includes('D')) marker = 'D';
        } else if (isHeightDim(l) || l.includes('height') || /\bht\b/i.test(l) || l === '(h)') {
            if (allowed.includes('H')) marker = 'H';
        } else if (isWidthDim(l) || l.includes('width') || l === '(w)') {
            if (allowed.includes('W')) marker = 'W';
        } else if (isLengthDim(l) || l.includes('length') || /\blen\b/i.test(l) || l === '(l)') {
            if (allowed.includes('L')) marker = 'L';
        } else if (l.includes('depth') || /\bdp\b/i.test(l) || l === '(depth)') {
            if (allowed.includes('H') && !assignedMarkers.has('H')) marker = 'H';
            else if (allowed.includes('L') && !assignedMarkers.has('L')) marker = 'L';
            else if (allowed.includes('W') && !assignedMarkers.has('W')) marker = 'W';
            else if (allowed.includes('H')) marker = 'H';
        } else if (l.includes('side a')) {
            // Side A = Height
            if (allowed.includes('H')) marker = 'H';
            else if (allowed.includes('S')) marker = 'S';
        } else if (l.includes('side b')) {
            // Side B = Width (or Diameter if cylinder)
            if (shape.includes('cylinder') && allowed.includes('D')) marker = 'D';
            else if (allowed.includes('W')) marker = 'W';
            else if (allowed.includes('S')) marker = 'S';
        } else if (l.includes('side c')) {
            // Side C = Length / Depth
            if (allowed.includes('L')) marker = 'L';
            else if (allowed.includes('D')) marker = 'D';
            else if (allowed.includes('H')) marker = 'H';
        } else if (isSideDim(l) && allowed.includes('S')) {
            marker = 'S';
        }

        if (marker) {
            if (!item.markers[marker]) item.markers[marker] = { values: [], labels: [], sum: 0 };
            item.markers[marker].values.push(dim.value);
            item.markers[marker].labels.push(dim.label);
            item.markers[marker].sum = item.markers[marker].values.reduce((a, b) => a + b, 0);
            item.marker_sources[dim.label] = 'auto';
            assignedLabels.add(dim.label);
            assignedMarkers.add(marker);
        }
    }

    // Pass 2: Fallback unassigned dimensions to missing required markers
    const missing = allowed.filter(m => !assignedMarkers.has(m));
    for (const dim of dims) {
        if (assignedLabels.has(dim.label)) continue;
        if (missing.length > 0) {
            const nextMarker = missing.shift();
            if (!item.markers[nextMarker]) item.markers[nextMarker] = { values: [], labels: [], sum: 0 };
            item.markers[nextMarker].values.push(dim.value);
            item.markers[nextMarker].labels.push(dim.label);
            item.markers[nextMarker].sum = item.markers[nextMarker].values.reduce((a, b) => a + b, 0);
            item.marker_sources[dim.label] = 'auto';
            assignedLabels.add(dim.label);
            assignedMarkers.add(nextMarker);
        }
    }

    refreshMarkerBadges(item);
};

const syncItemMaterialQuantitiesAndCosts = (item) => {
    const itemQty = parseInt(item.qty) || 1;
    const areaSqIn = parseFloat(item.area_sq_in) || 0;

    (item.materials || []).forEach(mat => {
        if (mat.is_area_based) {
            mat.qty = areaSqIn;
            mat.uom = 'sq in';
            if (!mat.unit_cost || parseFloat(mat.unit_cost) <= 0) {
                mat.unit_cost = 0.0083;
            }
            let uCost = parseFloat(mat.unit_cost) || 0.0083;
            if (uCost >= 0.1) {
                uCost = Math.round((uCost / 144) * 10000) / 10000;
                mat.unit_cost = uCost;
            }
            mat.total_cost = Math.round(areaSqIn * itemQty * uCost * 100) / 100;
        } else {
            if (!mat.is_qty_overridden) {
                mat.qty = itemQty;
            }
            mat.uom = 'each';
            const uCost = parseFloat(mat.unit_cost) || 0;
            mat.total_cost = Math.round(mat.qty * uCost * 100) / 100;
        }
    });

    const totalMaterialsCost = (item.materials || []).reduce((sum, m) => sum + (parseFloat(m.total_cost) || 0), 0);
    item.total_cost = Math.round(totalMaterialsCost * 100) / 100;
    item.unit_cost = itemQty > 0 ? Math.round((item.total_cost / itemQty) * 100) / 100 : item.total_cost;

    buildChangesSummary(item);
};

const calculateItemArea = (item) => {
    const shape = item.shape_type || 'rectangular_open_box';
    const cfg = SHAPE_CONFIG[shape] || SHAPE_CONFIG.rectangular_open_box;
    const margin = parseFloat(item.margin) || 1.5;

    const getSum = (m) => item.markers?.[m]?.sum || 0;
    const W = getSum('W');
    const L = getSum('L');
    const H = getSum('H');
    const D = getSum('D');
    const S = getSum('S');

    const hasRequired = cfg.markers.every(m => (item.markers?.[m]?.sum || 0) > 0);

    let areaSqIn = 0;
    let formulaString = '';
    let steps = [];

    if (!hasRequired) {
        areaSqIn = 0;
        formulaString = `Missing required dimensions: ${cfg.label}`;
        steps = [{ title: 'Incomplete Dimensions', text: `Please assign axes: ${cfg.label}` }];
    } else {
        if (shape === 'rectangle_2d') {
            const wM = W + margin;
            const lM = L + margin;
            areaSqIn = wM * lM;
            formulaString = `(${W} + ${margin}) × (${L} + ${margin}) = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (Rectangle 2D)', text: '(Width + Margin) × (Length + Margin)' },
                { title: 'Dimensions with Margin', text: `W+M = ${wM.toFixed(2)}", L+M = ${lM.toFixed(2)}"` },
                { title: 'Calculated Area', text: `${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'square_2d') {
            const sM = S + margin;
            areaSqIn = Math.pow(sM, 2);
            formulaString = `(${S} + ${margin})² = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (Square 2D)', text: '(Side + Margin)²' },
                { title: 'Calculated Area', text: `${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'circle_2d') {
            const radius = (D + margin) / 2;
            areaSqIn = Math.PI * Math.pow(radius, 2);
            formulaString = `π × ((${D} + ${margin})/2)² = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (Circle 2D)', text: 'π × r² where r = (Diameter + Margin)/2' },
                { title: 'Radius', text: `(${D} + ${margin}) ÷ 2 = ${radius.toFixed(2)}"` },
                { title: 'Calculated Area', text: `${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'rectangular_open_box') {
            const hM = H + margin;
            const wM = W + margin;
            const lM = L + margin;
            const term1 = 2 * hM * wM;
            const term2 = 2 * hM * lM;
            const term3 = wM * lM;
            areaSqIn = term1 + term2 + term3;
            formulaString = `2(${H}+${margin})(${W}+${margin}) + 2(${H}+${margin})(${L}+${margin}) + (${W}+${margin})(${L}+${margin}) = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (5-Sided Open Box)', text: '2(H + M)(W + M) + 2(H + M)(L + M) + (W + M)(L + M)' },
                { title: 'Dimensions with Margin (1.5")', text: `H+M = ${hM.toFixed(2)}", W+M = ${wM.toFixed(2)}", L+M = ${lM.toFixed(2)}"` },
                { title: 'Face Areas', text: `2(${hM.toFixed(2)} × ${wM.toFixed(2)}) + 2(${hM.toFixed(2)} × ${lM.toFixed(2)}) + (${wM.toFixed(2)} × ${lM.toFixed(2)})` },
                { title: 'Sum of 5 Faces', text: `${term1.toFixed(2)} + ${term2.toFixed(2)} + ${term3.toFixed(2)} = ${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'rectangular_closed_box') {
            const hM = H + margin;
            const wM = W + margin;
            const lM = L + margin;
            const term1 = 2 * hM * wM;
            const term2 = 2 * hM * lM;
            const term3 = 2 * wM * lM;
            areaSqIn = term1 + term2 + term3;
            formulaString = `2(${H}+${margin})(${W}+${margin}) + 2(${H}+${margin})(${L}+${margin}) + 2(${W}+${margin})(${L}+${margin}) = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (6-Sided Closed Box)', text: '2(H + M)(W + M) + 2(H + M)(L + M) + 2(W + M)(L + M)' },
                { title: 'Dimensions with Margin (1.5")', text: `H+M = ${hM.toFixed(2)}", W+M = ${wM.toFixed(2)}", L+M = ${lM.toFixed(2)}"` },
                { title: 'Face Areas', text: `2(${hM.toFixed(2)} × ${wM.toFixed(2)}) + 2(${hM.toFixed(2)} × ${lM.toFixed(2)}) + 2(${wM.toFixed(2)} × ${lM.toFixed(2)})` },
                { title: 'Sum of 6 Faces', text: `${term1.toFixed(2)} + ${term2.toFixed(2)} + ${term3.toFixed(2)} = ${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'cube') {
            const sM = S + margin;
            areaSqIn = 6 * Math.pow(sM, 2);
            formulaString = `6 × (${S} + ${margin})² = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (Cube 6 Faces)', text: '6 × (Side + Margin)²' },
                { title: 'Face Area', text: `(${S} + ${margin})² = ${Math.pow(sM, 2).toFixed(2)} sq in` },
                { title: 'Total 6 Faces', text: `6 × ${Math.pow(sM, 2).toFixed(2)} = ${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'cylinder_open_end') {
            const dM = D + margin;
            const hM = H + margin;
            const wallArea = 4 * hM * dM;
            const baseArea = Math.pow(dM, 2);
            areaSqIn = wallArea + baseArea;
            formulaString = `4(${H}+${margin})(${D}+${margin}) + (${D}+${margin})² = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (Cylinder 5-Sided Open End)', text: '4(H + M)(D + M) + (D + M)²' },
                { title: 'Wall Area', text: `4 × (${hM.toFixed(2)} × ${dM.toFixed(2)}) = ${wallArea.toFixed(2)} sq in` },
                { title: 'Base Area', text: `(${dM.toFixed(2)})² = ${baseArea.toFixed(2)} sq in` },
                { title: 'Total Area', text: `${wallArea.toFixed(2)} + ${baseArea.toFixed(2)} = ${areaSqIn.toFixed(2)} sq in` },
            ];
        } else if (shape === 'cylinder_closed') {
            const r = (D + margin) / 2;
            const hM = H + margin;
            const basesArea = 2 * Math.PI * Math.pow(r, 2);
            const wallArea = 2 * Math.PI * r * hM;
            areaSqIn = basesArea + wallArea;
            formulaString = `2π(${r.toFixed(2)}²) + 2π(${r.toFixed(2)}×${hM.toFixed(2)}) = ${areaSqIn.toFixed(2)} sq in`;
            steps = [
                { title: 'Formula (Cylinder 6-Sided Closed)', text: '2πr² + 2πr(H + M) where r = (D + M)/2' },
                { title: 'Radius', text: `(${D} + ${margin}) ÷ 2 = ${r.toFixed(2)}"` },
                { title: 'Two Bases Area', text: `2 × π × (${r.toFixed(2)})² = ${basesArea.toFixed(2)} sq in` },
                { title: 'Cylinder Wall Area', text: `2 × π × ${r.toFixed(2)} × ${hM.toFixed(2)} = ${wallArea.toFixed(2)} sq in` },
                { title: 'Total Area', text: `${basesArea.toFixed(2)} + ${wallArea.toFixed(2)} = ${areaSqIn.toFixed(2)} sq in` },
            ];
        }
    }

    item.calculated_area_sq_in = Math.round(areaSqIn * 100) / 100;
    if (!item.area_overridden) {
        item.area_sq_in = item.calculated_area_sq_in;
    }

    item.formula_text = formulaString;
    item.formula_breakdown = {
        shape: shape,
        shape_name: cfg.name,
        margin: margin,
        formula: formulaString,
        steps: steps,
        variables: { W, L, H, D, S },
    };

    syncItemMaterialQuantitiesAndCosts(item);
};

const initShapeCalculatorForItem = (item) => {
    const dimData = item.dimensions_data || {};
    const savedCustoms = item.saved_costing?.custom_dimensions || {};
    const dims = [];

    for (const [label, val] of Object.entries(dimData)) {
        const origVal = parseFloat(val) || 0;
        const customVal = savedCustoms[label] !== undefined ? parseFloat(savedCustoms[label]) : origVal;
        dims.push({
            label: label,
            original_value: origVal,
            value: customVal,
            is_custom: Math.abs(customVal - origVal) > 0.001,
            marker: null,
            marker_source: 'none',
            marker_count: 1,
        });
    }

    if (dims.length === 0) {
        dims.push(
            { label: 'Side A', original_value: 24, value: 24, is_custom: false, marker: null, marker_source: 'none', marker_count: 1 },
            { label: 'Side B', original_value: 24, value: 24, is_custom: false, marker: null, marker_source: 'none', marker_count: 1 },
            { label: 'Side C', original_value: 12, value: 12, is_custom: false, marker: null, marker_source: 'none', marker_count: 1 }
        );
    }

    item.dimension_items = dims;
    item.custom_dimensions = { ...savedCustoms };
    item.shape_type = item.saved_costing?.shape_type || autoDetectShape(item);
    item.initial_shape = item.shape_type;
    item.margin = item.saved_costing?.margin !== undefined ? parseFloat(item.saved_costing.margin) : 1.5;
    item.area_overridden = Boolean(item.saved_costing?.area_overridden);
    item.markers = {};
    item.marker_sources = {};

    if (item.saved_costing?.markers && Object.keys(item.saved_costing.markers).length > 0) {
        const rawMarkers = item.saved_costing.markers;
        for (const [mKey, mVal] of Object.entries(rawMarkers)) {
            if (!mVal) continue;
            const labels = mVal.labels || mVal.dim_names || (mVal.label ? [mVal.label] : []);
            const values = mVal.values || (mVal.value !== undefined ? [mVal.value] : []);
            const sum = mVal.sum !== undefined ? Number(mVal.sum) : (mVal.total !== undefined ? Number(mVal.total) : values.reduce((a, b) => a + Number(b), 0));
            item.markers[mKey] = { labels, values, sum };
        }
        item.marker_sources = item.saved_costing.marker_sources ? JSON.parse(JSON.stringify(item.saved_costing.marker_sources)) : {};

        // Fallback missing required markers for this shape
        const cfg = SHAPE_CONFIG[item.shape_type] || SHAPE_CONFIG.rectangular_open_box;
        const requiredMarkers = cfg.markers;
        const missingMarkers = requiredMarkers.filter(m => !item.markers[m] || (item.markers[m].sum || 0) <= 0);
        if (missingMarkers.length > 0) {
            const assignedLabels = new Set();
            for (const m in item.markers) {
                (item.markers[m]?.labels || []).forEach(l => assignedLabels.add(l));
            }
            for (const dim of item.dimension_items) {
                if (!assignedLabels.has(dim.label) && missingMarkers.length > 0) {
                    const nextM = missingMarkers.shift();
                    if (!item.markers[nextM]) item.markers[nextM] = { labels: [], values: [], sum: 0 };
                    item.markers[nextM].labels.push(dim.label);
                    item.markers[nextM].values.push(dim.value);
                    item.markers[nextM].sum = item.markers[nextM].values.reduce((a, b) => a + b, 0);
                    item.marker_sources[dim.label] = 'auto';
                    assignedLabels.add(dim.label);
                }
            }
        }
        refreshMarkerBadges(item);
    } else {
        autoMarkDimensions(item);
    }

    calculateItemArea(item);
    buildChangesSummary(item);
};

const assignMarker = (item, dim, targetMarker) => {
    if (!item.markers) item.markers = {};
    if (!item.marker_sources) item.marker_sources = {};

    // Remove dim.label from all markers currently holding it
    for (const m in item.markers) {
        const data = item.markers[m];
        if (data && data.labels) {
            const idx = data.labels.indexOf(dim.label);
            if (idx !== -1) {
                data.values.splice(idx, 1);
                data.labels.splice(idx, 1);
                if (data.labels.length === 0) {
                    delete item.markers[m];
                } else {
                    data.sum = data.values.reduce((a, b) => a + b, 0);
                }
            }
        }
    }

    if (targetMarker) {
        if (!item.markers[targetMarker]) {
            item.markers[targetMarker] = { values: [], labels: [], sum: 0 };
        }
        item.markers[targetMarker].values.push(dim.value);
        item.markers[targetMarker].labels.push(dim.label);
        item.markers[targetMarker].sum = item.markers[targetMarker].values.reduce((a, b) => a + b, 0);
        item.marker_sources[dim.label] = 'user';
    } else {
        item.marker_sources[dim.label] = 'none';
    }

    // Reactivity clone
    item.markers = JSON.parse(JSON.stringify(item.markers));
    item.marker_sources = JSON.parse(JSON.stringify(item.marker_sources));

    refreshMarkerBadges(item);
    calculateItemArea(item);
    buildChangesSummary(item);
};

const openMarkerPopover = (item, itemIdx, dim, dimIdx) => {
    activeMarkerPopover.value = {
        item,
        itemIdx,
        dim,
        dimIdx,
    };
};

const closeMarkerPopover = () => {
    activeMarkerPopover.value = null;
};

const onSelectMarker = (marker) => {
    if (!activeMarkerPopover.value) return;
    const { item, dim } = activeMarkerPopover.value;
    // If clicking current marker, unset it!
    const newMarker = (dim.marker === marker) ? null : marker;
    assignMarker(item, dim, newMarker);
    closeMarkerPopover();
};

const openItemImagesModal = (item) => {
    itemPhotosModal.value = {
        isOpen: true,
        item,
        activeIdx: 0,
    };
};

const closeItemImagesModal = () => {
    itemPhotosModal.value.isOpen = false;
};

const openQuickAddLibraryModal = (item, mat) => {
    const isArea = Boolean(mat.is_area_based);
    // Find matching catalog material if exists
    let refMatch = null;
    if (mat.sku) {
        refMatch = (details.value?.reference_materials || []).find(r => r.sku === mat.sku)
            || (details.value?.reference_accessories || []).find(r => r.sku === mat.sku);
    }
    const pkId = refMatch ? (refMatch.pk_material_id || refMatch.id) : (mat.pk_material_id || mat.id || null);

    quickAddLibraryModal.value = {
        isOpen: true,
        item,
        mat,
        pk_material_id: pkId,
        label: refMatch?.material_label || mat.name || mat.value || 'Custom Component',
        sku: mat.sku || refMatch?.sku || '',
        cost: parseFloat(mat.unit_cost) || (refMatch ? parseFloat(refMatch.unit_cost) : (isArea ? 0.0083 : 1.99)),
        uom: mat.uom || refMatch?.uom || (isArea ? 'sq_in' : 'each'),
        type: mat.type === 'area_based_material' || isArea ? 'material' : 'accessory',
        saving: false,
    };
};

const closeQuickAddLibraryModal = () => {
    quickAddLibraryModal.value.isOpen = false;
};

const submitQuickAddMaterial = async () => {
    const modal = quickAddLibraryModal.value;
    if (!modal.label.trim()) {
        toast.error('Please enter a component label.');
        return;
    }
    modal.saving = true;
    try {
        const res = await axios.post('/taskboard/materials/quick-add', {
            pk_material_id: modal.pk_material_id,
            material_label: modal.label,
            material_description: modal.mat?.value || modal.label,
            sku: modal.sku,
            unit_cost: modal.cost,
            uom: modal.uom,
            item_type: modal.type,
        });

        if (res.data.success) {
            toast.success(res.data.message || 'Saved to library!');
            if (modal.mat) {
                modal.mat.in_library = true;
                if (res.data.material.sku) modal.mat.sku = res.data.material.sku;
                modal.mat.unit_cost = res.data.material.unit_cost;
                onMaterialCostChange(modal.item, modal.mat);
            }
            if (details.value) {
                if (!details.value.reference_materials) details.value.reference_materials = [];
                const existIdx = details.value.reference_materials.findIndex(r => r.sku === res.data.material.sku || (modal.pk_material_id && (r.pk_material_id === modal.pk_material_id || r.id === modal.pk_material_id)));
                if (existIdx >= 0) {
                    details.value.reference_materials[existIdx] = res.data.material;
                } else {
                    details.value.reference_materials.push(res.data.material);
                }
            }
            closeQuickAddLibraryModal();
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save to library.');
    } finally {
        modal.saving = false;
    }
};

const saveSingleItem = async (item) => {
    isSavingItem.value[item.id] = true;
    try {
        const payload = {
            item: {
                id: item.id,
                item_index: bomItems.value.findIndex(x => x.id === item.id),
                sku: item.sku,
                product_name: item.product_name,
                qty: item.qty,
                unit_cost: item.unit_cost,
                total_cost: item.total_cost,
                materials: item.materials,
                dimensions: item.dimension_info?.dim_map || {},
                shape_type: item.shape_type,
                margin: item.margin,
                markers: item.markers,
                marker_sources: item.marker_sources,
                custom_dimensions: item.custom_dimensions,
                area_overridden: item.area_overridden,
                changes_summary: item.changes_summary,
                area_sq_in: item.area_sq_in,
            }
        };

        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/items/${item.id}/save`, payload);
        if (res.data.success) {
            toast.success(res.data.message || `Saved costing for ${item.product_name}`);
            item.saved_costing = {
                shape_type: item.shape_type,
                margin: item.margin,
                markers: item.markers,
                marker_sources: item.marker_sources,
                custom_dimensions: item.custom_dimensions,
                area_overridden: item.area_overridden,
                changes_summary: item.changes_summary,
                total_calculated_cost: item.total_cost,
            };
            emit('updated');
            if (allBomItemsSaved.value) {
                isCostComparisonModalOpen.value = true;
            }
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save item costing.');
    } finally {
        isSavingItem.value[item.id] = false;
    }
};

const unsaveItem = async (item) => {
    const ok = await askConfirm({
        title: `Reset ${item.product_name}?`,
        message: 'This will revert all custom dimensions, shape, margin, and material overrides for this item back to original order defaults.',
        confirmText: 'Yes, Reset Item',
        variant: 'danger',
    });
    if (!ok) return;

    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/items/${item.id}/unsave`);
        if (res.data.success) {
            toast.success(res.data.message || 'Item costing reset to defaults.');
            revertAllItemChanges(item);
            item.saved_costing = null;
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to reset item costing.');
    }
};

const revertSingleChange = (item, change) => {
    if (change.type === 'dimension_value') {
        const dim = (item.dimension_items || []).find(d => d.label === change.field);
        if (dim) {
            dim.value = dim.original_value;
            dim.is_custom = false;
            delete item.custom_dimensions[dim.label];
            for (const m in item.markers) {
                const idx = item.markers[m]?.labels?.indexOf(dim.label);
                if (idx !== undefined && idx > -1) {
                    item.markers[m].values[idx] = dim.original_value;
                    item.markers[m].sum = item.markers[m].values.reduce((a, b) => a + b, 0);
                    break;
                }
            }
        }
    } else if (change.type === 'marker') {
        const dimLabel = change.field.replace(' Axis', '');
        const dim = (item.dimension_items || []).find(d => d.label === dimLabel);
        if (dim) {
            assignMarker(item, dim, null);
        }
    } else if (change.type === 'shape') {
        item.shape_type = item.initial_shape || 'rectangular_open_box';
        autoMarkDimensions(item);
    } else if (change.type === 'margin') {
        item.margin = 1.5;
    } else if (change.type === 'area') {
        item.area_overridden = false;
    } else if (change.type === 'material_qty') {
        const mat = (item.materials || []).find(m => `${m.name} Qty` === change.field);
        const orig = (item.original_materials || []).find(o => `${o.name} Qty` === change.field);
        if (mat && orig) {
            mat.qty = orig.qty;
            mat.is_qty_overridden = false;
            onMaterialCostChange(item, mat);
        }
    } else if (change.type === 'material_cost') {
        const mat = (item.materials || []).find(m => `${m.name} Unit Cost` === change.field);
        const orig = (item.original_materials || []).find(o => `${o.name} Unit Cost` === change.field);
        if (mat && orig) {
            mat.unit_cost = orig.unit_cost;
            onMaterialCostChange(item, mat);
        }
    } else if (change.type === 'accessory_added') {
        const idx = (item.materials || []).findIndex(m => m.name === change.to);
        if (idx !== -1) {
            removeMaterialFromItem(item, idx);
        }
    }

    calculateItemArea(item);
    buildChangesSummary(item);
    toast.info(`Reverted ${change.field}`);
};

const openCustomDimModal = (item, dim) => {
    customDimModal.value = {
        isOpen: true,
        item,
        dim,
        newValue: dim.value,
    };
};

const closeCustomDimModal = () => {
    customDimModal.value.isOpen = false;
};

const saveCustomDimModal = () => {
    const { item, dim, newValue } = customDimModal.value;
    if (!item || !dim) return;
    const parsed = parseFloat(newValue);
    if (isNaN(parsed) || parsed <= 0) {
        toast.error('Please enter a valid dimension value greater than 0.');
        return;
    }

    dim.value = parsed;
    dim.is_custom = Math.abs(parsed - dim.original_value) > 0.001;
    if (dim.is_custom) {
        item.custom_dimensions[dim.label] = parsed;
    } else {
        delete item.custom_dimensions[dim.label];
    }

    // Update marker sum if this dimension is marked
    for (const m in item.markers) {
        const idx = item.markers[m]?.labels?.indexOf(dim.label);
        if (idx !== undefined && idx > -1) {
            item.markers[m].values[idx] = parsed;
            item.markers[m].sum = item.markers[m].values.reduce((a, b) => a + b, 0);
            break;
        }
    }

    if (item.area_overridden) {
        item.area_overridden = false;
    }

    calculateItemArea(item);
    buildChangesSummary(item);
    closeCustomDimModal();
    toast.success(`Updated ${dim.label} to ${parsed}"`);
};

const openAreaDetailsModal = (item) => {
    areaDetailsModal.value = {
        isOpen: true,
        item,
        overrideInputSqIn: item.area_sq_in || 0,
        overrideInputSqFt: item.area_sq_ft || 0,
    };
};

const closeAreaDetailsModal = () => {
    areaDetailsModal.value.isOpen = false;
};

const applyAreaOverride = () => {
    const item = areaDetailsModal.value.item;
    if (!item) return;
    const newSqIn = parseFloat(areaDetailsModal.value.overrideInputSqIn);
    if (isNaN(newSqIn) || newSqIn <= 0) {
        toast.error('Please enter a valid positive area in square inches.');
        return;
    }
    item.area_overridden = true;
    item.area_sq_in = Math.round(newSqIn * 100) / 100;
    item.area_sq_ft = Math.round((newSqIn / 144) * 100) / 100;
    calculateItemArea(item);
    buildChangesSummary(item);
    toast.success(`Area overridden to ${item.area_sq_in} sq in (${item.area_sq_ft} sq ft).`);
    areaDetailsModal.value.isOpen = false;
};

const resetAreaToCalculated = () => {
    const item = areaDetailsModal.value.item;
    if (!item) return;
    item.area_overridden = false;
    calculateItemArea(item);
    buildChangesSummary(item);
    toast.info('Area reset to formula calculation.');
    areaDetailsModal.value.isOpen = false;
};

const openChangesModal = (item) => {
    changesModal.value = {
        isOpen: true,
        item,
    };
};

const closeChangesModal = () => {
    changesModal.value.isOpen = false;
};

const revertAllItemChanges = (item) => {
    (item.dimension_items || []).forEach(dim => {
        dim.value = dim.original_value;
        dim.is_custom = false;
    });
    item.custom_dimensions = {};
    item.shape_type = item.initial_shape || 'rectangular_open_box';
    item.margin = 1.5;
    item.area_overridden = false;

    autoMarkDimensions(item);

    if (item.original_materials && item.original_materials.length > 0) {
        item.materials = JSON.parse(JSON.stringify(item.original_materials));
    }

    calculateItemArea(item);
    buildChangesSummary(item);

    if (changesModal.value.isOpen) {
        changesModal.value.isOpen = false;
    }
    toast.success('All changes reverted to original values.');
};

const recalculateAndAutoMark = (item) => {
    item.shape_type = autoDetectShape(item);
    item.area_overridden = false;
    autoMarkDimensions(item);
    calculateItemArea(item);
    buildChangesSummary(item);
    toast.success('Shape auto-detected and dimensions auto-marked.');
};

const resetAllItemDimensions = (item) => {
    (item.dimension_items || []).forEach(dim => {
        dim.value = dim.original_value;
        dim.is_custom = false;
    });
    item.custom_dimensions = {};
    item.area_overridden = false;
    item.margin = 1.5;
    autoMarkDimensions(item);
    calculateItemArea(item);
    buildChangesSummary(item);
    toast.info('Dimensions reset to order attributes.');
};

const onShapeChanged = (item) => {
    autoMarkDimensions(item);
    calculateItemArea(item);
    buildChangesSummary(item);
};

const onMarginChanged = (item) => {
    calculateItemArea(item);
    buildChangesSummary(item);
};

const buildChangesSummary = (item) => {
    const changes = [];

    // 1. Dimensions overrides
    (item.dimension_items || []).forEach(dim => {
        if (dim.original_value !== undefined && Math.abs(dim.value - dim.original_value) > 0.001) {
            changes.push({
                field: dim.label,
                from: `${dim.original_value}"`,
                to: `${dim.value}"`,
                type: 'dimension_value',
                tooltip: `${dim.label}: ${dim.original_value}" → ${dim.value}" (custom value)`
            });
        }
        if (dim.marker && dim.marker_source === 'user') {
            changes.push({
                field: `${dim.label} Axis`,
                from: 'auto',
                to: dim.marker,
                type: 'marker',
                tooltip: `${dim.label} marked as ${dim.marker} (user assigned)`
            });
        }
    });

    // 2. Shape change
    if (item.shape_type && item.initial_shape && item.shape_type !== item.initial_shape) {
        changes.push({
            field: 'Shape Type',
            from: SHAPE_CONFIG[item.initial_shape]?.name || item.initial_shape,
            to: SHAPE_CONFIG[item.shape_type]?.name || item.shape_type,
            type: 'shape',
            tooltip: `Shape: ${item.initial_shape} → ${item.shape_type}`
        });
    }

    // 3. Margin change
    if (item.margin !== undefined && Math.abs(item.margin - 1.5) > 0.001) {
        changes.push({
            field: 'Seam Margin',
            from: '1.5"',
            to: `${item.margin}"`,
            type: 'margin',
            tooltip: `Seam Margin: 1.5" → ${item.margin}"`
        });
    }

    // 4. Area override
    if (item.area_overridden) {
        changes.push({
            field: 'Area (Manual Override)',
            from: `${(item.calculated_area_sq_in || 0).toFixed(2)} sq in`,
            to: `${(item.area_sq_in || 0).toFixed(2)} sq in`,
            type: 'area',
            tooltip: `Area overridden: ${(item.calculated_area_sq_in || 0).toFixed(2)} → ${(item.area_sq_in || 0).toFixed(2)} sq in`
        });
    }

    // 5. Materials changes
    (item.materials || []).forEach(mat => {
        const orig = (item.original_materials || []).find(o => o.name === mat.name && o.type === mat.type);
        if (orig) {
            if (Math.abs((parseFloat(mat.qty) || 0) - (parseFloat(orig.qty) || 0)) > 0.001) {
                changes.push({
                    field: `${mat.name} Qty`,
                    from: orig.qty,
                    to: mat.qty,
                    type: 'material_qty',
                    tooltip: `${mat.name} Qty: ${orig.qty} → ${mat.qty}`
                });
            }
            if (Math.abs((parseFloat(mat.unit_cost) || 0) - (parseFloat(orig.unit_cost) || 0)) > 0.001) {
                changes.push({
                    field: `${mat.name} Unit Cost`,
                    from: `$ ${parseFloat(orig.unit_cost).toFixed(2)}`,
                    to: `$ ${parseFloat(mat.unit_cost).toFixed(2)}`,
                    type: 'material_cost',
                    tooltip: `${mat.name} Cost: $${parseFloat(orig.unit_cost).toFixed(2)} → $${parseFloat(mat.unit_cost).toFixed(2)}`
                });
            }
        } else {
            changes.push({
                field: `Added Component`,
                from: 'None',
                to: mat.name,
                type: 'accessory_added',
                tooltip: `Added component: ${mat.name}`
            });
        }
    });

    item.changes_summary = changes;
    return changes;
};

const isRowModified = (item, mat) => {
    const orig = (item.original_materials || []).find(o => o.name === mat.name && o.type === mat.type);
    if (!orig) return false;
    const qtyDiff = Math.abs((parseFloat(mat.qty) || 0) - (parseFloat(orig.qty) || 0)) > 0.001;
    const costDiff = Math.abs((parseFloat(mat.unit_cost) || 0) - (parseFloat(orig.unit_cost) || 0)) > 0.001;
    return qtyDiff || costDiff;
};

const recalculateAllBomItems = () => {
    bomItems.value.forEach(item => {
        recalculateAndAutoMark(item);
    });
    toast.success('All items recalculated with auto shape detection and dimensions.');
};

const computedBomItemsTotal = computed(() => {
    return bomItems.value.reduce((sum, item) => {
        const cost = parseFloat(item.unit_cost) || 0;
        const qty = parseInt(item.qty) || 1;
        return sum + (cost * qty);
    }, 0);
});

const computedBomCostsTotal = computed(() => {
    return bomCosts.value.reduce((sum, cost) => {
        return sum + (parseFloat(cost.amount) || 0);
    }, 0);
});

const libraryShippingCost = computed(() => {
    if (typeof details.value?.library_shipping_cost === 'number' && details.value.library_shipping_cost > 0) {
        return details.value.library_shipping_cost;
    }
    if (details.value?.reference_materials?.length) {
        const shp = details.value.reference_materials.find(m =>
            (m.sku && m.sku.toUpperCase().startsWith('SHP')) ||
            (m.material_label && m.material_label.toLowerCase().includes('shipping'))
        );
        if (shp && Number(shp.unit_cost) > 0) {
            return Number(shp.unit_cost);
        }
    }
    return 25.00;
});

const grandTotalBOM = computed(() => {
    return computedBomItemsTotal.value + libraryShippingCost.value;
});

// Dynamic Database Billing computed properties (from ord_billing_details)
const dbBillingDetails = computed(() => details.value?.billing || []);

const dbShippingCost = computed(() => {
    const row = dbBillingDetails.value.find(b => (b.billing_type || '').toLowerCase() === 'shipping');
    return row ? parseFloat(row.billing_value) || 0 : 0;
});

const dbDiscountAmount = computed(() => {
    const row = dbBillingDetails.value.find(b => (b.billing_type || '').toLowerCase() === 'discount');
    return row ? parseFloat(row.billing_value) || 0 : 0;
});

const dbTaxAmount = computed(() => {
    const row = dbBillingDetails.value.find(b => (b.billing_type || '').toLowerCase() === 'tax');
    return row ? parseFloat(row.billing_value) || 0 : 0;
});

const dbSubtotal = computed(() => {
    const row = dbBillingDetails.value.find(b => (b.billing_type || '').toLowerCase() === 'subtotal');
    return row ? parseFloat(row.billing_value) || 0 : 0;
});

const dbOrderTotal = computed(() => {
    const row = dbBillingDetails.value.find(b => (b.billing_type || '').toLowerCase() === 'total');
    return row ? parseFloat(row.billing_value) || 0 : (parseFloat(details.value?.order?.materialized_amount) || 0);
});

const importDbShippingCost = () => {
    if (dbShippingCost.value <= 0) return;
    const existing = bomCosts.value.find(c => c.category === 'shipping');
    if (existing) {
        existing.amount = dbShippingCost.value;
        toast.info(`Updated Shipping & Freight overhead to $${dbShippingCost.value.toFixed(2)}.`);
    } else {
        bomCosts.value.push({
            category: 'shipping',
            name: 'Order Shipping & Freight',
            amount: dbShippingCost.value,
            notes: 'Imported from Order Billing',
        });
        toast.success(`Imported DB Shipping of $${dbShippingCost.value.toFixed(2)}.`);
    }
};

const onMaterialCostChange = (item, mat) => {
    const q = parseFloat(mat.qty) || 0;
    const c = parseFloat(mat.unit_cost) || 0;
    const itemQty = parseInt(item.qty) || 1;
    if (mat.is_area_based) {
        mat.total_cost = Math.round(q * itemQty * c * 100) / 100;
    } else {
        mat.total_cost = Math.round(q * c * 100) / 100;
    }

    const totalCost = (item.materials || []).reduce((acc, m) => acc + (parseFloat(m.total_cost) || 0), 0);
    item.total_cost = Math.round(totalCost * 100) / 100;
    item.unit_cost = itemQty > 0 ? Math.round((item.total_cost / itemQty) * 100) / 100 : item.total_cost;
    buildChangesSummary(item);
};

const onAddAccessoryClick = (item) => {
    if (!item.selectedNewAccessoryId) return;
    const acc = (details.value?.reference_accessories || []).find(a => a.id == item.selectedNewAccessoryId);
    if (!acc) return;
    const cost = parseFloat(acc.unit_cost || 1.99);
    const itemQty = parseInt(item.qty) || 1;
    item.materials.push({
        type: 'qty_based_material',
        is_area_based: false,
        name: acc.material_label || 'Accessory',
        value: acc.material_description || acc.sku,
        sku: acc.sku,
        area_sq_in: 0,
        qty: itemQty,
        uom: 'each',
        unit_cost: cost,
        total_cost: Math.round(itemQty * cost * 100) / 100,
        in_library: true,
        is_qty_overridden: false,
    });
    item.selectedNewAccessoryId = '';
    const totalCost = (item.materials || []).reduce((acc, m) => acc + (parseFloat(m.total_cost) || 0), 0);
    item.total_cost = Math.round(totalCost * 100) / 100;
    item.unit_cost = itemQty > 0 ? Math.round((item.total_cost / itemQty) * 100) / 100 : item.total_cost;
    buildChangesSummary(item);
    toast.success(`Added ${acc.material_label} to ${item.product_name}`);
};

const removeMaterialFromItem = (item, index) => {
    item.materials.splice(index, 1);
    const itemQty = parseInt(item.qty) || 1;
    const totalCost = (item.materials || []).reduce((acc, m) => acc + (parseFloat(m.total_cost) || 0), 0);
    item.total_cost = Math.round(totalCost * 100) / 100;
    item.unit_cost = itemQty > 0 ? Math.round((item.total_cost / itemQty) * 100) / 100 : item.total_cost;
    buildChangesSummary(item);
};

const onSelectReferenceMaterial = (item, matId) => {
    const mat = (details.value?.reference_materials || []).find(m => m.pk_material_id == matId);
    if (mat) {
        const fabricRow = item.materials.find(m => m.is_area_based);
        const rawCost = parseFloat(mat.unit_cost || 1.20);
        const costPerSqIn = rawCost < 0.1 ? rawCost : Math.round((rawCost / 144) * 10000) / 10000;
        const itemQty = parseInt(item.qty) || 1;
        const areaSqIn = parseFloat(item.area_sq_in) || 3120;

        if (fabricRow) {
            fabricRow.sku = mat.sku;
            fabricRow.value = mat.material_description || mat.material_label;
            fabricRow.unit_cost = costPerSqIn;
            fabricRow.qty = areaSqIn;
            fabricRow.uom = 'sq in';
            fabricRow.total_cost = Math.round(areaSqIn * itemQty * costPerSqIn * 100) / 100;
            onMaterialCostChange(item, fabricRow);
        } else {
            item.materials.unshift({
                type: 'area_based_material',
                is_area_based: true,
                name: 'Choose Material',
                value: mat.material_description || mat.material_label,
                sku: mat.sku,
                area_sq_in: areaSqIn,
                qty: areaSqIn,
                uom: 'sq in',
                unit_cost: costPerSqIn,
                total_cost: Math.round(areaSqIn * itemQty * costPerSqIn * 100) / 100,
                in_library: true,
                is_qty_overridden: false,
            });
            onMaterialCostChange(item, item.materials[0]);
        }
        buildChangesSummary(item);
        toast.info(`Applied ${mat.material_label}: $${costPerSqIn.toFixed(4)}/sq in`);
    }
};

const addCostLine = () => {
    bomCosts.value.push({
        category: 'material',
        name: 'Additional Material / Overhead',
        amount: 0,
        notes: '',
    });
};

const removeCostLine = (index) => {
    bomCosts.value.splice(index, 1);
};

const isConflictReasonModalOpen = ref(false);
const costConflictReason = ref('');

const sourceOrderTotalForConflict = computed(() => {
    if (dbOrderTotal.value > 0) return dbOrderTotal.value;
    return Number(details.value?.order?.materialized_amount || details.value?.order?.total_amount || 0);
});

const costConflictDiff = computed(() => {
    if (sourceOrderTotalForConflict.value <= 0) return 0;
    return Math.round((grandTotalBOM.value - sourceOrderTotalForConflict.value) * 100) / 100;
});

const hasCostConflict = computed(() => {
    return sourceOrderTotalForConflict.value > 0 && Math.abs(costConflictDiff.value) > 0.01;
});

const submitFinalizeWithConflictReason = async () => {
    const reason = costConflictReason.value.trim();
    if (!reason) {
        toast.error('Please enter a reason for finalizing a mismatching cost.');
        return;
    }
    isConflictReasonModalOpen.value = false;
    await executeSaveBOM(true, reason);
};

const handleSaveBOM = async (finalize = false) => {
    if (!props.orderNumber) return;
    if (finalize) {
        if (hasCostConflict.value) {
            costConflictReason.value = '';
            isConflictReasonModalOpen.value = true;
            return;
        }
        const ok = await askConfirm({
            title: 'Finalize BOM & Advance Stage?',
            message: `Locking this BOM will commit $${grandTotalBOM.value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} and automatically route Order #${props.orderNumber} to the Planning Stage. Proceed?`,
            confirmText: 'Yes, Finalize & Route',
            variant: 'primary',
        });
        if (!ok) return;
    }

    await executeSaveBOM(finalize, null);
};

const executeSaveBOM = async (finalize = false, conflictReason = null) => {
    isSavingBom.value = true;
    try {
        const payload = {
            items: bomItems.value.map(i => ({
                id: i.id,
                sku: i.sku,
                product_name: i.product_name,
                qty: i.qty,
                unit_cost: i.unit_cost,
                total_cost: i.total_cost,
                materials: i.materials,
                dimensions: i.dimension_info?.dim_map || {},
                shape_type: i.shape_type,
                margin: i.margin,
                markers: i.markers,
                marker_sources: i.marker_sources,
                custom_dimensions: i.custom_dimensions,
                area_overridden: i.area_overridden,
                changes_summary: i.changes_summary,
                area_sq_in: i.area_sq_in,
                area_sq_ft: i.area_sq_ft,
            })),
            costs: [
                {
                    category: 'shipping',
                    name: 'Shipping & Freight',
                    amount: libraryShippingCost.value,
                    notes: 'Materials Library Standard Shipping',
                }
            ],
            finalize: finalize,
            conflict_reason: conflictReason,
        };

        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/bom`, payload);

        if (res.data.success) {
            toast.success(res.data.message || 'BOM saved successfully.');
            costConflictReason.value = '';
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save BOM costs.');
    } finally {
        isSavingBom.value = false;
    }
};

// ==========================================
// STITCHING & FABRICATION LOGIC & ACTIONS
// ==========================================
const recalcStitchingRow = (row) => {
    const len = parseFloat(row.cover_length) || 0;
    row.cover_type = len >= 72 ? 'oversized' : 'standard';
    row.unit_rate = row.cover_type === 'oversized' ? 1320 : 660;
    row.cost_amount = row.unit_rate * (parseInt(row.qty) || 1);
};

const onCoverTypeChanged = (row) => {
    row.unit_rate = row.cover_type === 'oversized' ? 1320 : 660;
    row.cost_amount = row.unit_rate * (parseInt(row.qty) || 1);
};

const recalcAllStitching = () => {
    stitchingItems.value.forEach(row => {
        recalcStitchingRow(row);
    });
    toast.info('All stitching rates recalculated.');
};

const computedStitchingTotal = computed(() => {
    return stitchingItems.value.reduce((sum, item) => sum + (parseFloat(item.cost_amount) || 0), 0);
});

const handleSaveStitchingCosts = async (payload) => {
    if (!props.orderNumber) return;
    if (payload?.items) {
        stitchingItems.value = payload.items;
    }
    isSavingStitching.value = true;
    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/fabrication-costs`, {
            costs: stitchingItems.value,
            cost_head: 'Stitching Cost',
        });

        if (res.data.success) {
            toast.success(res.data.message || 'Stitching costs saved successfully.');
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save stitching costs.');
    } finally {
        isSavingStitching.value = false;
    }
};

// ==========================================
// HEAT WELD LOGIC & ACTIONS
// ==========================================
const recalcHeatweldRow = (row) => {
    const len = parseFloat(row.weld_length) || 0;
    row.cost_amount = Math.round(len * heatweldRate.value * (parseInt(row.qty) || 1) * 100) / 100;
};

const toggleUnlockAllHeatweld = () => {
    allHeatWeldUnlocked.value = !allHeatWeldUnlocked.value;
    heatweldItems.value.forEach(row => {
        row.is_unlocked = allHeatWeldUnlocked.value;
    });
    toast.info(allHeatWeldUnlocked.value ? 'All heat weld cards unlocked for editing.' : 'Cards locked.');
};

const resetHeatweldToGeometricDefaults = () => {
    heatweldItems.value.forEach(row => {
        row.weld_length = row.geometric_default || 2.0;
        recalcHeatweldRow(row);
    });
    toast.info('Reset heat weld seams to geometric default lengths.');
};

const computedHeatweldTotal = computed(() => {
    return heatweldItems.value.reduce((sum, item) => sum + (parseFloat(item.cost_amount) || 0), 0);
});

const handleSaveHeatWeldCosts = async (payload) => {
    if (!props.orderNumber) return;
    if (payload?.rate !== undefined) {
        heatweldRate.value = payload.rate;
    }
    if (payload?.items) {
        heatweldItems.value = payload.items;
    }
    isSavingHeatweld.value = true;
    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/heatweld-costs`, {
            costs: heatweldItems.value,
            rate: heatweldRate.value,
        });

        if (res.data.success) {
            toast.success(res.data.message || 'Heat weld seam costs saved successfully.');
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to save heat weld costs.');
    } finally {
        isSavingHeatweld.value = false;
    }
};

// ==========================================
// STAGE STATIONS (PREV, CURRENT, NEXT) & ASSIGNEES
// ==========================================
const currentStage = computed(() => {
    if (!details.value?.stages || !details.value?.order) return null;
    return details.value.stages.find(s => s.id === details.value.order.current_stage_id) || null;
});

const currentStageIndex = computed(() => {
    if (!details.value?.stages || !currentStage.value) return -1;
    return details.value.stages.findIndex(s => s.id === currentStage.value.id);
});

const previousStage = computed(() => {
    if (!currentStage.value || !details.value?.stages?.length) return null;
    // 1. Direct prev_stage database linkage
    if (currentStage.value.prev_stage) {
        const found = details.value.stages.find(s => s.id === currentStage.value.prev_stage);
        if (found) return found;
    }
    // 2. Sequential standard stage with lower stage_order
    const standardStages = details.value.stages
        .filter(s => (s.stage_order ?? 0) < 100)
        .sort((a, b) => (a.stage_order ?? 0) - (b.stage_order ?? 0));
    const currIdx = standardStages.findIndex(s => s.id === currentStage.value.id);
    if (currIdx > 0) {
        return standardStages[currIdx - 1];
    }
    return null;
});

const nextStage = computed(() => {
    if (!currentStage.value || !details.value?.stages?.length) return null;
    // 1. Direct next_stage database linkage
    if (currentStage.value.next_stage) {
        const found = details.value.stages.find(s => s.id === currentStage.value.next_stage);
        if (found) return found;
    }
    // 2. Sequential standard stage with higher stage_order
    const standardStages = details.value.stages
        .filter(s => (s.stage_order ?? 0) < 100)
        .sort((a, b) => (a.stage_order ?? 0) - (b.stage_order ?? 0));
    const currIdx = standardStages.findIndex(s => s.id === currentStage.value.id);
    if (currIdx !== -1 && currIdx < standardStages.length - 1) {
        return standardStages[currIdx + 1];
    }
    return null;
});

const currentAssignees = computed(() => {
    return details.value?.assignees || [];
});

const stageProgressPercent = computed(() => {
    if (!details.value?.stages?.length || currentStageIndex.value === -1) return 0;
    return Math.round(((currentStageIndex.value + 1) / details.value.stages.length) * 100);
});

const getStageDefaultEmployee = (stage) => {
    if (!stage?.fk_default_employee_id || !details.value?.all_employees) return null;
    return details.value.all_employees.find(e => e.employee_id === stage.fk_default_employee_id);
};

const getStageDefaultAssigneeNames = (stage) => {
    if (!stage || !details.value?.all_employees) return '';
    let stageDefaults = stage.default_employee_ids || stage.default_employee_ids_arr || [];
    if (typeof stageDefaults === 'string') {
        try {
            stageDefaults = JSON.parse(stageDefaults);
        } catch (e) {
            stageDefaults = stageDefaults.split(',').map(s => Number(s.trim()));
        }
    }
    const stageDefIds = (Array.isArray(stageDefaults) ? stageDefaults : [stageDefaults])
        .map(Number)
        .filter(id => id > 0);

    if (stage.fk_default_employee_id) {
        const singleId = Number(stage.fk_default_employee_id);
        if (singleId > 0 && !stageDefIds.includes(singleId)) {
            stageDefIds.push(singleId);
        }
    }

    if (stageDefIds.length === 0) return '';

    const employees = details.value.all_employees;
    const names = [];
    for (const id of stageDefIds) {
        const emp = employees.find(e => Number(e.employee_id || e.id) === id);
        if (emp?.full_name || emp?.name) {
            names.push(emp.full_name || emp.name);
        }
    }
    return names.join(', ');
};

// ==========================================
// WORKSTATION ASSIGNEES & GUIDANCE MANAGEMENT
// ==========================================
const isSavingAssignees = ref(false);
const assigneesSearchQuery = ref('');

const filteredAllEmployees = computed(() => {
    const list = details.value?.all_employees || [];
    const q = assigneesSearchQuery.value.trim().toLowerCase();
    if (!q) return list;
    return list.filter(e =>
        (e.full_name && e.full_name.toLowerCase().includes(q)) ||
        (e.department_name && e.department_name.toLowerCase().includes(q))
    );
});

const employeesByDepartment = computed(() => {
    const list = details.value?.all_employees || [];
    const q = assigneesSearchQuery.value.trim().toLowerCase();

    const map = new Map();
    for (const emp of list) {
        const deptName = emp.department_name || 'General';
        if (!map.has(deptName)) {
            map.set(deptName, {
                name: deptName,
                department_id: emp.department_id,
                employees: []
            });
        }

        const matchesQuery = !q ||
            (emp.full_name && emp.full_name.toLowerCase().includes(q)) ||
            deptName.toLowerCase().includes(q);

        if (matchesQuery) {
            map.get(deptName).employees.push(emp);
        }
    }

    return Array.from(map.values())
        .filter(dept => dept.employees.length > 0)
        .sort((a, b) => a.name.localeCompare(b.name));
});

const isDeptFullySelected = (dept) => {
    if (!dept?.employees?.length) return false;
    return dept.employees.every(e => selectedAssigneeIds.value.includes(Number(e.employee_id || e.id)));
};

const isDeptPartiallySelected = (dept) => {
    if (!dept?.employees?.length) return false;
    const count = deptSelectedCount(dept);
    return count > 0 && count < dept.employees.length;
};

const deptSelectedCount = (dept) => {
    if (!dept?.employees?.length) return 0;
    return dept.employees.filter(e => selectedAssigneeIds.value.includes(Number(e.employee_id || e.id))).length;
};

const toggleDepartmentSelection = (dept) => {
    if (!dept?.employees?.length) return;
    const isFull = isDeptFullySelected(dept);
    const deptEmpIds = dept.employees.map(e => Number(e.employee_id || e.id));

    if (isFull) {
        selectedAssigneeIds.value = selectedAssigneeIds.value.filter(id => !deptEmpIds.includes(id));
    } else {
        const newSet = new Set([...selectedAssigneeIds.value, ...deptEmpIds]);
        selectedAssigneeIds.value = Array.from(newSet);
    }
};

const selectAllStaff = () => {
    const list = details.value?.all_employees || [];
    selectedAssigneeIds.value = Array.from(new Set(list.map(e => Number(e.employee_id || e.id))));
};

const clearAllStaff = () => {
    selectedAssigneeIds.value = [];
};

const isImgAttachment = (p) => /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(String(p || ''));
const isAudioAttachment = (p) => /\.(webm|wav|mp3|ogg|m4a|aac)$/i.test(String(p || '')) || String(p || '').includes('voice_note');
const isVideoAttachment = (p) => /\.(mp4|mov|mkv|avi)$/i.test(String(p || ''));

const orderAttachments = computed(() => {
    const hist = details.value?.history || [];
    const list = [];
    hist.forEach((h) => {
        (h.attachments || []).forEach((att) => {
            if (!att?.path) return;
            list.push({
                name: att.name || 'Attachment',
                path: att.path,
                transcript: h.transcript || (h.description && h.description !== '[Voice Note / Media Attachment]' ? h.description : ''),
                changed_by_name: h.changed_by_name || 'Team',
                changed_at: h.changed_at || '',
                stage_name: h.stage_name || '',
            });
        });
    });
    return list;
});

const toggleDepartmentAssignees = (dept) => {
    if (!dept || !Array.isArray(dept.employees)) return;
    const deptIds = dept.employees.map(e => Number(e.employee_id || e.id));
    const allSelected = deptIds.length > 0 && deptIds.every(id => selectedAssigneeIds.value.includes(id));
    if (allSelected) {
        selectedAssigneeIds.value = selectedAssigneeIds.value.filter(id => !deptIds.includes(id));
    } else {
        selectedAssigneeIds.value = Array.from(new Set([...selectedAssigneeIds.value, ...deptIds]));
    }
};

const isStageDefaultEmployee = (empId) => {
    const st = currentStage.value;
    if (!st) return false;
    const id = Number(empId);
    if (st.fk_default_employee_id && Number(st.fk_default_employee_id) === id) return true;
    if (Array.isArray(st.default_employee_ids) && st.default_employee_ids.map(Number).includes(id)) return true;
    if (Array.isArray(st.default_employee_ids_arr) && st.default_employee_ids_arr.map(Number).includes(id)) return true;
    return false;
};

const getEmployeeName = (empId) => {
    const emp = (details.value?.all_employees || []).find(e => Number(e.employee_id || e.id) === Number(empId));
    return emp?.full_name || emp?.name || `Staff #${empId}`;
};

const getEmployeeInitials = (empId) => {
    const name = getEmployeeName(empId);
    return getInitials(name);
};

const toggleStationAssignee = (empId) => {
    const id = Number(empId);
    const idx = selectedAssigneeIds.value.indexOf(id);
    if (idx === -1) {
        selectedAssigneeIds.value.push(id);
    } else {
        selectedAssigneeIds.value.splice(idx, 1);
    }
};

const removeStationAssignee = (empId) => {
    const id = Number(empId);
    const idx = selectedAssigneeIds.value.indexOf(id);
    if (idx !== -1) {
        selectedAssigneeIds.value.splice(idx, 1);
    }
};

const saveCurrentStationAssignees = async () => {
    if (!props.orderNumber) return;
    isSavingAssignees.value = true;
    try {
        await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/assignments`, {
            employee_ids: selectedAssigneeIds.value,
            notes: 'Workstation personnel updated directly from Assignees tab',
        });
        toast.success('Workstation personnel saved successfully.');
        await fetchOrderDetails();
        emit('updated');
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to update workstation personnel.');
    } finally {
        isSavingAssignees.value = false;
    }
};

// ==========================================
// DEDICATED STAGE TRANSITION & ASSIGNEES MODAL
// ==========================================
const isTransitionModalOpen = ref(false);
const targetTransitionStage = ref(null);
const transitionDirection = ref('advance'); // 'advance' | 'revert' | 'jump'
const transitionAssigneeIds = ref([]);
const transitionAssigneeSearch = ref('');
const transitionNotes = ref('');
const transitionMarkCompleted = ref(true);
const isSubmittingTransition = ref(false);

const openTransitionModal = (targetStage, direction = 'advance') => {
    if (!targetStage) return;

    if (direction === 'advance' && !canPerform('btn_advance_stage')) {
        toast.error('You do not have permission to advance order stages.');
        return;
    }
    if (direction === 'revert' && !canPerform('btn_revert_stage')) {
        toast.error('You do not have permission to revert order stages.');
        return;
    }
    if (direction === 'jump' && (!details.value?.can_jump_stage || !canPerform('btn_jump_stage'))) {
        toast.error('You do not have permission to jump stages.');
        return;
    }

    targetTransitionStage.value = targetStage;
    transitionDirection.value = direction;
    transitionNotes.value = '';
    transitionMarkCompleted.value = true;
    transitionAssigneeSearch.value = '';

    // Initialize assignees: keep all current assignees and auto-add target stage's default assignees
    const currentIds = (details.value?.assignees || []).map(a => Number(a.employee_id)).filter(id => id > 0);

    // Resolve target stage default assignees (one or more)
    let stageDefaults = targetStage.default_employee_ids || targetStage.default_employee_ids_arr || [];
    if (typeof stageDefaults === 'string') {
        try {
            stageDefaults = JSON.parse(stageDefaults);
        } catch (e) {
            stageDefaults = stageDefaults.split(',').map(s => Number(s.trim()));
        }
    }
    const stageDefIds = (Array.isArray(stageDefaults) ? stageDefaults : [stageDefaults])
        .map(Number)
        .filter(id => id > 0);

    if (targetStage.fk_default_employee_id) {
        const singleId = Number(targetStage.fk_default_employee_id);
        if (singleId > 0 && !stageDefIds.includes(singleId)) {
            stageDefIds.push(singleId);
        }
    }

    // Auto-add target stage defaults alongside current assignees (unique set)
    transitionAssigneeIds.value = Array.from(new Set([...currentIds, ...stageDefIds]));

    // Reset transition voice and attachments on open
    transitionAttachments.value = [];
    transitionVoiceRecorder.resetAudio();

    isTransitionModalOpen.value = true;
};

// Transition Modal Voice & Clipboard Attachments
const transitionVoiceRecorder = useVoiceRecorder();
const transitionAttachments = ref([]);
const transitionFileInputRef = ref(null);

const { handlePaste: handleTransitionPaste, formatFileSize: formatTransitionFileSize } = useClipboardPaste((pastedFiles) => {
    if (pastedFiles && pastedFiles.length > 0) {
        pastedFiles.forEach(f => transitionAttachments.value.push(f));
        toast.info(`Attached ${pastedFiles.length} file(s) from clipboard.`);
    }
});

watch(transitionVoiceRecorder.audioFile, (file) => {
    if (file) {
        const exists = transitionAttachments.value.some(f => f.name === file.name);
        if (!exists) {
            transitionAttachments.value.push(file);
        }
        if (!transitionNotes.value.trim() && transitionVoiceRecorder.fullTranscript.value.trim()) {
            transitionNotes.value = transitionVoiceRecorder.fullTranscript.value.trim();
        }
    }
});

const handleTransitionFilesChosen = (e) => {
    const files = Array.from(e.target.files || []);
    files.forEach(f => transitionAttachments.value.push(f));
    if (transitionFileInputRef.value) transitionFileInputRef.value.value = '';
};

const removeTransitionAttachment = (idx) => {
    const removed = transitionAttachments.value[idx];
    if (removed && transitionVoiceRecorder.audioFile.value && removed.name === transitionVoiceRecorder.audioFile.value.name) {
        transitionVoiceRecorder.resetAudio();
    }
    transitionAttachments.value.splice(idx, 1);
};

const toggleTransitionVoiceRecording = async () => {
    if (transitionVoiceRecorder.isRecording.value) {
        transitionVoiceRecorder.stopRecording();
    } else {
        await transitionVoiceRecorder.startRecording();
    }
};

const closeTransitionModal = () => {
    isTransitionModalOpen.value = false;
    targetTransitionStage.value = null;
    transitionNotes.value = '';
    transitionAttachments.value = [];
    transitionVoiceRecorder.resetAudio();
};

const handleSelectCustomStage = async (targetStageId) => {
    if (!targetStageId) return;
    const stage = details.value?.stages?.find(s => s.id === parseInt(targetStageId));
    if (!stage || stage.id === currentStage.value?.id) return;

    // Check whether selected stage is direct sequential advance or revert
    const isSequentialNext = (currentStage.value?.next_stage && currentStage.value.next_stage === stage.id) || (nextStage.value?.id === stage.id);
    const isSequentialPrev = (currentStage.value?.prev_stage && currentStage.value.prev_stage === stage.id) || (previousStage.value?.id === stage.id);

    let effectiveDir = 'jump';
    if (isSequentialNext) {
        effectiveDir = 'advance';
        if (!canPerform('btn_advance_stage')) {
            toast.error('You do not have permission to advance order stages.');
            return;
        }
    } else if (isSequentialPrev) {
        effectiveDir = 'revert';
        if (!canPerform('btn_revert_stage')) {
            toast.error('You do not have permission to revert order stages.');
            return;
        }
    } else {
        effectiveDir = 'jump';
        if (!details.value?.can_jump_stage || !canPerform('btn_jump_stage')) {
            toast.error('Stage progression restricted. You must advance sequentially or obtain supervisor jump permission.');
            return;
        }
    }

    const currOrder = currentStage.value?.stage_order || 0;
    const targetOrder = stage.stage_order || 0;
    const isForward = targetOrder > currOrder;

    const ok = await askConfirm({
        title: effectiveDir === 'jump' ? `Confirm Stage Jump: ${stage.name}?` : `Move Order to ${stage.name}?`,
        message: effectiveDir === 'jump'
            ? `Are you sure you want to jump Order #${props.orderNumber} from "${currentStage.value?.name}" directly to "${stage.name}"? Stage default personnel will be auto-assigned alongside existing staff.`
            : `Transition Order #${props.orderNumber} from "${currentStage.value?.name}" to "${stage.name}"?`,
        confirmText: `Yes, Move to ${stage.name}`,
        variant: isForward ? 'primary' : 'warning',
    });
    if (!ok) return;

    submitting.value = true;
    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/stage`, {
            target_stage_id: stage.id,
            notes: effectiveDir === 'jump' ? `Stage jumped directly to ${stage.name}` : `Stage moved to ${stage.name}`,
            mark_current_completed: true,
            direction: effectiveDir,
            module_key: 'activity_wall',
        });

        if (res.data.success) {
            toast.success(res.data.message || `Order successfully moved to ${stage.name}.`);
            await fetchOrderDetails();
            emit('updated');
        } else {
            toast.error(res.data.message || 'Failed to update stage.');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error updating stage.');
    } finally {
        submitting.value = false;
    }
};

const filteredTransitionEmployees = computed(() => {
    const list = details.value?.all_employees || [];
    if (!transitionAssigneeSearch.value.trim()) return list;
    const q = transitionAssigneeSearch.value.toLowerCase();
    return list.filter(e =>
        (e.full_name && e.full_name.toLowerCase().includes(q)) ||
        (e.department_name && e.department_name.toLowerCase().includes(q))
    );
});

const toggleTransitionAssignee = (empId) => {
    const idx = transitionAssigneeIds.value.indexOf(empId);
    if (idx > -1) {
        transitionAssigneeIds.value.splice(idx, 1);
    } else {
        transitionAssigneeIds.value.push(empId);
    }
};

const selectAllTransitionAssignees = () => {
    transitionAssigneeIds.value = (details.value?.all_employees || []).map(e => e.employee_id);
};

const clearTransitionAssignees = () => {
    transitionAssigneeIds.value = [];
};

// Pre-requisites & Readiness Audit checklist
const transitionPrerequisites = computed(() => {
    if (!targetTransitionStage.value || !details.value) return [];

    const currOrder = currentStage.value?.stage_order || 0;
    const targetOrder = targetTransitionStage.value.stage_order || 0;
    const isJump = transitionDirection.value === 'jump' || Math.abs(targetOrder - currOrder) > 1;
    const canJump = Boolean(details.value.can_jump_stage);

    const checks = [];

    // Check 1: Progression Rule
    if (isJump) {
        checks.push({
            id: 'jump_rule',
            title: 'Stage Progression Rule',
            status: canJump ? 'pass' : 'fail',
            message: canJump
                ? 'Authorized stage jumping permitted by supervisor privileges.'
                : 'Stage progression restricted. You must advance sequentially step-by-step.',
            is_blocking: !canJump
        });
    } else {
        checks.push({
            id: 'sequential_rule',
            title: 'Sequential Progression',
            status: 'pass',
            message: 'Consecutive step transition aligns with standard production workflow.',
            is_blocking: false
        });
    }

    // Check 2: Cost Validation status (MANDATORY for advancing to Planning Phase or beyond)
    const isCostingSaved = Boolean(details.value?.is_costing_saved || details.value?.is_bom_finalized);
    const targetStageId = targetTransitionStage.value.id || 0;
    const isAdvancingPastCosting = (targetOrder >= 2 || targetStageId >= 30 || (targetTransitionStage.value?.name || '').toLowerCase().includes('planning'));
    if (isAdvancingPastCosting) {
        checks.push({
            id: 'cost_validation',
            title: 'Commercial Cost Validation & BOM (Mandatory)',
            status: isCostingSaved ? 'pass' : 'fail',
            message: isCostingSaved
                ? 'Quotation, materials and dimensions validated & finalized in Cost Validation.'
                : 'MANDATORY: Commercial Costing & BOM must be validated and finalized before advancing to the Planning Phase.',
            is_blocking: !isCostingSaved && !isSuperAdmin.value
        });
    }

    // Check 3: Staff Assigned
    const hasAssignees = transitionAssigneeIds.value.length > 0;
    checks.push({
        id: 'assignee_check',
        title: 'Workstation Personnel',
        status: hasAssignees ? 'pass' : 'warning',
        message: hasAssignees
            ? `${transitionAssigneeIds.value.length} operator(s) selected for this ticket.`
            : 'No personnel allocated. Ticket will sit in the unassigned queue.',
        is_blocking: false
    });

    // Check 4: Sign-off Notes
    const hasNotes = Boolean(transitionNotes.value.trim());
    checks.push({
        id: 'notes_check',
        title: 'Handover & QC Remarks',
        status: hasNotes ? 'pass' : 'info',
        message: hasNotes
            ? 'Handover and sign-off instructions recorded.'
            : 'Optional: Add QC sign-off or handover remarks.',
        is_blocking: false
    });

    return checks;
});

const isTransitionBlocked = computed(() => {
    return transitionPrerequisites.value.some(c => c.is_blocking);
});

// Execute the transition & save assignments
const executeStageTransition = async () => {
    if (!targetTransitionStage.value) return;

    if (isTransitionBlocked.value) {
        const blocker = transitionPrerequisites.value.find(c => c.is_blocking);
        toast.error(blocker?.message || 'Cannot advance: Required prerequisites for this stage transition have not been met.');
        return;
    }

    if (transitionDirection.value === 'advance' && !canPerform('btn_advance_stage')) {
        toast.error('You do not have permission to advance order stages.');
        return;
    }
    if (transitionDirection.value === 'revert' && !canPerform('btn_revert_stage')) {
        toast.error('You do not have permission to revert order stages.');
        return;
    }
    if (transitionDirection.value === 'jump' && (!details.value?.can_jump_stage || !canPerform('btn_jump_stage'))) {
        toast.error('You do not have permission to jump stages.');
        return;
    }

    isSubmittingTransition.value = true;
    try {
        const isSameStage = targetTransitionStage.value.id === currentStage.value?.id;

        // 1. If changing stage, transition stage with notes and multimedia attachments (voice notes / pasted screenshots)
        if (!isSameStage) {
            const formData = new FormData();
            formData.append('target_stage_id', targetTransitionStage.value.id);
            formData.append('notes', transitionNotes.value || (transitionVoiceRecorder.fullTranscript.value ? transitionVoiceRecorder.fullTranscript.value : ''));
            formData.append('mark_current_completed', transitionMarkCompleted.value ? '1' : '0');
            formData.append('direction', transitionDirection.value || 'advance');
            formData.append('module_key', 'activity_wall');

            transitionAttachments.value.forEach((file) => {
                formData.append('attachments[]', file);
            });

            const stageRes = await axios.post(
                `/taskboard/orders/${encodeURIComponent(props.orderNumber)}/stage`,
                formData,
                { headers: { 'Content-Type': 'multipart/form-data' } }
            );

            if (!stageRes.data.success) {
                toast.error(stageRes.data.message || 'Failed to update stage.');
                return;
            }
        }

        // 2. Save Assignees
        await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/assignments`, {
            employee_ids: transitionAssigneeIds.value,
            notes: transitionNotes.value ? `Station updated: ${transitionNotes.value}` : null,
        });

        if (isSameStage) {
            toast.success(`Allocated staff updated for ${targetTransitionStage.value.name} (${transitionAssigneeIds.value.length} assigned).`);
        } else {
            toast.success(`Order advanced to ${targetTransitionStage.value.name} with ${transitionAssigneeIds.value.length} assigned.`);
        }

        closeTransitionModal();
        await fetchOrderDetails();
        emit('updated');
    } catch (err) {
        toast.error(err.response?.data?.message || 'Error updating stage and assignees.');
    } finally {
        isSubmittingTransition.value = false;
    }
};

// Handle Posting Note From Comments Composer Component
const handlePostNoteFromComposer = async ({ notes, files, replyTo, parentId, transcript, onSuccess }) => {
    submitting.value = true;
    const formData = new FormData();
    formData.append('notes', notes || '[Voice Note / Media Attachment]');
    if (transcript) {
        formData.append('transcript', transcript);
    }
    if (replyTo) {
        formData.append('reply_to', replyTo);
    }
    if (parentId) {
        formData.append('parent_id', parentId);
    }
    (files || []).forEach((f) => {
        formData.append('attachments[]', f);
    });

    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/note`, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (res.data.success) {
            toast.success(res.data.message || 'Comment and guidance posted successfully.');
            if (typeof onSuccess === 'function') onSuccess();
            replyingTo.value = null;
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to post note.');
    } finally {
        submitting.value = false;
    }
};

// ==========================================
// THREADED COMMENTS, REPLIES & ATTACHMENTS
// ==========================================
const replyingTo = ref(null);
const commentTextareaRef = ref(null);

const setReplyTo = (item) => {
    replyingTo.value = item;
    setTimeout(() => {
        if (commentTextareaRef.value) {
            commentTextareaRef.value.focus();
            commentTextareaRef.value.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }, 100);
};

const cancelReply = () => {
    replyingTo.value = null;
};

const removeChosenFile = (idx) => {
    attachmentFiles.value.splice(idx, 1);
};

const formatFileSize = (bytes) => {
    if (!bytes) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};

const isImageFile = (pathOrExt) => {
    if (!pathOrExt) return false;
    const lower = String(pathOrExt).toLowerCase();
    return lower.endsWith('.jpg') || lower.endsWith('.jpeg') || lower.endsWith('.png') || lower.endsWith('.webp') || lower.endsWith('.gif');
};

// ==========================================
// LOGISTICS
// ==========================================
const handleSaveLogistics = async (payload) => {
    if (payload) {
        logisticsForm.value = { ...logisticsForm.value, ...payload };
    }
    submitting.value = true;
    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/logistics`, logisticsForm.value);
        if (res.data.success) {
            toast.success(res.data.message || 'Logistics updated successfully.');
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to update logistics.');
    } finally {
        submitting.value = false;
    }
};

// ==========================================
// FINANCE
// ==========================================
const handleSaveFinance = async (payload) => {
    if (payload) {
        financeForm.value = { ...financeForm.value, ...payload };
    }
    submitting.value = true;
    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/finance`, financeForm.value);
        if (res.data.success) {
            toast.success(res.data.message || 'Finance details updated.');
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to update finance.');
    } finally {
        submitting.value = false;
    }
};

// ==========================================
// AUDIT NOTE & ATTACHMENTS
// ==========================================
const handleFilesChosen = (e) => {
    attachmentFiles.value = Array.from(e.target.files || []);
};

const handlePostNote = async () => {
    if (!newNote.value.trim() && attachmentFiles.value.length === 0) return;
    submitting.value = true;

    const formData = new FormData();
    formData.append('notes', newNote.value);
    if (replyingTo.value) {
        formData.append('parent_id', replyingTo.value.id);
        formData.append('reply_to', replyingTo.value.changed_by_name || 'Team');
    }
    for (let i = 0; i < attachmentFiles.value.length; i++) {
        formData.append('attachments[]', attachmentFiles.value[i]);
    }

    try {
        const res = await axios.post(`/taskboard/orders/${encodeURIComponent(props.orderNumber)}/note`, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (res.data.success) {
            toast.success(res.data.message || 'Comment posted successfully.');
            newNote.value = '';
            attachmentFiles.value = [];
            replyingTo.value = null;
            if (fileInputRef.value) fileInputRef.value.value = '';
            await fetchOrderDetails();
            emit('updated');
        }
    } catch (err) {
        toast.error(err.response?.data?.message || 'Failed to post note.');
    } finally {
        submitting.value = false;
    }
};



const copyOrderNumber = () => {
    navigator.clipboard.writeText(props.orderNumber);
    toast.success('Order number copied to clipboard.');
};

const getInitials = (name) => {
    if (!name) return 'U';
    return name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
};

const formatTimeAgo = (dateStr) => {
    if (!dateStr) return '';
    try {
        const d = new Date(dateStr);
        const now = new Date();
        const diffSec = Math.floor((now - d) / 1000);
        if (diffSec < 60) return 'Just now';
        if (diffSec < 3600) return `${Math.floor(diffSec / 60)}m ago`;
        if (diffSec < 86400) return `${Math.floor(diffSec / 3600)}h ago`;
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 overflow-y-auto bg-slate-900/60 backdrop-blur-xs font-sans"
        @click.self="emit('close')"
    >
        <div class="relative w-full max-w-[98vw] 2xl:max-w-[96vw] bg-white border border-slate-200 rounded-3xl shadow-2xl overflow-hidden flex flex-col h-[96vh] animate-in fade-in zoom-in-95 duration-200">
            <!-- Modal Header Banner (static height across all tabs) -->
            <div class="flex items-center justify-between gap-3 px-5 h-[64px] min-h-[64px] max-h-[64px] border-b border-slate-200 bg-white shrink-0 z-10 shadow-2xs flex-nowrap overflow-hidden">
                <div class="flex items-center gap-3 min-w-0 shrink">
                    <div
                        class="w-10 h-10 rounded-xl flex items-center justify-center text-lg shrink-0 shadow-xs border bg-indigo-50 text-indigo-700 border-indigo-200"
                    >
                        <i class="fa-solid fa-users-gear"></i>
                    </div>

                    <div class="min-w-0 flex flex-col justify-center">
                        <div class="flex items-center gap-1.5 flex-nowrap h-6 overflow-hidden">
                            <span
                                @click="copyOrderNumber"
                                class="font-mono text-base font-black text-slate-900 tracking-wide cursor-pointer hover:text-indigo-600 flex items-center gap-1.5 whitespace-nowrap shrink-0 leading-none"
                                title="Click to Copy Order #"
                            >
                                {{ orderNumber }}
                                <i class="fa-regular fa-copy text-xs text-slate-400"></i>
                            </span>

                            <span
                                v-if="details?.order?.is_revised || /-(?!0+$)\d+$/.test(String(orderNumber || '')) || /-R\d+$/i.test(String(orderNumber || ''))"
                                class="inline-flex items-center gap-1 h-6 px-2.5 rounded-full text-[10.5px] font-bold bg-amber-50 text-amber-800 border border-amber-200 shadow-2xs whitespace-nowrap shrink-0"
                                title="Revised Order"
                            >
                                <i class="fa-solid fa-code-branch text-[9px]"></i> Revised
                            </span>

                            <span
                                v-if="details?.order?.shipping_priority === 'Rush Order'"
                                class="inline-flex items-center gap-1 h-6 px-2.5 rounded-full text-[10.5px] font-bold bg-rose-50 text-rose-700 border border-rose-200 whitespace-nowrap shrink-0"
                            >
                                <i class="fa-solid fa-bolt text-[9px]"></i> Rush
                            </span>

                            <span
                                v-if="details?.order?.current_stage_name"
                                class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[10.5px] font-bold border shadow-2xs whitespace-nowrap shrink-0"
                                :style="{
                                    backgroundColor: (details.order.current_stage_color || '#4f46e5') + '15',
                                    color: details.order.current_stage_color || '#4f46e5',
                                    borderColor: (details.order.current_stage_color || '#4f46e5') + '30'
                                }"
                            >
                                <i :class="['fa-solid', details.order.current_stage_icon || 'fa-circle', 'text-[9px]']"></i>
                                {{ details.order.current_stage_name }}
                            </span>

                            <span class="inline-flex items-center gap-1 h-6 px-2.5 rounded-full text-[10.5px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap shrink-0">
                                <i class="fa-solid fa-check text-[9px]"></i> Synced
                            </span>
                        </div>

                        <div class="text-xs text-slate-500 truncate h-4 leading-4 mt-0.5">
                            <span class="font-semibold text-slate-700">{{ details?.order?.customer_name || 'Loading details...' }}</span>
                            <span v-if="details?.order?.due_date" class="ml-2 text-slate-400 font-mono">
                                • Due: {{ details.order.due_date }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Right Header Actions & Live Cost Display (static single-row height) -->
                <div class="flex items-center gap-1.5 flex-nowrap shrink-0 h-8">
                    <!-- Cost Validation Header Breakdown (Adjusted at the Header) -->
                    <template v-if="activeTab === 'materials'">
                        <!-- Dynamic Database Billing Capsules (hidden when zero) -->
                        <div class="hidden xl:flex items-center gap-1.5 flex-nowrap shrink-0">
                            <KpiCapsule
                                label="Shipping"
                                :value="`$${dbShippingCost.toFixed(2)}`"
                                :numeric-value="dbShippingCost"
                                icon="fa-solid fa-truck"
                                variant="sky"
                                size="xs"
                                title="Order Shipping amount from database"
                            />
                            <KpiCapsule
                                label="Discount"
                                :value="`-$${dbDiscountAmount.toFixed(2)}`"
                                :numeric-value="dbDiscountAmount"
                                icon="fa-solid fa-tag"
                                variant="rose"
                                size="xs"
                                title="Order Discount amount from database"
                            />
                            <KpiCapsule
                                label="Tax"
                                :value="`$${dbTaxAmount.toFixed(2)}`"
                                :numeric-value="dbTaxAmount"
                                icon="fa-solid fa-percent"
                                variant="indigo"
                                size="xs"
                                title="Order Tax amount from database"
                            />
                            <KpiCapsule
                                label="Invoiced"
                                :value="`$${dbOrderTotal.toFixed(2)}`"
                                :numeric-value="dbOrderTotal"
                                icon="fa-solid fa-file-invoice-dollar"
                                variant="brand"
                                size="xs"
                                title="Order Grand Total / Invoiced from database"
                            />
                        </div>

                        <!-- Recalculate All Button hidden per design -->

                        <KpiCapsule
                            label="Items Total"
                            :value="`$${computedBomItemsTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`"
                            :numeric-value="computedBomItemsTotal"
                            variant="slate"
                            size="sm"
                        />
                        <KpiCapsule
                            label="Overheads"
                            :value="`$${computedBomCostsTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`"
                            :numeric-value="computedBomCostsTotal"
                            variant="indigo"
                            size="sm"
                        />
                        <KpiCapsule
                            label="Grand Total BOM"
                            :value="`$${grandTotalBOM.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`"
                            :numeric-value="grandTotalBOM"
                            variant="amber"
                            size="sm"
                        />
                    </template>

                    <!-- Standard Order Total Capsule for Other Tabs (hidden when zero) -->
                    <template v-else>
                        <KpiCapsule
                            label="Order Total"
                            :value="`$${Number(details?.order?.materialized_amount || details?.order?.total_amount || grandTotalBOM || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`"
                            :numeric-value="Number(details?.order?.materialized_amount || details?.order?.total_amount || grandTotalBOM || 0)"
                            variant="brand"
                            size="sm"
                        />
                    </template>

                    <button
                        @click="emit('close')"
                        class="w-8 h-8 flex items-center justify-center text-slate-400 hover:text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition shrink-0 cursor-pointer"
                        title="Close Workstation"
                    >
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>
            </div>

            <!-- Tab Buttons Bar: static height across all tabs -->
            <div class="flex items-center justify-center px-4 border-b border-slate-200 bg-slate-50 overflow-x-auto gap-1.5 h-12 min-h-[48px] max-h-[48px] shrink-0 flex-nowrap custom-scroll">
                <button
                    v-for="t in availableTabs"
                    :key="t.id"
                    type="button"
                    @click="activeTab = t.id"
                    :class="[
                        'h-8 px-3.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition whitespace-nowrap shadow-2xs cursor-pointer shrink-0 border',
                        activeTab === t.id
                            ? (t.id === 'materials' ? 'bg-amber-600 border-amber-600 text-white' : 'bg-indigo-600 border-indigo-600 text-white')
                            : 'text-slate-600 hover:text-slate-900 bg-white border-slate-200 hover:bg-slate-100'
                    ]"
                >
                    <i :class="['fa-solid', t.icon]"></i>
                    <span>{{ t.label }}</span>
                    <span v-if="t.count !== undefined" class="opacity-90 font-mono text-[10.5px]">({{ t.count }})</span>
                </button>
            </div>

            <!-- Modal Content Body -->
            <div class="flex-1 overflow-y-auto p-3 sm:p-4 space-y-2 custom-scroll bg-slate-50/50">
                <div v-if="loading" class="py-24 text-center text-slate-500 text-sm">
                    <i class="fa-solid fa-spinner fa-spin text-3xl mb-3 text-indigo-600 block"></i>
                    Loading unified order workstation package...
                </div>

                <template v-else-if="details">
                    <!-- ======================================================== -->
                    <!-- TAB 1: WORKFLOW & HANDOVER (Two-Column Redesign)         -->
                    <!-- ======================================================== -->
                    <div v-if="activeTab === 'workflow'" class="space-y-3">
                        <!-- Two-Column Body: Left Staff Sidebar | Right Notes + Allocation + Feed -->
                        <div class="flex flex-col lg:flex-row gap-3 items-start">
                            <!-- LEFT SIDEBAR: Assing / Unassign -->
                            <div v-if="canAccessComponent('comp_user_assignments')" class="w-full lg:w-72 shrink-0">
                                <OrderUserAssignments
                                    mode="sidebar"
                                    :order-number="props.orderNumber"
                                    :current-stage="currentStage"
                                    :all-employees="details.all_employees || []"
                                    :selected-assignee-ids="selectedAssigneeIds"
                                    :can-assign="canPerform('btn_assign_employee')"
                                    :is-saving-assignees="isSavingAssignees"
                                    @toggle-assignee="toggleStationAssignee"
                                    @toggle-department="toggleDepartmentAssignees"
                                    @save-assignees="saveCurrentStationAssignees"
                                    @remove-assignee="removeStationAssignee"
                                    @select-all-staff="selectAllStaff"
                                    @clear-all-staff="clearAllStaff"
                                />
                            </div>

                            <!-- RIGHT MAIN COLUMN -->
                            <div class="flex-1 w-full min-w-0 space-y-3">
                                <!-- 1. Design Instructions, Comments & Voice Guidance (with inline stage controls) -->
                                <OrderCommentsComposer
                                    v-if="canAccessComponent('comp_comments')"
                                    :order-number="props.orderNumber"
                                    :replying-to="replyingTo"
                                    :submitting="submitting"
                                    :total-entries="details.history?.length || 0"
                                    @post-note="handlePostNoteFromComposer"
                                    @cancel-reply="cancelReply"
                                >
                                    <template #header-controls>
                                        <!-- Revert (Compact pill when available) -->
                                        <button
                                            v-if="previousStage && canPerform('btn_revert_stage')"
                                            type="button"
                                            @click="openTransitionModal(previousStage, 'revert')"
                                            :disabled="submitting || isSubmittingTransition"
                                            class="h-7 px-2 rounded-lg bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-700 border border-slate-200 hover:border-rose-300 text-[11px] font-bold transition flex items-center gap-1 cursor-pointer whitespace-nowrap"
                                            :title="'Revert back to ' + previousStage.name"
                                        >
                                            <i class="fa-solid fa-arrow-left text-[10px] text-rose-500"></i>
                                            <span>{{ previousStage.name }}</span>
                                        </button>

                                        <!-- Current Active Station Pill -->
                                        <div
                                            class="inline-flex items-center gap-1.5 h-7 px-2.5 rounded-lg border font-bold text-[11px] shadow-2xs bg-white whitespace-nowrap"
                                            :style="{
                                                backgroundColor: (currentStage?.color || '#4f46e5') + '12',
                                                color: currentStage?.color || '#4f46e5',
                                                borderColor: (currentStage?.color || '#4f46e5') + '35'
                                            }"
                                        >
                                            <span class="w-2 h-2 rounded-full animate-pulse" :style="{ backgroundColor: currentStage?.color || '#4f46e5' }"></span>
                                            <span class="text-slate-900 font-black">{{ currentStage?.name || details.order?.current_stage_name }}</span>
                                            <span class="text-[10px] font-mono px-1 rounded bg-white/80 border border-slate-200 text-slate-500 font-bold">#{{ (currentStageIndex + 1) }}</span>
                                        </div>

                                        <!-- Jump Stage Dropdown -->
                                        <select
                                            v-if="!details.can_jump_stage || !canPerform('btn_jump_stage')"
                                            disabled
                                            class="h-7 text-[11px] pl-2 pr-5 bg-slate-100 border border-slate-200 rounded-lg font-bold text-slate-500 cursor-not-allowed max-w-[145px] truncate"
                                            title="Stage jumping restricted"
                                        >
                                            <option :value="currentStage?.id" selected>{{ currentStage?.name }}</option>
                                        </select>
                                        <select
                                            v-else
                                            @change="handleSelectCustomStage($event.target.value); $event.target.value = ''"
                                            class="h-7 text-[11px] pl-2 pr-5 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-lg font-semibold cursor-pointer focus:ring-2 focus:ring-indigo-500 transition max-w-[145px] truncate"
                                            title="Jump directly to any production stage"
                                        >
                                            <option value="" disabled selected>Jump stage...</option>
                                            <option
                                                v-for="s in details.stages"
                                                :key="s.id"
                                                :value="s.id"
                                                :disabled="s.id === currentStage?.id"
                                            >
                                                {{ s.stage_order }}. {{ s.name }} {{ s.is_current ? '— [Current]' : '' }}
                                            </option>
                                        </select>

                                        <!-- Staff Assigned Pill -->
                                        <div
                                            class="inline-flex items-center gap-1 h-7 px-2.5 rounded-lg border text-[11px] font-bold whitespace-nowrap"
                                            :class="selectedAssigneeIds.length > 0 ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-amber-50 text-amber-800 border-amber-200'"
                                        >
                                            <i class="fa-solid fa-users text-[10px]" :class="selectedAssigneeIds.length > 0 ? 'text-indigo-600' : 'text-amber-600'"></i>
                                            <span>{{ selectedAssigneeIds.length }} Staff Assigned</span>
                                        </div>

                                        <!-- Advance Next Stage Button -->
                                        <button
                                            v-if="nextStage && canPerform('btn_advance_stage')"
                                            type="button"
                                            @click="openTransitionModal(nextStage, 'advance')"
                                            :disabled="submitting || isSubmittingTransition"
                                            class="h-7 px-3 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[11px] transition flex items-center gap-1.5 shadow-xs cursor-pointer whitespace-nowrap"
                                            :title="'Advance to ' + nextStage.name"
                                        >
                                            <span>
                                                Advance: <strong>{{ nextStage.name }}</strong>
                                                <span v-if="getStageDefaultAssigneeNames(nextStage)" class="opacity-90 font-normal ml-0.5">({{ getStageDefaultAssigneeNames(nextStage) }})</span>
                                            </span>
                                            <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                        </button>
                                        <div
                                            v-else-if="!nextStage"
                                            class="h-7 px-2.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold flex items-center gap-1 whitespace-nowrap"
                                        >
                                            <i class="fa-solid fa-circle-check text-[10px]"></i>
                                            <span>Completed</span>
                                        </div>
                                    </template>
                                </OrderCommentsComposer>
                                <div v-else-if="!canAccessComponent('comp_comments')" class="bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-xs text-slate-500 flex items-center gap-2">
                                    <i class="fa-solid fa-lock text-slate-400"></i>
                                    <span>Design Instructions &amp; Comments Composer is hidden / restricted for your account.</span>
                                </div>

                                <!-- 2. Workstation Personnel Allocation Card -->
                                <OrderUserAssignments
                                    v-if="canAccessComponent('comp_user_assignments')"
                                    mode="allocation"
                                    :order-number="props.orderNumber"
                                    :current-stage="currentStage"
                                    :all-employees="details.all_employees || []"
                                    :selected-assignee-ids="selectedAssigneeIds"
                                    :can-assign="canPerform('btn_assign_employee')"
                                    :is-saving-assignees="isSavingAssignees"
                                    @toggle-assignee="toggleStationAssignee"
                                    @toggle-department="toggleDepartmentAssignees"
                                    @save-assignees="saveCurrentStationAssignees"
                                    @remove-assignee="removeStationAssignee"
                                    @select-all-staff="selectAllStaff"
                                    @clear-all-staff="clearAllStaff"
                                />
                                <div v-else class="bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-xs text-slate-500 flex items-center gap-2">
                                    <i class="fa-solid fa-lock text-slate-400"></i>
                                    <span>Workstation Personnel Allocation is restricted for your account.</span>
                                </div>

                                <!-- 3. Guidance & Handover Activity Feed -->
                                <OrderHistoryFeed
                                    v-if="canAccessComponent('comp_history')"
                                    :history="details.history || []"
                                    @reply-to="setReplyTo"
                                    @open-image="openLightboxByPath"
                                />

                                <!-- 4. Audit Log Table (no Milestone Verification grid) -->
                                <OrderAuditInfo
                                    v-if="canAccessComponent('comp_audit_info')"
                                    :stages="details.stages || []"
                                    :completed-stage-ids="details.completed_stage_ids || []"
                                    :history="details.history || []"
                                    :order-number="props.orderNumber"
                                />
                            </div>
                        </div>
                    </div>

                        <!-- ======================================================== -->
                        <!-- STAGE TRANSITION & ASSIGNEES CONFIRMATION POPUP MODAL     -->
                        <!-- ======================================================== -->
                        <div
                            v-if="isTransitionModalOpen"
                            class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-5 overflow-y-auto bg-slate-950/75 backdrop-blur-xs font-sans animate-in fade-in duration-150"
                            @click.self="closeTransitionModal"
                        >
                            <div class="relative w-full max-w-4xl bg-white border border-slate-200 rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[92vh] animate-in zoom-in-95 duration-150">
                                <!-- Modal Header -->
                                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-white shrink-0">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="w-10 h-10 rounded-2xl flex items-center justify-center text-base shrink-0 border"
                                            :class="[
                                                transitionDirection === 'revert' ? 'bg-rose-50 text-rose-600 border-rose-200' :
                                                targetTransitionStage?.id === currentStage?.id ? 'bg-indigo-50 text-indigo-600 border-indigo-200' :
                                                'bg-indigo-50 text-indigo-600 border-indigo-200'
                                            ]"
                                        >
                                            <i v-if="transitionDirection === 'revert'" class="fa-solid fa-arrow-left"></i>
                                            <i v-else-if="targetTransitionStage?.id === currentStage?.id" class="fa-solid fa-users-gear"></i>
                                            <i v-else class="fa-solid fa-arrow-right"></i>
                                        </div>
                                        <div>
                                            <h3 class="text-base font-black text-slate-900">
                                                {{
                                                    targetTransitionStage?.id === currentStage?.id
                                                        ? 'Allocate Workstation Personnel'
                                                        : (transitionDirection === 'revert' ? 'Confirm Station Rollback' : 'Confirm Station Progression & Handover')
                                                }}
                                            </h3>
                                            <p class="text-xs text-slate-500">
                                                Order <strong class="font-mono text-slate-800">#{{ orderNumber }}</strong> &bull;
                                                Target: <strong class="text-slate-800">{{ targetTransitionStage?.name }}</strong>
                                            </p>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="closeTransitionModal"
                                        class="p-2 text-slate-400 hover:text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition"
                                    >
                                        <i class="fa-solid fa-xmark text-base"></i>
                                    </button>
                                </div>

                                <!-- Modal Body: 2-Column Split (Assignees Sidebar & Transition Details) -->
                                <div class="flex flex-col md:flex-row flex-1 min-h-0 overflow-hidden">
                                    <!-- LEFT SIDEBAR: Assignees & Employees Directory -->
                                    <div class="w-full md:w-80 border-b md:border-b-0 md:border-r border-slate-200 bg-slate-50/70 flex flex-col shrink-0">
                                        <!-- Sidebar Header -->
                                        <div class="p-4 border-b border-slate-200 space-y-2.5 bg-white">
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                                                    <i class="fa-solid fa-users text-indigo-600"></i>
                                                    Station Staff
                                                </span>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    {{ transitionAssigneeIds.length }} Selected
                                                </span>
                                            </div>

                                            <!-- Search input -->
                                            <div class="relative">
                                                <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-xs text-slate-400"></i>
                                                <input
                                                    v-model="transitionAssigneeSearch"
                                                    type="text"
                                                    placeholder="Search employee..."
                                                    class="w-full text-xs pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-1 focus:ring-indigo-500"
                                                />
                                            </div>

                                            <div class="flex items-center justify-between text-[11px] pt-1">
                                                <button
                                                    type="button"
                                                    @click="selectAllTransitionAssignees"
                                                    class="text-indigo-600 hover:text-indigo-800 font-bold"
                                                >
                                                    Select All
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="clearTransitionAssignees"
                                                    class="text-slate-400 hover:text-rose-600 font-medium"
                                                >
                                                    Clear All
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Employees Scrollable List -->
                                        <div class="flex-1 overflow-y-auto p-3 space-y-1.5 custom-scroll">
                                            <div
                                                v-for="emp in filteredTransitionEmployees"
                                                :key="emp.employee_id"
                                                @click="toggleTransitionAssignee(emp.employee_id)"
                                                :class="[
                                                    'p-2.5 rounded-xl border flex items-center gap-2.5 cursor-pointer transition select-none shadow-2xs',
                                                    transitionAssigneeIds.includes(emp.employee_id)
                                                        ? 'bg-indigo-50 border-indigo-300 ring-1 ring-indigo-500/40'
                                                        : 'bg-white border-slate-200 hover:bg-slate-100/70'
                                                ]"
                                            >
                                                <div
                                                    v-if="emp.profile_image"
                                                    class="w-7 h-7 rounded-full overflow-hidden bg-slate-200 shrink-0"
                                                >
                                                    <img :src="emp.profile_image" class="w-full h-full object-cover" />
                                                </div>
                                                <div
                                                    v-else
                                                    class="w-7 h-7 rounded-full bg-slate-100 text-slate-600 font-bold text-[10px] flex items-center justify-center shrink-0 border border-slate-200"
                                                >
                                                    {{ getInitials(emp.full_name) }}
                                                </div>

                                                <div class="min-w-0 flex-1">
                                                    <div class="text-xs font-bold text-slate-800 truncate">{{ emp.full_name }}</div>
                                                    <div class="text-[10px] text-slate-400 truncate flex items-center gap-1">
                                                        <span>{{ emp.department_name }}</span>
                                                        <span
                                                            v-if="emp.employee_id === targetTransitionStage?.fk_default_employee_id"
                                                            class="text-[9px] px-1 py-0.2 rounded bg-amber-100 text-amber-800 font-bold"
                                                        >
                                                            Default
                                                        </span>
                                                    </div>
                                                </div>

                                                <div
                                                    class="w-4 h-4 rounded-md border flex items-center justify-center text-[10px]"
                                                    :class="transitionAssigneeIds.includes(emp.employee_id) ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-slate-300'"
                                                >
                                                    <i v-if="transitionAssigneeIds.includes(emp.employee_id)" class="fa-solid fa-check text-[9px]"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- RIGHT MAIN PANEL: Transition Details & Pre-requisite Checks -->
                                    <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-5 custom-scroll bg-white">
                                        <!-- Visual Transition Hop -->
                                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                                            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Station Progression</div>
                                            <div class="flex items-center gap-3">
                                                <!-- Source -->
                                                <div class="flex-1 p-3 rounded-xl bg-white border border-slate-200 shadow-2xs">
                                                    <span class="text-[10px] uppercase font-bold text-slate-400 block">From Station</span>
                                                    <span class="text-xs font-black text-slate-800 truncate block mt-0.5">
                                                        {{ currentStage?.name || details.order?.current_stage_name }}
                                                    </span>
                                                </div>

                                                <i class="fa-solid fa-arrow-right text-indigo-500 text-sm shrink-0"></i>

                                                <!-- Target -->
                                                <div
                                                    class="flex-1 p-3 rounded-xl border shadow-2xs"
                                                    :style="{
                                                        backgroundColor: (targetTransitionStage?.color || '#4f46e5') + '10',
                                                        borderColor: (targetTransitionStage?.color || '#4f46e5') + '40'
                                                    }"
                                                >
                                                    <span class="text-[10px] uppercase font-bold text-indigo-600 block">To Station</span>
                                                    <span class="text-xs font-black text-slate-900 truncate block mt-0.5">
                                                        {{ targetTransitionStage?.name }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Pre-requisites & Readiness Audit Checklist -->
                                        <div class="space-y-2.5">
                                            <h5 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                                                <i class="fa-solid fa-list-check text-indigo-600"></i>
                                                Pre-requisites &amp; Readiness Audit
                                            </h5>

                                            <div class="space-y-2">
                                                <div
                                                    v-for="chk in transitionPrerequisites"
                                                    :key="chk.id"
                                                    class="p-3 rounded-xl border flex items-start gap-3 transition"
                                                    :class="[
                                                        chk.status === 'pass' ? 'bg-emerald-50/60 border-emerald-200 text-emerald-900' :
                                                        chk.status === 'fail' ? 'bg-rose-50 border-rose-300 text-rose-900' :
                                                        chk.status === 'warning' ? 'bg-amber-50/60 border-amber-200 text-amber-900' :
                                                        'bg-slate-50 border-slate-200 text-slate-800'
                                                    ]"
                                                >
                                                    <div class="mt-0.5 shrink-0 text-sm">
                                                        <i v-if="chk.status === 'pass'" class="fa-solid fa-circle-check text-emerald-600"></i>
                                                        <i v-else-if="chk.status === 'fail'" class="fa-solid fa-circle-xmark text-rose-600"></i>
                                                        <i v-else-if="chk.status === 'warning'" class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                                                        <i v-else class="fa-solid fa-circle-info text-slate-500"></i>
                                                    </div>

                                                    <div class="min-w-0 flex-1">
                                                        <div class="flex items-center justify-between">
                                                            <span class="text-xs font-bold">{{ chk.title }}</span>
                                                            <span
                                                                v-if="chk.is_blocking"
                                                                class="px-2 py-0.2 rounded-full text-[9px] font-black uppercase bg-rose-600 text-white tracking-wider"
                                                            >
                                                                Required / Blocking
                                                            </span>
                                                        </div>
                                                        <p class="text-[11px] opacity-90 mt-0.5 leading-relaxed">{{ chk.message }}</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Blocking Notice if blocked -->
                                        <div
                                            v-if="isTransitionBlocked"
                                            class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 flex items-start gap-2.5 shadow-2xs"
                                        >
                                            <i class="fa-solid fa-circle-exclamation text-rose-600 text-base mt-0.5 shrink-0"></i>
                                            <div>
                                                <div class="font-bold text-rose-900">Stage Transition Blocked</div>
                                                <p class="text-[11px] text-rose-700 mt-0.5 leading-relaxed">
                                                    {{ transitionPrerequisites.find(c => c.is_blocking)?.message || 'Required prerequisites have not been satisfied.' }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Handover Remarks & Sign-off Notes with Voice & Paste -->
                                        <div class="space-y-2" @paste="handleTransitionPaste">
                                            <div class="flex items-center justify-between flex-wrap gap-2">
                                                <label class="block text-xs font-bold text-slate-700 flex items-center gap-1.5">
                                                    <i class="fa-solid fa-comment-dots text-indigo-600"></i>
                                                    Handover Remarks &amp; QC Sign-off Notes:
                                                </label>
                                                <div class="flex items-center gap-2">
                                                    <!-- Voice Record Button -->
                                                    <button
                                                        type="button"
                                                        @click="toggleTransitionVoiceRecording"
                                                        :class="[
                                                            'px-2.5 py-1 rounded-lg text-[11px] font-bold flex items-center gap-1.5 transition cursor-pointer',
                                                            transitionVoiceRecorder.isRecording.value
                                                                ? 'bg-rose-600 text-white animate-pulse'
                                                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                                        ]"
                                                        :title="transitionVoiceRecorder.isRecording.value ? 'Click to stop recording' : 'Record voice note'"
                                                    >
                                                        <i class="fa-solid fa-microphone" :class="{ 'animate-bounce': transitionVoiceRecorder.isRecording.value }"></i>
                                                        <span v-if="transitionVoiceRecorder.isRecording.value">
                                                            Recording ({{ transitionVoiceRecorder.formattedTime.value }})
                                                        </span>
                                                        <span v-else>Record Voice</span>
                                                    </button>

                                                    <!-- Attach File Button -->
                                                    <button
                                                        type="button"
                                                        @click="transitionFileInputRef?.click()"
                                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition flex items-center gap-1 cursor-pointer"
                                                        title="Attach files or screenshots"
                                                    >
                                                        <i class="fa-solid fa-paperclip"></i>
                                                        <span>Attach</span>
                                                    </button>
                                                    <input
                                                        ref="transitionFileInputRef"
                                                        type="file"
                                                        multiple
                                                        class="hidden"
                                                        @change="handleTransitionFilesChosen"
                                                    />

                                                    <span class="text-[10px] text-slate-400 hidden sm:inline" title="You can also paste (Ctrl+V) screenshots directly">
                                                        <i class="fa-regular fa-paste mr-0.5"></i> Ctrl+V
                                                    </span>
                                                </div>
                                            </div>

                                            <textarea
                                                v-model="transitionNotes"
                                                rows="3"
                                                placeholder="Enter QC checks completed, specific machine instructions, or station handover remarks (or use voice / paste screenshots)..."
                                                class="w-full text-xs p-3 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition shadow-2xs"
                                            ></textarea>

                                            <!-- Live Speech-to-Text Transcript Banner -->
                                            <div
                                                v-if="transitionVoiceRecorder.isRecording.value || transitionVoiceRecorder.fullTranscript.value"
                                                class="p-2.5 bg-indigo-50/70 border border-indigo-200 rounded-xl space-y-1 animate-in fade-in"
                                            >
                                                <div class="flex items-center justify-between text-[11px] font-bold text-indigo-900">
                                                    <span class="flex items-center gap-1.5">
                                                        <i class="fa-solid fa-wave-square text-indigo-600" :class="{ 'animate-pulse': transitionVoiceRecorder.isRecording.value }"></i>
                                                        <span>Live Real-Time Audio Transcript</span>
                                                    </span>
                                                    <span v-if="transitionVoiceRecorder.isRecording.value" class="text-[10px] px-1.5 py-0.2 bg-rose-500 text-white rounded font-mono">
                                                        LIVE
                                                    </span>
                                                </div>
                                                <p class="text-xs text-indigo-950 font-sans italic bg-white/60 p-2 rounded-lg border border-indigo-100">
                                                    "{{ transitionVoiceRecorder.fullTranscript.value || 'Listening to speech...' }}"
                                                </p>
                                            </div>

                                            <!-- Audio Player Preview if recorded -->
                                            <div v-if="transitionVoiceRecorder.audioUrl.value" class="p-2 bg-slate-50 border border-slate-200 rounded-xl flex items-center gap-2">
                                                <i class="fa-solid fa-volume-high text-indigo-600 text-xs shrink-0"></i>
                                                <audio :src="transitionVoiceRecorder.audioUrl.value" controls class="w-full h-8 flex-1" />
                                                <button
                                                    type="button"
                                                    @click="transitionVoiceRecorder.resetAudio()"
                                                    class="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg hover:bg-slate-200 transition text-xs shrink-0 cursor-pointer"
                                                    title="Discard Voice Recording"
                                                >
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            </div>

                                            <!-- Transition Attachments Preview Chips -->
                                            <div v-if="transitionAttachments.length > 0" class="flex flex-wrap gap-2 pt-1">
                                                <div
                                                    v-for="(file, idx) in transitionAttachments"
                                                    :key="idx"
                                                    class="inline-flex items-center gap-2 px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 shadow-2xs group hover:border-slate-300 transition"
                                                >
                                                    <i v-if="file.type?.startsWith('audio/')" class="fa-solid fa-microphone text-rose-500 text-xs"></i>
                                                    <i v-else-if="file.type?.startsWith('image/')" class="fa-solid fa-image text-emerald-600 text-xs"></i>
                                                    <i v-else class="fa-solid fa-paperclip text-slate-400 text-xs"></i>
                                                    <span class="max-w-[140px] truncate font-medium text-[11px]">{{ file.name }}</span>
                                                    <span class="text-[10px] text-slate-400 font-mono">({{ formatTransitionFileSize(file.size) }})</span>
                                                    <button
                                                        type="button"
                                                        @click="removeTransitionAttachment(idx)"
                                                        class="text-slate-400 hover:text-rose-600 transition ml-0.5 cursor-pointer"
                                                        title="Remove Attachment"
                                                    >
                                                        <i class="fa-solid fa-xmark text-xs"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Option: Mark current stage completed -->
                                        <div v-if="targetTransitionStage?.id !== currentStage?.id" class="pt-1">
                                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    v-model="transitionMarkCompleted"
                                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                />
                                                <span>Mark current station ({{ currentStage?.name }}) as completed in audit history</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- Modal Footer -->
                                <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between shrink-0">
                                    <button
                                        type="button"
                                        @click="closeTransitionModal"
                                        class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:text-slate-900 font-bold text-xs bg-white hover:bg-slate-100 transition shadow-2xs"
                                    >
                                        Cancel
                                    </button>

                                    <button
                                        type="button"
                                        @click="executeStageTransition"
                                        :disabled="isSubmittingTransition"
                                        :class="isTransitionBlocked ? 'bg-rose-600 hover:bg-rose-700 ring-2 ring-rose-500/20' : 'bg-indigo-600 hover:bg-indigo-700'"
                                        class="px-6 py-2 rounded-xl disabled:opacity-50 text-white font-bold text-xs transition shadow-xs flex items-center gap-2 active:scale-95 cursor-pointer"
                                    >
                                        <i v-if="isSubmittingTransition" class="fa-solid fa-spinner fa-spin"></i>
                                        <i v-else-if="targetTransitionStage?.id === currentStage?.id" class="fa-solid fa-save"></i>
                                        <i v-else-if="transitionDirection === 'revert'" class="fa-solid fa-arrow-left"></i>
                                        <i v-else class="fa-solid fa-check"></i>
                                        <span>
                                            {{
                                                isSubmittingTransition
                                                    ? 'Processing...'
                                                    : (targetTransitionStage?.id === currentStage?.id
                                                        ? 'Save Station Staff'
                                                        : ('Confirm & Move to ' + targetTransitionStage?.name))
                                            }}
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>





                    <!-- ======================================================== -->
                    <!-- TAB: COST VALIDATION (BOM & Raw Material Pricing)        -->
                    <!-- ======================================================== -->
                    <div v-if="activeTab === 'materials'" class="space-y-4">
                        <!-- 2-COLUMN LAYOUT: SELECTED ITEM WORKSPACE (LEFT) & ITEMS SELECTOR SIDEBAR (RIGHT) -->
                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                            <!-- LEFT / MAIN WORKSPACE: SELECTED ITEM VALIDATION DETAILS -->
                            <div class="lg:col-span-8 xl:col-span-9 space-y-4 order-2 lg:order-1">
                                <div v-if="!bomItems || bomItems.length === 0" class="bg-white border border-slate-200 rounded-2xl p-8 text-center text-slate-400 italic">
                                    <i class="fa-solid fa-box-open text-3xl mb-2 block text-slate-300"></i>
                                    No order items available for cost validation.
                                </div>

                                <template v-for="(item, idx) in bomItems" :key="item.id || idx">
                                    <div
                                        v-show="(activeAccordionIndex !== null ? activeAccordionIndex : 0) === idx"
                                        class="border border-slate-200 rounded-2xl overflow-hidden bg-white shadow-2xs space-y-0"
                                    >
                                        <!-- Item Header Strip -->
                                        <div
                                            class="p-3.5 flex flex-wrap items-center justify-between gap-3 border-l-4"
                                            :class="item.saved_costing ? 'bg-emerald-50/90 border-l-emerald-600 text-emerald-950' : 'bg-amber-50/80 border-l-amber-500 text-amber-950'"
                                        >
                                            <div class="flex items-center gap-2 flex-nowrap min-w-0">
                                                <span
                                                    class="w-7 h-7 rounded-lg font-mono font-black text-xs flex items-center justify-center shrink-0 shadow-2xs"
                                                    :class="item.saved_costing ? 'bg-emerald-800 text-white' : 'bg-amber-800 text-white'"
                                                >
                                                    #{{ idx + 1 }}
                                                </span>

                                                <!-- Qty cube KPI right before item name -->
                                                <span
                                                    class="inline-flex items-center justify-center h-7 min-w-[2.25rem] px-2 rounded-lg bg-white border border-slate-300 text-slate-900 font-mono font-black text-xs shadow-2xs shrink-0"
                                                    :title="`Quantity: ${item.qty}`"
                                                >
                                                    <i class="fa-solid fa-cube text-[10px] text-slate-400 mr-1"></i>{{ item.qty }}
                                                </span>

                                                <div class="min-w-0">
                                                    <h5 class="font-black text-slate-950 text-sm truncate max-w-xs sm:max-w-md leading-tight" :title="item.product_name">
                                                        {{ item.product_name }}
                                                    </h5>
                                                    <div v-if="item.sku" class="text-[11px] text-slate-500 font-mono font-bold mt-0.5 truncate">
                                                        SKU: {{ item.sku }}
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Right side of Item Header: Shape Type, Margin, Area & Reset inline with item name -->
                                            <div class="flex items-center gap-1.5 flex-wrap shrink-0">
                                                <!-- Shape Dropdown -->
                                                <select
                                                    v-model="item.shape_type"
                                                    @change="onShapeChanged(item)"
                                                    class="h-8 text-xs font-bold text-indigo-950 py-1 px-3 bg-indigo-50 border border-indigo-300 border-l-4 border-l-indigo-600 rounded-full shadow-2xs focus:ring-1 focus:ring-indigo-400 cursor-pointer"
                                                >
                                                    <option value="rectangular_open_box" class="text-slate-900 bg-white">📦 Box (5 Sided)</option>
                                                    <option value="rectangular_closed_box" class="text-slate-900 bg-white">📦 Box (6 Sided)</option>
                                                    <option value="cube" class="text-slate-900 bg-white">🧊 Cube</option>
                                                    <option value="cylinder_open_end" class="text-slate-900 bg-white">🧴 Cylinder (5 Sided)</option>
                                                    <option value="cylinder_closed" class="text-slate-900 bg-white">🧴 Cylinder (6 Sided)</option>
                                                    <option value="rectangle_2d" class="text-slate-900 bg-white">📐 Rectangle</option>
                                                    <option value="square_2d" class="text-slate-900 bg-white">⬛ Square</option>
                                                    <option value="circle_2d" class="text-slate-900 bg-white">⚪ Circle</option>
                                                </select>

                                                <!-- Margin Input -->
                                                <div class="inline-flex items-center gap-1.5 h-8 bg-purple-50 border border-purple-300 border-l-4 border-l-purple-600 text-purple-950 rounded-full px-3 py-1.5 text-xs font-bold shadow-2xs" title="Seam Allowance / Margin (inches)">
                                                    <span class="font-sans font-bold leading-none">Margin</span>
                                                    <div class="inline-flex items-center bg-white border border-purple-300 rounded-full px-1.5 py-0.5">
                                                        <input
                                                            type="number"
                                                            step="0.1"
                                                            min="0"
                                                            v-model.number="item.margin"
                                                            @input="onMarginChanged(item)"
                                                            class="w-9 text-[10px] font-mono font-black text-purple-950 bg-transparent text-center border-none p-0 focus:ring-0 leading-none"
                                                        />
                                                        <span class="text-[10px] font-bold text-purple-600 leading-none">"</span>
                                                    </div>
                                                </div>

                                                <!-- Area Control Box -->
                                                <div
                                                    @click="openAreaDetailsModal(item)"
                                                    class="inline-flex items-center gap-1.5 h-8 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 border-l-4 border-l-emerald-600 text-emerald-950 rounded-full px-3 py-1.5 text-xs font-bold cursor-pointer shadow-2xs transition"
                                                    :title="item.formula_text ? item.formula_text + '\nClick to view full calculation breakdown or override' : 'Click to view calculation breakdown'"
                                                >
                                                    <span class="font-sans font-bold leading-none">Area</span>
                                                    <span :class="['inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 font-mono font-black text-[10px] text-white leading-none tracking-wider', item.area_overridden ? 'bg-amber-600' : 'bg-emerald-700']">
                                                        {{ (item.area_sq_in || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }} sq in
                                                        <i class="fa-solid fa-calculator text-[9px] opacity-85 ml-0.5"></i>
                                                    </span>
                                                </div>

                                                <!-- Reset Dimensions Button -->
                                                <button
                                                    type="button"
                                                    @click="resetAllItemDimensions(item)"
                                                    class="inline-flex items-center justify-center w-8 h-8 bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-700 border border-slate-300 rounded-full text-xs font-bold transition shadow-2xs cursor-pointer"
                                                    title="Reset dimensions and markers to original values"
                                                >
                                                    <i class="fa-solid fa-rotate-left text-xs"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Dimensions & Shape Formulation Card -->
                                        <div class="p-3.5 bg-slate-50/80 border-t border-b border-slate-200 space-y-2.5">
                                            <div class="flex items-center justify-between flex-wrap gap-2">
                                                <span class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5 font-mono">
                                                    <i class="fa-solid fa-shapes text-indigo-600"></i>
                                                    Dimensions &amp; Shape Formulation
                                                </span>
                                            </div>

                                            <!-- Dimension Chips Strip -->
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <div
                                                    v-for="(dim, dIdx) in item.dimension_items"
                                                    :key="dIdx"
                                                    :class="getDimensionChipClasses(dim)"
                                                    @click="openMarkerPopover(item, idx, dim, dIdx)"
                                                    :title="'Click to assign axis (H, W, L, D, S) for ' + dim.label"
                                                >
                                                    <!-- Marker Badge -->
                                                    <span
                                                        v-if="dim.marker"
                                                        :class="getMarkerBadgeClasses(dim.marker, dim.marker_source)"
                                                        class="px-1.5 py-0.2 rounded-md font-mono text-[10px] tracking-wider"
                                                    >
                                                        {{ dim.marker }}
                                                    </span>
                                                    <span v-else class="w-4 h-4 rounded-md bg-slate-200 text-slate-600 font-mono text-[9px] font-bold flex items-center justify-center">
                                                        ?
                                                    </span>

                                                    <!-- Dim Label & Value -->
                                                    <span class="font-sans font-bold text-slate-800">{{ dim.label }}:</span>
                                                    <span class="font-mono font-black text-slate-950">{{ dim.value }}"</span>

                                                    <!-- Edit custom value button -->
                                                    <button
                                                        type="button"
                                                        @click.stop="openCustomDimModal(item, dim)"
                                                        class="ml-1 p-0.5 text-slate-400 hover:text-indigo-600 rounded transition"
                                                        :title="dim.is_custom ? ('Custom: ' + dim.original_value + ' in → ' + dim.value + ' in') : 'Edit dimension value'"
                                                    >
                                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                                    </button>
                                                </div>
                                                <span v-if="!item.dimension_items || item.dimension_items.length === 0" class="text-xs text-slate-400 italic">
                                                    No dimensions available
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Item Photos & Order Attachments moved into the tabbed pill bar below the materials table -->

                                        <!-- Materials & Accessories Cost Breakdown Table -->
                                        <div class="p-3.5 space-y-3 bg-white">
                                            <div class="bg-slate-50/70 rounded-xl border border-slate-300 overflow-hidden shadow-2xs">
                                                <div class="px-3 py-2 bg-slate-100 border-b border-slate-300 flex flex-wrap items-center justify-between gap-2">
                                                    <span class="text-xs font-black text-slate-950 uppercase tracking-wider flex items-center gap-1.5 font-mono">
                                                        <i class="fa-solid fa-list-check text-indigo-600"></i>
                                                        Materials &amp; Accessories Cost Validation
                                                    </span>
                                                    <span class="text-[11px] font-bold text-slate-600 font-mono">
                                                        {{ item.materials?.length || 0 }} Components Listed
                                                    </span>
                                                </div>

                                                <!-- Table of Materials & Accessories -->
                                                <div class="overflow-x-auto">
                                                    <table class="w-full text-left text-xs border-collapse">
                                                        <thead>
                                                            <tr class="bg-slate-100 border-b border-slate-300 text-slate-700 text-[10px] uppercase font-mono font-black">
                                                                <th class="py-2.5 px-3">Component / Accessory</th>
                                                                <th class="py-2.5 px-3">Specification</th>
                                                                <th class="py-2.5 px-3">Catalog SKU</th>
                                                                <th class="py-2.5 px-3 text-right">Quantity</th>
                                                                <th class="py-2.5 px-3 text-right">Unit Cost ($)</th>
                                                                <th class="py-2.5 px-3 text-right">Line Total ($)</th>
                                                                <th class="py-2.5 px-2 text-center w-8"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-slate-200 bg-white">
                                                            <tr
                                                                v-for="(m, mIdx) in item.materials"
                                                                :key="mIdx"
                                                                :class="m.is_area_based ? 'bg-emerald-50/30 hover:bg-emerald-50/50' : 'bg-sky-50/20 hover:bg-sky-50/40'"
                                                                class="transition-colors border-b border-slate-200"
                                                            >
                                                                <!-- Component Name + Quick Add to Library Button -->
                                                                <td class="py-2.5 px-3 font-black text-slate-950">
                                                                    <div class="flex items-center gap-2 flex-wrap">
                                                                        <span>{{ m.name }}</span>
                                                                        <button
                                                                            v-if="!m.in_library"
                                                                            type="button"
                                                                            @click="openQuickAddLibraryModal(item, m)"
                                                                            class="px-1.5 py-0.5 rounded text-[9px] font-black bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 transition shadow-2xs inline-flex items-center gap-1"
                                                                            title="Quick add this custom component to reference materials library"
                                                                        >
                                                                            <i class="fa-solid fa-plus text-[8px]"></i> Add to Library
                                                                        </button>
                                                                    </div>
                                                                </td>

                                                                <!-- Specification / Details -->
                                                                <td class="py-2.5 px-3 text-slate-800 font-bold">
                                                                    {{ m.value }}
                                                                </td>

                                                                <!-- SKU -->
                                                                <td class="py-2.5 px-3 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                                                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-300 font-black text-slate-800">
                                                                        {{ m.sku || '—' }}
                                                                    </span>
                                                                </td>

                                                                <!-- Quantity -->
                                                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                                                    <div class="inline-flex items-center justify-end gap-1 font-mono text-xs">
                                                                        <template v-if="m.is_area_based">
                                                                            <span
                                                                                @dblclick="openAreaDetailsModal(item)"
                                                                                class="font-black text-slate-950 cursor-pointer hover:text-emerald-700 bg-slate-100 hover:bg-emerald-50 px-2 py-1 rounded border border-slate-300"
                                                                                title="Area-based fabric quantity (sq in). Double-click to view or override area."
                                                                            >
                                                                                {{ (m.qty || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }} sq in
                                                                            </span>
                                                                            <span class="text-slate-500 font-bold text-[10px]">×{{ item.qty }}</span>
                                                                        </template>
                                                                        <template v-else>
                                                                            <input
                                                                                v-model.number="m.qty"
                                                                                @input="onMaterialCostChange(item, m)"
                                                                                type="number"
                                                                                step="1"
                                                                                min="0"
                                                                                :class="[
                                                                                    'w-16 text-right py-1 px-1.5 border rounded-lg font-mono text-xs font-black focus:ring-1 focus:ring-indigo-500',
                                                                                    isRowModified(item, m) ? 'border-amber-400 bg-amber-50/70 text-amber-950' : 'border-slate-400 bg-white text-slate-950'
                                                                                ]"
                                                                            />
                                                                            <span class="text-slate-500 font-bold text-[10px]">pcs</span>
                                                                        </template>
                                                                        <span v-if="isRowModified(item, m)" class="text-amber-600 text-[10px] ml-0.5" title="Modified from original order">
                                                                            <i class="fa-solid fa-pen"></i>
                                                                        </span>
                                                                    </div>
                                                                </td>

                                                                <!-- Unit Cost ($) -->
                                                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                                                    <div class="inline-flex items-center justify-end gap-1">
                                                                        <span class="text-xs font-black text-slate-700 font-mono">$</span>
                                                                        <input
                                                                            v-model.number="m.unit_cost"
                                                                            @input="onMaterialCostChange(item, m)"
                                                                            type="number"
                                                                            step="0.0001"
                                                                            min="0"
                                                                            :class="[
                                                                                'w-24 text-right py-1 px-2 border rounded-lg font-mono text-xs font-black focus:ring-1 focus:ring-indigo-500',
                                                                                isRowModified(item, m) ? 'border-amber-400 bg-amber-50/70 text-amber-950' : 'border-slate-400 bg-white text-slate-950'
                                                                            ]"
                                                                        />
                                                                    </div>
                                                                </td>

                                                                <!-- Line Total ($) -->
                                                                <td class="py-2.5 px-3 text-right font-mono font-black text-emerald-800 text-xs whitespace-nowrap">
                                                                    $ {{ (m.total_cost || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                                                </td>

                                                                <!-- Remove Accessory Action -->
                                                                <td class="py-2.5 px-2 text-center">
                                                                    <button
                                                                        v-if="!m.is_area_based"
                                                                        type="button"
                                                                        @click="removeMaterialFromItem(item, mIdx)"
                                                                        class="text-slate-400 hover:text-rose-600 p-1 transition"
                                                                        title="Remove accessory from cost validation"
                                                                    >
                                                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                                                    </button>
                                                                </td>
                                                            </tr>

                                                            <!-- Empty state -->
                                                            <tr v-if="!item.materials || item.materials.length === 0">
                                                                <td colspan="7" class="py-4 text-center text-slate-400 font-medium italic">
                                                                    No materials or accessories listed. Use "+ Add Accessory" below to add components.
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <!-- Footer Toolbar: Add Accessory & Total Calculation -->
                                                <div class="px-3 py-2.5 bg-slate-100 border-t border-slate-300 flex flex-wrap items-center justify-between gap-3">
                                                    <!-- Accessory and Fabric Quick Selectors -->
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <!-- Add Accessory Dropdown -->
                                                        <div class="flex items-center gap-1.5">
                                                            <select
                                                                v-model="item.selectedNewAccessoryId"
                                                                class="text-xs py-1 px-2 bg-white border border-slate-400 rounded-lg font-mono font-bold text-slate-950 focus:ring-1 focus:ring-indigo-500 max-w-[240px]"
                                                            >
                                                                <option value="">-- Add Accessory --</option>
                                                                <option
                                                                    v-for="acc in details.reference_accessories"
                                                                    :key="acc.id"
                                                                    :value="acc.id"
                                                                >
                                                                    {{ acc.material_label }}: {{ acc.material_description }} ($ {{ (acc.unit_cost || 0).toFixed(2) }})
                                                                </option>
                                                            </select>
                                                            <button
                                                                type="button"
                                                                @click="onAddAccessoryClick(item)"
                                                                :disabled="!item.selectedNewAccessoryId"
                                                                class="px-2.5 py-1 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-lg transition shadow-2xs flex items-center gap-1"
                                                            >
                                                                <i class="fa-solid fa-plus text-[10px]"></i> Add
                                                            </button>
                                                        </div>

                                                        <!-- Quick Apply Catalog Fabric -->
                                                        <div class="flex items-center gap-1 border-l border-slate-300 pl-2">
                                                            <select
                                                                @change="onSelectReferenceMaterial(item, $event.target.value)"
                                                                class="text-xs py-1 px-2 bg-white border border-slate-400 rounded-lg font-mono font-bold text-slate-950 focus:ring-1 focus:ring-indigo-500 max-w-[220px]"
                                                            >
                                                                <option value="">-- Switch Fabric --</option>
                                                                <option
                                                                    v-for="mat in details.reference_materials"
                                                                    :key="mat.pk_material_id"
                                                                    :value="mat.pk_material_id"
                                                                >
                                                                    {{ mat.material_label }} ($ {{ (mat.unit_cost || 0).toFixed(2) }}/sq ft)
                                                                </option>
                                                            </select>
                                                        </div>
                                                    </div>

                                                    <!-- Item Cost & Subtotal ($) -->
                                                    <div class="flex items-center gap-3 text-xs font-mono font-bold">
                                                        <span class="text-slate-600 font-bold">
                                                            Unit Cost:
                                                            <span class="text-slate-950 font-black">$ {{ (item.unit_cost || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</span>
                                                        </span>
                                                        <span class="text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-300 shadow-2xs">
                                                            Subtotal ({{ item.qty }} pcs):
                                                            <span class="font-black">$ {{ (item.total_cost || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</span>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Rule-Categorized Other Information & Filtered Records (Tabbed Panel - hides zero-count tabs) -->
                                            <div
                                                v-if="(
                                                    (item.attributes_categorized?.instructions || item.attributes_categorized?.category_groups?.instructions || []).length +
                                                    (item.attributes_categorized?.category_groups?.attributes || []).length +
                                                    (item.attributes_categorized?.category_groups?.dimensions || []).length +
                                                    (item.attributes_categorized?.category_groups?.options || []).length +
                                                    (item.attributes_categorized?.category_groups?.pricing || []).length +
                                                    (item.attributes_categorized?.category_groups?.shipping || []).length +
                                                    (item.attributes_categorized?.excluded_attributes || []).length +
                                                    (item.attributes_categorized?.uncategorized || []).length +
                                                    (item.images?.length || 0) +
                                                    orderAttachments.length
                                                ) > 0"
                                                class="bg-white border border-slate-200 rounded-xl shadow-2xs overflow-hidden"
                                            >
                                                <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
                                                    <button
                                                        v-if="(item.attributes_categorized?.instructions || item.attributes_categorized?.category_groups?.instructions || []).length > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'instructions'"
                                                        :class="[
                                                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'instructions' ? 'bg-indigo-100 text-indigo-900 border-indigo-400' : 'bg-indigo-50/90 text-indigo-800 border-indigo-200 hover:bg-indigo-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-indigo-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-note-sticky"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Notes &amp; Files</span>
                                                        <span class="w-px h-4 bg-indigo-200"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.attributes_categorized?.instructions || item.attributes_categorized?.category_groups?.instructions || []).length }}</span>
                                                    </button>

                                                    <button
                                                        v-if="(item.attributes_categorized?.category_groups?.attributes || []).length > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'attributes'"
                                                        :class="[
                                                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'attributes' ? 'bg-sky-100 text-sky-900 border-sky-400' : 'bg-sky-50/90 text-sky-800 border-sky-200 hover:bg-sky-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-sky-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-palette"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Attributes</span>
                                                        <span class="w-px h-4 bg-sky-200"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.attributes_categorized?.category_groups?.attributes || []).length }}</span>
                                                    </button>

                                                    <button
                                                        v-if="(item.attributes_categorized?.category_groups?.dimensions || []).length > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'dimensions'"
                                                        :class="[
                                                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'dimensions' ? 'bg-purple-100 text-purple-900 border-purple-400' : 'bg-purple-50/90 text-purple-800 border-purple-200 hover:bg-purple-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-purple-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-ruler-combined"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Dimensions</span>
                                                        <span class="w-px h-4 bg-purple-200"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.attributes_categorized?.category_groups?.dimensions || []).length }}</span>
                                                    </button>

                                                    <button
                                                        v-if="((item.attributes_categorized?.category_groups?.options || []).length + (item.attributes_categorized?.category_groups?.pricing || []).length + (item.attributes_categorized?.category_groups?.shipping || []).length) > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'other'"
                                                        :class="[
                                                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'other' ? 'bg-slate-200 text-slate-900 border-slate-400' : 'bg-slate-50 text-slate-800 border-slate-200 hover:bg-slate-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-slate-700 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-tags"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Options / Other</span>
                                                        <span class="w-px h-4 bg-slate-300"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.attributes_categorized?.category_groups?.options || []).length + (item.attributes_categorized?.category_groups?.pricing || []).length + (item.attributes_categorized?.category_groups?.shipping || []).length }}</span>
                                                    </button>

                                                    <button
                                                        v-if="(item.attributes_categorized?.excluded_attributes || []).length > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'excluded'"
                                                        :class="[
                                                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'excluded' ? 'bg-rose-100 text-rose-900 border-rose-400' : 'bg-rose-50/90 text-rose-800 border-rose-200 hover:bg-rose-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-rose-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-filter-circle-xmark"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Filtered / Excluded</span>
                                                        <span class="w-px h-4 bg-rose-200"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.attributes_categorized?.excluded_attributes || []).length }}</span>
                                                    </button>

                                                    <button
                                                        v-if="(item.attributes_categorized?.uncategorized || []).length > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'uncategorized'"
                                                        :class="[
                                                            'h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'uncategorized' ? 'bg-amber-100 text-amber-900 border-amber-400' : 'bg-amber-50/90 text-amber-800 border-amber-200 hover:bg-amber-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-amber-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-circle-question"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Unmatched</span>
                                                        <span class="w-px h-4 bg-amber-200"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.attributes_categorized?.uncategorized || []).length }}</span>
                                                    </button>

                                                    <!-- Right-aligned Item Photos & Order Attachments Metric Pill -->
                                                    <button
                                                        v-if="((item.images?.length || 0) + orderAttachments.length) > 0"
                                                        type="button"
                                                        @click="item.activeInfoTab = 'attachments'"
                                                        :class="[
                                                            'ml-auto h-8 pl-1.5 pr-3 rounded-full text-xs font-bold border transition inline-flex items-center gap-2 cursor-pointer shadow-2xs',
                                                            item.activeInfoTab === 'attachments' ? 'bg-teal-100 text-teal-900 border-teal-400' : 'bg-teal-50/90 text-teal-800 border-teal-200 hover:bg-teal-100'
                                                        ]"
                                                    >
                                                        <span class="w-5 h-5 rounded-md bg-teal-600 text-white inline-flex items-center justify-center text-[10px]"><i class="fa-solid fa-camera"></i></span>
                                                        <span class="uppercase tracking-wide leading-none">Photos &amp; Attachments</span>
                                                        <span class="w-px h-4 bg-teal-200"></span>
                                                        <span class="font-mono font-black leading-none tabular-nums">{{ (item.images?.length || 0) + orderAttachments.length }}</span>
                                                    </button>
                                                </div>

                                                <div class="p-3 text-xs">
                                                    <!-- Tab: Notes & Files (instructions) -->
                                                    <div v-if="item.activeInfoTab === 'instructions'">
                                                        <div v-if="(item.attributes_categorized?.instructions || item.attributes_categorized?.category_groups?.instructions || []).length === 0" class="text-slate-400 italic py-2">
                                                            No notes, special instructions, or uploaded file fields matched for this item.
                                                        </div>
                                                        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                                            <div
                                                                v-for="(entry, eIdx) in (item.attributes_categorized?.instructions || item.attributes_categorized?.category_groups?.instructions || [])"
                                                                :key="eIdx"
                                                                class="p-2.5 rounded-lg bg-indigo-50/60 border border-indigo-200"
                                                            >
                                                                <div class="text-[10px] font-bold uppercase tracking-wider text-indigo-700">{{ entry.name }}</div>
                                                                <div class="mt-0.5 text-xs text-slate-800 break-all whitespace-pre-wrap">
                                                                    <a v-if="/^https?:\/\//i.test(entry.value || '')" :href="entry.value" target="_blank" class="text-indigo-600 hover:underline inline-flex items-center gap-1">
                                                                        <i class="fa-solid fa-paperclip text-[10px]"></i>
                                                                        <span>{{ entry.value }}</span>
                                                                    </a>
                                                                    <span v-else>{{ entry.value || '—' }}</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Tab: Attributes (Color, Shape, Style, etc.) -->
                                                    <div v-else-if="item.activeInfoTab === 'attributes'">
                                                        <div v-if="(item.attributes_categorized?.category_groups?.attributes || []).length === 0" class="text-slate-400 italic py-2">
                                                            No attribute records matched for this item.
                                                        </div>
                                                        <div v-else class="flex flex-wrap gap-2">
                                                            <div
                                                                v-for="(entry, eIdx) in (item.attributes_categorized?.category_groups?.attributes || [])"
                                                                :key="eIdx"
                                                                class="px-2.5 py-1.5 rounded-lg bg-sky-50 border border-sky-200 text-xs"
                                                            >
                                                                <span class="font-bold text-sky-800">{{ entry.name }}:</span>
                                                                <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Tab: Dimensions -->
                                                    <div v-else-if="item.activeInfoTab === 'dimensions'">
                                                        <div v-if="(item.attributes_categorized?.category_groups?.dimensions || []).length === 0" class="text-slate-400 italic py-2">
                                                            No dimension records matched for this item.
                                                        </div>
                                                        <div v-else class="flex flex-wrap gap-2">
                                                            <div
                                                                v-for="(entry, eIdx) in (item.attributes_categorized?.category_groups?.dimensions || [])"
                                                                :key="eIdx"
                                                                class="px-2.5 py-1.5 rounded-lg bg-violet-50 border border-violet-200 text-xs font-mono"
                                                            >
                                                                <span class="font-bold text-violet-800">{{ entry.name }}:</span>
                                                                <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Tab: Options / Pricing / Shipping -->
                                                    <div v-else-if="item.activeInfoTab === 'other'">
                                                        <div
                                                            v-if="((item.attributes_categorized?.category_groups?.options || []).length + (item.attributes_categorized?.category_groups?.pricing || []).length + (item.attributes_categorized?.category_groups?.shipping || []).length) === 0"
                                                            class="text-slate-400 italic py-2"
                                                        >
                                                            No options, pricing, or shipping attributes matched for this item.
                                                        </div>
                                                        <div v-else class="flex flex-wrap gap-2">
                                                            <div
                                                                v-for="(entry, eIdx) in [
                                                                    ...(item.attributes_categorized?.category_groups?.options || []).map(x => ({ ...x, _cat: 'Option' })),
                                                                    ...(item.attributes_categorized?.category_groups?.pricing || []).map(x => ({ ...x, _cat: 'Pricing' })),
                                                                    ...(item.attributes_categorized?.category_groups?.shipping || []).map(x => ({ ...x, _cat: 'Shipping' })),
                                                                ]"
                                                                :key="eIdx"
                                                                class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-xs"
                                                            >
                                                                <span class="text-[9px] uppercase font-bold text-slate-400 mr-1">[{{ entry._cat }}]</span>
                                                                <span class="font-bold text-slate-700">{{ entry.name }}:</span>
                                                                <span class="ml-1 text-slate-900">{{ entry.value || '—' }}</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Tab: Filtered / Excluded -->
                                                    <div v-else-if="item.activeInfoTab === 'excluded'">
                                                        <div v-if="(item.attributes_categorized?.excluded_attributes || []).length === 0" class="text-slate-400 italic py-2">
                                                            No attributes were excluded by database filter rules.
                                                        </div>
                                                        <div v-else class="flex flex-wrap gap-2">
                                                            <div
                                                                v-for="(entry, eIdx) in (item.attributes_categorized?.excluded_attributes || [])"
                                                                :key="eIdx"
                                                                class="px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 text-xs"
                                                            >
                                                                <span class="font-bold text-rose-800">{{ entry.name }}:</span>
                                                                <span class="ml-1 text-slate-700 line-through">{{ entry.value || '—' }}</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Tab: Photos & Order Attachments (Item images + playable audio/video + transcripts + download) -->
                                                    <div v-else-if="item.activeInfoTab === 'attachments'" class="space-y-3">
                                                        <!-- Item Photos -->
                                                        <div v-if="item.images && item.images.length > 0" class="space-y-1.5">
                                                            <div class="flex items-center justify-between">
                                                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Item Photos ({{ item.images.length }})</span>
                                                                <button type="button" @click="openItemImagesModal(item)" class="text-[11px] font-bold text-indigo-600 hover:underline cursor-pointer">View All in Gallery &rarr;</button>
                                                            </div>
                                                            <div class="flex items-center gap-2.5 flex-wrap">
                                                                <div
                                                                    v-for="(img, imgIdx) in item.images"
                                                                    :key="imgIdx"
                                                                    class="relative group w-20 h-20 rounded-xl overflow-hidden border border-slate-200 bg-white shadow-2xs"
                                                                >
                                                                    <img :src="img.path" @click="openLightboxByPath(img.path)" class="w-full h-full object-cover cursor-pointer" />
                                                                    <span v-if="img.is_primary" class="absolute top-1 left-1 bg-emerald-600 text-white text-[8px] font-black px-1 rounded">Primary</span>
                                                                    <a :href="img.path" download @click.stop class="absolute bottom-1 right-1 w-5 h-5 rounded-full bg-slate-900/75 hover:bg-indigo-600 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition" title="Download image">
                                                                        <i class="fa-solid fa-download text-[8px]"></i>
                                                                    </a>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <!-- Order-Level Attachments (Playable Audio / Video / Transcript / Preview / Download) -->
                                                        <div v-if="orderAttachments.length > 0" class="space-y-2">
                                                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">Order Attachments &amp; Voice Notes ({{ orderAttachments.length }})</span>
                                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                                                <div
                                                                    v-for="(att, aIdx) in orderAttachments"
                                                                    :key="aIdx"
                                                                    class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5"
                                                                >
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
                                                                    <audio v-if="isAudioAttachment(att.path || att.name)" :src="att.path" controls class="w-full h-8"></audio>
                                                                    <video v-else-if="isVideoAttachment(att.path || att.name)" :src="att.path" controls class="w-full max-h-48 rounded-lg bg-slate-900"></video>
                                                                    <img v-else-if="isImgAttachment(att.path || att.name)" :src="att.path" @click="openLightboxByPath(att.path)" class="max-h-32 rounded-lg border border-slate-200 bg-white object-contain cursor-pointer" />
                                                                    <div v-if="att.transcript && isAudioAttachment(att.path || att.name)" class="p-2 rounded-lg bg-white border border-slate-200 text-[11px] text-slate-700">
                                                                        <span class="text-[9px] font-bold uppercase tracking-wider text-teal-700 block mb-0.5">Transcript</span>
                                                                        <span class="whitespace-pre-wrap">{{ att.transcript }}</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Tab: Unmatched (no DB rule) -->
                                                    <div v-else-if="item.activeInfoTab === 'uncategorized'">
                                                        <div v-if="(item.attributes_categorized?.uncategorized || []).length === 0" class="text-slate-400 italic py-2">
                                                            All attributes matched a database rule.
                                                        </div>
                                                        <div v-else class="space-y-2">
                                                            <div class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5">
                                                                <i class="fa-solid fa-circle-info mr-1"></i>
                                                                These attributes did not match any rule in <code class="font-mono font-bold">cfg_category_rules</code>. Add a rule in <strong>Manage Rules</strong> to route them to the pricing table or another tab.
                                                            </div>
                                                            <div class="flex flex-wrap gap-2">
                                                                <div
                                                                    v-for="(entry, eIdx) in (item.attributes_categorized?.uncategorized || [])"
                                                                    :key="eIdx"
                                                                    class="px-2.5 py-1.5 rounded-lg bg-amber-50/60 border border-amber-200 text-xs"
                                                                >
                                                                    <span class="font-bold text-amber-900">{{ entry.name }}:</span>
                                                                    <span class="ml-1 text-slate-800">{{ entry.value || '—' }}</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Item Bottom Action Strip (Save Item — no duplicate cost totals) -->
                                            <div class="p-2.5 bg-slate-50 border border-slate-200 rounded-xl flex flex-wrap items-center justify-end gap-2 shadow-2xs">

                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <!-- Changes Summary Button if modifications were made -->
                                                    <button
                                                        v-if="item.changes_summary && item.changes_summary.length > 0"
                                                        type="button"
                                                        @click="openChangesModal(item)"
                                                        class="px-2.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-300 text-xs font-bold transition shadow-2xs flex items-center gap-1"
                                                        title="View all manual overrides and changes for this item"
                                                    >
                                                        <i class="fa-solid fa-list-check"></i>
                                                        <span>Changes ({{ item.changes_summary.length }})</span>
                                                    </button>

                                                    <button
                                                        v-if="item.saved_costing && (isSuperAdmin || canPerform('btn_manage_materials_costs'))"
                                                        type="button"
                                                        @click="unsaveItem(item)"
                                                        class="h-8 px-3.5 rounded-full text-xs font-bold bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-300 transition shadow-2xs flex items-center gap-1.5 cursor-pointer"
                                                        title="Delete saved costing and revert to database defaults"
                                                    >
                                                        <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                        <span>Delete Costing</span>
                                                    </button>
                                                    <button
                                                        v-if="isSuperAdmin || canPerform('btn_manage_materials_costs')"
                                                        type="button"
                                                        @click="saveSingleItem(item)"
                                                        :disabled="isSavingItem[item.id]"
                                                        class="h-8 px-4 rounded-full text-xs font-bold transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                                                        :class="item.saved_costing ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-indigo-600 hover:bg-indigo-700 text-white'"
                                                        title="Save this item's validated costing"
                                                    >
                                                        <i class="fa-solid" :class="isSavingItem[item.id] ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                                                        <span>{{ isSavingItem[item.id] ? 'Saving...' : (item.saved_costing ? 'Update Costing' : 'Save Costing') }}</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- RIGHT SIDEBAR: QUICK ITEMS SELECTOR LIST -->
                            <div class="lg:col-span-4 xl:col-span-3 space-y-3 order-1 lg:order-2 lg:sticky lg:top-2">
                                <div class="bg-white border border-slate-200 rounded-2xl p-3 shadow-2xs space-y-2.5">
                                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                                        <div>
                                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                                                <i class="fa-solid fa-list-check text-indigo-600"></i>
                                                <span>Order Items ({{ bomItems.length }})</span>
                                            </h4>
                                            <p class="text-[10px] text-slate-500 mt-0.5">Click to select item</p>
                                        </div>

                                        <span
                                            class="px-2 py-0.5 rounded-lg text-xs font-mono font-bold border"
                                            :class="allBomItemsSaved ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-amber-100 text-amber-800 border-amber-300'"
                                        >
                                            {{ savedItemsCount }} / {{ bomItems.length }} Saved
                                        </span>
                                    </div>

                                    <!-- Scrollable Items List -->
                                    <div class="space-y-2 max-h-[60vh] overflow-y-auto pr-1 custom-scroll">
                                        <button
                                            v-for="(it, itIdx) in bomItems"
                                            :key="it.id || itIdx"
                                            type="button"
                                            @click="activeAccordionIndex = itIdx"
                                            class="w-full text-left p-2.5 rounded-xl border transition-all cursor-pointer block"
                                            :class="[
                                                (activeAccordionIndex !== null ? activeAccordionIndex : 0) === itIdx
                                                    ? 'ring-2 ring-indigo-500 bg-indigo-50/80 border-indigo-300 shadow-xs'
                                                    : 'bg-white hover:bg-slate-50 border-slate-200 text-slate-700'
                                            ]"
                                        >
                                            <div class="flex items-start justify-between gap-1.5">
                                                <div class="flex items-center gap-1.5 min-w-0">
                                                    <span
                                                        class="w-5 h-5 rounded-md font-mono font-black text-[10px] flex items-center justify-center shrink-0"
                                                        :class="(activeAccordionIndex !== null ? activeAccordionIndex : 0) === itIdx ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'"
                                                    >
                                                        #{{ itIdx + 1 }}
                                                    </span>
                                                    <span class="font-bold text-xs text-slate-900 truncate" :title="it.product_name">
                                                        {{ it.product_name }}
                                                    </span>
                                                </div>

                                                <span
                                                    v-if="it.saved_costing"
                                                    class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9px] font-black bg-emerald-100 text-emerald-800 shrink-0"
                                                >
                                                    <i class="fa-solid fa-circle-check text-emerald-600"></i> Saved
                                                </span>
                                                <span
                                                    v-else
                                                    class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800 shrink-0"
                                                >
                                                    <i class="fa-solid fa-clock text-amber-600"></i> Pending
                                                </span>
                                            </div>

                                            <div class="flex items-center justify-between gap-1.5 text-[10.5px] font-mono mt-1.5 text-slate-500">
                                                <span class="font-bold text-slate-700 shrink-0">Qty: {{ it.qty }}</span>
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
                                                    <span>Order: ${{ Number(it.source_total_cost || 0).toFixed(2) }} | Calc: ${{ Number(it.total_cost || 0).toFixed(2) }}</span>
                                                </span>
                                            </div>
                                        </button>
                                    </div>

                                    <!-- Quick Cost Comparison Trigger in Sidebar -->
                                    <button
                                        type="button"
                                        @click="isCostComparisonModalOpen = true"
                                        class="w-full mt-2 py-2 px-3 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold border border-indigo-200 transition shadow-2xs flex items-center justify-center gap-1.5"
                                    >
                                        <i class="fa-solid fa-scale-balanced text-indigo-600"></i>
                                        <span>Cost Comparison</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Sticky Bottom Action Bar for Cost Validation (no duplicate Grand Total BOM) -->
                        <div class="bg-white border border-slate-200 rounded-2xl p-3 shadow-sm flex flex-wrap items-center justify-end gap-2.5 sticky bottom-0 z-10">

                            <div class="flex items-center gap-2.5 flex-wrap">
                                <button
                                    type="button"
                                    @click="isCostComparisonModalOpen = true"
                                    class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl border border-slate-300 transition flex items-center gap-1.5 shadow-2xs"
                                >
                                    <i class="fa-solid fa-scale-balanced text-indigo-600"></i>
                                    <span>Cost Comparison</span>
                                </button>

                                <button
                                    v-if="isSuperAdmin || canPerform('btn_manage_materials_costs')"
                                    type="button"
                                    @click="handleSaveBOM(true)"
                                    :disabled="isSavingBom"
                                    class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black text-xs rounded-xl shadow-md transition flex items-center gap-1.5 ring-2 ring-emerald-500/30"
                                >
                                    <i class="fa-solid fa-check-double"></i>
                                    <span>Finalize &amp; Route to Planning</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- ======================================================== -->
                    <!-- TAB 3: ITEMS & SPECS SUB-COMPONENT                         -->
                    <!-- ======================================================== -->
                    <OrderItemDetails
                        v-if="activeTab === 'items' && canAccessComponent('comp_item_details')"
                        :items="details.items || []"
                        :order="details.order || {}"
                        :attachments="orderAttachments"
                        :shipping-cost="dbShippingCost"
                        :tax-amount="dbTaxAmount"
                        :discount-amount="dbDiscountAmount"
                        :order-total="dbOrderTotal"
                        @open-lightbox="openLightboxByPath"
                    />

                    <!-- ======================================================== -->
                    <!-- TAB 4: HEAT WELDING SUB-COMPONENT                          -->
                    <!-- ======================================================== -->
                    <OrderHeatWelding
                        v-if="activeTab === 'heatweld' && canAccessComponent('comp_heat_welding')"
                        :heatweld-items="heatweldItems"
                        :heatweld-rate="heatweldRate"
                        :hide-financials="details.hide_financials || userHideFinancials"
                        :is-saving="isSavingHeatweld"
                        @save-heatweld="handleSaveHeatWeldCosts"
                    />

                    <!-- ======================================================== -->
                    <!-- TAB 5: FABRICATION & STITCHING SUB-COMPONENT               -->
                    <!-- ======================================================== -->
                    <OrderFabrication
                        v-if="activeTab === 'fabrication' && canAccessComponent('comp_fabrication')"
                        :stitching-items="stitchingItems"
                        :bom-items="bomItems"
                        :hide-financials="details.hide_financials || userHideFinancials"
                        :is-saving="isSavingStitching"
                        @save-fabrication="handleSaveStitchingCosts"
                    />

                    <!-- ======================================================== -->
                    <!-- TAB 6: LOGISTICS & SHIPPING SUB-COMPONENT                  -->
                    <!-- ======================================================== -->
                    <OrderShipmentInfo
                        v-if="activeTab === 'logistics' && canAccessComponent('comp_shipment_info')"
                        :order="details.order"
                        :is-saving="submitting"
                        @save-logistics="handleSaveLogistics"
                    />

                    <!-- ======================================================== -->
                    <!-- TAB 7: FINANCIALS & BILLING SUB-COMPONENT                  -->
                    <!-- ======================================================== -->
                    <OrderFinancialInfo
                        v-if="activeTab === 'finance' && canAccessComponent('comp_financial_info') && !details.hide_financials && !userHideFinancials"
                        :order="details.order"
                        :billing-details="details.billing_details || []"
                        :hide-financials="details.hide_financials || userHideFinancials"
                        :is-saving="submitting"
                        @save-finance="handleSaveFinance"
                    />

                    <!-- ======================================================== -->
                    <!-- TAB 8: AUDIT & SYSTEM TRAIL SUB-COMPONENT                  -->
                    <!-- ======================================================== -->
                    <div v-if="activeTab === 'audit' && canAccessComponent('comp_audit_info')" class="space-y-4">
                        <OrderAuditInfo
                            :stages="details.stages || []"
                            :completed-stage-ids="details.completed_stage_ids || []"
                            :history="details.history || []"
                            :order-number="props.orderNumber"
                        />
                    </div>

                </template>
            </div>
        </div>
    </div>

        <!-- Fullscreen Image Lightbox Modal Overlay with Carousel & Keyboard Nav -->
        <div
            v-if="currentLightboxIdx !== null && activeLightboxImage"
            class="fixed inset-0 z-[100] bg-slate-950/95 backdrop-blur-md flex flex-col items-center justify-between p-4 sm:p-6 select-none animate-in fade-in duration-150"
            @click.self="closeLightbox"
        >
            <!-- Lightbox Top Controls Header -->
            <div class="w-full max-w-6xl flex items-center justify-between text-white py-2 px-4 bg-slate-900/80 rounded-2xl border border-slate-800 shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="px-2 py-0.5 rounded-md bg-indigo-600 text-white font-mono font-bold text-xs">
                        Item #{{ activeLightboxImage.item_index || '—' }}
                    </span>
                    <span class="font-bold text-sm text-slate-200 truncate">
                        {{ activeLightboxImage.item_name || 'Product Image' }}
                    </span>
                    <span
                        v-if="activeLightboxImage.is_primary"
                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white flex items-center gap-1 shadow-2xs"
                    >
                        <i class="fa-solid fa-star text-[9px]"></i> Primary Photo
                    </span>
                </div>

                <div class="flex items-center gap-4">
                    <span class="text-xs text-slate-400 font-mono">
                        Photo {{ currentLightboxIdx + 1 }} of {{ allOrderImages.length }}
                    </span>

                    <a
                        :href="activeLightboxImage.path"
                        target="_blank"
                        class="text-xs text-slate-300 hover:text-white flex items-center gap-1.5 p-1.5 hover:bg-slate-800 rounded-lg transition"
                        title="Open in new window"
                    >
                        <i class="fa-solid fa-arrow-up-right-from-square text-xs"></i>
                    </a>

                    <button
                        @click="closeLightbox"
                        class="w-8 h-8 rounded-xl bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white flex items-center justify-center transition"
                        title="Close (Esc)"
                    >
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>
            </div>

            <!-- Lightbox Main Stage (Image + Prev / Next Arrows) -->
            <div class="relative flex-1 w-full max-w-6xl flex items-center justify-center my-4 overflow-hidden">
                <!-- Previous Button -->
                <button
                    v-if="allOrderImages.length > 1"
                    @click.stop="prevLightboxImage"
                    class="absolute left-2 sm:left-4 z-10 w-12 h-12 rounded-2xl bg-slate-900/80 hover:bg-indigo-600 text-white flex items-center justify-center border border-slate-700 hover:border-indigo-500 transition shadow-xl"
                    title="Previous Image (Left Arrow)"
                >
                    <i class="fa-solid fa-chevron-left text-lg"></i>
                </button>

                <!-- Active Image -->
                <img
                    :src="activeLightboxImage.path"
                    class="max-w-full max-h-[75vh] object-contain rounded-2xl shadow-2xl border border-slate-800 transition-all duration-200"
                />

                <!-- Next Button -->
                <button
                    v-if="allOrderImages.length > 1"
                    @click.stop="nextLightboxImage"
                    class="absolute right-2 sm:right-4 z-10 w-12 h-12 rounded-2xl bg-slate-900/80 hover:bg-indigo-600 text-white flex items-center justify-center border border-slate-700 hover:border-indigo-500 transition shadow-xl"
                    title="Next Image (Right Arrow)"
                >
                    <i class="fa-solid fa-chevron-right text-lg"></i>
                </button>
            </div>

            <!-- Lightbox Bottom Thumbnail Strip -->
            <div v-if="allOrderImages.length > 1" class="w-full max-w-4xl flex items-center justify-center gap-2 overflow-x-auto py-2 custom-scroll shrink-0">
                <div
                    v-for="(img, idx) in allOrderImages"
                    :key="idx"
                    @click.stop="currentLightboxIdx = idx"
                    :class="[
                        'w-12 h-12 rounded-xl overflow-hidden cursor-pointer border-2 transition shrink-0',
                        currentLightboxIdx === idx ? 'border-indigo-400 ring-2 ring-indigo-500/50 scale-105' : 'border-slate-800 opacity-60 hover:opacity-100 hover:border-slate-600'
                    ]"
                >
                    <img :src="img.path" class="w-full h-full object-cover" />
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- DIMENSION MARKER SELECTION POPOVER                       -->
        <!-- ======================================================== -->
        <div
            v-if="activeMarkerPopover"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/20 backdrop-blur-2xs"
            @click="closeMarkerPopover"
        >
            <div
                class="bg-white rounded-2xl shadow-xl border border-slate-200 p-4 w-72 max-w-[90vw] animate-in fade-in zoom-in-95 duration-150"
                @click.stop
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-2 mb-3">
                    <span class="text-xs font-bold text-slate-800">
                        Mark "{{ activeMarkerPopover.dim.label }}" as:
                    </span>
                    <button
                        type="button"
                        @click="closeMarkerPopover"
                        class="text-slate-400 hover:text-slate-600 text-sm"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="text-[11px] text-slate-500 mb-2 font-mono">
                    Value: <strong class="text-indigo-600">{{ activeMarkerPopover.dim.value }}"</strong>
                </div>

                <!-- Marker Options Buttons -->
                <div class="flex flex-wrap gap-2 mb-3">
                    <button
                        v-for="marker in (SHAPE_CONFIG[activeMarkerPopover.item.shape_type] || SHAPE_CONFIG.rectangular_open_box).markers"
                        :key="marker"
                        type="button"
                        @click="onSelectMarker(marker)"
                        :class="[
                            'px-3 py-1.5 rounded-xl font-mono text-xs font-black transition flex items-center gap-1.5 shadow-2xs',
                            activeMarkerPopover.dim.marker === marker
                                ? getMarkerBadgeClasses(marker, 'user') + ' ring-2 ring-slate-900/30 shadow-xs'
                                : 'bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300'
                        ]"
                    >
                        <span>{{ marker }}</span>
                        <i v-if="activeMarkerPopover.dim.marker === marker" class="fa-solid fa-check text-[10px]"></i>
                        <span
                            v-else-if="activeMarkerPopover.item.markers?.[marker]?.labels?.length > 0"
                            class="text-[9px] px-1 rounded-full bg-slate-200 text-slate-700 font-bold"
                        >
                            ({{ activeMarkerPopover.item.markers[marker].labels.length }})
                        </span>
                    </button>

                    <!-- Clear marker button -->
                    <button
                        v-if="activeMarkerPopover.dim.marker"
                        type="button"
                        @click="onSelectMarker(null)"
                        class="px-3 py-1.5 rounded-xl font-bold text-xs bg-rose-50 text-rose-700 border border-rose-300 hover:bg-rose-100 transition shadow-2xs"
                    >
                        Clear Axis
                    </button>
                </div>

                <!-- Hint -->
                <div class="p-2 rounded-xl bg-slate-50 border border-slate-200 text-[10px] text-slate-500 font-mono">
                    Shape needs: <strong>{{ (SHAPE_CONFIG[activeMarkerPopover.item.shape_type] || SHAPE_CONFIG.rectangular_open_box).label }}</strong>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- CUSTOM DIMENSION VALUE MODAL                             -->
        <!-- ======================================================== -->
        <div
            v-if="customDimModal.isOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 backdrop-blur-xs"
            @click="closeCustomDimModal"
        >
            <div
                class="bg-white rounded-2xl shadow-2xl border border-slate-200 p-5 w-80 max-w-[90vw] animate-in fade-in zoom-in-95 duration-150 space-y-4"
                @click.stop
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h5 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                        <i class="fa-solid fa-pen-ruler text-indigo-600"></i>
                        Edit {{ customDimModal.dim?.label }}
                    </h5>
                    <button
                        type="button"
                        @click="closeCustomDimModal"
                        class="text-slate-400 hover:text-slate-600"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="space-y-2">
                    <div class="text-[11px] text-slate-500 font-mono flex items-center justify-between">
                        <span>Original Order Value:</span>
                        <span class="font-bold text-slate-700">{{ customDimModal.dim?.original_value }}"</span>
                    </div>

                    <label class="block text-xs font-bold text-slate-700">Custom Value (inches):</label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            v-model.number="customDimModal.newValue"
                            @keyup.enter="saveCustomDimModal"
                            class="w-full text-sm font-mono font-bold py-2 px-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500"
                            autofocus
                        />
                        <span class="absolute right-3 top-2.5 text-xs text-slate-400 font-mono">inches</span>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="closeCustomDimModal"
                        class="px-3 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="saveCustomDimModal"
                        class="px-4 py-1.5 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl shadow-xs transition"
                    >
                        Save Value
                    </button>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- AREA CALCULATION DETAILS & OVERRIDE MODAL                -->
        <!-- ======================================================== -->
        <div
            v-if="areaDetailsModal.isOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto"
            @click="closeAreaDetailsModal"
        >
            <div
                class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150"
                @click.stop
            >
                <!-- Modal Header -->
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                    <div>
                        <h4 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-calculator text-emerald-600"></i>
                            Area Calculation Breakdown
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5 truncate max-w-md font-medium">
                            {{ areaDetailsModal.item?.product_name }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeAreaDetailsModal"
                        class="w-8 h-8 rounded-full bg-white hover:bg-slate-200 text-slate-500 flex items-center justify-center shadow-2xs transition"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="p-5 space-y-4 overflow-y-auto flex-1 custom-scroll">
                    <!-- Active Shape & Margin Banner -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-2xl">
                            <span class="text-[10px] font-bold uppercase text-slate-400 block">Shape Geometry</span>
                            <span class="text-xs font-bold text-slate-800">
                                {{ SHAPE_CONFIG[areaDetailsModal.item?.shape_type]?.name || areaDetailsModal.item?.shape_type }}
                            </span>
                        </div>
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-2xl">
                            <span class="text-[10px] font-bold uppercase text-slate-400 block">Seam Allowance / Margin</span>
                            <span class="text-xs font-bold font-mono text-indigo-700">
                                {{ areaDetailsModal.item?.margin || 1.5 }}"
                            </span>
                        </div>
                    </div>

                    <!-- Variables Table (Plugged In Dimensions) -->
                    <div class="bg-slate-50/70 border border-slate-200 rounded-2xl p-3.5 space-y-2">
                        <span class="text-[10px] font-bold uppercase text-slate-500 block font-mono">
                            Plugged Dimensions By Axis:
                        </span>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div
                                v-for="(marker, mKey) in (SHAPE_CONFIG[areaDetailsModal.item?.shape_type]?.markers || [])"
                                :key="mKey"
                                class="p-2.5 bg-white border border-slate-200 rounded-xl"
                            >
                                <span class="text-[10px] font-bold uppercase text-slate-400 block font-mono">Axis {{ marker }}</span>
                                <div class="flex items-baseline justify-between mt-0.5">
                                    <span class="text-xs font-bold font-mono text-slate-800">
                                        {{ areaDetailsModal.item?.markers?.[marker]?.sum || 0 }}"
                                    </span>
                                    <span
                                        v-if="(areaDetailsModal.item?.markers?.[marker]?.labels?.length || 0) > 1"
                                        class="text-[9px] text-purple-600 font-mono"
                                    >
                                        {{ areaDetailsModal.item?.markers?.[marker]?.labels?.length }} dims summed
                                    </span>
                                </div>
                                <div
                                    v-if="areaDetailsModal.item?.markers?.[marker]?.labels?.length > 0"
                                    class="text-[9px] text-slate-400 truncate mt-1"
                                >
                                    {{ areaDetailsModal.item?.markers[marker].labels.join(' + ') }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step by Step Calculation Box -->
                    <div class="bg-indigo-50/50 border border-indigo-100 rounded-2xl p-4 space-y-3">
                        <span class="text-xs font-bold uppercase text-indigo-900 flex items-center gap-1.5 font-mono">
                            <i class="fa-solid fa-square-root-variable text-indigo-600"></i>
                            Step-by-Step Math Formulation
                        </span>

                        <div class="space-y-2 text-xs">
                            <div
                                v-for="(step, sIdx) in areaDetailsModal.item?.formula_breakdown?.steps || []"
                                :key="sIdx"
                                class="p-2.5 bg-white/90 border border-indigo-100/80 rounded-xl"
                            >
                                <span class="text-[10px] font-bold uppercase text-indigo-500 block font-mono">{{ step.title }}</span>
                                <span class="font-mono font-medium text-slate-800 text-xs block mt-0.5">{{ step.text }}</span>
                            </div>

                            <!-- Final Calculated Summary -->
                            <div class="p-3 bg-slate-900 text-white rounded-xl flex items-center justify-between font-mono">
                                <div>
                                    <span class="text-[10px] text-slate-400 block uppercase">Formula Result</span>
                                    <span class="text-sm font-black text-emerald-400">
                                        {{ (areaDetailsModal.item?.calculated_area_sq_in || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }} sq in
                                    </span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] text-slate-400 block uppercase">Converted</span>
                                    <span class="text-sm font-black text-white">
                                        {{ (areaDetailsModal.item?.calculated_area_sq_ft || 0).toFixed(2) }} sq ft
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Manual Area Override Section -->
                    <div class="bg-amber-50/60 border border-amber-200 rounded-2xl p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase text-amber-900 flex items-center gap-1.5">
                                <i class="fa-solid fa-pen-to-square text-amber-600"></i>
                                Manual Area Override
                            </span>
                            <span v-if="areaDetailsModal.item?.area_overridden" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-200 text-amber-900">
                                Currently Overridden
                            </span>
                        </div>

                        <p class="text-xs text-amber-800">
                            If this item uses custom non-standard cutting dimensions or irregular cuts, you can manually override the square inches or square feet below.
                        </p>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-amber-900 mb-1">Square Inches (sq in):</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    v-model.number="areaDetailsModal.overrideInputSqIn"
                                    @input="areaDetailsModal.overrideInputSqFt = Math.round((areaDetailsModal.overrideInputSqIn / 144) * 100) / 100"
                                    class="w-full text-xs font-mono font-bold py-2 px-3 bg-white border border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500"
                                    placeholder="e.g. 11664.00"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-amber-900 mb-1">Square Feet (sq ft):</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    v-model.number="areaDetailsModal.overrideInputSqFt"
                                    @input="areaDetailsModal.overrideInputSqIn = Math.round(areaDetailsModal.overrideInputSqFt * 144 * 100) / 100"
                                    class="w-full text-xs font-mono font-bold py-2 px-3 bg-white border border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500"
                                    placeholder="e.g. 81.00"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-1">
                            <button
                                v-if="areaDetailsModal.item?.area_overridden"
                                type="button"
                                @click="resetAreaToCalculated"
                                class="px-3 py-1.5 text-xs font-bold text-rose-700 bg-white border border-rose-300 hover:bg-rose-50 rounded-xl transition shadow-2xs"
                            >
                                <i class="fa-solid fa-rotate-left mr-1"></i>
                                Reset to Calculated Area
                            </button>
                            <button
                                type="button"
                                @click="applyAreaOverride"
                                class="px-4 py-1.5 text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition"
                            >
                                Apply Area Override
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="p-4 border-t border-slate-100 flex items-center justify-end bg-slate-50/50">
                    <button
                        type="button"
                        @click="closeAreaDetailsModal"
                        class="px-5 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-xl transition shadow-2xs"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- CHANGES SUMMARY MODAL                                    -->
        <!-- ======================================================== -->
        <div
            v-if="changesModal.isOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto"
            @click="closeChangesModal"
        >
            <div
                class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full max-h-[85vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150"
                @click.stop
            >
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                    <div>
                        <h4 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-list-check text-indigo-600"></i>
                            Changes Summary
                        </h4>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ changesModal.item?.product_name }} — {{ changesModal.item?.changes_summary?.length || 0 }} Modifications
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeChangesModal"
                        class="w-8 h-8 rounded-full bg-white hover:bg-slate-200 text-slate-500 flex items-center justify-center shadow-2xs transition"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="p-5 space-y-3 overflow-y-auto flex-1 custom-scroll">
                    <div
                        v-if="changesModal.item?.changes_summary && changesModal.item.changes_summary.length > 0"
                        class="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden bg-white shadow-2xs"
                    >
                        <div
                            v-for="(c, cIdx) in changesModal.item.changes_summary"
                            :key="cIdx"
                            class="p-3 hover:bg-slate-50 transition flex items-center justify-between gap-3"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-black text-slate-900">{{ c.field }}</span>
                                    <div class="flex items-center gap-2 text-xs font-mono font-bold">
                                        <span class="text-rose-600 line-through">{{ c.from }}</span>
                                        <i class="fa-solid fa-arrow-right text-[10px] text-slate-400"></i>
                                        <span class="text-emerald-700 font-black">{{ c.to }}</span>
                                    </div>
                                </div>
                                <div v-if="c.tooltip" class="text-[11px] text-slate-500 mt-0.5">
                                    {{ c.tooltip }}
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="revertSingleChange(changesModal.item, c)"
                                class="shrink-0 px-2 py-1 rounded-lg text-[10px] font-bold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 transition shadow-2xs flex items-center gap-1"
                                title="Revert this single change back to original"
                            >
                                <i class="fa-solid fa-rotate-left text-[9px]"></i> Revert
                            </button>
                        </div>
                    </div>

                    <div v-else class="text-center py-8 text-slate-400 text-xs italic">
                        No modifications made to this item.
                    </div>
                </div>

                <div class="p-4 border-t border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <button
                        v-if="changesModal.item?.changes_summary && changesModal.item.changes_summary.length > 0"
                        type="button"
                        @click="revertAllItemChanges(changesModal.item)"
                        class="px-3.5 py-2 text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-rotate-left"></i>
                        Revert All Changes
                    </button>
                    <div v-else></div>

                    <button
                        type="button"
                        @click="closeChangesModal"
                        class="px-4 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-xl transition shadow-2xs"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- ITEM PHOTOS & ATTACHMENTS MODAL                          -->
        <!-- ======================================================== -->
        <div
            v-if="itemPhotosModal.isOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
            @click="closeItemImagesModal"
        >
            <div
                class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-3xl w-full max-h-[90vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150"
                @click.stop
            >
                <!-- Header -->
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                    <div>
                        <h4 class="text-sm font-black text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-camera text-indigo-600"></i>
                            Item Photos &amp; Attachments
                        </h4>
                        <p class="text-xs text-slate-600 mt-0.5 truncate max-w-md font-bold">
                            {{ itemPhotosModal.item?.product_name }} — {{ itemPhotosModal.item?.images?.length || 0 }} Image(s)
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeItemImagesModal"
                        class="w-8 h-8 rounded-full bg-white hover:bg-slate-200 text-slate-600 flex items-center justify-center shadow-2xs transition"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <!-- Body -->
                <div class="p-5 overflow-y-auto flex-1 custom-scroll space-y-4">
                    <!-- Active Photo Preview -->
                    <div v-if="itemPhotosModal.item?.images && itemPhotosModal.item.images.length > 0" class="flex flex-col items-center">
                        <div class="relative w-full max-h-[50vh] flex items-center justify-center bg-slate-950 rounded-2xl p-2 overflow-hidden shadow-inner border border-slate-800">
                            <img
                                :src="itemPhotosModal.item.images[itemPhotosModal.activeIdx]?.path"
                                class="max-w-full max-h-[46vh] object-contain rounded-xl cursor-pointer"
                                @click="openLightboxByPath(itemPhotosModal.item.images[itemPhotosModal.activeIdx]?.path)"
                                title="Click to view full screen"
                            />
                            <span
                                v-if="itemPhotosModal.item.images[itemPhotosModal.activeIdx]?.is_primary"
                                class="absolute top-4 left-4 bg-emerald-600 text-white text-xs font-bold px-2 py-0.5 rounded-md shadow-md flex items-center gap-1"
                            >
                                <i class="fa-solid fa-star text-[10px]"></i> Primary Photo
                            </span>
                        </div>

                        <div class="w-full flex items-center justify-between mt-3 px-1">
                            <span class="text-xs font-bold text-slate-600 font-mono">
                                Image {{ itemPhotosModal.activeIdx + 1 }} of {{ itemPhotosModal.item.images.length }}
                            </span>
                            <a
                                :href="itemPhotosModal.item.images[itemPhotosModal.activeIdx]?.path"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl transition shadow-2xs"
                            >
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                <span>Open in New Tab</span>
                            </a>
                        </div>

                        <!-- Thumbnails strip -->
                        <div v-if="itemPhotosModal.item.images.length > 1" class="flex items-center gap-2 overflow-x-auto py-2 w-full custom-scroll mt-2">
                            <div
                                v-for="(img, idx) in itemPhotosModal.item.images"
                                :key="idx"
                                @click="itemPhotosModal.activeIdx = idx"
                                :class="[
                                    'w-16 h-16 rounded-xl overflow-hidden cursor-pointer border-2 transition shrink-0',
                                    itemPhotosModal.activeIdx === idx ? 'border-indigo-600 ring-2 ring-indigo-500/40 scale-105' : 'border-slate-200 opacity-70 hover:opacity-100 hover:border-slate-400'
                                ]"
                            >
                                <img :src="img.path" class="w-full h-full object-cover" />
                            </div>
                        </div>
                    </div>

                    <div v-else class="text-center py-12 text-slate-400 text-xs italic">
                        <i class="fa-regular fa-image text-3xl mb-2 block text-slate-300"></i>
                        No photos or attachments attached to this item.
                    </div>
                </div>

                <!-- Footer -->
                <div class="p-4 border-t border-slate-100 flex items-center justify-end bg-slate-50/50">
                    <button
                        type="button"
                        @click="closeItemImagesModal"
                        class="px-5 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-xl transition shadow-2xs"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- QUICK ADD TO LIBRARY MODAL                               -->
        <!-- ======================================================== -->
        <div
            v-if="quickAddLibraryModal.isOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
            @click="closeQuickAddLibraryModal"
        >
            <div
                class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden animate-in fade-in zoom-in-95 duration-150"
                @click.stop
            >
                <!-- Header -->
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                    <div>
                        <h4 class="text-sm font-black text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-book-bookmark text-indigo-600"></i>
                            {{ quickAddLibraryModal.pk_material_id ? 'Update Material Library Rate' : 'Material Library Catalog & Cost' }}
                        </h4>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Manage and sync catalog rate, SKU, and unit specifications with the reference library.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeQuickAddLibraryModal"
                        class="w-8 h-8 rounded-full bg-white hover:bg-slate-200 text-slate-600 flex items-center justify-center shadow-2xs transition"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <!-- Body -->
                <div class="p-5 space-y-3.5 text-xs">
                    <div>
                        <label class="block font-black text-slate-800 mb-1">Material / Accessory Label:</label>
                        <input
                            type="text"
                            v-model="quickAddLibraryModal.label"
                            class="w-full text-xs font-bold py-2 px-3 border border-slate-400 rounded-xl focus:ring-2 focus:ring-indigo-500 text-slate-950"
                            placeholder="e.g. Heavy Duty Grommets"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-black text-slate-800 mb-1">Catalog SKU (Optional):</label>
                            <input
                                type="text"
                                v-model="quickAddLibraryModal.sku"
                                class="w-full text-xs font-mono font-bold py-2 px-3 border border-slate-400 rounded-xl focus:ring-2 focus:ring-indigo-500 text-slate-950"
                                placeholder="e.g. ACC-GRM-01"
                            />
                        </div>
                        <div>
                            <label class="block font-black text-slate-800 mb-1">Unit Cost ($):</label>
                            <input
                                type="number"
                                step="0.0001"
                                min="0"
                                v-model.number="quickAddLibraryModal.cost"
                                class="w-full text-xs font-mono font-black py-2 px-3 border border-slate-400 rounded-xl focus:ring-2 focus:ring-indigo-500 text-slate-950"
                                placeholder="0.00"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-black text-slate-800 mb-1">Item Type:</label>
                            <select
                                v-model="quickAddLibraryModal.type"
                                class="w-full text-xs font-bold py-2 px-3 border border-slate-400 rounded-xl focus:ring-2 focus:ring-indigo-500 text-slate-950 bg-white"
                            >
                                <option value="accessory">Accessory / Hardware</option>
                                <option value="material">Material / Fabric</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-black text-slate-800 mb-1">UOM:</label>
                            <select
                                v-model="quickAddLibraryModal.uom"
                                class="w-full text-xs font-bold py-2 px-3 border border-slate-400 rounded-xl focus:ring-2 focus:ring-indigo-500 text-slate-950 bg-white"
                            >
                                <option value="each">each (per piece)</option>
                                <option value="sq_in">sq in (square inch)</option>
                                <option value="sq_ft">sq ft (square foot)</option>
                                <option value="linear_ft">linear ft</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="p-4 border-t border-slate-100 flex items-center justify-end gap-2 bg-slate-50/50">
                    <button
                        type="button"
                        @click="closeQuickAddLibraryModal"
                        class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="submitQuickAddMaterial"
                        :disabled="quickAddLibraryModal.saving"
                        class="px-5 py-2 text-xs font-black bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl shadow-xs transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-book-bookmark"></i>
                        <span>{{ quickAddLibraryModal.saving ? 'Saving...' : (quickAddLibraryModal.pk_material_id ? 'Update in Library' : 'Save to Library') }}</span>
                    </button>
            </div>
        </div>
    </div>


        <!-- ======================================================== -->
        <!-- ORDER COST COMPARISON MODAL (Ordered vs Validated BOM)   -->
        <!-- ======================================================== -->
        <div
            v-if="isCostComparisonModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4"
            @click="isCostComparisonModalOpen = false"
        >
            <div
                class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150"
                @click.stop
            >
                <!-- Header -->
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-600 text-white flex items-center justify-center shadow-xs">
                            <i class="fa-solid fa-scale-balanced text-lg"></i>
                        </div>
                        <div>
                            <h4 class="text-base font-black text-slate-900 flex items-center gap-2">
                                <span>Cost Comparison: Ordered vs. Validated</span>
                                <span class="text-xs px-2.5 py-0.5 rounded-full font-mono font-bold bg-indigo-100 text-indigo-800">
                                    #{{ orderNumber }}
                                </span>
                            </h4>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Verification of original customer ordered cost against calculated &amp; validated BOM specifications.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="isCostComparisonModalOpen = false"
                        class="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center transition"
                        title="Close comparison"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <!-- Body -->
                <div class="p-4 sm:p-6 overflow-y-auto custom-scroll space-y-6">
                    <!-- KPI Cards: Ordered vs Validated vs Overheads vs Variance -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                        <!-- Ordered Total -->
                        <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-2xl">
                            <span class="text-[10px] text-slate-500 font-bold uppercase block tracking-wider">Ordered Cost (DB)</span>
                            <div class="text-lg sm:text-xl font-black font-mono text-slate-900 mt-1">
                                $ {{ totalOrderedCost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                            <span class="text-[11px] text-slate-400 block mt-0.5">Original order source</span>
                        </div>

                        <!-- Validated Total -->
                        <div class="p-3.5 bg-emerald-50/60 border border-emerald-200 rounded-2xl">
                            <span class="text-[10px] text-emerald-800 font-bold uppercase block tracking-wider">Validated Items BOM</span>
                            <div class="text-lg sm:text-xl font-black font-mono text-emerald-950 mt-1">
                                $ {{ totalValidatedCost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                            <span class="text-[11px] text-emerald-700 font-medium block mt-0.5">{{ savedItemsCount }} / {{ bomItems.length }} items saved</span>
                        </div>

                        <!-- Overheads & Labor -->
                        <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-2xl">
                            <span class="text-[10px] text-slate-500 font-bold uppercase block tracking-wider">Overheads &amp; Labor</span>
                            <div class="text-lg sm:text-xl font-black font-mono text-slate-700 mt-1">
                                $ {{ computedBomCostsTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                            <span class="text-[11px] text-slate-400 block mt-0.5">{{ bomCosts.length }} cost line(s)</span>
                        </div>

                        <!-- Net Variance -->
                        <div
                            class="p-3.5 border rounded-2xl"
                            :class="[
                                Math.abs(costVariance) < 0.05
                                    ? 'bg-emerald-50 border-emerald-300 text-emerald-950'
                                    : (costVariance > 0
                                        ? 'bg-amber-50 border-amber-300 text-amber-950'
                                        : 'bg-sky-50 border-sky-300 text-sky-950')
                            ]"
                        >
                            <span class="text-[10px] font-bold uppercase block tracking-wider">
                                Net Variance ({{ costVariancePct > 0 ? '+' : '' }}{{ costVariancePct }}%)
                            </span>
                            <div class="text-lg sm:text-xl font-black font-mono mt-1">
                                {{ costVariance >= 0 ? '+$' : '-$' }} {{ Math.abs(costVariance).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                            <span class="text-[11px] font-bold block mt-0.5">
                                {{ Math.abs(costVariance) < 0.05 ? 'Exact Cost Match' : (costVariance > 0 ? 'Cost Overrun (+)' : 'Cost Savings (-)') }}
                            </span>
                        </div>
                    </div>

                    <!-- Grand Total Comparison Banner -->
                    <div
                        class="p-3.5 rounded-2xl border flex flex-wrap items-center justify-between gap-3 shadow-2xs"
                        :class="[
                            Math.abs(costVariance) < 0.05
                                ? 'bg-emerald-50/80 border-emerald-200 text-emerald-900'
                                : 'bg-indigo-50/80 border-indigo-200 text-indigo-900'
                        ]"
                    >
                        <div class="flex items-center gap-2">
                            <i
                                class="text-base"
                                :class="Math.abs(costVariance) < 0.05 ? 'fa-solid fa-circle-check text-emerald-600' : 'fa-solid fa-circle-info text-indigo-600'"
                            ></i>
                            <div class="text-xs">
                                <span class="font-bold">Total Final Order BOM Budget:</span>
                                <span class="font-mono font-black ml-1 text-sm">$ {{ grandTotalBOM.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</span>
                                <span class="text-slate-500 ml-1.5">(Includes $ {{ totalValidatedCost.toFixed(2) }} items + $ {{ computedBomCostsTotal.toFixed(2) }} overheads)</span>
                            </div>
                        </div>
                        <span
                            class="px-2.5 py-1 rounded-full text-xs font-black uppercase tracking-wider shadow-2xs"
                            :class="Math.abs(costVariance) < 0.05 ? 'bg-emerald-600 text-white' : 'bg-indigo-600 text-white'"
                        >
                            {{ Math.abs(costVariance) < 0.05 ? 'Perfect Match' : 'Ready to Route' }}
                        </span>
                    </div>

                    <!-- Item-by-Item Breakdown Table -->
                    <div class="space-y-2">
                        <h5 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-table-list text-indigo-600"></i>
                            <span>Item-by-Item Cost Variance Breakdown</span>
                        </h5>

                        <div class="border border-slate-200 rounded-2xl overflow-hidden shadow-2xs">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 font-mono text-[11px] uppercase">
                                        <tr>
                                            <th class="py-2.5 px-3 font-bold w-12 text-center">#</th>
                                            <th class="py-2.5 px-3 font-bold">Item Description</th>
                                            <th class="py-2.5 px-3 font-bold text-center w-16">Qty</th>
                                            <th class="py-2.5 px-3 font-bold text-right">Ordered Cost</th>
                                            <th class="py-2.5 px-3 font-bold text-right">Validated Cost</th>
                                            <th class="py-2.5 px-3 font-bold text-right">Variance ($ / %)</th>
                                            <th class="py-2.5 px-3 font-bold text-center w-24">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 font-mono">
                                        <tr
                                            v-for="(item, idx) in bomItems"
                                            :key="item.id"
                                            class="hover:bg-slate-50/70 transition"
                                        >
                                            <!-- Index -->
                                            <td class="py-3 px-3 text-center font-bold text-slate-400">
                                                #{{ idx + 1 }}
                                            </td>

                                            <!-- Description & SKU -->
                                            <td class="py-3 px-3">
                                                <div class="font-sans font-bold text-slate-900 truncate max-w-xs sm:max-w-sm" :title="item.product_name">
                                                    {{ item.product_name }}
                                                </div>
                                                <div v-if="item.sku" class="text-[10px] text-slate-500 font-mono">
                                                    SKU: {{ item.sku }}
                                                </div>
                                            </td>

                                            <!-- Qty -->
                                            <td class="py-3 px-3 text-center font-bold text-slate-800">
                                                {{ item.qty }}
                                            </td>

                                            <!-- Ordered Cost -->
                                            <td class="py-3 px-3 text-right">
                                                <div class="font-bold text-slate-900">
                                                    $ {{ (item.source_total_cost || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                                </div>
                                                <div class="text-[10px] text-slate-400">
                                                    $ {{ (item.source_unit_cost || (item.source_total_cost / (item.qty || 1)) || 0).toFixed(2) }}/pc
                                                </div>
                                            </td>

                                            <!-- Validated Cost -->
                                            <td class="py-3 px-3 text-right">
                                                <div class="font-bold text-emerald-900">
                                                    $ {{ (item.total_cost || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                                </div>
                                                <div class="text-[10px] text-slate-400">
                                                    $ {{ (item.unit_cost || 0).toFixed(2) }}/pc
                                                </div>
                                            </td>

                                            <!-- Variance -->
                                            <td class="py-3 px-3 text-right">
                                                <span
                                                    class="font-black text-xs"
                                                    :class="[
                                                        Math.abs((item.total_cost || 0) - (item.source_total_cost || 0)) < 0.01
                                                            ? 'text-slate-600'
                                                            : ((item.total_cost || 0) > (item.source_total_cost || 0) ? 'text-amber-700' : 'text-emerald-700')
                                                    ]"
                                                >
                                                    {{ ((item.total_cost || 0) - (item.source_total_cost || 0)) >= 0 ? '+$' : '-$' }}
                                                    {{ Math.abs((item.total_cost || 0) - (item.source_total_cost || 0)).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                                </span>
                                            </td>

                                            <!-- Status -->
                                            <td class="py-3 px-3 text-center">
                                                <span
                                                    v-if="item.saved_costing"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-black bg-emerald-100 text-emerald-800"
                                                >
                                                    <i class="fa-solid fa-circle-check text-emerald-600"></i> Saved
                                                </span>
                                                <span
                                                    v-else
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800"
                                                >
                                                    <i class="fa-solid fa-clock text-amber-600"></i> Pending
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="p-4 sm:p-5 border-t border-slate-100 flex items-center justify-between bg-slate-50/80 gap-3">
                    <button
                        type="button"
                        @click="isCostComparisonModalOpen = false"
                        class="px-4 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-xl transition shadow-2xs"
                    >
                        <i class="fa-solid fa-arrow-left mr-1"></i> Back to Items
                    </button>

                    <button
                        type="button"
                        @click="isCostComparisonModalOpen = false; handleSaveBOM(true);"
                        :disabled="isSavingBom"
                        class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs rounded-xl shadow-md transition flex items-center gap-2 ring-2 ring-emerald-500/30"
                    >
                        <i class="fa-solid fa-check-double"></i>
                        <span>Save &amp; Next (Finalize &amp; Route to Planning)</span>
                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Cost Conflict / Mismatch Finalization Reason Modal -->
        <div
            v-if="isConflictReasonModalOpen"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/55 backdrop-blur-[2px] p-4"
            @click.self="isConflictReasonModalOpen = false"
        >
            <div class="bg-white border border-rose-200 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">
                <div class="px-5 py-3.5 bg-rose-50 border-b border-rose-200 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-rose-600 text-white flex items-center justify-center text-sm">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-black text-rose-950 leading-tight">Cost Conflict Detected</h3>
                            <p class="text-[11px] text-rose-700 mt-0.5">A reason is required to finalize a mismatching cost.</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="isConflictReasonModalOpen = false"
                        class="w-7 h-7 rounded-lg text-rose-400 hover:text-rose-700 hover:bg-rose-100 flex items-center justify-center transition cursor-pointer"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="p-5 space-y-4">
                    <div class="grid grid-cols-3 gap-2 text-center">
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-[10px] font-bold uppercase text-slate-500">Order Total</div>
                            <div class="text-sm font-black font-mono text-slate-900 mt-0.5">
                                ${{ sourceOrderTotalForConflict.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                        </div>
                        <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200">
                            <div class="text-[10px] font-bold uppercase text-amber-700">Calculated BOM</div>
                            <div class="text-sm font-black font-mono text-amber-900 mt-0.5">
                                ${{ grandTotalBOM.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                        </div>
                        <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200">
                            <div class="text-[10px] font-bold uppercase text-rose-700">Variance</div>
                            <div class="text-sm font-black font-mono text-rose-700 mt-0.5">
                                {{ costConflictDiff >= 0 ? '+' : '' }}${{ costConflictDiff.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-800 mb-1.5">
                            Reason for Finalizing Mismatching Cost <span class="text-rose-600">*</span>
                        </label>
                        <textarea
                            v-model="costConflictReason"
                            rows="3"
                            placeholder="Explain why this cost difference is approved (this will be permanently recorded in the audit log)..."
                            class="w-full rounded-xl border border-slate-300 text-xs p-3 focus:outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-500"
                        ></textarea>
                    </div>
                </div>

                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="isConflictReasonModalOpen = false"
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 transition cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="submitFinalizeWithConflictReason"
                        :disabled="isSavingBom || !costConflictReason.trim()"
                        class="px-4 py-2 rounded-xl text-xs font-black bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white shadow-sm transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <i class="fa-solid" :class="isSavingBom ? 'fa-spinner fa-spin' : 'fa-check-double'"></i>
                        <span>Confirm &amp; Finalize with Reason</span>
                    </button>
                </div>
            </div>
        </div>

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
    background: #cbd5e1;
    border-radius: 9999px;
}
</style>
