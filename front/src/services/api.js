import axios from 'axios';
import { getBusinessIdSync, getTokenSync } from './storage';
import { showToast } from './notifications';

export function getApiBaseUrl() {
  return (import.meta.env.VITE_API_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
}

const api = axios.create({
  baseURL: `${getApiBaseUrl()}/api/v1`,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

let handlers = {
  onUnauthorized: null,
  onReadOnly: null,
  onAccountDisabled: null,
  onAccountSuspended: null,
};

export function registerApiHandlers(newHandlers) {
  handlers = { ...handlers, ...newHandlers };
}

api.interceptors.request.use((config) => {
  const token = getTokenSync();
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  const businessId = getBusinessIdSync();
  if (businessId) {
    config.headers['X-Business-Id'] = String(businessId);
  }

  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error?.response?.status;
    const code = error?.response?.data?.code;
    const message = error?.response?.data?.message || error?.response?.data?.error;
    const requestUrl = String(error?.config?.url || '');

    if (status === 401) {
      if (!requestUrl.includes('/auth/logout')) {
        handlers.onUnauthorized?.();
      }
    } else if (code === 'SUBSCRIPTION_READ_ONLY' || (status === 402 && !code)) {
      handlers.onReadOnly?.();
      if (message) {
        showToast(message, 'warning');
      }
    } else if (status === 402 && code === 'INSUFFICIENT_WALLET_BALANCE') {
      if (message) {
        showToast(message, 'warning');
      }
    } else if (status === 403 && code === 'ACCOUNT_DISABLED') {
      showToast(message || 'تم تعطيل حسابك.', 'error');
      handlers.onAccountDisabled?.();
    } else if (status === 403 && code === 'ACCOUNT_SUSPENDED') {
      showToast(message || 'تم إيقاف حسابك.', 'error');
      handlers.onAccountSuspended?.();
    } else if (status === 403 && code === 'BUSINESS_SUSPENDED') {
      showToast(message || 'تم إيقاف هذا المتجر مؤقتاً.', 'error');
    } else if (status === 503 && code === 'MAINTENANCE_MODE') {
      showToast(message || 'المنصة في وضع الصيانة المؤقتة حالياً.', 'warning');
    }

    return Promise.reject(error);
  }
);

export default api;
