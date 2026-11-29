<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { IonPage } from '@ionic/vue';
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
  Loader2,
  Sparkles,
  X,
  Zap,
} from 'lucide-vue-next';

const route = useRoute();
const authStore = useAuthStore();

const loading = ref(true);
const activeSubscription = ref(null);
const plans = ref([]);
const recentTransactions = ref([]);
const fawryConfig = ref({ mode: 'sandbox' });

const billingCycle = ref('monthly');
const isCheckingOut = ref(false);
const activeChargeModal = ref(null);
const isSimulating = ref(false);
const copiedCode = ref(false);
const errorBanner = ref('');
const successBanner = ref('');

const currentPlan = computed(() => activeSubscription.value?.plan);

async function loadSubscription() {
  loading.value = true;
  try {
    const { data } = await api.get('/subscription');
    const payload = data?.data || {};
    activeSubscription.value = payload.activeSubscription || null;
    plans.value = payload.plans || [];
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
      await loadSubscription();
    } else {
      errorBanner.value = data?.message || 'حدث خطأ أثناء تجهيز طلب الدفع.';
    }
  } catch (err) {
    errorBanner.value = err?.response?.data?.message || 'تعذر الاتصال بخادم الدفع. حاول مرة أخرى.';
  } finally {
    isCheckingOut.value = false;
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
    successBanner.value = data?.message || 'تم تفعيل الاشتراك وتأكيد السداد بنجاح!';
    showToast(successBanner.value);
    await Promise.all([authStore.fetchBootstrap(), loadSubscription()]);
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
      <div class="max-w-6xl mx-auto p-4 sm:p-6 space-y-6 w-full">
        <div
          v-if="errorBanner"
          class="p-4 rounded-2xl bg-red-950/70 border border-red-700/70 text-red-200 text-xs font-semibold flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-2">
            <AlertCircle class="w-4 h-4 text-red-400 shrink-0" />
            <span>{{ errorBanner }}</span>
          </div>
          <button type="button" @click="errorBanner = ''" class="p-1 rounded-lg hover:bg-white/10 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div
          v-if="successBanner"
          class="p-4 rounded-2xl bg-emerald-950/70 border border-emerald-700/70 text-emerald-200 text-xs font-semibold flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-2">
            <CheckCircle2 class="w-4 h-4 text-emerald-400 shrink-0" />
            <span>{{ successBanner }}</span>
          </div>
          <button type="button" @click="successBanner = ''" class="p-1 rounded-lg hover:bg-white/10 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <!-- Header Banner -->
        <div class="p-6 rounded-2xl bg-gradient-to-r from-slate-900 via-blue-950/40 to-slate-900 border border-slate-800 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
          <div class="space-y-1">
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-blue-500/10 text-blue-400 border border-blue-500/20">
              <Sparkles class="w-3 h-3 text-blue-400" />
              <span>بوابات الدفع الإلكتروني</span>
            </div>
            <h1 class="text-xl font-black text-white">إدارة باقة الاشتراك والدفع عبر فوري (Fawry)</h1>
            <p class="text-xs text-slate-400">
              الخطط تشمل خدمات صندوق الوارد الموحد، الردود الآلية الذكية، وإدارة وتصدير العملاء بكفاءة تامة.
            </p>
          </div>

          <div class="p-3.5 rounded-xl bg-slate-950/80 border border-slate-800 text-end w-full md:w-auto">
            <span class="text-[10px] font-mono text-slate-400 block mb-0.5">الباقة الحالية وحصة الرسائل</span>
            <div class="text-sm font-black text-white flex items-center justify-end gap-2">
              <span
                class="w-2 h-2 rounded-full"
                :class="activeSubscription?.status === 'active' ? 'bg-emerald-400' : activeSubscription?.status === 'trial' ? 'bg-blue-400' : 'bg-rose-400'"
              ></span>
              <span>{{ currentPlan?.name || 'حساب غير مفعل' }}</span>
              <span
                v-if="activeSubscription"
                class="text-[10px] px-1.5 py-0.5 rounded font-mono"
                :class="activeSubscription.status === 'active' ? 'bg-emerald-500/20 text-emerald-400' : 'bg-blue-500/20 text-blue-300'"
              >
                {{ activeSubscription.status === 'active' ? 'نشطة' : 'فترة تجريبية' }}
              </span>
              <span v-else class="text-[10px] px-1.5 py-0.5 rounded font-mono bg-rose-500/20 text-rose-400 border border-rose-500/30">
                بانتظار السداد والتفعيل
              </span>
            </div>
            <div v-if="activeSubscription" class="mt-2 pt-2 border-t border-slate-800/80 flex items-center justify-between gap-3 text-[11px]">
              <span class="text-slate-400">استهلاك الرسائل:</span>
              <span class="font-mono font-bold text-emerald-400" dir="ltr">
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
            <div v-if="activeSubscription" class="mt-1 flex items-center justify-between gap-3 text-[11px]">
              <span class="text-slate-400">استهلاك الذكاء الاصطناعي:</span>
              <span class="font-mono font-bold text-purple-400" dir="ltr">
                {{ Number(activeSubscription.ai_messages_used ?? 0).toLocaleString() }} /
                {{
                  activeSubscription.ai_messages_limit !== null && activeSubscription.ai_messages_limit !== undefined
                    ? Number(activeSubscription.ai_messages_limit).toLocaleString()
                    : '∞'
                }}
              </span>
            </div>
            <span v-if="activeSubscription?.ends_at" class="text-[10px] text-slate-400 mt-1 block">
              تنتهي في: {{ new Date(activeSubscription.ends_at).toLocaleDateString('ar-EG') }}
            </span>
            <span v-else-if="!activeSubscription" class="text-[10px] text-amber-400 mt-1 block">
              يرجى السداد لتفعيل حسابك
            </span>
          </div>
        </div>

        <div v-if="loading" class="flex items-center justify-center py-12 text-xs text-slate-400 gap-2">
          <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
          <span>جاري تحميل خطط الاشتراك...</span>
        </div>

        <template v-else>
          <!-- Billing Cycle Toggle -->
          <div class="flex items-center justify-center gap-3">
            <span class="text-xs font-semibold text-slate-300">نظام المحاسبة:</span>
            <div class="flex items-center p-0.5 rounded-xl bg-slate-900 border border-slate-800 text-xs">
              <button
                type="button"
                @click="billingCycle = 'monthly'"
                class="px-4 py-1.5 rounded-lg transition font-bold cursor-pointer"
                :class="billingCycle === 'monthly' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-400 hover:text-white'"
              >
                دفع شهري
              </button>
              <button
                type="button"
                @click="billingCycle = 'yearly'"
                class="px-4 py-1.5 rounded-lg transition font-bold flex items-center gap-1.5 cursor-pointer"
                :class="billingCycle === 'yearly' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-400 hover:text-white'"
              >
                <span>دفع سنوي</span>
                <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400">وفر شهرين</span>
              </button>
            </div>
          </div>

          <!-- Available Plans Grid -->
          <div class="grid grid-cols-1 gap-5" :class="plans.length === 2 ? 'md:grid-cols-2 max-w-4xl mx-auto' : 'md:grid-cols-3'">
            <div
              v-for="plan in plans"
              :key="plan.id"
              class="p-6 rounded-2xl bg-slate-900/80 border transition flex flex-col justify-between relative"
              :class="currentPlan?.id === plan.id ? 'border-blue-500 ring-1 ring-blue-500/50 shadow-xl shadow-blue-500/10' : 'border-slate-800 hover:border-slate-700'"
            >
              <div
                v-if="currentPlan?.id === plan.id"
                class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full text-[10px] font-mono font-bold bg-blue-600 text-white shadow-sm"
              >
                باقتك الحالية
              </div>

              <div class="space-y-4">
                <div>
                  <h3 class="font-bold text-base text-white">{{ plan.name }}</h3>
                  <p class="text-xs text-slate-400 mt-1 leading-relaxed">
                    {{ plan.description || 'أتمتة الردود الذكية وتوحيد كافة قنوات التواصل وصندوق وارد موحد' }}
                  </p>
                </div>

                <div class="text-2xl font-black text-white">
                  {{ billingCycle === 'yearly' ? plan.price_yearly : plan.price_monthly }}
                  <span class="text-xs font-normal text-slate-400">ج.م / {{ billingCycle === 'yearly' ? 'سنوياً' : 'شهرياً' }}</span>
                </div>

                <ul class="space-y-2 text-xs text-slate-300 pt-2 border-t border-slate-800">
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-400 shrink-0" />
                    <span>
                      {{
                        plan.monthly_message_quota !== null && plan.monthly_message_quota !== undefined
                          ? `${Number(plan.monthly_message_quota).toLocaleString()} رسالة اعتيادية شهرياً`
                          : 'رسائل اعتيادية غير محدودة'
                      }}
                    </span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Sparkles class="w-4 h-4 text-purple-400 shrink-0" />
                    <span class="text-purple-300 font-semibold">
                      {{
                        plan.monthly_ai_quota !== null && plan.monthly_ai_quota !== undefined
                          ? `${Number(plan.monthly_ai_quota).toLocaleString()} رد بالذكاء الاصطناعي (Groq AI)`
                          : 'ذكاء اصطناعي غير محدود'
                      }}
                    </span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-400 shrink-0" />
                    <span>{{ plan.max_businesses ? `${plan.max_businesses} متاجر نشطة` : 'متاجر غير محدودة' }}</span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-400 shrink-0" />
                    <span>دعم 5 قنوات (واتساب • تيليجرام • فيسبوك • إنستجرام • تيك توك)</span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-400 shrink-0" />
                    <span>صندوق الوارد الموحد + الردود الذكية + تصدير CSV</span>
                  </li>
                </ul>
              </div>

              <div class="mt-6 pt-4 border-t border-slate-800">
                <button
                  v-if="currentPlan?.id === plan.id"
                  type="button"
                  disabled
                  class="w-full py-2.5 rounded-xl bg-slate-800 text-slate-400 text-xs font-bold text-center cursor-default"
                >
                  باقتك المفعلة حالياً
                </button>
                <button
                  v-else
                  type="button"
                  @click="initiateCheckout(plan)"
                  :disabled="isCheckingOut"
                  class="w-full flex items-center justify-center gap-2 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg shadow-blue-600/20 transition disabled:opacity-50 cursor-pointer"
                >
                  <Loader2 v-if="isCheckingOut" class="w-4 h-4 animate-spin" />
                  <CreditCard v-else class="w-4 h-4" />
                  <span>
                    {{
                      currentPlan && Number(plan.price_monthly) < Number(currentPlan.price_monthly)
                        ? 'التبديل لهذه الباقة عبر فوري (Fawry)'
                        : 'ترقية الباقة عبر فوري (Fawry)'
                    }}
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- Recent Transactions Table -->
          <div class="p-5 rounded-2xl bg-slate-900/60 border border-slate-800 space-y-4">
            <h3 class="text-xs font-bold text-slate-200 flex items-center gap-2">
              <Clock class="w-4 h-4 text-slate-400" />
              <span>سجل عمليات الدفع والاشتراك ({{ recentTransactions.length }})</span>
            </h3>

            <div v-if="recentTransactions.length === 0" class="text-center py-6 text-xs text-slate-500">
              لا توجد عمليات سداد سابقة مسجلة.
            </div>

            <div v-else class="overflow-x-auto">
              <table class="w-full text-xs text-start">
                <thead>
                  <tr class="text-slate-400 border-b border-slate-800 pb-2">
                    <th class="text-start py-2 font-mono">رقم المرجع (Fawry Ref)</th>
                    <th class="text-start py-2">الباقة</th>
                    <th class="text-start py-2">المبلغ</th>
                    <th class="text-start py-2">الحالة</th>
                    <th class="text-start py-2">التاريخ</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                  <tr v-for="t in recentTransactions" :key="t.id" class="text-slate-300">
                    <td class="py-2.5 font-mono text-blue-400 font-bold">{{ t.fawry_reference_number || t.reference_number }}</td>
                    <td class="py-2.5">{{ t.plan?.name || 'اشتراك باقة' }}</td>
                    <td class="py-2.5 font-bold text-white">{{ t.amount }} {{ t.currency }}</td>
                    <td class="py-2.5">
                      <span
                        class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                        :class="t.status === 'paid' ? 'bg-emerald-500/20 text-emerald-400' : 'bg-amber-500/20 text-amber-300'"
                      >
                        {{ t.status === 'paid' ? 'مكتمل' : 'قيد السداد' }}
                      </span>
                    </td>
                    <td class="py-2.5 text-slate-400 font-mono text-[11px]">
                      {{ new Date(t.created_at).toLocaleDateString('ar-EG') }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </template>
      </div>

      <!-- FAWRY CHECKOUT MODAL -->
      <div v-if="activeChargeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
        <div class="w-full max-w-md p-6 rounded-2xl bg-slate-900 border border-slate-700 shadow-2xl space-y-5 text-start relative">
          <button
            type="button"
            @click="activeChargeModal = null"
            class="absolute top-4 end-4 text-slate-400 hover:text-white cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>

          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold">
              <CreditCard class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white">إتمام السداد عبر فوري (FawryPay)</h3>
              <p class="text-xs text-slate-400">الدفع متاح في أي منفذ فوري أو محفظة إلكترونية</p>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-2 text-center">
            <span class="text-[11px] font-mono text-slate-400 uppercase tracking-wider block">الرقم المرجعي للدفع (Fawry Reference Code)</span>
            <div class="text-2xl font-mono font-black text-amber-400 tracking-wider">
              {{ activeChargeModal.fawry_reference_number }}
            </div>
            <button
              type="button"
              @click="copyReferenceCode"
              class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-[11px] font-bold text-slate-300 border border-slate-800 transition cursor-pointer"
            >
              <Check v-if="copiedCode" class="w-3.5 h-3.5 text-emerald-400" />
              <Copy v-else class="w-3.5 h-3.5" />
              <span>{{ copiedCode ? 'تم النسخ!' : 'نسخ الرقم المرجعي' }}</span>
            </button>
          </div>

          <div class="space-y-1.5 text-xs text-slate-300 p-3 rounded-xl bg-slate-950/60 border border-slate-800/80">
            <div class="flex justify-between">
              <span class="text-slate-400">الباقة المختارة:</span>
              <span class="font-bold text-white">{{ activeChargeModal.plan?.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-400">نظام الفوترة:</span>
              <span>{{ activeChargeModal.plan?.billing_cycle === 'yearly' ? 'سنوي' : 'شهري' }}</span>
            </div>
            <div class="flex justify-between pt-1 border-t border-slate-800">
              <span class="text-slate-400 font-bold">إجمالي المبلغ:</span>
              <span class="text-sm font-black text-emerald-400">{{ activeChargeModal.amount }} {{ activeChargeModal.currency }}</span>
            </div>
          </div>

          <div
            v-if="activeChargeModal.fawry_mode === 'sandbox' && fawryConfig.mode === 'sandbox'"
            class="p-3 rounded-xl bg-blue-950/40 border border-blue-500/30 space-y-2"
          >
            <div class="flex items-center gap-1.5 text-[11px] font-bold text-blue-300">
              <Zap class="w-3.5 h-3.5 text-amber-400" />
              <span>وضع تجريبي (Sandbox Mode): يمكنك اختبار السداد فوراً</span>
            </div>
            <button
              type="button"
              @click="simulatePayment"
              :disabled="isSimulating"
              class="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="isSimulating" class="w-4 h-4 animate-spin" />
              <CheckCircle2 v-else class="w-4 h-4" />
              <span>{{ isSimulating ? 'جاري محاكاة السداد...' : 'محاكاة سداد فوري ناجح وتفعيل الباقة الآن' }}</span>
            </button>
          </div>

          <button
            v-if="activeChargeModal.checkout_url"
            type="button"
            @click="openCheckoutUrl(activeChargeModal.checkout_url)"
            class="w-full flex items-center justify-center gap-2 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition cursor-pointer"
          >
            <span>الانتقال لبوابة فوري باي (FawryPay)</span>
            <ExternalLink class="w-4 h-4" />
          </button>
        </div>
      </div>
    </AppShellLayout>
  </ion-page>
</template>
