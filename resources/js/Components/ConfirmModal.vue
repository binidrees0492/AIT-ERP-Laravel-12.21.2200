<script setup>
import { computed } from 'vue';
import { useConfirm } from '@/Composables/useConfirm';

const props = defineProps({
    show: {
        type: Boolean,
        default: null,
    },
    title: {
        type: String,
        default: '',
    },
    message: {
        type: String,
        default: '',
    },
    confirmText: {
        type: String,
        default: '',
    },
    confirmButtonText: {
        type: String,
        default: '',
    },
    cancelText: {
        type: String,
        default: '',
    },
    type: {
        type: String,
        default: '',
    },
    variant: {
        type: String,
        default: '',
    },
    closeOnConfirm: {
        type: Boolean,
        default: true,
    },
    confirmDisabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['confirm', 'cancel', 'close', 'update:show']);

const { confirmState, accept, cancel } = useConfirm();

const isPropDriven = computed(() => props.show !== null && props.show !== undefined);

const isModalOpen = computed(() => {
    if (isPropDriven.value) {
        return Boolean(props.show);
    }
    return Boolean(confirmState.value.isOpen);
});

const resolvedTitle = computed(() => {
    if (props.title) return props.title;
    return confirmState.value.title || 'Confirm Action';
});

const resolvedMessage = computed(() => {
    if (props.message) return props.message;
    return confirmState.value.message || 'Are you sure you want to proceed?';
});

const resolvedConfirmText = computed(() => {
    return props.confirmText || props.confirmButtonText || confirmState.value.confirmText || 'Confirm';
});

const resolvedCancelText = computed(() => {
    return props.cancelText || confirmState.value.cancelText || 'Cancel';
});

const resolvedVariant = computed(() => {
    return props.type || props.variant || confirmState.value.variant || 'primary';
});

const isInputValid = computed(() => {
    if (props.confirmDisabled) {
        return false;
    }
    if (isPropDriven.value) {
        return true;
    }
    if (!confirmState.value.requireInput || !confirmState.value.expectedInput) {
        return true;
    }
    return confirmState.value.inputValue.trim().toUpperCase() === confirmState.value.expectedInput.toUpperCase();
});

const getHeaderIcon = computed(() => {
    switch (resolvedVariant.value) {
        case 'danger':
            return {
                icon: 'fa-solid fa-triangle-exclamation',
                bg: 'bg-rose-50 text-rose-600 border border-rose-200',
                btn: 'bg-rose-600 hover:bg-rose-700 text-white shadow-rose-600/20',
            };
        case 'warning':
            return {
                icon: 'fa-solid fa-circle-exclamation',
                bg: 'bg-amber-50 text-amber-600 border border-amber-200',
                btn: 'bg-amber-600 hover:bg-amber-700 text-white shadow-amber-600/20',
            };
        case 'info':
            return {
                icon: 'fa-solid fa-circle-info',
                bg: 'bg-sky-50 text-sky-600 border border-sky-200',
                btn: 'bg-sky-600 hover:bg-sky-700 text-white shadow-sky-600/20',
            };
        case 'primary':
        default:
            return {
                icon: 'fa-solid fa-circle-question',
                bg: 'bg-indigo-50 text-indigo-600 border border-indigo-200',
                btn: 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-indigo-600/20',
            };
    }
});

const handleAccept = () => {
    if (isPropDriven.value) {
        emit('confirm');
        if (props.closeOnConfirm) {
            emit('close');
            emit('update:show', false);
        }
    } else {
        accept();
    }
};

const handleCancel = () => {
    if (isPropDriven.value) {
        emit('cancel');
        emit('close');
        emit('update:show', false);
    } else {
        cancel();
    }
};
</script>

<template>
    <div 
        v-if="isModalOpen"
        class="fixed inset-0 z-[9999999] flex items-center justify-center p-4 overflow-y-auto bg-black/60 backdrop-blur-sm select-none"
        @click.self="handleCancel"
    >
        <div class="relative w-full max-w-md bg-white border border-slate-200 rounded-3xl p-6 shadow-2xl transition-all animate-in fade-in zoom-in-95 duration-200 space-y-5">
            <!-- Icon & Header -->
            <div class="flex items-start gap-4">
                <div :class="['w-12 h-12 rounded-2xl flex items-center justify-center flex-shrink-0 text-xl', getHeaderIcon.bg]">
                    <i :class="getHeaderIcon.icon"></i>
                </div>

                <div class="flex-1 min-w-0">
                    <h3 class="text-base font-bold text-slate-900">
                        {{ resolvedTitle }}
                    </h3>
                    <p class="text-xs text-slate-600 mt-1 leading-relaxed whitespace-pre-line">
                        {{ resolvedMessage }}
                    </p>
                </div>
            </div>

            <!-- Optional Custom Content (Slot) -->
            <div v-if="$slots.default" class="pt-2">
                <slot />
            </div>

            <!-- Optional Confirmation Input (for composable requireInput) -->
            <div v-if="!isPropDriven && confirmState.requireInput" class="space-y-2 pt-2 border-t border-slate-100">
                <label class="block text-xs font-semibold text-slate-700">
                    Type <code class="font-mono px-1.5 py-0.5 rounded bg-slate-100 text-rose-600 font-bold border border-slate-200">{{ confirmState.expectedInput }}</code> below to verify:
                </label>
                <input 
                    v-model="confirmState.inputValue"
                    type="text"
                    :placeholder="confirmState.inputPlaceholder || confirmState.expectedInput"
                    @keyup.enter="isInputValid && handleAccept()"
                    class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 font-mono tracking-wider focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                    autofocus
                />
            </div>

            <!-- Modal Action Buttons -->
            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button
                    type="button"
                    @click="handleCancel"
                    class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer"
                >
                    {{ resolvedCancelText }}
                </button>

                <button
                    type="button"
                    :disabled="!isInputValid"
                    @click="handleAccept"
                    :class="[
                        'px-5 py-2 text-xs font-bold rounded-xl transition shadow-md flex items-center gap-1.5 cursor-pointer',
                        getHeaderIcon.btn,
                        !isInputValid ? 'opacity-40 cursor-not-allowed' : ''
                    ]"
                >
                    <i class="fa-solid fa-check text-xs"></i>
                    {{ resolvedConfirmText }}
                </button>
            </div>
        </div>
    </div>
</template>
