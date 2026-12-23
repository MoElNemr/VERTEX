import { defineStore } from 'pinia';
import api from '@/services/api';
import { connectEcho, disconnectEcho } from '@/services/echo';
import { unregisterPushNotifications } from '@/services/pushNotifications';
import {
  clearSessionStorage,
  hydrateStorage,
  setBusinessId,
  setToken,
} from '@/services/storage';

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: null,
    user: null,
    isOwner: false,
    isTeam: false,
    role: 'agent',
    isSuperAdmin: false,
    canManageTeam: false,
    canManageChannels: false,
    canManageBusinesses: false,
    canViewAllConversations: false,
    businesses: [],
    currentBusiness: null,
    hasAi: false,
    subscriptionState: { is_active: true, is_read_only: false },
    wallet: { balance: 0, free_ai_balance: 0, total_ai_available: 0, currency: 'EGP' },
    unreadNotificationsCount: 0,
    notificationPreferences: {
      messages: true,
      escalations: true,
      orders: true,
      billing: true,
      broadcasts: true,
    },
    messageQuota: null,
    googleAuthEnabled: false,
    announcement: { enabled: false, text: '', type: 'info' },
    bootstrapped: false,
    loading: false,
  }),

  getters: {
    isAuthenticated: (state) => Boolean(state.token && state.user),
    isReadOnly: (state) => Boolean(state.subscriptionState?.is_read_only),
  },

  actions: {
    async init() {
      if (this.bootstrapped) return;
      this.loading = true;
      try {
        const { token } = await hydrateStorage();
        if (token) {
          this.token = token;
          await this.fetchBootstrap();
          connectEcho(token);
        }
      } catch {
        await this.clearAuth();
      } finally {
        this.bootstrapped = true;
        this.loading = false;
      }
    },

    async applyBootstrap(payload) {
      if (!payload) return;
      const auth = payload.auth || {};
      this.user = auth.user || null;
      this.isOwner = Boolean(auth.is_owner);
      this.isTeam = Boolean(auth.is_team);
      this.role = auth.role || 'agent';
      this.isSuperAdmin = Boolean(auth.is_super_admin);
      this.canManageTeam = Boolean(auth.can_manage_team);
      this.canManageChannels = Boolean(auth.can_manage_channels);
      this.canManageBusinesses = Boolean(auth.can_manage_businesses);
      this.canViewAllConversations = Boolean(auth.can_view_all_conversations);
      this.businesses = payload.businesses || [];
      this.currentBusiness = payload.currentBusiness || null;
      this.hasAi = Boolean(payload.has_ai);
      this.subscriptionState = payload.subscription_state || { is_active: true, is_read_only: false };
      this.wallet = payload.wallet || { balance: 0, free_ai_balance: 0, total_ai_available: 0, currency: 'EGP' };
      this.unreadNotificationsCount = Number(payload.unread_notifications_count ?? this.unreadNotificationsCount ?? 0);
      if (payload.notification_preferences) {
        this.notificationPreferences = payload.notification_preferences;
      }
      this.messageQuota = payload.message_quota || null;
      this.googleAuthEnabled = Boolean(payload.google_auth_enabled);
      this.announcement = payload.announcement || { enabled: false, text: '', type: 'info' };

      if (this.currentBusiness?.id) {
        await setBusinessId(this.currentBusiness.id);
      }
    },

    async setSession(token, bootstrapPayload = null) {
      this.token = token;
      await setToken(token);
      if (bootstrapPayload) {
        await this.applyBootstrap(bootstrapPayload);
      } else {
        await this.fetchBootstrap();
      }
      connectEcho(token);
      this.bootstrapped = true;
    },

    async fetchBootstrap() {
      const { data } = await api.get('/bootstrap');
      await this.applyBootstrap(data.data);
      return data.data;
    },

    markReadOnly() {
      this.subscriptionState = {
        is_active: false,
        is_read_only: true,
      };
    },

    async clearAuth() {
      this.token = null;
      this.user = null;
      this.isOwner = false;
      this.isTeam = false;
      this.role = 'agent';
      this.isSuperAdmin = false;
      this.canManageTeam = false;
      this.canManageChannels = false;
      this.canManageBusinesses = false;
      this.canViewAllConversations = false;
      this.businesses = [];
      this.currentBusiness = null;
      this.messageQuota = null;
      this.wallet = { balance: 0, free_ai_balance: 0, total_ai_available: 0, currency: 'EGP' };
      this.unreadNotificationsCount = 0;
      this.announcement = { enabled: false, text: '', type: 'info' };
      this.subscriptionState = { is_active: true, is_read_only: false };
      disconnectEcho();
      await clearSessionStorage();
    },

    async logout() {
      try {
        if (this.token) {
          await unregisterPushNotifications();
          await api.post('/auth/logout');
        }
      } catch {
        // ignore network errors on logout
      } finally {
        await this.clearAuth();
      }
    },
  },
});
