<script setup>
import { onUnmounted, ref, watch } from 'vue';
import QRCode from 'qrcode';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import {
  Check,
  CheckCircle2,
  Copy,
  HelpCircle,
  MessageCircle,
  QrCode,
  RefreshCw,
  Smartphone,
} from 'lucide-vue-next';

const props = defineProps({
  businessId: {
    type: [Number, String],
    required: true,
  },
  whatsapp: {
    type: Object,
    default: null,
  },
});

const emit = defineEmits(['open-guide', 'connected', 'disconnect']);

const connectMode = ref('phone');
const isGeneratingQr = ref(false);
const qrCodeData = ref(null);
const renderedLocalQr = ref(null);
const qrErrorMessage = ref('');
const phoneNumber = ref('');
const pairingCode = ref('');
const isRequestingPairingCode = ref(false);
const pairingError = ref('');
const codeCopied = ref(false);

let statusPollTimer = null;

function stopPolling() {
  if (statusPollTimer) {
    clearInterval(statusPollTimer);
    statusPollTimer = null;
  }
}

watch(
  () => props.whatsapp,
  (wa) => {
    if (wa?.qr_code && wa?.status !== 'connected') {
      qrCodeData.value = wa.qr_code;
    } else if (wa?.status === 'connected') {
      qrCodeData.value = null;
      pairingCode.value = '';
      stopPolling();
    }
  },
  { immediate: true }
);

watch(
  () => props.businessId,
  () => {
    stopPolling();
    qrCodeData.value = null;
    qrErrorMessage.value = '';
    pairingCode.value = '';
    pairingError.value = '';
  }
);

watch(
  qrCodeData,
  async (val) => {
    if (!val) {
      renderedLocalQr.value = null;
      return;
    }
    if (String(val).startsWith('data:image')) {
      renderedLocalQr.value = val;
    } else {
      try {
        renderedLocalQr.value = await QRCode.toDataURL(String(val), { width: 260, margin: 2 });
      } catch {
        renderedLocalQr.value = null;
      }
    }
  },
  { immediate: true }
);

function startStatusPolling(intervalMs = 3000) {
  stopPolling();
  statusPollTimer = setInterval(async () => {
    try {
      const { data } = await api.get(`/businesses/${props.businessId}/channels/whatsapp/status`);
      const statusPayload = data?.data || {};
      if (statusPayload.qr_code && !qrCodeData.value) {
        qrCodeData.value = statusPayload.qr_code;
      }
      if (statusPayload.connected || statusPayload.status === 'connected') {
        stopPolling();
        showToast('تم ربط واتساب بنجاح!');
        emit('connected');
      }
    } catch {
      // ignore transient status poll errors
    }
  }, intervalMs);
}

async function generateWhatsAppQr() {
  if (isGeneratingQr.value || !props.businessId) {
    return;
  }
  isGeneratingQr.value = true;
  qrErrorMessage.value = '';
  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/whatsapp/qr`);
    const resData = data?.data || {};
    if (resData.qr_image) {
      qrCodeData.value = resData.qr_image;
    } else if (resData.qr_code) {
      qrCodeData.value = resData.qr_code;
    }
    startStatusPolling(3000);
  } catch (err) {
    qrErrorMessage.value = err?.response?.data?.message || 'تعذر توليد رمز QR، تأكد من تشغيل خادم واتساب.';
    showToast(qrErrorMessage.value, 'error');
  } finally {
    isGeneratingQr.value = false;
  }
}

async function requestPairingCode() {
  if (!phoneNumber.value) {
    pairingError.value = 'يرجى إدخال رقم الهاتف مع مفتاح الدولة (مثال: 201012345678)';
    return;
  }

  isRequestingPairingCode.value = true;
  pairingError.value = '';
  pairingCode.value = '';

  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/whatsapp/pairing-code`, {
      phone_number: phoneNumber.value,
    });
    const resData = data?.data || {};
    if (resData.pairing_code) {
      pairingCode.value = resData.pairing_code;
      startStatusPolling(2500);
    } else {
      pairingError.value = resData.message || 'تعذر استخراج كود الاقتران.';
    }
  } catch (err) {
    pairingError.value = err?.response?.data?.message || 'تعذر الحصول على كود الربط، تحقق من صحة الرقم والخادم.';
  } finally {
    isRequestingPairingCode.value = false;
  }
}

async function copyPairingCode() {
  if (!pairingCode.value) {
    return;
  }
  try {
    await navigator.clipboard.writeText(String(pairingCode.value));
    codeCopied.value = true;
    showToast('تم نسخ كود الربط.');
    setTimeout(() => {
      codeCopied.value = false;
    }, 2500);
  } catch {
    showToast('تعذر النسخ التلقائي.', 'warning');
  }
}

onUnmounted(() => {
  stopPolling();
});
</script>

<template>
  <BaseCard class="flex flex-col justify-between">
    <div>
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-center gap-3.5 min-w-0">
          <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25 flex items-center justify-center shrink-0">
            <MessageCircle class="w-6 h-6" aria-hidden="true" />
          </div>
          <div class="min-w-0">
            <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">واتساب (WhatsApp)</h3>
            <p class="text-xs text-[var(--text-secondary)] mt-0.5">ربط مباشر بـ QR أو كود الاقتران عبر Baileys</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <button
            type="button"
            @click="emit('open-guide', 'whatsapp')"
            class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
          >
            <HelpCircle class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>طريقة الربط</span>
          </button>
          <BaseBadge :tone="props.whatsapp?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="props.whatsapp?.status === 'connected'">
            {{ props.whatsapp?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
          </BaseBadge>
        </div>
      </div>

      <div v-if="props.whatsapp?.status !== 'connected'" class="mt-5 flex items-center bg-[var(--bg-elevated)] p-1 rounded-xl border border-[var(--border-subtle)] text-sm">
        <button
          type="button"
          @click="connectMode = 'qr'"
          :aria-pressed="connectMode === 'qr'"
          class="flex-1 min-h-[44px] py-2 px-3 rounded-lg font-semibold transition flex items-center justify-center gap-2 cursor-pointer"
          :class="connectMode === 'qr' ? 'bg-[var(--accent-primary)] text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
        >
          <QrCode class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>مسح رمز QR</span>
        </button>
        <button
          type="button"
          @click="connectMode = 'phone'"
          :aria-pressed="connectMode === 'phone'"
          class="flex-1 min-h-[44px] py-2 px-3 rounded-lg font-semibold transition flex items-center justify-center gap-2 cursor-pointer"
          :class="connectMode === 'phone' ? 'bg-[var(--accent-primary)] text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
        >
          <Smartphone class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>كود برقم الهاتف</span>
        </button>
      </div>

      <div class="mt-4 p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-center">
        <div v-if="props.whatsapp?.status === 'connected'" class="space-y-3 py-2">
          <div class="inline-flex p-3.5 rounded-full bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30">
            <CheckCircle2 class="w-8 h-8" aria-hidden="true" />
          </div>
          <h4 class="font-semibold text-[var(--text-primary)] text-base">واتساب متصل ويعمل لايف</h4>
          <p class="text-sm text-[var(--text-secondary)] font-mono" dir="ltr">{{ props.whatsapp.phone_number || 'الرقم متصل' }}</p>
        </div>

        <div v-else-if="connectMode === 'qr'">
          <div v-if="qrCodeData && renderedLocalQr" class="space-y-3 py-1">
            <div class="bg-white p-3 rounded-2xl inline-block shadow-md border border-[var(--border-subtle)]">
              <img :src="renderedLocalQr" alt="WhatsApp QR Code" class="w-48 h-48 object-contain rounded-xl" />
            </div>
            <div class="flex items-center justify-center gap-2 text-xs text-emerald-700 dark:text-emerald-300 font-semibold">
              <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 dark:bg-emerald-400 animate-ping"></span>
              <span>نراقب حالة المسح تلقائياً...</span>
            </div>
            <p class="text-sm text-[var(--text-secondary)] max-w-sm mx-auto leading-relaxed">
              افتح تطبيق واتساب بهاتفك &gt; <strong class="text-[var(--text-primary)]">الأجهزة المرتبطة</strong> &gt; <strong class="text-[var(--text-primary)]">ربط جهاز</strong>، ثم امسح الرمز.
            </p>
          </div>

          <div v-else class="space-y-4 py-2">
            <div class="inline-flex p-4 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-[var(--text-secondary)]">
              <QrCode class="w-12 h-12" aria-hidden="true" />
            </div>
            <p class="text-sm text-[var(--text-secondary)] max-w-sm mx-auto leading-relaxed">
              اضغط لتوليد رمز QR ومسحه من تطبيق واتساب بهاتفك في ثوانٍ.
            </p>
            <p v-if="qrErrorMessage" role="alert" class="text-xs font-medium text-rose-600 dark:text-rose-300 mt-2">{{ qrErrorMessage }}</p>
          </div>
        </div>

        <div v-else class="space-y-4 py-1 text-start">
          <div v-if="pairingCode" class="space-y-4 text-center">
            <p class="text-sm text-[var(--text-secondary)]">أدخل هذا الكود داخل تطبيق واتساب على هاتفك:</p>
            <div class="inline-flex items-center gap-3 bg-[var(--bg-surface)] border border-indigo-300 dark:border-indigo-500/40 p-4 rounded-2xl">
              <span class="font-mono text-2xl font-black text-[var(--accent-primary)]" dir="ltr">{{ pairingCode }}</span>
              <button
                type="button"
                @click="copyPairingCode"
                class="cursor-pointer min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-input)] text-[var(--text-primary)] border border-[var(--border-subtle)] transition"
                title="نسخ الكود"
                aria-label="نسخ كود الاقتران"
              >
                <Check v-if="codeCopied" class="w-5 h-5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                <Copy v-else class="w-5 h-5" aria-hidden="true" />
              </button>
            </div>
            <div class="text-sm text-[var(--text-secondary)] max-w-sm mx-auto space-y-1.5 leading-relaxed">
              <p>1. افتح واتساب &gt; <strong class="text-[var(--text-primary)]">الأجهزة المرتبطة</strong> &gt; <strong class="text-[var(--text-primary)]">ربط جهاز</strong></p>
              <p>2. اضغط على <strong class="text-[var(--text-primary)]">الربط برقم الهاتف بدلاً من ذلك</strong></p>
              <p>3. اكتب الكود المعروض أعلاه وسيتصل حسابك فوراً!</p>
            </div>
          </div>

          <div v-else class="space-y-3">
            <label for="wa-phone" class="block text-sm font-medium text-[var(--text-primary)]">
              رقم الهاتف (مع مفتاح الدولة بدون أصفار إضافية):
            </label>
            <input
              id="wa-phone"
              v-model="phoneNumber"
              type="tel"
              dir="ltr"
              placeholder="201012345678"
              class="w-full min-h-[44px] bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl px-4 py-2.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] font-mono focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-indigo-500/25"
            />
            <p class="text-xs text-[var(--text-secondary)]">
              مثال لمصر: <span class="font-mono text-[var(--text-primary)]" dir="ltr">2010xxxxxxxx</span> | السعودية: <span class="font-mono text-[var(--text-primary)]" dir="ltr">9665xxxxxxxx</span>
            </p>
            <p v-if="pairingError" role="alert" class="text-xs font-medium text-rose-600 dark:text-rose-300">{{ pairingError }}</p>
          </div>
        </div>
      </div>
    </div>

    <div class="mt-6 pt-5 border-t border-[var(--border-subtle)]">
      <BaseButton
        v-if="props.whatsapp?.status !== 'connected' && connectMode === 'qr'"
        block
        :loading="isGeneratingQr"
        @click="generateWhatsAppQr"
      >
        <RefreshCw v-if="!isGeneratingQr && qrCodeData" class="w-4 h-4 shrink-0" aria-hidden="true" />
        <QrCode v-else-if="!isGeneratingQr" class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>{{ isGeneratingQr ? 'جاري الاتصال وتوليد الرمز...' : qrCodeData ? 'تحديث رمز الـ QR يدوياً' : 'توليد كود الـ QR للربط' }}</span>
      </BaseButton>

      <BaseButton
        v-else-if="props.whatsapp?.status !== 'connected' && connectMode === 'phone'"
        block
        :loading="isRequestingPairingCode"
        @click="requestPairingCode"
      >
        <Smartphone v-if="!isRequestingPairingCode" class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>{{ isRequestingPairingCode ? 'جاري طلب الكود من واتساب...' : pairingCode ? 'طلب كود جديد' : 'الحصول على كود الربط' }}</span>
      </BaseButton>

      <BaseButton
        v-else
        variant="danger"
        block
        @click="emit('disconnect', { channel: 'whatsapp', label: 'قناة واتساب' })"
      >
        فصل الاتصال
      </BaseButton>
    </div>
  </BaseCard>
</template>
