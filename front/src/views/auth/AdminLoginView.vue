<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import Checkbox from '@/components/Checkbox.vue';
import InputError from '@/components/InputError.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { isNativePlatform } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import { AlertCircle, AlertTriangle, Crown, Eye, EyeOff, Lock, Mail, ShieldCheck } from 'lucide-vue-next';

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
  document.title = 'تسجيل الدخول - مركز قيادة النظام (Super Admin)';
}

onIonViewWillEnter(setPageTitle);
onMounted(setPageTitle);

async function submit() {
  processing.value = true;
  errors.value = {};
  formErrorMessage.value = '';
  try {
    const { data } = await api.post('/auth/admin/login', {
      email: email.value,
      password: password.value,
      remember: remember.value,
      device_name: isNativePlatform() ? 'vertex-admin-mobile' : 'vertex-admin-web',
    });

    await authStore.setSession(data.data.token, data.data.bootstrap);
    password.value = '';
    await router.replace({ name: 'admin.overview' });
  } catch (err) {
    password.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      const msg = err?.response?.data?.message || 'تعذر التحقق من صلاحيات الإدارة العليا.';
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
      <div
        class="min-h-dvh-screen flex flex-col justify-center items-center bg-[var(--bg-canvas)] text-[var(--text-primary)] relative overflow-x-hidden p-4 sm:p-6 pt-safe pb-safe selection:bg-indigo-600 selection:text-white font-sans"
        dir="rtl"
      >
        <div
          class="absolute inset-0 bg-[linear-gradient(to_right,var(--grid-line)_1px,transparent_1px),linear-gradient(to_bottom,var(--grid-line)_1px,transparent_1px)] bg-[size:3rem_3rem] pointer-events-none"
          aria-hidden="true"
        ></div>
        <div
          class="absolute -top-32 start-1/2 -translate-x-1/2 w-80 sm:w-96 h-80 sm:h-96 bg-purple-500/12 dark:bg-purple-600/20 rounded-full blur-[130px] pointer-events-none"
          aria-hidden="true"
        ></div>
        <div
          class="absolute -bottom-32 end-4 sm:end-10 w-80 sm:w-96 h-80 sm:h-96 bg-indigo-500/10 dark:bg-indigo-600/15 rounded-full blur-[140px] pointer-events-none"
          aria-hidden="true"
        ></div>

        <div class="w-full max-w-md flex items-center justify-between gap-3 mb-5 z-10">
          <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-mono font-bold bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-500/35">
            <Crown class="w-4 h-4 text-amber-500 dark:text-amber-400" aria-hidden="true" />
            <span dir="ltr">VERTEX ROOT CONTROL</span>
          </div>
          <ThemeToggle variant="compact" />
        </div>

        <div class="mb-6 text-center z-10">
          <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">مركز القيادة والتحكم الأعلى</h1>
          <p class="text-sm text-[var(--text-secondary)] mt-1.5">بوابة الدخول الخاصة بمالك المنصة وإدارة خوادم النظام</p>
        </div>

        <div class="w-full max-w-md rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] p-5 sm:p-8 z-10 relative overflow-hidden">
          <div class="absolute top-0 inset-x-0 h-0.5 bg-gradient-to-r from-transparent via-purple-500/70 to-transparent" aria-hidden="true"></div>

          <div class="mb-5 p-3.5 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 flex items-start gap-2.5 text-sm text-amber-800 dark:text-amber-200 leading-relaxed">
            <AlertTriangle class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" aria-hidden="true" />
            <span>منطقة سيادية: محاولات الدخول غير المصرح بها مراقبة ومسجلة تلقائياً.</span>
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
                البريد الإلكتروني للإدارة
              </label>
              <div class="relative">
                <Mail class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                <input
                  id="email"
                  v-model="email"
                  type="email"
                  required
                  autofocus
                  placeholder="admin@vertex.app"
                  class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition text-start"
                />
              </div>
              <InputError :message="errors.email" />
            </div>

            <div>
              <label for="password" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
                كلمة مرور المالك
              </label>
              <div class="relative">
                <Lock class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                <input
                  id="password"
                  v-model="password"
                  :type="showPassword ? 'text' : 'password'"
                  required
                  autocomplete="current-password"
                  placeholder="••••••••••••"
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
                <span class="text-sm text-[var(--text-secondary)]">حفظ الجلسة المشفرة</span>
              </label>
            </div>

            <BaseButton
              type="submit"
              variant="primary"
              size="md"
              :loading="processing"
              block
              class="!bg-gradient-to-r !from-purple-600 !to-indigo-600 hover:!from-purple-500 hover:!to-indigo-500"
            >
              <ShieldCheck v-if="!processing" class="w-4 h-4" aria-hidden="true" />
              <span>التحقق والدخول لمركز التحكم</span>
            </BaseButton>
          </form>
        </div>

        <div dir="ltr" class="mt-6 text-center text-[var(--text-muted)] text-xs font-mono z-10">
          <span>Vertex Marketing Cloud • Root Command Console</span>
        </div>
      </div>
    </ion-content>
  </ion-page>
</template>
