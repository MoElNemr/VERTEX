<script setup>
import { onMounted, ref } from 'vue';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { ArrowRight, Mail, Send } from 'lucide-vue-next';

const email = ref('');
const statusMessage = ref('');
const processing = ref(false);
const errors = ref({});

function setPageTitle() {
  document.title = 'استعادة كلمة المرور - Vertex';
}

onIonViewWillEnter(setPageTitle);
onMounted(setPageTitle);

async function submit() {
  processing.value = true;
  errors.value = {};
  statusMessage.value = '';
  try {
    const { data } = await api.post('/auth/forgot-password', { email: email.value });
    statusMessage.value = data?.message || 'تم إرسال رابط استعادة كلمة المرور إلى بريدك الإلكتروني.';
    showToast(statusMessage.value);
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر إرسال رابط الاستعادة.', 'error');
    }
  } finally {
    processing.value = false;
  }
}
</script>

<template>
  <ion-page>
    <ion-content :fullscreen="true">
      <GuestLayout>
        <div class="mb-6 text-center">
          <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">استعادة كلمة المرور</h1>
          <p class="text-sm text-[var(--text-secondary)] mt-1.5 leading-relaxed">
            أدخل بريدك الإلكتروني وسنرسل لك رابطاً آمناً لإعادة تعيين كلمة المرور
          </p>
        </div>

        <div
          v-if="statusMessage"
          role="status"
          class="mb-4 p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-sm font-semibold text-emerald-700 dark:text-emerald-300 text-center leading-relaxed"
        >
          {{ statusMessage }}
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <label for="email" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
              البريد الإلكتروني
            </label>
            <div class="relative">
              <Mail class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                id="email"
                v-model="email"
                type="email"
                required
                autofocus
                autocomplete="username"
                placeholder="name@company.com"
                class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
              />
            </div>
            <InputError :message="errors.email" />
          </div>

          <BaseButton type="submit" variant="primary" size="md" :loading="processing" block>
            <Send v-if="!processing" class="w-4 h-4" aria-hidden="true" />
            <span>إرسال رابط إعادة التعيين</span>
          </BaseButton>
        </form>

        <div class="mt-6 pt-5 border-t border-[var(--border-subtle)] text-center">
          <router-link
            :to="{ name: 'login' }"
            class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold text-[var(--accent-primary)] hover:bg-[var(--bg-elevated)] transition"
          >
            <ArrowRight class="w-4 h-4" aria-hidden="true" />
            <span>العودة لصفحة تسجيل الدخول</span>
          </router-link>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
