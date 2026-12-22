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
  Plus,
  Smartphone,
  Sparkles,
  Store,
  Upload,
  Wallet,
  X,
  Zap,
} from 'lucide-vue-next';

const route = useRoute();
const authStore = useAuthStore();

const loading = ref(true);
const activeSubscription = ref(null);
const plans = ref([]);
const addonPacks = ref([]);
const wallet = ref({ balance: 0, free_ai_balance: 0, total_ai_available: 0, currency: 'EGP' });
const walletLedger = ref([]);
const topupRequests = ref([]);
const aiUsageLogs = ref([]);
const manualGateways = ref({ instapay_address: '', instapay_name: '', vodafone_cash_number: '' });
const fawryConfig = ref({ mode: 'sandbox' });

const billingCycle = ref('monthly');
const activeHistoryTab = ref('ledger');
const checkingOutPlanId = ref(null);
const checkingOutAddonId = ref(null);

const topupModalOpen = ref(false);
const topupTab = ref('fawry');
const topupAmount = ref(200);
const topupShortfallNotice = ref('');
const manualSenderRef = ref('');
const manualReceiptFile = ref(null);
const manualSubmitting = ref(false);
const fawrySubmitting = ref(false);
const activeCharge = ref(null);
const isSimulating = ref(false);
const isPollingStatus = ref(false);
const copiedKey = ref('');

const errorBanner = ref('');
const successBanner = ref('');
let statusPollTimer = null;

const currentPlan = computed(() => activeSubscription.value?.plan);
const quickAmounts = [100, 250, 500, 1000];

const formatEgp = (val, decimals = 2) => Number(val || 0).toLocaleString('en-US', {
  minimumFractionDigits: Math.min(2, decimals),
  maximumFractionDigits: decimals,
});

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
        activeCharge.value = null;
        topupModalOpen.value = false;
        successBanner.value = 'تم تأكيد شحن المحفظة تلقائياً وإضافة الرصيد بنجاح!';
        showToast(successBanner.value);
        await Promise.all([authStore.fetchBootstrap(), loadSubscription(true)]);
      } else if (status === 'failed' || status === 'cancelled') {
        stopStatusPolling();
        errorBanner.value = 'لم تكتمل عملية الدفع عبر فوري. يرجى المحاولة مرة أخرى.';
      }
    } catch {
      // ignore transient network errors
    }
  }, 5000);
}

function openTopupModal(prefillAmount = null, notice = '') {
  topupShortfallNotice.value = notice;
  if (prefillAmount && Number(prefillAmount) > 0) {
    topupAmount.value = Math.max(10, Math.ceil(Number(prefillAmount)));
  }
  activeCharge.value = null;
  manualSenderRef.value = '';
  manualReceiptFile.value = null;
  topupModalOpen.value = true;
}

function closeTopupModal() {
  stopStatusPolling();
  topupModalOpen.value = false;
  activeCharge.value = null;
  topupShortfallNotice.value = '';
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

function ledgerTypeLabel(type) {
  const map = {
    topup: 'شحن رصيد',
    subscription: 'اشتراك باقة',
    addon: 'شراء إضافة',
    ai_usage: 'استهلاك AI',
    admin_adjustment: 'تعديل إداري',
    refund: 'استرداد',
  };
  return map[type] || type;
}

function topupStatusBadge(status) {
  if (status === 'approved') return { label: 'مقبول ومُضاف', tone: 'success' };
  if (status === 'rejected') return { label: 'مرفوض', tone: 'danger' };
  return { label: 'قيد المراجعة', tone: 'warning' };
}

function deductedFromLabel(source) {
  if (source === 'free') return 'مجاني';
  if (source === 'paid') return 'مدفوع';
  if (source === 'split') return 'مشترك';
  return source || '—';
}

async function loadSubscription(silent = false) {
  if (!silent) loading.value = true;
  try {
    const { data } = await api.get('/subscription');
    const payload = data?.data || {};
    activeSubscription.value = payload.activeSubscription || null;
    plans.value = payload.plans || [];
    addonPacks.value = payload.addonPacks || [];
    if (payload.wallet) {
      wallet.value = payload.wallet;
      authStore.wallet = payload.wallet;
    }
    walletLedger.value = payload.walletLedger || [];
    topupRequests.value = payload.topupRequests || [];
    aiUsageLogs.value = payload.aiUsageLogs || [];
    manualGateways.value = payload.manualGateways || { instapay_address: '', instapay_name: '', vodafone_cash_number: '' };
    fawryConfig.value = payload.fawryConfig || { mode: 'sandbox' };
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل بيانات المحفظة والاشتراك.', 'error');
  } finally {
    loading.value = false;
  }
}

async function purchasePlan(plan) {
  checkingOutPlanId.value = plan.id;
  errorBanner.value = '';
  successBanner.value = '';
  try {
    const { data } = await api.post('/subscription/checkout', {
      plan_id: plan.id,
      billing_cycle: billingCycle.value,
    });
    successBanner.value = data?.message || `تم تفعيل باقة ${plan.name} بنجاح!`;
    showToast(successBanner.value);
    await Promise.all([authStore.fetchBootstrap(), loadSubscription(true)]);
  } catch (err) {
    const res = err?.response;
    if (res?.status === 402 && res?.data?.code === 'INSUFFICIENT_WALLET_BALANCE') {
      const shortfall = Number(res.data.shortfall_egp || 0);
      const msg = res.data.message || `رصيد المحفظة غير كافٍ. تحتاج لشحن ${shortfall} ج.م.`;
      errorBanner.value = msg;
      openTopupModal(shortfall, msg);
    } else {
      errorBanner.value = res?.data?.message || 'تعذر إتمام الاشتراك من المحفظة.';
    }
  } finally {
    checkingOutPlanId.value = null;
  }
}

async function purchaseAddon(pack) {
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
    successBanner.value = data?.message || `تم شراء الإضافة (${pack.name}) بنجاح!`;
    showToast(successBanner.value);
    await Promise.all([authStore.fetchBootstrap(), loadSubscription(true)]);
  } catch (err) {
    const res = err?.response;
    if (res?.status === 402 && res?.data?.code === 'INSUFFICIENT_WALLET_BALANCE') {
      const shortfall = Number(res.data.shortfall_egp || 0);
      const msg = res.data.message || `رصيد المحفظة غير كافٍ. تحتاج لشحن ${shortfall} ج.م.`;
      errorBanner.value = msg;
      openTopupModal(shortfall, msg);
    } else {
      errorBanner.value = res?.data?.message || 'تعذر شراء الإضافة من المحفظة.';
    }
  } finally {
    checkingOutAddonId.value = null;
  }
}

async function submitFawryTopup() {
  const amt = Number(topupAmount.value || 0);
  if (amt < 10) {
    showToast('الحد الأدنى للشحن هو 10 ج.م.', 'warning');
    return;
  }

  fawrySubmitting.value = true;
  try {
    const { data } = await api.post('/wallet/topup-fawry', { amount: amt });
    const charge = data?.data?.charge;
    if (charge) {
      activeCharge.value = charge;
      startStatusPolling(charge.reference_number);
    } else {
      showToast('تعذر تجهيز كود فوري.', 'error');
    }
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر الاتصال ببوابة فوري.', 'error');
  } finally {
    fawrySubmitting.value = false;
  }
}

async function simulateFawryPayment() {
  if (!activeCharge.value?.reference_number) return;
  isSimulating.value = true;
  try {
    const { data } = await api.post('/subscription/simulate', {
      reference_number: activeCharge.value.reference_number,
    });
    stopStatusPolling();
    activeCharge.value = null;
    topupModalOpen.value = false;
    successBanner.value = data?.message || 'تم شحن المحفظة بنجاح!';
    showToast(successBanner.value);
    await Promise.all([authStore.fetchBootstrap(), loadSubscription(true)]);
  } catch (err) {
    showToast(err?.response?.data?.message || 'فشل محاكاة الدفع.', 'error');
  } finally {
    isSimulating.value = false;
  }
}

function handleReceiptChange(event) {
  const file = event?.target?.files?.[0] || null;
  if (!file) {
    manualReceiptFile.value = null;
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    showToast('حجم الصورة يجب ألا يتجاوز 5 ميجابايت.', 'warning');
    manualReceiptFile.value = null;
    return;
  }
  manualReceiptFile.value = file;
}

async function submitManualTopup() {
  const amt = Number(topupAmount.value || 0);
  if (amt < 10) {
    showToast('الحد الأدنى للشحن هو 10 ج.م.', 'warning');
    return;
  }
  if (!manualSenderRef.value.trim()) {
    showToast('يرجى إدخال رقم التحويل أو الحساب المُرسل.', 'warning');
    return;
  }
  if (!manualReceiptFile.value) {
    showToast('يرجى إرفاق صورة إيصال التحويل.', 'warning');
    return;
  }

  manualSubmitting.value = true;
  try {
    const formData = new FormData();
    formData.append('method', topupTab.value);
    formData.append('amount_egp', String(amt));
    formData.append('sender_reference', manualSenderRef.value.trim());
    formData.append('receipt', manualReceiptFile.value);

    const { data } = await api.post('/wallet/topup-manual', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    topupModalOpen.value = false;
    activeHistoryTab.value = 'requests';
    successBanner.value = data?.message || 'تم إرسال طلب الشحن للمراجعة بنجاح.';
    showToast(successBanner.value);
    await loadSubscription(true);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر إرسال طلب الشحن.', 'error');
  } finally {
    manualSubmitting.value = false;
  }
}

async function copyValue(value, key) {
  if (!value) return;
  try {
    await navigator.clipboard.writeText(String(value));
    copiedKey.value = key;
    showToast('تم النسخ بنجاح.');
    setTimeout(() => {
      if (copiedKey.value === key) copiedKey.value = '';
    }, 2000);
  } catch {
    showToast('تعذر النسخ التلقائي.', 'warning');
  }
}

async function openCheckoutUrl(url) {
  await openExternalUrl(url);
}

onIonViewWillEnter(() => {
  document.title = 'المحفظة الموحدة والاشتراكات - Vertex';
});

onBeforeUnmount(() => {
  stopStatusPolling();
});

onMounted(async () => {
  document.title = 'المحفظة الموحدة والاشتراكات - Vertex';
  await loadSubscription();
  if (route.query.topup === '1') {
    openTopupModal();
  }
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

        <!-- Unified Owner Wallet Header -->
        <BaseCard class="bg-gradient-to-br from-indigo-50/75 via-[var(--bg-surface)] to-[var(--bg-surface)] dark:from-indigo-950/35 dark:via-[var(--bg-surface)] dark:to-[var(--bg-surface)] space-y-5">
          <div class="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
            <div class="space-y-1.5">
              <BaseBadge tone="primary">
                <Wallet class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>محفظة المالك الموحدة</span>
              </BaseBadge>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">المحفظة، الاشتراكات، وبوابات الشحن</h1>
              <p class="text-sm text-[var(--text-secondary)]">
                اشحن محفظتك عبر Fawry أو InstaPay أو Vodafone Cash، وادفع الباقات والإضافات واستهلاك الـ AI من رصيد واحد.
              </p>
            </div>

            <BaseButton @click="openTopupModal()" class="w-full sm:w-auto shrink-0">
              <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>شحن المحفظة (Top Up)</span>
            </BaseButton>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1">
              <span class="text-xs text-[var(--text-secondary)]">رصيد المحفظة (مدفوع)</span>
              <div class="text-2xl font-black font-mono text-indigo-700 dark:text-indigo-300 tabular-nums" dir="ltr">
                {{ formatEgp(wallet.balance, 2) }} <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
            </div>

            <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1">
              <span class="text-xs text-[var(--text-secondary)]">رصيد AI المجاني (الباقة)</span>
              <div class="text-2xl font-black font-mono text-purple-700 dark:text-purple-300 tabular-nums" dir="ltr">
                {{ formatEgp(wallet.free_ai_balance, 2) }} <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
            </div>

            <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1">
              <span class="text-xs text-[var(--text-secondary)]">الإجمالي المتاح للـ AI</span>
              <div class="text-2xl font-black font-mono text-emerald-700 dark:text-emerald-300 tabular-nums" dir="ltr">
                {{ formatEgp(wallet.total_ai_available, 2) }} <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
            </div>

            <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
              <span class="text-xs text-[var(--text-secondary)] block">الباقة الحالية</span>
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm font-bold text-[var(--text-primary)] truncate">{{ currentPlan?.name || 'غير مفعلة' }}</span>
                <BaseBadge v-if="activeSubscription" :tone="activeSubscription.status === 'active' ? 'success' : 'primary'">
                  {{ activeSubscription.status === 'active' ? 'نشطة' : 'تجريبية' }}
                </BaseBadge>
                <BaseBadge v-else tone="danger">منتهية</BaseBadge>
              </div>
              <div v-if="activeSubscription?.ends_at" class="text-xs font-mono text-[var(--text-muted)]">
                تنتهي: {{ new Date(activeSubscription.ends_at).toLocaleDateString('ar-EG') }}
              </div>
            </div>
          </div>
        </BaseCard>

        <SkeletonLoader v-if="loading" :rows="3" />

        <template v-else>
          <!-- Billing Cycle Toggle -->
          <div class="flex flex-wrap items-center justify-center gap-3">
            <span class="text-sm font-semibold text-[var(--text-secondary)]">نظام الفوترة:</span>
            <div class="flex items-center p-1 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-sm">
              <button
                type="button"
                @click="billingCycle = 'monthly'"
                :aria-pressed="billingCycle === 'monthly'"
                class="min-h-[44px] px-4 py-2 rounded-lg transition font-semibold cursor-pointer"
                :class="billingCycle === 'monthly' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
              >
                شهري
              </button>
              <button
                type="button"
                @click="billingCycle = 'yearly'"
                :aria-pressed="billingCycle === 'yearly'"
                class="min-h-[44px] px-4 py-2 rounded-lg transition font-semibold flex items-center gap-2 cursor-pointer"
                :class="billingCycle === 'yearly' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
              >
                <span>سنوي</span>
                <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">وفر شهرين</span>
              </button>
            </div>
          </div>

          <!-- Plans Grid -->
          <div class="grid grid-cols-1 gap-6" :class="plans.length === 2 ? 'md:grid-cols-2 max-w-4xl mx-auto' : 'md:grid-cols-3'">
            <BaseCard
              v-for="plan in plans"
              :key="plan.id"
              interactive
              class="flex flex-col justify-between relative"
              :class="currentPlan?.id === plan.id ? 'border-[var(--accent-primary)] ring-2 ring-[var(--accent-soft)]' : ''"
            >
              <div v-if="currentPlan?.id === plan.id" class="absolute -top-3 inset-x-0 flex justify-center pointer-events-none">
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
                      رصيد AI مجاني مشمول: {{ formatEgp(plan.included_ai_credit_egp || 0, 2) }} ج.م
                    </span>
                  </li>
                  <li class="flex items-center gap-2.5">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>{{ plan.max_businesses ? `${plan.max_businesses} متاجر نشطة` : 'متاجر غير محدودة' }}</span>
                  </li>
                </ul>
              </div>

              <div class="mt-6 pt-4 border-t border-[var(--border-subtle)]">
                <BaseButton
                  block
                  :variant="currentPlan?.id === plan.id ? 'soft' : 'primary'"
                  :loading="checkingOutPlanId === plan.id"
                  :disabled="checkingOutPlanId !== null"
                  @click="purchasePlan(plan)"
                >
                  <Wallet v-if="checkingOutPlanId !== plan.id" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>{{ currentPlan?.id === plan.id ? 'تجديد الباقة من المحفظة' : 'دفع وتفعيل من المحفظة' }}</span>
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
                  <span>الإضافات الفورية (Add-ons)</span>
                </h2>
                <p class="text-xs sm:text-sm text-[var(--text-secondary)] mt-1">
                  اشترِ باقات رسائل أو متاجر إضافية فوراً من رصيد محفظتك بدون تغيير موعد تجديد باقتك.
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
                  @click="purchaseAddon(pack)"
                >
                  <Wallet v-if="checkingOutAddonId !== pack.id" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>شراء من المحفظة</span>
                </BaseButton>
              </div>
            </div>
          </BaseCard>

          <!-- History Tabs: Ledger / Top-Up Requests / AI Usage -->
          <BaseCard class="space-y-4">
            <div class="flex items-center gap-2 overflow-x-auto pb-1 border-b border-[var(--border-subtle)]">
              <button
                type="button"
                @click="activeHistoryTab = 'ledger'"
                class="min-h-[42px] px-4 py-2 rounded-xl text-sm font-semibold transition cursor-pointer shrink-0"
                :class="activeHistoryTab === 'ledger' ? 'bg-[var(--accent-primary)] text-white' : 'text-[var(--text-secondary)] hover:bg-[var(--bg-elevated)]'"
              >
                سجل حركات المحفظة ({{ walletLedger.length }})
              </button>
              <button
                type="button"
                @click="activeHistoryTab = 'requests'"
                class="min-h-[42px] px-4 py-2 rounded-xl text-sm font-semibold transition cursor-pointer shrink-0"
                :class="activeHistoryTab === 'requests' ? 'bg-[var(--accent-primary)] text-white' : 'text-[var(--text-secondary)] hover:bg-[var(--bg-elevated)]'"
              >
                طلبات الشحن ({{ topupRequests.length }})
              </button>
              <button
                type="button"
                @click="activeHistoryTab = 'ai'"
                class="min-h-[42px] px-4 py-2 rounded-xl text-sm font-semibold transition cursor-pointer shrink-0"
                :class="activeHistoryTab === 'ai' ? 'bg-[var(--accent-primary)] text-white' : 'text-[var(--text-secondary)] hover:bg-[var(--bg-elevated)]'"
              >
                سجل استهلاك AI ({{ aiUsageLogs.length }})
              </button>
            </div>

            <!-- Tab 1: Wallet Ledger -->
            <div v-if="activeHistoryTab === 'ledger'">
              <div v-if="walletLedger.length === 0" class="text-center py-8 text-sm text-[var(--text-secondary)]">
                لا توجد حركات مسجلة في المحفظة بعد.
              </div>
              <div v-else class="overflow-x-auto">
                <table class="w-full text-xs sm:text-sm text-start">
                  <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs">
                    <tr>
                      <th class="py-2.5 px-3 text-start">النوع</th>
                      <th class="py-2.5 px-3 text-start">الوصف</th>
                      <th class="py-2.5 px-3 text-center">المبلغ</th>
                      <th class="py-2.5 px-3 text-center">قبل ← بعد</th>
                      <th class="py-2.5 px-3 text-end">التاريخ</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="tx in walletLedger" :key="tx.id" class="hover:bg-[var(--bg-elevated)]/60">
                      <td class="py-3 px-3">
                        <BaseBadge :tone="tx.direction === 'credit' ? 'success' : 'warning'">
                          {{ ledgerTypeLabel(tx.type) }}
                        </BaseBadge>
                      </td>
                      <td class="py-3 px-3 text-[var(--text-primary)]">{{ tx.description || '—' }}</td>
                      <td class="py-3 px-3 text-center font-mono font-bold" :class="tx.direction === 'credit' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'" dir="ltr">
                        {{ tx.direction === 'credit' ? '+' : '-' }}{{ formatEgp(tx.amount_egp, 4) }}
                      </td>
                      <td class="py-3 px-3 text-center font-mono text-xs text-[var(--text-secondary)]" dir="ltr">
                        {{ formatEgp(tx.balance_before, 2) }} → {{ formatEgp(tx.balance_after, 2) }}
                      </td>
                      <td class="py-3 px-3 text-end font-mono text-xs text-[var(--text-muted)]">
                        {{ tx.created_at ? new Date(tx.created_at).toLocaleString('ar-EG') : '—' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Tab 2: Manual Top-Up Requests -->
            <div v-else-if="activeHistoryTab === 'requests'">
              <div v-if="topupRequests.length === 0" class="text-center py-8 text-sm text-[var(--text-secondary)]">
                لا توجد طلبات شحن يدوية حتى الآن.
              </div>
              <div v-else class="overflow-x-auto">
                <table class="w-full text-xs sm:text-sm text-start">
                  <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs">
                    <tr>
                      <th class="py-2.5 px-3 text-start">البوابة</th>
                      <th class="py-2.5 px-3 text-center">المبلغ</th>
                      <th class="py-2.5 px-3 text-start">المرجع</th>
                      <th class="py-2.5 px-3 text-center">الحالة</th>
                      <th class="py-2.5 px-3 text-start">ملاحظات الإدارة</th>
                      <th class="py-2.5 px-3 text-end">التاريخ</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="req in topupRequests" :key="req.id" class="hover:bg-[var(--bg-elevated)]/60">
                      <td class="py-3 px-3 font-semibold">{{ req.method === 'instapay' ? 'InstaPay' : 'Vodafone Cash' }}</td>
                      <td class="py-3 px-3 text-center font-mono font-bold" dir="ltr">{{ formatEgp(req.amount_egp, 2) }} EGP</td>
                      <td class="py-3 px-3 font-mono text-xs" dir="ltr">{{ req.sender_reference }}</td>
                      <td class="py-3 px-3 text-center">
                        <BaseBadge :tone="topupStatusBadge(req.status).tone">{{ topupStatusBadge(req.status).label }}</BaseBadge>
                      </td>
                      <td class="py-3 px-3 text-xs text-[var(--text-secondary)]">{{ req.admin_notes || '—' }}</td>
                      <td class="py-3 px-3 text-end font-mono text-xs text-[var(--text-muted)]">
                        {{ new Date(req.created_at).toLocaleString('ar-EG') }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Tab 3: AI Usage Logs -->
            <div v-else>
              <div v-if="aiUsageLogs.length === 0" class="text-center py-8 text-sm text-[var(--text-secondary)]">
                لا توجد عمليات استهلاك للذكاء الاصطناعي مسجلة حتى الآن.
              </div>
              <div v-else class="overflow-x-auto">
                <table class="w-full text-xs text-start">
                  <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                    <tr>
                      <th class="py-2.5 px-3 text-start">الموديل</th>
                      <th class="py-2.5 px-3 text-center">إرسال / استقبال</th>
                      <th class="py-2.5 px-3 text-center">التكلفة (EGP)</th>
                      <th class="py-2.5 px-3 text-center">مصدر الخصم</th>
                      <th class="py-2.5 px-3 text-end">الوقت</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="log in aiUsageLogs" :key="log.id" class="hover:bg-[var(--bg-elevated)]/60">
                      <td class="py-2.5 px-3 font-mono font-semibold" dir="ltr">{{ log.model }}</td>
                      <td class="py-2.5 px-3 text-center font-mono" dir="ltr">{{ log.prompt_tokens }} / {{ log.completion_tokens }}</td>
                      <td class="py-2.5 px-3 text-center font-mono font-bold" dir="ltr">{{ formatEgp(log.charged_cost_egp, 4) }}</td>
                      <td class="py-2.5 px-3 text-center">
                        <BaseBadge :tone="log.deducted_from === 'free' ? 'purple' : log.deducted_from === 'paid' ? 'primary' : 'warning'">
                          {{ deductedFromLabel(log.deducted_from) }}
                        </BaseBadge>
                      </td>
                      <td class="py-2.5 px-3 text-end font-mono text-[var(--text-muted)]">
                        {{ log.created_at ? new Date(log.created_at).toLocaleString('ar-EG') : '—' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </BaseCard>
        </template>
      </div>

      <!-- TOP UP WALLET MODAL (3 TABS: Fawry / InstaPay / Vodafone Cash) -->
      <BaseModal :show="topupModalOpen" max-width="lg" @close="closeTopupModal">
        <template #header>
          <div class="flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
              <Wallet class="w-5 h-5" aria-hidden="true" />
            </div>
            <div class="min-w-0">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">شحن محفظة المالك</h2>
              <p class="text-xs text-[var(--text-secondary)] truncate mt-0.5">اختر بوابة الدفع المناسبة لك لشحن رصيدك</p>
            </div>
          </div>
        </template>

        <div class="space-y-4">
          <div v-if="topupShortfallNotice" class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/35 border border-amber-300 dark:border-amber-500/40 text-xs font-semibold text-amber-800 dark:text-amber-200">
            {{ topupShortfallNotice }}
          </div>

          <!-- Gateway Tabs -->
          <div class="grid grid-cols-3 gap-1.5 p-1 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs sm:text-sm font-semibold">
            <button
              type="button"
              @click="topupTab = 'fawry'; activeCharge = null; stopStatusPolling()"
              class="min-h-[42px] rounded-lg transition cursor-pointer flex items-center justify-center gap-1.5"
              :class="topupTab === 'fawry' ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
            >
              <CreditCard class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>Fawry</span>
            </button>
            <button
              type="button"
              @click="topupTab = 'instapay'; activeCharge = null; stopStatusPolling()"
              class="min-h-[42px] rounded-lg transition cursor-pointer flex items-center justify-center gap-1.5"
              :class="topupTab === 'instapay' ? 'bg-purple-600 text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
            >
              <Zap class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>InstaPay</span>
            </button>
            <button
              type="button"
              @click="topupTab = 'vodafone_cash'; activeCharge = null; stopStatusPolling()"
              class="min-h-[42px] rounded-lg transition cursor-pointer flex items-center justify-center gap-1.5"
              :class="topupTab === 'vodafone_cash' ? 'bg-rose-600 text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
            >
              <Smartphone class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>Vodafone</span>
            </button>
          </div>

          <!-- Shared Amount Input -->
          <div v-if="!activeCharge" class="space-y-2">
            <label class="text-xs font-semibold text-[var(--text-secondary)] block">مبلغ الشحن (ج.م)</label>
            <input
              v-model="topupAmount"
              type="number"
              min="10"
              step="1"
              dir="ltr"
              class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-base font-mono font-bold text-[var(--text-primary)] focus:outline-none focus:border-[var(--accent-primary)]"
            />
            <div class="flex flex-wrap gap-2">
              <button
                v-for="preset in quickAmounts"
                :key="preset"
                type="button"
                @click="topupAmount = preset"
                class="px-3 py-1.5 rounded-lg text-xs font-mono font-semibold border transition cursor-pointer"
                :class="Number(topupAmount) === preset ? 'border-[var(--accent-primary)] bg-[var(--accent-soft)] text-[var(--accent-primary)]' : 'border-[var(--border-subtle)] bg-[var(--bg-elevated)] text-[var(--text-secondary)]'"
              >
                +{{ preset }} ج.م
              </button>
            </div>
          </div>

          <!-- TAB 1: FAWRY -->
          <div v-if="topupTab === 'fawry'" class="space-y-4">
            <template v-if="!activeCharge">
              <p class="text-xs text-[var(--text-secondary)]">
                احصل على كود دفع فوري باي (FawryPay) فوري يُضاف رصيدك تلقائياً بعد السداد مباشرة.
              </p>
              <BaseButton block :loading="fawrySubmitting" @click="submitFawryTopup">
                <CreditCard v-if="!fawrySubmitting" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إنشاء كود دفع فوري ({{ formatEgp(topupAmount, 0) }} ج.م)</span>
              </BaseButton>
            </template>

            <template v-else>
              <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-center space-y-2.5">
                <span class="text-xs font-mono text-[var(--text-secondary)] block">كود فوري المرجعي (Fawry Reference)</span>
                <div class="text-3xl font-mono font-black text-amber-600 dark:text-amber-300 select-all" dir="ltr">
                  {{ activeCharge.fawry_reference_number }}
                </div>
                <BaseButton variant="secondary" size="sm" @click="copyValue(activeCharge.fawry_reference_number, 'fawry')">
                  <Check v-if="copiedKey === 'fawry'" class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                  <Copy v-else class="w-4 h-4" aria-hidden="true" />
                  <span>{{ copiedKey === 'fawry' ? 'تم النسخ!' : 'نسخ الكود' }}</span>
                </BaseButton>
              </div>

              <div v-if="isPollingStatus" class="flex items-center justify-center gap-2 text-xs text-emerald-700 dark:text-emerald-300 font-semibold">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>جاري التحقق التلقائي من السداد... سيتم شحن المحفظة فور الدفع.</span>
              </div>

              <BaseButton
                v-if="activeCharge.fawry_mode === 'sandbox' && fawryConfig.mode === 'sandbox'"
                block
                variant="soft"
                :loading="isSimulating"
                @click="simulateFawryPayment"
              >
                <Zap v-if="!isSimulating" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>محاكاة سداد فوري ناجح (Sandbox)</span>
              </BaseButton>

              <BaseButton v-if="activeCharge.checkout_url" block @click="openCheckoutUrl(activeCharge.checkout_url)">
                <span>الدفع أونلاين عبر بوابة فوري</span>
                <ExternalLink class="w-4 h-4 shrink-0" aria-hidden="true" />
              </BaseButton>
            </template>
          </div>

          <!-- TAB 2 & 3: INSTAPAY / VODAFONE CASH -->
          <div v-else class="space-y-4">
            <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2.5 text-sm">
              <div v-if="topupTab === 'instapay'" class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs text-[var(--text-secondary)]">عنوان InstaPay للتحويل:</span>
                  <span class="text-xs font-semibold text-[var(--text-primary)]">{{ manualGateways.instapay_name || 'VERTEX' }}</span>
                </div>
                <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)]">
                  <span class="font-mono font-bold text-purple-700 dark:text-purple-300 truncate" dir="ltr">
                    {{ manualGateways.instapay_address || 'غير محدد بعد' }}
                  </span>
                  <BaseButton variant="secondary" size="sm" @click="copyValue(manualGateways.instapay_address, 'instapay')">
                    <Check v-if="copiedKey === 'instapay'" class="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                    <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>نسخ</span>
                  </BaseButton>
                </div>
              </div>

              <div v-else class="space-y-2">
                <span class="text-xs text-[var(--text-secondary)] block">رقم فودافون كاش للتحويل:</span>
                <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)]">
                  <span class="font-mono font-bold text-rose-700 dark:text-rose-300 truncate" dir="ltr">
                    {{ manualGateways.vodafone_cash_number || 'غير محدد بعد' }}
                  </span>
                  <BaseButton variant="secondary" size="sm" @click="copyValue(manualGateways.vodafone_cash_number, 'vodafone')">
                    <Check v-if="copiedKey === 'vodafone'" class="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                    <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>نسخ</span>
                  </BaseButton>
                </div>
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="text-xs font-semibold text-[var(--text-secondary)] block">
                {{ topupTab === 'instapay' ? 'اسم/عنوان الحساب أو رقم العملية المرجعي' : 'الرقم المحوّل منه أو رقم العملية' }}
              </label>
              <input
                v-model="manualSenderRef"
                type="text"
                placeholder="مثال: 01012345678 / ref-12345"
                class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm text-[var(--text-primary)] focus:outline-none focus:border-[var(--accent-primary)]"
              />
            </div>

            <div class="space-y-1.5">
              <label class="text-xs font-semibold text-[var(--text-secondary)] block">صورة إيصال التحويل (الحد الأقصى 5MB)</label>
              <label class="flex items-center justify-center gap-2 min-h-[52px] px-4 py-3 rounded-xl border border-dashed border-[var(--border-strong)] bg-[var(--bg-elevated)] hover:border-[var(--accent-primary)] cursor-pointer text-xs font-semibold text-[var(--text-secondary)]">
                <Upload class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span class="truncate">{{ manualReceiptFile ? manualReceiptFile.name : 'اضغط لرفع صورة الإيصال (JPG/PNG/WEBP)' }}</span>
                <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="handleReceiptChange" />
              </label>
            </div>

            <BaseButton block :loading="manualSubmitting" @click="submitManualTopup">
              <Clock v-if="!manualSubmitting" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>إرسال طلب الشحن للمراجعة ({{ formatEgp(topupAmount, 0) }} ج.م)</span>
            </BaseButton>
          </div>
        </div>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>
