<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import Checkbox from '@/components/Checkbox.vue';
import InputError from '@/components/InputError.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { isNativePlatform } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import { AlertCircle, Eye, EyeOff, Headphones, Lock, LogIn, Mail, ShieldCheck, Store, Users } from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const email = ref('');
const password = ref('');
const remember = ref(false);
const showPassword = ref(false);
const processing = ref(false);
const errors = ref({});
const formErrorMessage = ref('');

function setPageTitle() {
  document.title = 'تسجيل دخول فريق العمل - Vertex';
}

onIonViewWillEnter(setPageTitle);
onMounted(setPageTitle);

async function submit() {
  processing.value = true;
  errors.value = {};
  formErrorMessage.value = '';
  try {
    const { data } = await api.post('/auth/team/login', {
      email: email.value,
      password: password.value,
      remember: remember.value,
      device_name: isNativePlatform() ? 'vertex-team-mobile' : 'vertex-team-web',
    });

    await authStore.setSession(data.data.token, data.data.bootstrap);
    password.value = '';
    await router.replace({ name: 'inbox.index' });
  } catch (err) {
    password.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      const msg = err?.response?.data?.message || 'بيانات الدخول غير صحيحة أو الحساب معطل.';
      formErrorMessage.value = msg;
      showToast(msg, 'error');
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
          <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">تسجيل دخول فريق العمل</h1>
          <p class="text-sm text-[var(--text-secondary)] mt-1.5 leading-relaxed">مرحباً بك! أدخل بياناتك للوصول إلى محادثات ومهام المتاجر المسندة إليك</p>
        </div>

        <div class="grid grid-cols-2 p-1 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] mb-5 gap-1">
          <router-link
            :to="{ name: 'login' }"
            class="min-h-[44px] flex items-center justify-center gap-2 py-2 px-3 rounded-lg text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-surface)] text-sm font-semibold transition"
          >
            <Store class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>صاحب المتجر</span>
          </router-link>
          <button
            type="button"
            class="min-h-[44px] flex items-center justify-center gap-2 py-2 px-3 rounded-lg bg-[var(--accent-primary)] text-white text-sm font-semibold shadow-xs transition cursor-default"
          >
            <Users class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>عضو الفريق</span>
          </button>
        </div>

        <div class="grid grid-cols-3 gap-2 mb-5">
          <div class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-medium text-[var(--text-primary)]">
            <ShieldCheck class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
            <span>مسؤول</span>
          </div>
          <div class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-medium text-[var(--text-primary)]">
            <Users class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
            <span>مشرف</span>
          </div>
          <div class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-medium text-[var(--text-primary)]">
            <Headphones class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>وكيل دعم</span>
          </div>
        </div>

        <div
          v-if="formErrorMessage"
          role="alert"
          class="mb-4 p-3.5 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/35 text-sm text-rose-700 dark:text-rose-200 flex items-start gap-2.5 leading-relaxed"
        >
          <AlertCircle class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" aria-hidden="true" />
          <span>{{ formErrorMessage }}</span>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <label for="email" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
              البريد الإلكتروني للعمل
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
                placeholder="agent@company.com"
                class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition text-start"
              />
            </div>
            <InputError :message="errors.email" />
          </div>

          <div>
            <label for="password" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
              كلمة المرور
            </label>
            <div class="relative">
              <Lock class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                placeholder="••••••••"
                class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition text-start"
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

          <div class="flex items-center justify-between">
            <label class="inline-flex items-center gap-2.5 min-h-[44px] cursor-pointer select-none">
              <Checkbox v-model:checked="remember" />
              <span class="text-sm text-[var(--text-secondary)]">تذكرني على هذا الجهاز</span>
            </label>
          </div>

          <BaseButton type="submit" variant="primary" size="md" :loading="processing" block>
            <LogIn v-if="!processing" class="w-4 h-4" aria-hidden="true" />
            <span>تسجيل الدخول للمنصة</span>
          </BaseButton>
        </form>

        <div class="mt-6 pt-5 border-t border-[var(--border-subtle)] text-center text-sm text-[var(--text-secondary)]">
          <span>أنت مالك المتجر؟ </span>
          <router-link :to="{ name: 'login' }" class="font-semibold text-[var(--accent-primary)] hover:underline transition ms-1">
            تسجيل الدخول كمالك متجر
          </router-link>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
