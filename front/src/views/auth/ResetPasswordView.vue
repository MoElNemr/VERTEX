<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { Eye, EyeOff, KeyRound, Lock, Mail } from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();

const token = ref(String(route.params.token || ''));
const email = ref(String(route.query.email || ''));
const password = ref('');
const passwordConfirmation = ref('');
const showPassword = ref(false);
const processing = ref(false);
const errors = ref({});

function setPageTitle() {
  document.title = 'إعادة تعيين كلمة المرور - Vertex';
}

onIonViewWillEnter(setPageTitle);
onMounted(setPageTitle);

async function submit() {
  processing.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/auth/reset-password', {
      token: token.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });

    password.value = '';
    passwordConfirmation.value = '';
    showToast(data?.message || 'تمت إعادة تعيين كلمة المرور بنجاح.');
    await router.replace({ name: 'login' });
  } catch (err) {
    password.value = '';
    passwordConfirmation.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر إعادة تعيين كلمة المرور.', 'error');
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
          <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">إعادة تعيين كلمة المرور</h1>
          <p class="text-sm text-[var(--text-secondary)] mt-1.5">أدخل كلمة المرور الجديدة لحسابك للمتابعة</p>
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
                class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
              />
            </div>
            <InputError :message="errors.email" />
          </div>

          <div>
            <label for="password" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
              كلمة المرور الجديدة
            </label>
            <div class="relative">
              <Lock class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="new-password"
                placeholder="••••••••"
                class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                :aria-label="showPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
                class="absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition cursor-pointer"
              >
                <EyeOff v-if="showPassword" class="w-4 h-4" aria-hidden="true" />
                <Eye v-else class="w-4 h-4" aria-hidden="true" />
              </button>
            </div>
            <InputError :message="errors.password" />
          </div>

          <div>
            <label for="password_confirmation" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
              تأكيد كلمة المرور الجديدة
            </label>
            <div class="relative">
              <Lock class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                id="password_confirmation"
                v-model="passwordConfirmation"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="new-password"
                placeholder="••••••••"
                class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
              />
            </div>
            <InputError :message="errors.password_confirmation" />
          </div>

          <BaseButton type="submit" variant="primary" size="md" :loading="processing" block>
            <KeyRound v-if="!processing" class="w-4 h-4" aria-hidden="true" />
            <span>حفظ كلمة المرور الجديدة</span>
          </BaseButton>
        </form>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
