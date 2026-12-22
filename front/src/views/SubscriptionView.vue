<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { openExternalUrl } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import {
  AlertCircle,
  Check,
  CheckCircle2,
  Clock,
  Copy,
  CreditCard,
  ExternalLink,
  MessageSquarePlus,
  Sparkles,
  Store,
  X,
  Zap,
} from 'lucide-vue-next';

const route = useRoute();
const authStore = useAuthStore();

const loading = ref(true);
const activeSubscription = ref(null);
const plans = ref([]);
const addonPacks = ref([]);
const recentTransactions = ref([]);
const fawryConfig = ref({ mode: 'sandbox' });

const billingCycle = ref('monthly');
const isCheckingOut = ref(false);
const checkingOutAddonId = ref(null);
const activeChargeModal = ref(null);
const isSimulating = ref(false);
const copiedCode = ref(false);
const isPollingStatus = ref(false);
const errorBanner = ref('');
const successBanner = ref('');
let statusPollTimer = null;

const currentPlan = computed(() => activeSubscription.value?.plan);

function stopStatusPolling() {
  if (statusPollTimer) {
    clearInterval(statusPollTimer);
    statusPollTimer = null;
  }
  isPollingStatus.value = false;
}

function startStatusPolling(referenceNumber) {
  stopStatusPolling();
  if (!referenceNumber) return;

  isPollingStatus.value = true;
  statusPollTimer = setInterval(async () => {
    try {
      const { data } = await api.get(`/subscription/transactions/${encodeURIComponent(referenceNumber)}/status`);
      const status = data?.data?.status;

      if (status === 'paid') {
        stopStatusPolling();
        activeChargeModal.value = null;
        successBanner.value = 'تم تأكيد السداد تلقائياً وتحديث رصيدك بنجاح!';
        showToast(successBanner.value);
        await Promise.all([authStore.fetchBootstrap(), loadSubscription(true)]);
      } else if (status === 'failed' || status === 'cancelled') {
        stopStatusPolling();
        errorBanner.value = 'لم تكتمل عملية الدفع. يرجى المحاولة مرة أخرى.';
      }
    } catch {
      // Ignore transient network errors while polling
    }
  }, 5000);
}

function closeChargeModal() {
  stopStatusPolling();
  activeChargeModal.value = null;
}

function addonTypeLabel(type) {
  if (type === 'ai_quota') return 'ردود ذكاء اصطناعي';
  if (type === 'ai_wallet') return 'رصيد محفظة AI (ج.م)';
  if (type === 'message_quota') return 'رسائل اعتيادية';
  if (type === 'extra_business') return 'متاجر إضافية';
  return 'إضافة فورية';
}

function addonTypeIcon(type) {
  if (type === 'ai_quota' || type === 'ai_wallet') return Sparkles;
  if (type === 'message_quota') return MessageSquarePlus;
  return Store;
}

async function loadSubscription(silent = false) {
  if (!silent) loading.value = true;
  try {
    const { data } = await api.get('/subscription');
    const payload = data?.data || {};
    activeSubscription.value = payload.activeSubscription || null;
    plans.value = payload.plans || [];
    addonPacks.value = payload.addonPacks || [];
    recentTransactions.value = payload.recentTransactions || [];
    fawryConfig.value = payload.fawryConfig || { mode: 'sandbox' };
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل بيانات الاشتراك.', 'error');
  } finally {
    loading.value = false;
  }
}

async function initiateCheckout(plan) {
  isCheckingOut.value = true;
  errorBanner.value = '';
  successBanner.value = '';
  try {
    const { data } = await api.post('/subscription/checkout', {
      plan_id: plan.id,
      billing_cycle: billingCycle.value,
    });

    const charge = data?.data?.charge;
    if (charge) {
      activeChargeModal.value = charge;
      startStatusPolling(charge.reference_number);
      await loadSubscription(true);
    } else {
      errorBanner.value = data?.message || 'حدث خطأ أثناء تجهيز طلب الدفع.';
    }
  } catch (err) {
    errorBanner.value = err?.response?.data?.message || 'تعذر الاتصال بخادم الدفع. حاول مرة أخرى.';
  } finally {
    isCheckingOut.value = false;
  }
}

async function initiateAddonCheckout(pack) {
  if (!activeSubscription.value) {
    errorBanner.value = 'يجب تفعيل باقة أساسية أولاً قبل شراء الإضافات الفورية.';
    showToast(errorBanner.value, 'warning');
    return;
  }

  checkingOutAddonId.value = pack.id;
  errorBanner.value = '';
  successBanner.value = '';
  try {
    const { data } = await api.post('/subscription/addon-checkout', {
      addon_pack_id: pack.id,
    });

    const charge = data?.data?.charge;
    if (charge) {
      activeChargeModal.value = charge;
      startStatusPolling(charge.reference_number);
      await loadSubscription(true);
    } else {
      errorBanner.value = data?.message || 'حدث خطأ أثناء تجهيز طلب الشحن.';
    }
  } catch (err) {
    errorBanner.value = err?.response?.data?.message || 'تعذر الاتصال بخادم الدفع. حاول مرة أخرى.';
  } finally {
    checkingOutAddonId.value = null;
  }
}

async function copyReferenceCode() {
  const code = activeChargeModal.value?.fawry_reference_number;
  if (!code) return;
  try {
    await navigator.clipboard.writeText(String(code));
    copiedCode.value = true;
    showToast('تم نسخ الرقم المرجعي بنجاح.');
    setTimeout(() => {
      copiedCode.value = false;
    }, 2500);
  } catch {
    showToast('تعذر النسخ التلقائي، يرجى النسخ يدوياً.', 'warning');
  }
}

async function simulatePayment() {
  if (!activeChargeModal.value?.reference_number) return;
  isSimulating.value = true;
  errorBanner.value = '';
  try {
    const { data } = await api.post('/subscription/simulate', {
      reference_number: activeChargeModal.value.reference_number,
    });

    activeChargeModal.value = null;
    stopStatusPolling();
    successBanner.value = data?.message || 'تم تفعيل الاشتراك وتأكيد السداد بنجاح!';
    showToast(successBanner.value);
    await Promise.all([authStore.fetchBootstrap(), loadSubscription(true)]);
  } catch (err) {
    errorBanner.value = err?.response?.data?.message || 'حدث خطأ أثناء محاكاة السداد.';
    showToast(errorBanner.value, 'error');
  } finally {
    isSimulating.value = false;
  }
}

async function openCheckoutUrl(url) {
  await openExternalUrl(url);
}

onIonViewWillEnter(() => {
  document.title = 'إدارة الاشتراكات وباقات التسعير - Vertex';
});

onBeforeUnmount(() => {
  stopStatusPolling();
});

onMounted(() => {
  document.title = 'إدارة الاشتراكات وباقات التسعير - Vertex';
  if (route.query.status === 'PAID') {
    successBanner.value = `تم تأكيد السداد بنجاح${route.query.ref ? ` (المرجع: ${route.query.ref})` : ''}.`;
  }
  loadSubscription();
});
</script>

<template>
  <ion-page>
    <AppShellLayout>
      <div class="max-w-6xl mx-auto p-4 sm:p-6 lg:p-8 space-y-6 w-full">
        <div
          v-if="errorBanner"
          role="alert"
          class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/35 text-rose-800 dark:text-rose-100 text-sm font-semibold flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-2.5 min-w-0">
            <AlertCircle class="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0" aria-hidden="true" />
            <span>{{ errorBanner }}</span>
          </div>
          <button
            type="button"
            @click="errorBanner = ''"
            aria-label="إغلاق التنبيه"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl hover:bg-rose-100 dark:hover:bg-white/10 cursor-pointer shrink-0"
          >
            <X class="w-4 h-4" aria-hidden="true" />
          </button>
        </div>

        <div
          v-if="successBanner"
          role="status"
          class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/35 text-emerald-800 dark:text-emerald-100 text-sm font-semibold flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-2.5 min-w-0">
            <CheckCircle2 class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>{{ successBanner }}</span>
          </div>
          <button
            type="button"
            @click="successBanner = ''"
            aria-label="إغلاق الإشعار"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl hover:bg-emerald-100 dark:hover:bg-white/10 cursor-pointer shrink-0"
          >
            <X class="w-4 h-4" aria-hidden="true" />
          </button>
        </div>

        <!-- Header Banner -->
        <BaseCard class="bg-gradient-to-br from-indigo-50/70 via-[var(--bg-surface)] to-[var(--bg-surface)] dark:from-indigo-950/35 dark:via-[var(--bg-surface)] dark:to-[var(--bg-surface)] flex flex-col lg:flex-row items-start lg:items-center justify-between gap-5">
          <div class="space-y-2">
            <BaseBadge tone="primary">
              <Sparkles class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
              <span>بوابات الدفع الإلكتروني</span>
            </BaseBadge>
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">إدارة باقة الاشتراك والدفع عبر فوري (Fawry)</h1>
            <p class="text-sm text-[var(--text-secondary)] leading-relaxed max-w-2xl">
              الخطط تشمل خدمات صندوق الوارد الموحد، الردود الآلية الذكية، وإدارة وتصدير العملاء بكفاءة تامة.
            </p>
          </div>

          <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] w-full lg:w-80 shrink-0">
            <span class="text-xs font-medium text-[var(--text-secondary)] block mb-1.5">الباقة الحالية وحصة الرسائل</span>

            <!-- Skeleton while loading prevents false 'inactive' flash -->
            <div v-if="loading" class="animate-pulse space-y-2 py-1">
              <div class="h-5 w-40 rounded-lg bg-[var(--bg-surface)]"></div>
              <div class="h-3 w-28 rounded-lg bg-[var(--bg-surface)]"></div>
            </div>

            <template v-else>
              <div class="text-sm font-bold text-[var(--text-primary)] flex flex-wrap items-center justify-between gap-2">
                <span class="flex items-center gap-2">
                  <span
                    class="w-2.5 h-2.5 rounded-full shrink-0"
                    :class="activeSubscription?.status === 'active' ? 'bg-emerald-500' : activeSubscription?.status === 'trial' ? 'bg-indigo-500' : 'bg-rose-500'"
                  ></span>
                  <span>{{ currentPlan?.name || 'حساب غير مفعل' }}</span>
                </span>
                <BaseBadge
                  v-if="activeSubscription"
                  :tone="activeSubscription.status === 'active' ? 'success' : 'primary'"
                >
                  {{ activeSubscription.status === 'active' ? 'نشطة' : 'فترة تجريبية' }}
                </BaseBadge>
                <BaseBadge v-else tone="danger">
                  بانتظار السداد والتفعيل
                </BaseBadge>
              </div>

              <div v-if="activeSubscription" class="mt-3 pt-3 border-t border-[var(--border-subtle)] space-y-1.5 text-xs">
                <div class="flex items-center justify-between gap-3">
                  <span class="text-[var(--text-secondary)]">استهلاك الرسائل:</span>
                  <span class="font-mono font-bold text-emerald-700 dark:text-emerald-300" dir="ltr">
                    {{ Number(activeSubscription.messages_used ?? 0).toLocaleString() }} /
                    {{
                      activeSubscription.messages_limit !== null && activeSubscription.messages_limit !== undefined
                        ? Number(activeSubscription.messages_limit).toLocaleString()
                        : currentPlan?.monthly_message_quota !== null && currentPlan?.monthly_message_quota !== undefined
                          ? Number(currentPlan.monthly_message_quota).toLocaleString()
                          : '∞'
                    }}
                  </span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-[var(--text-secondary)]">استهلاك الذكاء (AI):</span>
                  <span class="font-mono font-bold text-purple-700 dark:text-purple-300" dir="ltr">
                    {{ Number(activeSubscription.ai_messages_used ?? 0).toLocaleString() }} /
                    {{
                      activeSubscription.ai_messages_limit !== null && activeSubscription.ai_messages_limit !== undefined
                        ? Number(activeSubscription.ai_messages_limit).toLocaleString()
                        : '∞'
                    }}
                  </span>
                </div>
                <div v-if="(activeSubscription.extra_businesses_limit || 0) > 0" class="flex items-center justify-between gap-3 text-[var(--text-secondary)]">
                  <span>متاجر إضافية مفعّلة:</span>
                  <span class="font-mono font-bold text-indigo-700 dark:text-indigo-300" dir="ltr">+{{ activeSubscription.extra_businesses_limit }}</span>
                </div>
                <div v-if="activeSubscription?.ends_at" class="flex items-center justify-between gap-3 pt-1 text-[var(--text-secondary)]">
                  <span>تنتهي في:</span>
                  <span class="font-mono text-[var(--text-primary)] font-semibold">{{ new Date(activeSubscription.ends_at).toLocaleDateString('ar-EG') }}</span>
                </div>
              </div>
              <p v-else class="text-xs text-amber-700 dark:text-amber-300 mt-2">
                يرجى اختيار باقة وإتمام السداد لتفعيل حسابك.
              </p>
            </template>
          </div>
        </BaseCard>

        <SkeletonLoader v-if="loading" :rows="3" />

        <template v-else>
          <!-- Billing Cycle Toggle -->
          <div class="flex flex-wrap items-center justify-center gap-3">
            <span class="text-sm font-semibold text-[var(--text-secondary)]">نظام المحاسبة:</span>
            <div class="flex items-center p-1 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-sm">
              <button
                type="button"
                @click="billingCycle = 'monthly'"
                :aria-pressed="billingCycle === 'monthly'"
                class="min-h-[44px] px-4 py-2 rounded-lg transition font-semibold cursor-pointer"
                :class="billingCycle === 'monthly' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
              >
                دفع شهري
              </button>
              <button
                type="button"
                @click="billingCycle = 'yearly'"
                :aria-pressed="billingCycle === 'yearly'"
                class="min-h-[44px] px-4 py-2 rounded-lg transition font-semibold flex items-center gap-2 cursor-pointer"
                :class="billingCycle === 'yearly' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
              >
                <span>دفع سنوي</span>
                <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">وفر شهرين</span>
              </button>
            </div>
          </div>

          <!-- Available Plans Grid -->
          <div class="grid grid-cols-1 gap-6" :class="plans.length === 2 ? 'md:grid-cols-2 max-w-4xl mx-auto' : 'md:grid-cols-3'">
            <BaseCard
              v-for="plan in plans"
              :key="plan.id"
              interactive
              class="flex flex-col justify-between relative"
              :class="currentPlan?.id === plan.id ? 'border-[var(--accent-primary)] ring-2 ring-[var(--accent-soft)]' : ''"
            >
              <div
                v-if="currentPlan?.id === plan.id"
                class="absolute -top-3 inset-x-0 flex justify-center pointer-events-none"
              >
                <span class="px-3.5 py-1 rounded-full text-xs font-semibold bg-[var(--accent-primary)] text-white shadow-sm">
                  باقتك الحالية
                </span>
              </div>

              <div class="space-y-4">
                <div>
                  <h2 class="font-semibold text-lg text-[var(--text-primary)]">{{ plan.name }}</h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-1 leading-relaxed">
                    {{ plan.description || 'أتمتة الردود الذكية وتوحيد كافة قنوات التواصل وصندوق وارد موحد' }}
                  </p>
                </div>

                <div class="text-3xl font-black text-[var(--text-primary)] flex items-baseline gap-1.5">
                  <span class="font-mono" dir="ltr">{{ billingCycle === 'yearly' ? plan.price_yearly : plan.price_monthly }}</span>
                  <span class="text-sm font-normal text-[var(--text-secondary)]">ج.م / {{ billingCycle === 'yearly' ? 'سنوياً' : 'شهرياً' }}</span>
                </div>

                <ul class="space-y-2.5 text-sm text-[var(--text-primary)] pt-4 border-t border-[var(--border-subtle)]">
                  <li class="flex items-center gap-2.5">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>
                      {{
                        plan.monthly_message_quota !== null && plan.monthly_message_quota !== undefined
                          ? `${Number(plan.monthly_message_quota).toLocaleString()} رسالة اعتيادية شهرياً`
                          : 'رسائل اعتيادية غير محدودة'
                      }}
                    </span>
                  </li>
                  <li class="flex items-center gap-2.5">
                    <Sparkles class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
                    <span class="text-purple-700 dark:text-purple-300 font-semibold">
                      {{
                        plan.monthly_ai_quota !== null && plan.monthly_ai_quota !== undefined
                          ? `${Number(plan.monthly_ai_quota).toLocaleString()} رد بالذكاء الاصطناعي (Groq AI)`
                          : 'ذكاء اصطناعي غير محدود'
                      }}
                    </span>
                  </li>
                  <li class="flex items-center gap-2.5">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>{{ plan.max_businesses ? `${plan.max_businesses} متاجر نشطة` : 'متاجر غير محدودة' }}</span>
                  </li>
                  <li class="flex items-center gap-2.5">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>دعم 5 قنوات (واتساب • تيليجرام • فيسبوك • إنستجرام • تيك توك)</span>
                  </li>
                  <li class="flex items-center gap-2.5">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>صندوق الوارد الموحد + الردود الذكية + تصدير CSV</span>
                  </li>
                </ul>
              </div>

              <div class="mt-6 pt-4 border-t border-[var(--border-subtle)]">
                <BaseButton
                  v-if="currentPlan?.id === plan.id"
                  variant="secondary"
                  block
                  disabled
                >
                  باقتك المفعلة حالياً
                </BaseButton>
                <BaseButton
                  v-else
                  block
                  :loading="isCheckingOut"
                  @click="initiateCheckout(plan)"
                >
                  <CreditCard v-if="!isCheckingOut" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>
                    {{
                      currentPlan && Number(plan.price_monthly) < Number(currentPlan.price_monthly)
                        ? 'التبديل لهذه الباقة عبر فوري (Fawry)'
                        : 'ترقية الباقة عبر فوري (Fawry)'
                    }}
                  </span>
                </BaseButton>
              </div>
            </BaseCard>
          </div>

          <!-- Top-Ups & Add-ons Grid -->
          <BaseCard v-if="addonPacks.length > 0" class="space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <h2 class="text-base sm:text-lg font-bold text-[var(--text-primary)] flex items-center gap-2">
                  <Zap class="w-5 h-5 text-amber-500 shrink-0" aria-hidden="true" />
                  <span>شحن إضافات فورية (Top-ups &amp; Add-ons)</span>
                </h2>
                <p class="text-xs sm:text-sm text-[var(--text-secondary)] mt-1">
                  اشحن رصيد الذكاء الاصطناعي أو الرسائل أو أضف متجراً جديداً فوراً بدون تغيير موعد تجديد باقتك.
                </p>
              </div>
              <BaseBadge v-if="!activeSubscription" tone="warning">يتطلب باقة نشطة</BaseBadge>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
              <div
                v-for="pack in addonPacks"
                :key="pack.id"
                class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-col justify-between gap-4 hover:border-[var(--accent-primary)] transition"
              >
                <div class="space-y-2.5">
                  <div class="flex items-center justify-between gap-2">
                    <div class="w-9 h-9 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--accent-primary)]">
                      <component :is="addonTypeIcon(pack.type)" class="w-4 h-4" aria-hidden="true" />
                    </div>
                    <BaseBadge tone="neutral">{{ addonTypeLabel(pack.type) }}</BaseBadge>
                  </div>
                  <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ pack.name }}</h3>
                  <div class="text-2xl font-black text-[var(--text-primary)] font-mono flex items-baseline gap-1" dir="ltr">
                    <span>{{ Number(pack.price).toLocaleString() }}</span>
                    <span class="text-xs font-normal text-[var(--text-secondary)]">EGP</span>
                  </div>
                </div>

                <BaseButton
                  block
                  variant="soft"
                  :disabled="!activeSubscription || checkingOutAddonId !== null"
                  :loading="checkingOutAddonId === pack.id"
                  @click="initiateAddonCheckout(pack)"
                >
                  <Zap v-if="checkingOutAddonId !== pack.id" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>شراء فوري عبر فوري</span>
                </BaseButton>
              </div>
            </div>
          </BaseCard>

          <!-- Recent Transactions -->
          <BaseCard class="space-y-4">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Clock class="w-4 h-4 text-[var(--text-secondary)] shrink-0" aria-hidden="true" />
              <span>سجل عمليات الدفع والاشتراك ({{ recentTransactions.length }})</span>
            </h2>

            <div v-if="recentTransactions.length === 0" class="text-center py-8 text-sm text-[var(--text-secondary)]">
              لا توجد عمليات سداد سابقة مسجلة.
            </div>

            <template v-else>
              <!-- Mobile Cards -->
              <div class="md:hidden space-y-3">
                <div
                  v-for="t in recentTransactions"
                  :key="'m-' + t.id"
                  class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2 text-xs"
                >
                  <div class="flex items-center justify-between gap-2">
                    <span class="font-mono text-[var(--accent-primary)] font-bold" dir="ltr">{{ t.fawry_reference_number || t.reference_number }}</span>
                    <BaseBadge :tone="t.status === 'paid' ? 'success' : 'warning'">
                      {{ t.status === 'paid' ? 'مكتمل' : 'قيد السداد' }}
                    </BaseBadge>
                  </div>
                  <div class="flex items-center justify-between text-[var(--text-primary)] text-sm">
                    <span>{{ t.type === 'addon' ? (t.payment_data?.addon_name || 'إضافة فورية') : (t.plan?.name || 'اشتراك باقة') }}</span>
                    <span class="font-bold font-mono">{{ t.amount }} {{ t.currency }}</span>
                  </div>
                  <div class="text-[var(--text-muted)] font-mono">{{ new Date(t.created_at).toLocaleDateString('ar-EG') }}</div>
                </div>
              </div>

              <!-- Desktop Table -->
              <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm text-start">
                  <thead>
                    <tr class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs">
                      <th class="text-start py-3 px-3 font-mono">رقم المرجع (Fawry Ref)</th>
                      <th class="text-start py-3 px-3">الباقة</th>
                      <th class="text-start py-3 px-3">المبلغ</th>
                      <th class="text-start py-3 px-3">الحالة</th>
                      <th class="text-start py-3 px-3">التاريخ</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="t in recentTransactions" :key="t.id" class="text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]/60 transition">
                      <td class="py-3.5 px-3 font-mono text-[var(--accent-primary)] font-bold" dir="ltr">{{ t.fawry_reference_number || t.reference_number }}</td>
                      <td class="py-3.5 px-3">{{ t.type === 'addon' ? (t.payment_data?.addon_name || 'إضافة فورية') : (t.plan?.name || 'اشتراك باقة') }}</td>
                      <td class="py-3.5 px-3 font-bold font-mono">{{ t.amount }} {{ t.currency }}</td>
                      <td class="py-3.5 px-3">
                        <BaseBadge :tone="t.status === 'paid' ? 'success' : 'warning'">
                          {{ t.status === 'paid' ? 'مكتمل' : 'قيد السداد' }}
                        </BaseBadge>
                      </td>
                      <td class="py-3.5 px-3 text-[var(--text-secondary)] font-mono text-xs">
                        {{ new Date(t.created_at).toLocaleDateString('ar-EG') }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </BaseCard>
        </template>
      </div>

      <!-- FAWRY CHECKOUT MODAL -->
      <BaseModal
        :show="Boolean(activeChargeModal)"
        max-width="md"
        @close="closeChargeModal"
      >
        <template #header>
          <div class="flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-500/20 text-amber-600 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 flex items-center justify-center shrink-0">
              <CreditCard class="w-5 h-5" aria-hidden="true" />
            </div>
            <div class="min-w-0">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">إتمام السداد عبر فوري (FawryPay)</h2>
              <p class="text-xs text-[var(--text-secondary)] truncate mt-0.5">الدفع متاح في أي منفذ فوري أو محفظة إلكترونية</p>
            </div>
          </div>
        </template>

        <div v-if="activeChargeModal" class="space-y-4">
          <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3 text-center">
            <span class="text-xs font-mono text-[var(--text-secondary)] block">الرقم المرجعي للدفع (Fawry Reference Code)</span>
            <div class="text-2xl sm:text-3xl font-mono font-black text-amber-600 dark:text-amber-300 select-all" dir="ltr">
              {{ activeChargeModal.fawry_reference_number }}
            </div>
            <BaseButton variant="secondary" size="sm" @click="copyReferenceCode">
              <Check v-if="copiedCode" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
              <Copy v-else class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ copiedCode ? 'تم النسخ!' : 'نسخ الرقم المرجعي' }}</span>
            </BaseButton>
          </div>

          <div class="space-y-2 text-sm text-[var(--text-primary)] p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
            <div class="flex justify-between gap-2">
              <span class="text-[var(--text-secondary)]">{{ activeChargeModal.type === 'addon' ? 'الإضافة المختارة:' : 'الباقة المختارة:' }}</span>
              <span class="font-bold">{{ activeChargeModal.type === 'addon' ? activeChargeModal.addon_pack?.name : activeChargeModal.plan?.name }}</span>
            </div>
            <div v-if="activeChargeModal.type !== 'addon'" class="flex justify-between gap-2">
              <span class="text-[var(--text-secondary)]">نظام الفوترة:</span>
              <span>{{ activeChargeModal.plan?.billing_cycle === 'yearly' ? 'سنوي' : 'شهري' }}</span>
            </div>
            <div class="flex justify-between gap-2 pt-2 border-t border-[var(--border-subtle)]">
              <span class="font-bold">إجمالي المبلغ:</span>
              <span class="text-base font-black text-emerald-700 dark:text-emerald-300 font-mono">{{ activeChargeModal.amount }} {{ activeChargeModal.currency }}</span>
            </div>
          </div>

          <div class="p-3.5 rounded-xl bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 text-xs text-amber-900 dark:text-amber-100 space-y-1.5">
            <p class="font-bold">تعليمات الدفع السريع:</p>
            <p>1. توجّه لأقرب منفذ فوري أو افتح تطبيق محفظتك الإلكترونية (Vodafone Cash / InstaPay / myFawry).</p>
            <p>2. اختر <strong>فوري باي (FawryPay)</strong> وأدخل الرقم المرجعي الموضح أعلاه لإتمام السداد.</p>
            <p v-if="isPollingStatus" class="flex items-center gap-1.5 text-emerald-700 dark:text-emerald-300 font-semibold pt-1">
              <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
              <span>جاري التحقق التلقائي من حالة السداد... سيتم التفعيل فور الدفع بدون تحديث الصفحة.</span>
            </p>
          </div>

          <div
            v-if="activeChargeModal.fawry_mode === 'sandbox' && fawryConfig.mode === 'sandbox'"
            class="p-4 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 border border-indigo-200 dark:border-indigo-500/30 space-y-3"
          >
            <div class="flex items-center gap-2 text-xs font-semibold text-indigo-800 dark:text-indigo-200">
              <Zap class="w-4 h-4 text-amber-500 dark:text-amber-300 shrink-0" aria-hidden="true" />
              <span>وضع تجريبي (Sandbox): يمكنك اختبار السداد فوراً</span>
            </div>
            <BaseButton
              block
              variant="soft"
              :loading="isSimulating"
              @click="simulatePayment"
            >
              <CheckCircle2 v-if="!isSimulating" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ isSimulating ? 'جاري محاكاة السداد...' : 'محاكاة سداد فوري ناجح وتفعيل الباقة الآن' }}</span>
            </BaseButton>
          </div>

          <BaseButton
            v-if="activeChargeModal.checkout_url"
            block
            @click="openCheckoutUrl(activeChargeModal.checkout_url)"
          >
            <span>الانتقال لبوابة فوري باي (FawryPay)</span>
            <ExternalLink class="w-4 h-4 shrink-0" aria-hidden="true" />
          </BaseButton>
        </div>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>
