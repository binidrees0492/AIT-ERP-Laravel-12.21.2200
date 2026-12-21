import { ref } from 'vue';

const confirmState = ref({
    isOpen: false,
    title: 'Confirm Action',
    message: 'Are you sure you want to proceed?',
    confirmText: 'Confirm',
    cancelText: 'Cancel',
    variant: 'danger', // 'danger', 'warning', 'primary', 'info'
    requireInput: false,
    inputPlaceholder: '',
    expectedInput: '',
    inputValue: '',
    resolve: null,
});

export function useConfirm() {
    const ask = (options = {}) => {
        return new Promise((resolve) => {
            confirmState.value = {
                isOpen: true,
                title: options.title || 'Confirm Action',
                message: options.message || 'Are you sure you want to proceed?',
                confirmText: options.confirmText || 'Confirm',
                cancelText: options.cancelText || 'Cancel',
                variant: options.variant || 'danger',
                requireInput: Boolean(options.requireInput),
                inputPlaceholder: options.inputPlaceholder || '',
                expectedInput: options.expectedInput || '',
                inputValue: '',
                resolve,
            };
        });
    };

    const accept = () => {
        if (confirmState.value.requireInput && confirmState.value.expectedInput) {
            if (confirmState.value.inputValue.trim().toUpperCase() !== confirmState.value.expectedInput.toUpperCase()) {
                return;
            }
        }
        if (confirmState.value.resolve) {
            confirmState.value.resolve(confirmState.value.requireInput ? confirmState.value.inputValue : true);
        }
        confirmState.value.isOpen = false;
    };

    const cancel = () => {
        if (confirmState.value.resolve) {
            confirmState.value.resolve(false);
        }
        confirmState.value.isOpen = false;
    };

    return {
        confirmState,
        ask,
        accept,
        cancel,
    };
}
