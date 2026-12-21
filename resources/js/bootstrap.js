import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Automatically handle HTTP 419 (Page / Session Expired) and redirect to login
window.axios.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response && error.response.status === 419) {
            window.location.href = '/login';
        }
        return Promise.reject(error);
    }
);
