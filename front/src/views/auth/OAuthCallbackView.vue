<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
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

function setPageTitle() {
  document.title = 'إتمام المصادقة - Vertex';
}

onIonViewWillEnter(setPageTitle);

onMounted(async () => {
  setPageTitle();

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
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/35 text-[var(--accent-primary)] flex items-center justify-center mx-auto">
              <Loader2 class="w-6 h-6 animate-spin" aria-hidden="true" />
            </div>
            <h1 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">جاري التحقق وإتمام الاتصال...</h1>
            <p class="text-sm text-[var(--text-secondary)]">يرجى الانتظار لحظات حتى يتم توجيهك تلقائياً.</p>
          </template>

          <template v-else-if="errorMessage">
            <div class="w-12 h-12 rounded-2xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/35 text-rose-600 dark:text-rose-400 flex items-center justify-center mx-auto">
              <AlertCircle class="w-6 h-6" aria-hidden="true" />
            </div>
            <h1 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">تعذر إتمام المصادقة</h1>
            <p role="alert" class="text-sm text-rose-600 dark:text-rose-300 leading-relaxed">{{ errorMessage }}</p>

            <div class="pt-3 flex flex-wrap items-center justify-center gap-2.5">
              <router-link
                v-if="fallbackBusinessId"
                :to="{ name: 'channels.index', params: { businessId: fallbackBusinessId } }"
                class="min-h-[44px] inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white text-sm font-semibold transition"
              >
                العودة لإعدادات القنوات
              </router-link>
              <router-link
                :to="authStore.isAuthenticated ? { name: 'dashboard' } : { name: 'login' }"
                class="min-h-[44px] inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] border border-[var(--border-strong)] text-[var(--text-primary)] text-sm font-semibold transition"
              >
                {{ authStore.isAuthenticated ? 'العودة للوحة التحكم' : 'العودة لتسجيل الدخول' }}
              </router-link>
            </div>
          </template>

          <template v-else>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/35 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mx-auto">
              <CheckCircle2 class="w-6 h-6" aria-hidden="true" />
            </div>
            <p class="text-sm text-[var(--text-primary)] font-medium">تمت المصادقة بنجاح، جاري التوجيه...</p>
          </template>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
