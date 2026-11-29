<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import { MailCheck } from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const processing = ref(false);
const verificationLinkSent = ref(false);

function setPageTitle() {
  document.title = 'تأكيد البريد الإلكتروني - Vertex';
}

onIonViewWillEnter(setPageTitle);
onMounted(setPageTitle);

async function submit() {
  processing.value = true;
  try {
    const { data } = await api.post('/auth/email/verification-notification');
    if (data?.data?.already_verified) {
      showToast(data.message || 'البريد الإلكتروني موثق بالفعل.');
      await router.replace({ name: 'dashboard' });
      return;
    }
    verificationLinkSent.value = true;
    showToast(data?.message || 'تم إرسال رابط التفعيل إلى بريدك الإلكتروني.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر إعادة إرسال رابط التأكيد.', 'error');
  } finally {
    processing.value = false;
  }
}

async function handleLogout() {
  await authStore.logout();
  await router.replace({ name: 'login' });
}
</script>

<template>
  <ion-page>
    <ion-content :fullscreen="true">
      <GuestLayout>
        <div class="mb-5 text-center space-y-2">
          <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-[var(--accent-primary)] flex items-center justify-center mx-auto">
            <MailCheck class="w-6 h-6" aria-hidden="true" />
          </div>
          <h1 class="text-xl font-bold text-[var(--text-primary)] tracking-tight">تأكيد البريد الإلكتروني</h1>
          <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
            شكراً لتسجيلك! يرجى تأكيد بريدك الإلكتروني عبر الرابط المرسل إليك. إذا لم يصلك البريد، يمكنك طلب إرسال رابط جديد.
          </p>
        </div>

        <div
          v-if="verificationLinkSent"
          role="status"
          class="mb-4 p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-sm font-semibold text-emerald-700 dark:text-emerald-300 text-center"
        >
          تم إرسال رابط تأكيد جديد إلى بريدك الإلكتروني المسجل.
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <PrimaryButton :loading="processing" :disabled="processing" class="flex-1">
              إعادة إرسال رابط التأكيد
            </PrimaryButton>

            <BaseButton type="button" variant="secondary" @click="handleLogout">
              تسجيل الخروج
            </BaseButton>
          </div>
        </form>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
