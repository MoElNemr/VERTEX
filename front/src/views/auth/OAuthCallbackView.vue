<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage } from '@ionic/vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { setBusinessId } from '@/services/storage';
import { useAuthStore } from '@/stores/auth';
import { AlertCircle, CheckCircle2, Loader2 } from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const loading = ref(true);
const errorMessage = ref('');
const fallbackBusinessId = ref(null);

onMounted(async () => {
  document.title = 'إتمام المصادقة - Vertex';

  const urlParams = new URLSearchParams(window.location.search);
  const code = String(route.query.code || urlParams.get('code') || '').trim();
  const errorQuery = String(route.query.error || urlParams.get('error') || '').trim();

  if (errorQuery) {
    loading.value = false;
    errorMessage.value = errorQuery;
    showToast(errorQuery, 'error');
    return;
  }

  if (!code) {
    loading.value = false;
    errorMessage.value = 'لم يتم استلام رمز المصادقة المطلوب.';
    return;
  }

  try {
    const { data } = await api.post('/oauth/exchange', { code });
    const payload = data?.data || {};
    const message = data?.message || payload.message || 'تمت العملية بنجاح.';

    if (payload.flow === 'login' && payload.token) {
      await authStore.setSession(payload.token, payload.bootstrap);
      showToast(message);
      if (authStore.isSuperAdmin) {
        await router.replace({ name: 'admin.overview' });
      } else if (authStore.isTeam) {
        await router.replace({ name: 'inbox.index' });
      } else {
        await router.replace({ name: 'dashboard' });
      }
      return;
    }

    if (payload.flow === 'meta_channel' || payload.flow === 'tiktok_channel') {
      if (payload.business_id) {
        await setBusinessId(payload.business_id);
      }
      if (authStore.token) {
        try {
          await authStore.fetchBootstrap();
        } catch {
          // ignore if token bootstrap refresh fails transiently
        }
      }
      showToast(message);
      await router.replace({
        name: 'channels.index',
        params: { businessId: payload.business_id },
        query: payload.select_meta_asset ? { select_meta_asset: '1' } : {},
      });
      return;
    }

    if (payload.flow === 'fawry') {
      if (authStore.token) {
        try {
          await authStore.fetchBootstrap();
        } catch {
          // ignore
        }
      }
      showToast(message, payload.payment_status === 'PAID' ? 'success' : 'info');
      await router.replace({
        name: 'subscription.index',
        query: {
          status: payload.payment_status || '',
          ref: payload.ref || '',
        },
      });
      return;
    }

    showToast(message);
    await router.replace(authStore.isAuthenticated ? { name: 'dashboard' } : { name: 'login' });
  } catch (err) {
    const errPayload = err?.response?.data?.data || {};
    if (errPayload.business_id) {
      fallbackBusinessId.value = errPayload.business_id;
    }
    errorMessage.value = err?.response?.data?.message || 'انتهت صلاحية رمز المصادقة أو تعذر إتمام العملية.';
    showToast(errorMessage.value, 'error');
  } finally {
    loading.value = false;
  }
});
</script>

<template>
  <ion-page>
    <ion-content :fullscreen="true">
      <GuestLayout>
        <div class="py-6 text-center space-y-4">
          <template v-if="loading">
            <div class="w-12 h-12 rounded-2xl bg-blue-600/20 border border-blue-500/30 text-blue-400 flex items-center justify-center mx-auto">
              <Loader2 class="w-6 h-6 animate-spin" />
            </div>
            <h2 class="text-base font-bold text-white">جاري التحقق وإتمام الاتصال...</h2>
            <p class="text-xs text-slate-400">يرجى الانتظار لحظات حتى يتم توجيهك تلقائياً.</p>
          </template>

          <template v-else-if="errorMessage">
            <div class="w-12 h-12 rounded-2xl bg-rose-500/20 border border-rose-500/30 text-rose-400 flex items-center justify-center mx-auto">
              <AlertCircle class="w-6 h-6" />
            </div>
            <h2 class="text-base font-bold text-white">تعذر إتمام المصادقة</h2>
            <p class="text-xs text-rose-300 leading-relaxed">{{ errorMessage }}</p>

            <div class="pt-3 flex flex-wrap items-center justify-center gap-2">
              <router-link
                v-if="fallbackBusinessId"
                :to="{ name: 'channels.index', params: { businessId: fallbackBusinessId } }"
                class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition"
              >
                العودة لإعدادات القنوات
              </router-link>
              <router-link
                :to="authStore.isAuthenticated ? { name: 'dashboard' } : { name: 'login' }"
                class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold transition"
              >
                {{ authStore.isAuthenticated ? 'العودة للوحة التحكم' : 'العودة لتسجيل الدخول' }}
              </router-link>
            </div>
          </template>

          <template v-else>
            <div class="w-12 h-12 rounded-2xl bg-emerald-500/20 border border-emerald-500/30 text-emerald-400 flex items-center justify-center mx-auto">
              <CheckCircle2 class="w-6 h-6" />
            </div>
            <p class="text-xs text-slate-300">تمت المصادقة بنجاح، جاري التوجيه...</p>
          </template>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
