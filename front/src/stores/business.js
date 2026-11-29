import { defineStore } from 'pinia';
import api from '@/services/api';
import { setBusinessId } from '@/services/storage';
import { useAuthStore } from './auth';

export const useBusinessStore = defineStore('business', {
  state: () => ({
    switchingId: null,
  }),

  actions: {
    async switchBusiness(businessId) {
      if (!businessId || this.switchingId) return null;
      this.switchingId = businessId;
      try {
        await setBusinessId(businessId);
        const { data } = await api.post(`/businesses/${businessId}/switch`);
        const authStore = useAuthStore();
        if (data?.data?.bootstrap) {
          await authStore.applyBootstrap(data.data.bootstrap);
        }
        return data.data;
      } finally {
        this.switchingId = null;
      }
    },
  },
});
