<script setup>
import OrderWorkstationModal from '@/Components/OrderWorkstationModal.vue';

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
        default: 'workflow',
    },
});

const emit = defineEmits(['close', 'updated']);
</script>

<template>
    <OrderWorkstationModal
        :show="show"
        :order-number="orderNumber"
        :initial-tab="initialTab"
        @close="emit('close')"
        @updated="emit('updated')"
    />
</template>
