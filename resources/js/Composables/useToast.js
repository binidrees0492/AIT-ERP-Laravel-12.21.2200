import { ref } from 'vue';

const toasts = ref([]);
let nextId = 1;

export function useToast() {
    const add = (toast) => {
        const id = nextId++;
        const duration = toast.duration ?? 4000;
        const newToast = {
            id,
            type: toast.type || 'info', // 'success', 'error', 'warning', 'info'
            title: toast.title || '',
            message: toast.message || '',
            duration,
        };
        toasts.value.push(newToast);

        if (duration > 0) {
            setTimeout(() => {
                remove(id);
            }, duration);
        }
        return id;
    };

    const remove = (id) => {
        const idx = toasts.value.findIndex(t => t.id === id);
        if (idx !== -1) {
            toasts.value.splice(idx, 1);
        }
    };

    const success = (titleOrMsg, message = '', duration = 4000) => {
        return add({
            type: 'success',
            title: message ? titleOrMsg : 'Success',
            message: message || titleOrMsg,
            duration,
        });
    };

    const error = (titleOrMsg, message = '', duration = 5000) => {
        return add({
            type: 'error',
            title: message ? titleOrMsg : 'Error',
            message: message || titleOrMsg,
            duration,
        });
    };

    const warning = (titleOrMsg, message = '', duration = 4500) => {
        return add({
            type: 'warning',
            title: message ? titleOrMsg : 'Warning',
            message: message || titleOrMsg,
            duration,
        });
    };

    const info = (titleOrMsg, message = '', duration = 4000) => {
        return add({
            type: 'info',
            title: message ? titleOrMsg : 'Notification',
            message: message || titleOrMsg,
            duration,
        });
    };

    return {
        toasts,
        add,
        remove,
        success,
        error,
        warning,
        info,
    };
}
