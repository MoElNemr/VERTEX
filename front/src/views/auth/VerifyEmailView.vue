<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonContent, IonPage } from '@ionic/vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const authStore = useAuthStore();

const processing = ref(false);
const verificationLinkSent = ref(false);

onMounted(() => {
  document.title = 'تأكيد البريد الإلكتروني - Vertex';
});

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
        <div class="mb-4 text-xs text-slate-300 leading-relaxed">
          شكراً لتسجيلك! يرجى تأكيد بريدك الإلكتروني عبر الرابط المرسل إليك. إذا لم يصلك البريد، يمكنك طلب إرسال رابط جديد.
        </div>

        <div
          v-if="verificationLinkSent"
          class="mb-4 text-xs font-semibold text-emerald-400"
        >
          تم إرسال رابط تأكيد جديد إلى بريدك الإلكتروني المسجل.
        </div>

        <form @submit.prevent="submit">
          <div class="mt-4 flex items-center justify-between gap-3">
            <PrimaryButton :disabled="processing">
              إعادة إرسال رابط التأكيد
            </PrimaryButton>

            <button
              type="button"
              @click="handleLogout"
              class="text-xs text-slate-400 underline hover:text-white transition cursor-pointer"
            >
              تسجيل الخروج
            </button>
          </div>
        </form>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
