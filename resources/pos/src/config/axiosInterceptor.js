import {Tokens, errorMessage} from '../constants';
import {environment} from './environment'
import Cookies from 'js-cookie';
import {bumpBurstGuardAuthEpoch} from './requestBurstGuard';

export default {
    setupInterceptors: (axios, isToken = false, isFormData = false) => {
        axios.interceptors.request.use((config) => {
                if (isToken) {
                    return config;
                }
                let isToken = Cookies.get('authToken');
                if (isToken) {
                    config.headers['Authorization'] = `Bearer ${isToken}`;
                }
                if (!isToken) {
                    if (!window.location.href.includes('login') && !window.location.href.includes('reset-password') && !window.location.href.includes('forgot-password') && !window.location.href.includes('register')) {
                        window.location.href = environment.URL + '/login';
                    }
                }
                if (isFormData || (typeof FormData !== 'undefined' && config.data instanceof FormData)) {
                    config.headers['Content-Type'] = 'multipart/form-data';
                }
                return config;
            },
            (error) => {
                return Promise.reject(error);
            }
        );
        axios.interceptors.response.use(
            response => successHandler(response),
            error => errorHandler(error)
        );
        const errorHandler = (error) => {
            const status = error?.response?.status;
            const message = error?.response?.data?.message;

            if (status === 401
                || message === errorMessage.TOKEN_NOT_PROVIDED
                || message === errorMessage.TOKEN_INVALID
                || message === errorMessage.TOKEN_INVALID_SIGNATURE
                || message === errorMessage.TOKEN_EXPIRED) {
                bumpBurstGuardAuthEpoch();
                localStorage.removeItem(Tokens.ADMIN);
                localStorage.removeItem(Tokens.USER);
                localStorage.removeItem(Tokens.GET_PERMISSIONS);
                if (!window.location.href.includes('login') && !window.location.href.includes('reset-password') && !window.location.href.includes('forgot-password') && !window.location.href.includes('register')) {
                    window.location.href = environment.URL + '/login';
                }
                return Promise.reject(error);
            }

            // Surface structured Phase 5A/5B subscription & quota events without reload loops
            const errorCode = error?.response?.data?.error_code;
            if (status === 403 && errorCode === 'QUOTA_EXCEEDED') {
                window.dispatchEvent(new CustomEvent('subscription:quota-exceeded', { detail: error.response.data }));
            } else if (status === 403 && (errorCode === 'SUBSCRIPTION_READ_ONLY' || errorCode === 'SUBSCRIPTION_RESTRICTED')) {
                window.dispatchEvent(new CustomEvent('subscription:lifecycle-sync', {
                    detail: {
                        accessMode: error.response.data.access_mode || null,
                        lifecycleState: error.response.data.lifecycle_state || null,
                        errorCode,
                        message: error.response.data.message || null,
                    },
                }));
            }

            // HTTP 403, 404, 422, 500, and network/timeout errors must be returned to the calling component
            // and must NEVER trigger window.location.href or a dashboard reload loop.
            return Promise.reject(error);
        };
        const successHandler = (response) => {
            const headers = response?.headers || {};
            const accessMode = headers['x-subscription-access-mode'];
            const lifecycleState = headers['x-subscription-lifecycle-state'];
            if (accessMode || lifecycleState) {
                window.dispatchEvent(new CustomEvent('subscription:lifecycle-sync', {
                    detail: {
                        accessMode: accessMode || null,
                        lifecycleState: lifecycleState || null,
                        errorCode: null,
                        message: null,
                    },
                }));
            }
            return response;
        };
    }
};
