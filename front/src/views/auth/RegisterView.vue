<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { getClientMode, isNativePlatform, openExternalUrl } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import {
  AlertCircle,
  ArrowLeft,
  ArrowRight,
  Check,
  Eye,
  EyeOff,
  Loader2,
  Lock,
  Mail,
  ShieldCheck,
  Sparkles,
  User,
  Zap,
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const plans = ref([]);
const loadingPlans = ref(false);
const currentStep = ref(1);
const billingCycle = ref('monthly');
const showPassword = ref(false);
const showPasswordConfirm = ref(false);
const processing = ref(false);
const socialLoading = ref('');

const name = ref('');
const email = ref('');
const password = ref('');
const passwordConfirmation = ref('');
const planId = ref('');

const step1Errors = ref({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
});
const serverErrors = ref({});
const formErrorMessage = ref('');

function setPageTitle() {
  document.title = 'إنشاء حساب وبدء التجربة المجانية - Vertex';
}

onIonViewWillEnter(setPageTitle);

onMounted(async () => {
  setPageTitle();
  loadingPlans.value = true;
  try {
    const { data } = await api.get('/public/plans');
    plans.value = data?.data?.plans || [];
    if (typeof data?.data?.google_auth_enabled === 'boolean') {
      authStore.googleAuthEnabled = data.data.google_auth_enabled;
    }

    const queryPlanId = Number(route.query.plan_id || 0);
    const matchedQuery = queryPlanId ? plans.value.find((p) => Number(p.id) === queryPlanId) : null;
    if (matchedQuery) {
      planId.value = matchedQuery.id;
    } else if (plans.value.length > 0) {
      const standard = plans.value.find((p) => p.type === 'standard');
      planId.value = standard ? standard.id : plans.value[0].id;
    }
  } catch {
    showToast('تعذر تحميل باقات الاشتراك حالياً.', 'error');
  } finally {
    loadingPlans.value = false;
  }
});

const selectedPlan = computed(() => {
  return plans.value.find((p) => p.id === planId.value) || plans.value[0] || null;
});

function validateStep1() {
  let isValid = true;
  step1Errors.value = {
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
  };

  if (!name.value || name.value.trim() === '') {
    step1Errors.value.name = 'يرجى إدخال الاسم الكامل أو اسم المتجر.';
    isValid = false;
  }

  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  if (!email.value || !emailRegex.test(email.value.trim())) {
    step1Errors.value.email = 'يرجى إدخال بريد إلكتروني صحيح.';
    isValid = false;
  }

  if (!password.value || password.value.length < 8) {
    step1Errors.value.password = 'يجب ألا تقل كلمة المرور عن 8 أحرف.';
    isValid = false;
  }

  if (password.value !== passwordConfirmation.value) {
    step1Errors.value.password_confirmation = 'كلمة المرور وتأكيدها غير متطابقين.';
    isValid = false;
  }

  return isValid;
}

function goToStep2() {
  if (validateStep1()) {
    currentStep.value = 2;
  }
}

function goToStep1() {
  currentStep.value = 1;
}

async function registerWithProvider(provider) {
  if (socialLoading.value) return;
  socialLoading.value = provider;
  try {
    const { data } = await api.get(`/auth/${provider}/url`, { params: { client: getClientMode() } });
    const url = data?.data?.url;
    if (url) {
      await openExternalUrl(url);
    }
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر فتح بوابة التسجيل الخارجي.', 'error');
  } finally {
    socialLoading.value = '';
  }
}

async function submit() {
  if (currentStep.value === 1) {
    if (!validateStep1()) return;
    currentStep.value = 2;
    return;
  }

  if (!planId.value && plans.value.length > 0) {
    planId.value = plans.value[0].id;
  }

  processing.value = true;
  serverErrors.value = {};
  formErrorMessage.value = '';

  try {
    const { data } = await api.post('/auth/register', {
      name: name.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
      plan_id: planId.value || null,
      billing_cycle: billingCycle.value,
      device_name: isNativePlatform() ? 'vertex-mobile' : 'vertex-web',
    });

    await authStore.setSession(data.data.token, data.data.bootstrap);
    password.value = '';
    passwordConfirmation.value = '';
    showToast(data?.message || 'تم إنشاء حسابك وتفعيل الفترة التجريبية المجانية لمدة 14 يوماً بنجاح!');
    await router.replace({ name: 'dashboard' });
  } catch (err) {
    password.value = '';
    passwordConfirmation.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      serverErrors.value = responseErrors;
      if (
        responseErrors.name ||
        responseErrors.email ||
        responseErrors.password ||
        responseErrors.password_confirmation
      ) {
        currentStep.value = 1;
      }
    } else {
      const msg = err?.response?.data?.message || 'فشل إنشاء الحساب. يرجى المحاولة مرة أخرى.';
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
          <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30 mb-3">
            <Sparkles class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
            <span>تجربة مجانية 14 يوماً بدون بطاقة ائتمان</span>
          </div>
          <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">إنشاء حساب متجر جديد</h1>
          <p class="text-sm text-[var(--text-secondary)] mt-1.5 leading-relaxed">سجل بياناتك وابدأ تجربتك المجانية لمدة 14 يوماً فوراً</p>
        </div>

        <!-- 2-STEP PROGRESS STEPPER -->
        <div class="mb-6 p-1 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] grid grid-cols-2 gap-1">
          <button
            type="button"
            @click="goToStep1"
            class="min-h-[44px] flex items-center justify-center gap-2 py-2 px-3 rounded-xl text-sm font-semibold transition cursor-pointer"
            :class="currentStep === 1 ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-surface)]'"
          >
            <span
              class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-mono shrink-0"
              :class="currentStep > 1 ? 'bg-emerald-500 text-white' : (currentStep === 1 ? 'bg-white/20 text-white' : 'bg-[var(--bg-surface)] text-[var(--text-primary)]')"
            >
              <Check v-if="currentStep > 1" class="w-3.5 h-3.5" aria-hidden="true" />
              <span v-else>1</span>
            </span>
            <span>بيانات الحساب</span>
          </button>

          <button
            type="button"
            @click="goToStep2"
            class="min-h-[44px] flex items-center justify-center gap-2 py-2 px-3 rounded-xl text-sm font-semibold transition cursor-pointer"
            :class="currentStep === 2 ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-surface)]'"
          >
            <span
              class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-mono shrink-0"
              :class="currentStep === 2 ? 'bg-white/20 text-white' : 'bg-[var(--bg-surface)] text-[var(--text-primary)]'"
            >
              2
            </span>
            <span>اختيار الباقة</span>
          </button>
        </div>

        <div
          v-if="formErrorMessage"
          role="alert"
          class="mb-4 p-3.5 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/35 text-sm text-rose-700 dark:text-rose-200 flex items-start gap-2.5 leading-relaxed"
        >
          <AlertCircle class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" aria-hidden="true" />
          <span>{{ formErrorMessage }}</span>
        </div>

        <form @submit.prevent="submit" class="space-y-5">
          <!-- STEP 1 -->
          <div v-show="currentStep === 1" class="space-y-4">
            <div class="p-4 rounded-2xl bg-[var(--bg-canvas)] border border-[var(--border-subtle)] space-y-4">
              <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-[var(--text-primary)] flex items-center gap-2">
                  <User class="w-4 h-4 text-[var(--accent-primary)]" aria-hidden="true" />
                  <span>بيانات الدخول والمتجر</span>
                </h2>
                <span class="text-xs text-[var(--text-muted)] font-mono">1 / 2</span>
              </div>

              <div class="space-y-2.5">
                <button
                  v-if="authStore.googleAuthEnabled"
                  type="button"
                  :disabled="Boolean(socialLoading)"
                  @click="registerWithProvider('google')"
                  class="w-full min-h-[44px] flex items-center justify-center gap-2.5 py-2.5 px-4 rounded-xl bg-[var(--bg-surface)] hover:bg-[var(--bg-elevated)] border border-[var(--border-strong)] text-[var(--text-primary)] font-semibold text-sm transition cursor-pointer disabled:opacity-60"
                >
                  <Loader2 v-if="socialLoading === 'google'" class="w-4 h-4 animate-spin" aria-hidden="true" />
                  <svg v-else class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                  </svg>
                  <span>التسجيل السريع بحساب <span dir="ltr">Google</span></span>
                </button>

                <button
                  type="button"
                  :disabled="Boolean(socialLoading)"
                  @click="registerWithProvider('facebook')"
                  class="w-full min-h-[44px] flex items-center justify-center gap-2.5 py-2.5 px-4 rounded-xl bg-blue-50 hover:bg-blue-100 border border-blue-200 text-blue-700 dark:bg-[#1877F2]/15 dark:hover:bg-[#1877F2]/25 dark:border-[#1877F2]/35 dark:text-blue-300 font-semibold text-sm transition cursor-pointer disabled:opacity-60"
                >
                  <Loader2 v-if="socialLoading === 'facebook'" class="w-4 h-4 animate-spin" aria-hidden="true" />
                  <svg v-else class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                  </svg>
                  <span>التسجيل السريع بحساب فيسبوك</span>
                </button>

                <div class="relative my-3">
                  <div class="absolute inset-0 flex items-center" aria-hidden="true">
                    <div class="w-full border-t border-[var(--border-subtle)]"></div>
                  </div>
                  <div class="relative flex justify-center text-xs">
                    <span class="bg-[var(--bg-canvas)] px-3 text-[var(--text-secondary)] font-medium">أو إنشاء حساب يدوياً</span>
                  </div>
                </div>
              </div>

              <div>
                <label for="name" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
                  الاسم الكامل / اسم المتجر <span class="text-rose-600 dark:text-rose-400">*</span>
                </label>
                <div class="relative">
                  <User class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                  <input
                    id="name"
                    v-model="name"
                    type="text"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="محمد علي"
                    class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
                    :class="step1Errors.name || serverErrors.name ? 'border-rose-500' : 'border-[var(--border-strong)]'"
                  />
                </div>
                <InputError :message="step1Errors.name || serverErrors.name" />
              </div>

              <div>
                <label for="email" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
                  البريد الإلكتروني <span class="text-rose-600 dark:text-rose-400">*</span>
                </label>
                <div class="relative">
                  <Mail class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                  <input
                    id="email"
                    v-model="email"
                    type="email"
                    required
                    autocomplete="username"
                    placeholder="name@store.com"
                    class="w-full min-h-[44px] ps-10 pe-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
                    :class="step1Errors.email || serverErrors.email ? 'border-rose-500' : 'border-[var(--border-strong)]'"
                  />
                </div>
                <InputError :message="step1Errors.email || serverErrors.email" />
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label for="password" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
                    كلمة المرور <span class="text-rose-600 dark:text-rose-400">*</span>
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
                      class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl bg-[var(--bg-input)] border text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
                      :class="step1Errors.password || serverErrors.password ? 'border-rose-500' : 'border-[var(--border-strong)]'"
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
                  <InputError :message="step1Errors.password || serverErrors.password" />
                </div>

                <div>
                  <label for="password_confirmation" class="block text-sm font-medium text-[var(--text-primary)] mb-1.5 text-start">
                    تأكيد كلمة المرور <span class="text-rose-600 dark:text-rose-400">*</span>
                  </label>
                  <div class="relative">
                    <Lock class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                    <input
                      id="password_confirmation"
                      v-model="passwordConfirmation"
                      :type="showPasswordConfirm ? 'text' : 'password'"
                      required
                      autocomplete="new-password"
                      placeholder="••••••••"
                      class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl bg-[var(--bg-input)] border text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] focus:outline-none transition"
                      :class="step1Errors.password_confirmation || serverErrors.password_confirmation ? 'border-rose-500' : 'border-[var(--border-strong)]'"
                    />
                    <button
                      type="button"
                      @click="showPasswordConfirm = !showPasswordConfirm"
                      :aria-label="showPasswordConfirm ? 'إخفاء تأكيد كلمة المرور' : 'إظهار تأكيد كلمة المرور'"
                      class="absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition cursor-pointer"
                    >
                      <EyeOff v-if="showPasswordConfirm" class="w-4 h-4" aria-hidden="true" />
                      <Eye v-else class="w-4 h-4" aria-hidden="true" />
                    </button>
                  </div>
                  <InputError :message="step1Errors.password_confirmation || serverErrors.password_confirmation" />
                </div>
              </div>
            </div>

            <BaseButton type="button" variant="primary" size="md" block @click="goToStep2">
              <span>التالي: اختيار الباقة والتجربة المجانية</span>
              <ArrowLeft class="w-4 h-4" aria-hidden="true" />
            </BaseButton>
          </div>

          <!-- STEP 2 -->
          <div v-show="currentStep === 2" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
              <button
                type="button"
                @click="goToStep1"
                class="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer"
              >
                <ArrowRight class="w-4 h-4" aria-hidden="true" />
                <span>تعديل بيانات الحساب</span>
              </button>
              <span class="text-xs text-[var(--text-muted)] font-mono">2 / 2</span>
            </div>

            <div class="p-4 rounded-2xl bg-[var(--bg-canvas)] border border-[var(--border-subtle)] space-y-4">
              <div class="flex flex-col gap-3">
                <h2 class="text-sm font-semibold text-[var(--text-primary)] flex items-center gap-2">
                  <Zap class="w-4 h-4 text-amber-500 shrink-0" aria-hidden="true" />
                  <span>اختر الباقة المفضلة بعد التجربة المجانية</span>
                </h2>

                <div class="grid grid-cols-2 p-1 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] gap-1">
                  <button
                    type="button"
                    @click="billingCycle = 'monthly'"
                    class="min-h-[44px] px-3 py-1.5 rounded-lg text-sm font-semibold transition cursor-pointer"
                    :class="billingCycle === 'monthly' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                  >
                    شهرياً
                  </button>
                  <button
                    type="button"
                    @click="billingCycle = 'yearly'"
                    class="min-h-[44px] px-3 py-1.5 rounded-lg text-sm font-semibold transition flex items-center justify-center gap-1.5 cursor-pointer"
                    :class="billingCycle === 'yearly' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                  >
                    <span>سنوياً</span>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">وفر شهرين</span>
                  </button>
                </div>
              </div>

              <div v-if="loadingPlans" class="text-center py-6 text-sm text-[var(--text-secondary)]">
                جاري تحميل باقات التسعير...
              </div>
              <div v-else-if="plans.length === 0" class="text-center py-6 text-sm text-[var(--text-secondary)]">
                لا توجد باقات متاحة حالياً. سيتم تفعيل الباقة الافتراضية للتجربة.
              </div>

              <div v-else class="grid grid-cols-1 gap-3">
                <button
                  v-for="plan in plans"
                  :key="plan.id"
                  type="button"
                  @click="planId = plan.id"
                  class="w-full p-4 rounded-xl border text-start cursor-pointer transition relative bg-[var(--bg-surface)]"
                  :class="planId === plan.id
                    ? 'border-[var(--accent-primary)] ring-2 ring-[var(--accent-soft)] shadow-sm'
                    : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
                >
                  <div v-if="planId === plan.id" class="absolute top-3.5 end-3.5 w-5 h-5 rounded-full bg-[var(--accent-primary)] text-white flex items-center justify-center">
                    <Check class="w-3.5 h-3.5" aria-hidden="true" />
                  </div>

                  <div class="text-sm font-bold text-[var(--text-primary)] flex flex-wrap items-center gap-2 pe-7 mb-1">
                    <span>{{ plan.name }}</span>
                    <span v-if="plan.type === 'premium'" class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/20 dark:text-amber-300 dark:border-amber-500/30">
                      الأكثر شعبية
                    </span>
                  </div>

                  <div class="text-lg font-black text-[var(--text-primary)] my-2">
                    <span dir="ltr">{{ billingCycle === 'yearly' ? plan.price_yearly : plan.price_monthly }}</span>
                    <span class="text-xs font-normal text-[var(--text-secondary)] ms-1">ج.م / {{ billingCycle === 'yearly' ? 'سنة' : 'شهر' }}</span>
                  </div>

                  <p class="text-xs text-[var(--text-secondary)] leading-relaxed mb-2.5">
                    {{ plan.description || 'تشمل خدمات الرد الآلي والمحادثات الموحدة وتصدير بيانات العملاء لكافة القنوات' }}
                  </p>

                  <ul class="text-xs text-[var(--text-primary)] space-y-1.5">
                    <li class="flex items-center gap-2">
                      <Check class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                      <span>
                        {{
                          plan.monthly_message_quota !== null && plan.monthly_message_quota !== undefined
                            ? `${Number(plan.monthly_message_quota).toLocaleString()} رسالة شهرية (5 قنوات)`
                            : 'رسائل غير محدودة (5 قنوات)'
                        }}
                      </span>
                    </li>
                    <li class="flex items-center gap-2">
                      <Check class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                      <span>{{ plan.max_businesses ? `${plan.max_businesses} متجر` : 'متاجر غير محدودة' }}</span>
                    </li>
                  </ul>
                </button>
              </div>

              <InputError :message="serverErrors.plan_id" />

              <div v-if="selectedPlan" class="p-3.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center justify-between text-xs">
                  <span class="text-[var(--text-secondary)]">الباقة المحددة:</span>
                  <span class="font-bold text-[var(--text-primary)]">{{ selectedPlan.name }} ({{ billingCycle === 'yearly' ? 'سنوي' : 'شهري' }})</span>
                </div>
                <div class="flex items-center justify-between text-sm pt-2 border-t border-[var(--border-subtle)]">
                  <span class="text-[var(--text-primary)] font-bold">المستحق الآن:</span>
                  <span class="font-black text-emerald-600 dark:text-emerald-400">0 ج.م (تجربة 14 يوماً)</span>
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/25 text-xs text-emerald-800 dark:text-emerald-200 space-y-1">
                <div class="flex items-center gap-2 font-bold">
                  <ShieldCheck class="w-4 h-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                  <span>ابدأ مجاناً لمدة 14 يوماً دون الحاجة للدفع الآن</span>
                </div>
                <p class="text-xs text-emerald-700 dark:text-emerald-200/85 ps-6 leading-relaxed">
                  سيتم إنشاء متجرك وتفعيل الفترة التجريبية فوراً بعد التسجيل، ويمكنك الترقية والسداد عبر فوري في أي وقت لاحقاً.
                </p>
              </div>
            </div>

            <BaseButton
              type="submit"
              variant="primary"
              size="md"
              :loading="processing"
              block
              class="!bg-emerald-600 hover:!bg-emerald-500"
            >
              <Sparkles v-if="!processing" class="w-4 h-4" aria-hidden="true" />
              <span>{{ processing ? 'جاري إنشاء الحساب...' : 'إنشاء الحساب وبدء التجربة المجانية' }}</span>
            </BaseButton>
          </div>
        </form>

        <div class="mt-6 pt-5 border-t border-[var(--border-subtle)] text-center text-sm text-[var(--text-secondary)]">
          <span>لديك حساب بالفعل؟ </span>
          <router-link :to="{ name: 'login' }" class="font-semibold text-[var(--accent-primary)] hover:underline transition ms-1">
            تسجيل الدخول
          </router-link>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>
