<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonPage } from '@ionic/vue';
import QRCode from 'qrcode';
import ChannelGuideModal from '@/components/ChannelGuideModal.vue';
import InputError from '@/components/InputError.vue';
import MetaAssetSelectorModal from '@/components/MetaAssetSelectorModal.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showConfirm, showToast } from '@/services/notifications';
import { getClientMode, openExternalUrl } from '@/services/platform';
import { setBusinessId } from '@/services/storage';
import { useAuthStore } from '@/stores/auth';
import {
  ArrowRight,
  Bot,
  Check,
  CheckCircle2,
  Copy,
  Edit,
  HelpCircle,
  Layers,
  Loader2,
  MessageCircle,
  Plus,
  QrCode,
  RefreshCw,
  Save,
  Send,
  ShieldCheck,
  Sliders,
  Smartphone,
  Sparkles,
  Tag,
  Trash2,
  Video,
  X,
  Zap,
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const businessId = computed(() => route.params.businessId || authStore.currentBusiness?.id);

const loading = ref(true);
const activeTab = ref(String(route.query.tab || 'channels'));
const business = ref({ id: businessId.value, name: 'المتجر' });
const whatsapp = ref(null);
const facebook = ref(null);
const instagram = ref(null);
const telegram = ref(null);
const tiktok = ref(null);
const autoReplyRules = ref([]);
const metaAccounts = ref([]);

const showGuideModal = ref(false);
const activeGuideChannel = ref('facebook');
const showMetaAssetModal = ref(false);

// OAuth triggers
const connectingMeta = ref(false);
const connectingTikTok = ref(false);

// Telegram
const telegramBotToken = ref('');
const telegramProcessing = ref(false);
const telegramErrors = ref({});

// Comment settings forms & field-level errors
const fbCommentForm = ref({
  comment_reply_enabled: false,
  comment_reply_mode: 'fixed',
  comment_reply_text: 'تم الرد على الخاص بنجاح! راجع رسائلك 📩',
  dm_message_text: 'أهلاً بك {name}! بخصوص استفسارك على المنشور، تفضل تفاصيل العرض...',
  comment_keywords: '',
});
const fbCommentErrors = ref({});
const savingFbComment = ref(false);

const igCommentForm = ref({
  comment_reply_enabled: false,
  comment_reply_mode: 'fixed',
  comment_reply_text: 'تم الرد في الخاص بنجاح! راجع الدايركت 📩',
  dm_message_text: 'مرحباً {name}! تفضل تفاصيل المنتج والعرض المتاح حالياً...',
  comment_keywords: '',
});
const igCommentErrors = ref({});
const savingIgComment = ref(false);

const tiktokCommentForm = ref({
  comment_reply_enabled: false,
  comment_reply_mode: 'fixed',
  comment_reply_text: 'شكراً لتواصلك معنا! راجع الرسائل الخاصة 📩',
  dm_message_text: 'أهلاً بك {name}! تفضل تفاصيل العرض والطلب المتاح حالياً...',
  comment_keywords: '',
});
const tiktokCommentErrors = ref({});
const savingTikTokComment = ref(false);

// WhatsApp QR & Pairing Code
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

// Centralized Groq AI Settings
const aiForm = ref({
  ai_enabled: false,
  ai_model: 'llama-3.3-70b-versatile',
  ai_personality: '',
  ai_instructions: '',
  working_hours_only: false,
  work_start_hour: 9,
  work_end_hour: 18,
  auto_reply_platforms: ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
  reply_delay_seconds: 6,
});
const aiErrors = ref({});
const savingAi = ref(false);

// Auto-Reply Rule Modal
const isRuleModalOpen = ref(false);
const editingRuleId = ref(null);
const savingRule = ref(false);
const ruleErrors = ref({});
const ruleForm = ref({
  name: '',
  platform: 'all',
  trigger_type: 'keyword',
  match_type: 'contains',
  keywords: '',
  reply_text: '',
  private_dm_text: '',
  priority: 10,
});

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

watch(
  () => route.query.tab,
  (newTab) => {
    if (newTab) {
      activeTab.value = String(newTab);
    }
  }
);

watch(
  () => route.params.businessId,
  (newId) => {
    if (newId) {
      stopPolling();
      loadChannels();
    }
  }
);

function stopPolling() {
  if (statusPollTimer) {
    clearInterval(statusPollTimer);
    statusPollTimer = null;
  }
}

onUnmounted(() => {
  stopPolling();
});

function hydrateFromPayload(payload) {
  business.value = payload.business || { id: businessId.value, name: 'المتجر' };
  whatsapp.value = payload.whatsapp || null;
  facebook.value = payload.facebook || null;
  instagram.value = payload.instagram || null;
  telegram.value = payload.telegram || null;
  tiktok.value = payload.tiktok || null;
  autoReplyRules.value = payload.autoReplyRules || [];
  metaAccounts.value = payload.metaAccounts || [];

  if (whatsapp.value?.qr_code && whatsapp.value?.status !== 'connected') {
    qrCodeData.value = whatsapp.value.qr_code;
  } else if (whatsapp.value?.status === 'connected') {
    qrCodeData.value = null;
    pairingCode.value = '';
    stopPolling();
  }

  const ai = payload.aiSetting || {};
  aiForm.value = {
    ai_enabled: Boolean(ai.ai_enabled ?? ai.is_enabled),
    ai_model: ai.ai_model || ai.model || 'llama-3.3-70b-versatile',
    ai_personality: ai.ai_personality || '',
    ai_instructions: ai.ai_instructions || ai.system_prompt || '',
    working_hours_only: Boolean(ai.working_hours_only),
    work_start_hour: ai.work_start_hour ?? 9,
    work_end_hour: ai.work_end_hour ?? 18,
    auto_reply_platforms: Array.isArray(ai.auto_reply_platforms)
      ? ai.auto_reply_platforms
      : ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
    reply_delay_seconds: ai.reply_delay_seconds ?? 6,
  };

  fbCommentForm.value = {
    comment_reply_enabled: Boolean(facebook.value?.comment_reply_enabled),
    comment_reply_mode: facebook.value?.comment_reply_mode || 'fixed',
    comment_reply_text: facebook.value?.comment_reply_text || 'تم الرد على الخاص بنجاح! راجع رسائلك 📩',
    dm_message_text: facebook.value?.dm_message_text || 'أهلاً بك {name}! بخصوص استفسارك على المنشور، تفضل تفاصيل العرض...',
    comment_keywords: Array.isArray(facebook.value?.comment_keywords)
      ? facebook.value.comment_keywords.join(', ')
      : facebook.value?.comment_keywords || '',
  };

  igCommentForm.value = {
    comment_reply_enabled: Boolean(instagram.value?.comment_reply_enabled),
    comment_reply_mode: instagram.value?.comment_reply_mode || 'fixed',
    comment_reply_text: instagram.value?.comment_reply_text || 'تم الرد في الخاص بنجاح! راجع الدايركت 📩',
    dm_message_text: instagram.value?.dm_message_text || 'مرحباً {name}! تفضل تفاصيل المنتج والعرض المتاح حالياً...',
    comment_keywords: Array.isArray(instagram.value?.comment_keywords)
      ? instagram.value.comment_keywords.join(', ')
      : instagram.value?.comment_keywords || '',
  };

  tiktokCommentForm.value = {
    comment_reply_enabled: Boolean(tiktok.value?.comment_reply_enabled),
    comment_reply_mode: tiktok.value?.comment_reply_mode || 'fixed',
    comment_reply_text: tiktok.value?.comment_reply_text || 'شكراً لتواصلك معنا! راجع الرسائل الخاصة 📩',
    dm_message_text: tiktok.value?.dm_message_text || 'أهلاً بك {name}! تفضل تفاصيل العرض والطلب المتاح حالياً...',
    comment_keywords: Array.isArray(tiktok.value?.comment_keywords)
      ? tiktok.value.comment_keywords.join(', ')
      : tiktok.value?.comment_keywords || '',
  };

  if (
    (route.query.select_meta_asset === '1' || payload.hasPendingMetaSelection) &&
    metaAccounts.value.length > 0
  ) {
    showMetaAssetModal.value = true;
  }
}

async function loadChannels() {
  if (!businessId.value) return;
  loading.value = true;
  try {
    await setBusinessId(businessId.value);
    const { data } = await api.get(`/businesses/${businessId.value}/channels`);
    if (data?.data) {
      hydrateFromPayload(data.data);
      document.title = `إعدادات القنوات - ${business.value.name}`;
    }
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل إعدادات القنوات.', 'error');
  } finally {
    loading.value = false;
  }
}

async function handleBusinessSwitch(switched) {
  if (switched?.id && String(switched.id) !== String(businessId.value)) {
    await router.replace({
      name: 'channels.index',
      params: { businessId: switched.id },
      query: route.query,
    });
  } else {
    await loadChannels();
  }
}

function openGuideModal(channel) {
  activeGuideChannel.value = channel;
  showGuideModal.value = true;
}

async function connectMetaOAuth() {
  if (connectingMeta.value || !businessId.value) return;
  connectingMeta.value = true;
  try {
    const { data } = await api.post(`/businesses/${businessId.value}/channels/meta/oauth-url`, {
      client: getClientMode(),
    });
    const url = data?.data?.url;
    if (!url) {
      showToast('تعذر إنشاء رابط ربط ميتا.', 'error');
      return;
    }
    await openExternalUrl(url);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر بدء ربط حساب ميتا.', 'error');
  } finally {
    connectingMeta.value = false;
  }
}

async function connectTikTokOAuth() {
  if (connectingTikTok.value || !businessId.value) return;
  connectingTikTok.value = true;
  try {
    const { data } = await api.post(`/businesses/${businessId.value}/channels/tiktok/oauth-url`, {
      client: getClientMode(),
    });
    const url = data?.data?.url;
    if (!url) {
      showToast('تعذر إنشاء رابط ربط تيك توك.', 'error');
      return;
    }
    await openExternalUrl(url);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر بدء ربط حساب تيك توك.', 'error');
  } finally {
    connectingTikTok.value = false;
  }
}

async function connectTelegram() {
  telegramProcessing.value = true;
  telegramErrors.value = {};
  try {
    const { data } = await api.post(`/businesses/${businessId.value}/channels/telegram`, {
      bot_token: telegramBotToken.value,
    });
    telegramBotToken.value = '';
    showToast(data?.message || 'تم ربط بوت تيليجرام بنجاح!');
    await loadChannels();
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      telegramErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر ربط بوت تيليجرام.', 'error');
    }
  } finally {
    telegramProcessing.value = false;
  }
}

async function disconnectChannel(channel, label) {
  const confirmed = await showConfirm({
    header: 'فصل القناة',
    message: `هل أنت متأكد من رغبتك في فصل ${label}؟`,
    confirmText: 'فصل القناة',
    destructive: true,
  });
  if (!confirmed) return;

  try {
    const { data } = await api.delete(`/businesses/${businessId.value}/channels/${channel}`);
    showToast(data?.message || 'تم فصل القناة بنجاح.');
    await loadChannels();
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر فصل القناة.', 'error');
  }
}

function startStatusPolling(intervalMs = 3000) {
  stopPolling();
  statusPollTimer = setInterval(async () => {
    try {
      const { data } = await api.get(`/businesses/${businessId.value}/channels/whatsapp/status`);
      const statusPayload = data?.data || {};
      if (statusPayload.qr_code && !qrCodeData.value) {
        qrCodeData.value = statusPayload.qr_code;
      }
      if (statusPayload.connected || statusPayload.status === 'connected') {
        stopPolling();
        showToast('تم ربط واتساب بنجاح!');
        await Promise.all([authStore.fetchBootstrap(), loadChannels()]);
      }
    } catch {
      // ignore transient status poll errors
    }
  }, intervalMs);
}

async function generateWhatsAppQr() {
  if (isGeneratingQr.value || !businessId.value) return;
  isGeneratingQr.value = true;
  qrErrorMessage.value = '';
  try {
    const { data } = await api.post(`/businesses/${businessId.value}/channels/whatsapp/qr`);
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
    const { data } = await api.post(`/businesses/${businessId.value}/channels/whatsapp/pairing-code`, {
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
  if (!pairingCode.value) return;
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

async function saveCommentSettings(platform) {
  const formMap = {
    facebook: { form: fbCommentForm, errors: fbCommentErrors, saving: savingFbComment },
    instagram: { form: igCommentForm, errors: igCommentErrors, saving: savingIgComment },
    tiktok: { form: tiktokCommentForm, errors: tiktokCommentErrors, saving: savingTikTokComment },
  };
  const ctx = formMap[platform];
  ctx.saving.value = true;
  ctx.errors.value = {};

  try {
    const { data } = await api.post(`/businesses/${businessId.value}/channels/comment-settings`, {
      platform,
      ...ctx.form.value,
    });
    showToast(data?.message || 'تم حفظ إعدادات الرد على التعليقات بنجاح.');
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      ctx.errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر حفظ إعدادات التعليقات.', 'error');
    }
  } finally {
    ctx.saving.value = false;
  }
}

function toggleAiPlatform(platform) {
  const list = [...aiForm.value.auto_reply_platforms];
  const index = list.indexOf(platform);
  if (index > -1) {
    list.splice(index, 1);
  } else {
    list.push(platform);
  }
  aiForm.value.auto_reply_platforms = list;
}

function applyPreset(type) {
  const storeName = business.value.name || 'المتجر';
  if (type === 'shoes') {
    aiForm.value.ai_personality = `أنت ممثل مبيعات واستشارات خبير لمتجر الأحذية (${storeName})، تتحدث بلباقة وترحب بالعميل دائماً.`;
    aiForm.value.ai_instructions = `تعليمات وقواعد متجر الأحذية (${storeName}):\n1. المقاسات: نستخدم جدول المقاسات الأوروبية القياسية (EU 37 إلى 46).\n2. الشحن: التوصيل لكافة المحافظات خلال 24 - 48 ساعة مع ميزة معاينة المقاس قبل الدفع.\n3. الاستبدال: متاح خلال 14 يوماً بشرط عدم استخدام الحذاء خارج المنزل ووجود العلبة الأصلية.\n4. الدفع: متاح كاش عند الاستلام ومحافظ إلكترونية.`;
  } else if (type === 'clothes') {
    aiForm.value.ai_personality = `أنت مستشار موضة وممثل مبيعات لمتجر الملابس والأزياء (${storeName})، أسلوبك أنيق ومساعد للعميل في اختيار مقاسه وألوانه.`;
    aiForm.value.ai_instructions = `تعليمات وقواعد متجر الملابس (${storeName}):\n1. التشكيلة: خامات قطنية 100% عالية الجودة.\n2. المقاسات: من S إلى 3XL، اطلب من العميل وزنه وطوله التقريبي لاختيار المقاس.\n3. الاستبدال والاسترجاع: متاح خلال 14 يوماً مع الحفاظ على التاج.\n4. الشحن: خلال يومين عمل.`;
  } else if (type === 'electronics') {
    aiForm.value.ai_personality = `أنت خبير دعم تقني ومبيعات في متجر (${storeName})، إجاباتك دقيقة ومبنية على المواصفات الفنية.`;
    aiForm.value.ai_instructions = `تعليمات متجر الإلكترونيات (${storeName}):\n1. الضمان: جميع المنتجات أصلية بضمان رسمي لمدة عامين.\n2. الشحن: مؤمّن ضد الكسر.\n3. الاسترجاع خلال 14 يوماً بحالة المصنع.`;
  } else {
    aiForm.value.ai_personality = `أنت ممثل خدمة عملاء محترف لمتجر (${storeName})، تجيب بود وترحاب وإيجاز مفيد.`;
    aiForm.value.ai_instructions = `قواعد عامة لمتجر (${storeName}):\n1. الترحيب بالعميل وتوضيح الأسعار والمواصفات.\n2. التوصيل خلال 2 إلى 3 أيام عمل.\n3. الاستبدال متاح خلال 14 يوماً.`;
  }
}

async function saveAiSettings() {
  savingAi.value = true;
  aiErrors.value = {};
  try {
    const { data } = await api.post(`/businesses/${businessId.value}/ai-settings`, aiForm.value);
    showToast(data?.message || 'تم حفظ إعدادات Groq AI بنجاح.');
    await authStore.fetchBootstrap();
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      aiErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر حفظ إعدادات الذكاء الاصطناعي.', 'error');
    }
  } finally {
    savingAi.value = false;
  }
}

function openNewRuleModal() {
  editingRuleId.value = null;
  ruleErrors.value = {};
  ruleForm.value = {
    name: '',
    platform: 'all',
    trigger_type: 'keyword',
    match_type: 'contains',
    keywords: '',
    reply_text: '',
    private_dm_text: '',
    priority: 10,
  };
  isRuleModalOpen.value = true;
}

function openEditRuleModal(rule) {
  editingRuleId.value = rule.id;
  ruleErrors.value = {};
  ruleForm.value = {
    name: rule.name,
    platform: rule.platform,
    trigger_type: rule.trigger_type,
    match_type: rule.match_type,
    keywords: Array.isArray(rule.keywords) ? rule.keywords.join(', ') : rule.keywords || '',
    reply_text: rule.reply_text,
    private_dm_text: rule.private_dm_text || '',
    priority: rule.priority ?? 10,
  };
  isRuleModalOpen.value = true;
}

async function saveRule() {
  savingRule.value = true;
  ruleErrors.value = {};
  try {
    if (editingRuleId.value) {
      const { data } = await api.put(
        `/businesses/${businessId.value}/auto-reply-rules/${editingRuleId.value}`,
        ruleForm.value
      );
      showToast(data?.message || 'تم تعديل قاعدة الرد التلقائي بنجاح.');
    } else {
      const { data } = await api.post(`/businesses/${businessId.value}/auto-reply-rules`, ruleForm.value);
      showToast(data?.message || 'تم إضافة قاعدة الرد التلقائي بنجاح.');
    }
    isRuleModalOpen.value = false;
    await loadChannels();
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      ruleErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر حفظ القاعدة.', 'error');
    }
  } finally {
    savingRule.value = false;
  }
}

async function toggleRule(rule) {
  try {
    const { data } = await api.patch(`/businesses/${businessId.value}/auto-reply-rules/${rule.id}/toggle`);
    rule.is_active = Boolean(data?.data?.is_active);
    showToast(rule.is_active ? 'تم تفعيل القاعدة بنجاح.' : 'تم إيقاف القاعدة مؤقتاً.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تغيير حالة القاعدة.', 'error');
  }
}

async function deleteRule(rule) {
  const confirmed = await showConfirm({
    header: 'حذف قاعدة الرد',
    message: `هل أنت متأكد من حذف قاعدة الرد "${rule.name}"؟`,
    confirmText: 'حذف القاعدة',
    destructive: true,
  });
  if (!confirmed) return;

  try {
    const { data } = await api.delete(`/businesses/${businessId.value}/auto-reply-rules/${rule.id}`);
    showToast(data?.message || 'تم حذف القاعدة بنجاح.');
    await loadChannels();
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر حذف القاعدة.', 'error');
  }
}

onMounted(() => {
  document.title = 'إعدادات القنوات والأتمتة - Vertex';
  loadChannels();
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="handleBusinessSwitch">
      <!-- Top Header & Navigation Tabs -->
      <div class="border-b border-slate-800 bg-slate-900/60 backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
          <nav class="flex items-center gap-2 text-xs font-semibold text-slate-400 mb-3">
            <router-link :to="{ name: 'businesses.index' }" class="hover:text-blue-400 transition">المتاجر</router-link>
            <span class="text-slate-600">/</span>
            <span class="text-slate-300">{{ business.name }}</span>
            <span class="text-slate-600">/</span>
            <span class="text-blue-400">إعدادات القنوات</span>
          </nav>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
              <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold bg-blue-950/60 text-blue-300 border border-blue-800/60 mb-2">
                <span>متجر: {{ business.name }}</span>
              </div>
              <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                {{
                  activeTab === 'channels'
                    ? 'ربط القنوات والمنصات'
                    : activeTab === 'ai'
                      ? 'إعدادات المساعد الذكي والبرومبت'
                      : 'قواعد الرد الآلي المخصصة'
                }}
              </h1>
              <p class="mt-1 text-sm text-slate-400">
                {{
                  activeTab === 'channels'
                    ? `قم بربط وتفعيل حسابات واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك لمتجر ${business.name}.`
                    : activeTab === 'ai'
                      ? `تخصيص البرومبت، النبرة، وقواعد الرد الآلي بالذكاء الاصطناعي عبر Groq لمتجر ${business.name}.`
                      : `إدارة قواعد الرد بالكلمات الدلالية، الردود التلقائية، ورسائل التعليقات لمتجر ${business.name}.`
                }}
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
              <button
                type="button"
                @click="openGuideModal('facebook')"
                class="cursor-pointer inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white shadow-lg shadow-blue-600/20 transition whitespace-nowrap"
              >
                <HelpCircle class="w-4 h-4 shrink-0" />
                <span>دليل وخطوات ربط القنوات</span>
              </button>

              <router-link
                v-if="authStore.isOwner"
                :to="{ name: 'businesses.index' }"
                class="cursor-pointer inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700/80 transition whitespace-nowrap"
              >
                <span>العودة للمتاجر</span>
                <ArrowRight class="w-4 h-4 shrink-0" />
              </router-link>
            </div>
          </div>

          <!-- Section Tabs -->
          <div class="mt-6 flex flex-wrap items-center gap-2 sm:gap-3 pt-2">
            <button
              type="button"
              @click="activeTab = 'channels'"
              class="cursor-pointer inline-flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap"
              :class="activeTab === 'channels'
                ? 'border-blue-500 text-blue-400 bg-blue-500/10 rounded-t-xl shadow-sm'
                : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/40 rounded-t-xl'"
            >
              <Layers class="w-4 h-4" />
              <span>قنوات التواصل</span>
            </button>

            <button
              type="button"
              @click="activeTab = 'ai'"
              class="cursor-pointer inline-flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap"
              :class="activeTab === 'ai'
                ? 'border-violet-500 text-violet-400 bg-violet-500/10 rounded-t-xl shadow-sm'
                : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/40 rounded-t-xl'"
            >
              <Sparkles class="w-4 h-4 text-violet-400" />
              <span>المساعد الذكي والبرومبت (Groq AI)</span>
              <span
                class="px-2 py-0.5 text-[10px] rounded-full font-bold"
                :class="aiForm.ai_enabled ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30' : 'bg-slate-800 text-slate-400 border border-slate-700'"
              >
                {{ aiForm.ai_enabled ? 'مفعل' : 'معطل' }}
              </span>
            </button>

            <button
              type="button"
              @click="activeTab = 'auto_reply'"
              class="cursor-pointer inline-flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap"
              :class="activeTab === 'auto_reply'
                ? 'border-emerald-500 text-emerald-400 bg-emerald-500/10 rounded-t-xl shadow-sm'
                : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/40 rounded-t-xl'"
            >
              <Zap class="w-4 h-4 text-emerald-400" />
              <span>الردود الآلية الثابتة (Auto-Reply)</span>
              <span class="px-2 py-0.5 text-[10px] rounded-full font-bold bg-slate-800 text-slate-400 border border-slate-700">
                {{ autoReplyRules.length }}
              </span>
            </button>
          </div>
        </div>
      </div>

      <div v-if="loading" class="py-16 flex items-center justify-center text-xs text-slate-400 gap-2">
        <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
        <span>جاري تحميل إعدادات القنوات والذكاء الاصطناعي...</span>
      </div>

      <div v-else class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <!-- ================= TAB 1: CHANNELS ================= -->
        <template v-if="activeTab === 'channels'">
          <div class="mb-6 p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-blue-950/70 via-slate-900 to-indigo-950/70 border border-blue-500/40 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-xl">
            <div class="flex items-center gap-3.5">
              <div class="w-11 h-11 rounded-xl bg-blue-600/20 text-blue-400 border border-blue-500/30 flex items-center justify-center shrink-0">
                <HelpCircle class="w-6 h-6 text-blue-400" />
              </div>
              <div>
                <h4 class="text-sm font-bold text-white flex items-center gap-2">
                  <span>دليل وخطوات ربط القنوات والمنصات (شرح خطوة بخطوة)</span>
                  <span class="text-[10px] px-2 py-0.5 rounded-full bg-blue-500/20 text-blue-300 font-semibold border border-blue-500/30">دليل مصور</span>
                </h4>
                <p class="text-xs text-slate-300 mt-0.5">
                  تعرف على خطوات ربط واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك عبر OAuth 2.0 وتفعيل الرد التلقائي.
                </p>
              </div>
            </div>
            <button
              type="button"
              @click="openGuideModal('facebook')"
              class="shrink-0 cursor-pointer inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white shadow-lg shadow-blue-600/30 transition"
            >
              <HelpCircle class="w-4 h-4" />
              <span>فتح دليل الربط التفصيلي</span>
            </button>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- 1. WhatsApp Card -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl flex flex-col justify-between">
              <div>
                <div class="flex items-start justify-between gap-4">
                  <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-slate-800 text-slate-200 flex items-center justify-center font-bold border border-slate-700">
                      <MessageCircle class="w-6 h-6" />
                    </div>
                    <div>
                      <h3 class="font-bold text-base text-white">واتساب (WhatsApp)</h3>
                      <p class="text-xs text-slate-400">ربط مباشر بـ QR أو كود الاقتران عبر Baileys</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      @click="openGuideModal('whatsapp')"
                      class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 transition"
                    >
                      <HelpCircle class="w-3.5 h-3.5 text-emerald-400" />
                      <span>طريقة الربط</span>
                    </button>
                    <span
                      class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap shrink-0"
                      :class="whatsapp?.status === 'connected' ? 'bg-emerald-950/80 text-emerald-300 border border-emerald-800' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="whatsapp?.status === 'connected' ? 'bg-emerald-400 animate-pulse' : 'bg-slate-500'"></span>
                      <span>{{ whatsapp?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}</span>
                    </span>
                  </div>
                </div>

                <div v-if="whatsapp?.status !== 'connected'" class="mt-4 flex items-center bg-slate-950 p-1 rounded-xl border border-slate-800 text-xs">
                  <button
                    type="button"
                    @click="connectMode = 'qr'"
                    class="flex-1 py-2 px-3 rounded-lg font-bold transition flex items-center justify-center gap-1.5 cursor-pointer"
                    :class="connectMode === 'qr' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                  >
                    <QrCode class="w-3.5 h-3.5" />
                    <span>مسح رمز QR</span>
                  </button>
                  <button
                    type="button"
                    @click="connectMode = 'phone'"
                    class="flex-1 py-2 px-3 rounded-lg font-bold transition flex items-center justify-center gap-1.5 cursor-pointer"
                    :class="connectMode === 'phone' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                  >
                    <Smartphone class="w-3.5 h-3.5" />
                    <span>كود الربط برقم الهاتف</span>
                  </button>
                </div>

                <div class="mt-4 p-6 rounded-xl bg-slate-950 border border-slate-800/80 text-center">
                  <div v-if="whatsapp?.status === 'connected'" class="space-y-3">
                    <div class="inline-flex p-3 rounded-full bg-slate-900 text-emerald-400 border border-emerald-800/50">
                      <CheckCircle2 class="w-8 h-8" />
                    </div>
                    <h4 class="font-bold text-white text-base">واتساب متصل ويعمل لايف</h4>
                    <p class="text-xs text-slate-400 font-mono">{{ whatsapp.phone_number || 'الرقم متصل' }}</p>
                  </div>

                  <div v-else-if="connectMode === 'qr'">
                    <div v-if="qrCodeData && renderedLocalQr" class="space-y-3 py-1">
                      <div class="bg-white p-3 rounded-2xl inline-block shadow-lg border border-slate-700">
                        <img :src="renderedLocalQr" alt="WhatsApp QR Code" class="w-48 h-48 object-contain rounded-xl" />
                      </div>
                      <div class="flex items-center justify-center gap-2 text-[11px] text-emerald-400">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                        <span>نراقب حالة المسح تلقائياً...</span>
                      </div>
                      <p class="text-xs text-slate-300 max-w-sm mx-auto leading-relaxed">
                        افتح تطبيق واتساب بهاتفك &gt; <strong>الأجهزة المرتبطة</strong> &gt; <strong>ربط جهاز</strong>، ثم امسح الرمز.
                      </p>
                    </div>

                    <div v-else class="space-y-4 py-2">
                      <div class="inline-flex p-4 rounded-2xl bg-slate-900 border border-slate-800 text-slate-300">
                        <QrCode class="w-12 h-12 text-slate-300" />
                      </div>
                      <p class="text-xs text-slate-400 max-w-sm mx-auto leading-relaxed">
                        اضغط لتوليد رمز QR ومسحه من تطبيق واتساب بهاتفك في ثوانٍ.
                      </p>
                      <p v-if="qrErrorMessage" class="text-xs text-rose-400 mt-2">{{ qrErrorMessage }}</p>
                    </div>
                  </div>

                  <div v-else class="space-y-4 py-1 text-start">
                    <div v-if="pairingCode" class="space-y-4 text-center">
                      <p class="text-xs text-slate-400">أدخل هذا الكود داخل تطبيق واتساب على هاتفك:</p>
                      <div class="inline-flex items-center gap-3 bg-slate-900 border border-blue-500/50 p-4 rounded-2xl">
                        <span class="font-mono text-2xl font-black text-blue-400 tracking-widest">{{ pairingCode }}</span>
                        <button
                          type="button"
                          @click="copyPairingCode"
                          class="cursor-pointer p-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 transition"
                          title="نسخ الكود"
                        >
                          <Check v-if="codeCopied" class="w-5 h-5 text-emerald-400" />
                          <Copy v-else class="w-5 h-5" />
                        </button>
                      </div>
                      <div class="text-xs text-slate-300 max-w-sm mx-auto space-y-1">
                        <p>1. افتح واتساب &gt; <strong>الأجهزة المرتبطة</strong> &gt; <strong>ربط جهاز</strong></p>
                        <p>2. اضغط على <strong>الربط برقم الهاتف بدلاً من ذلك</strong></p>
                        <p>3. اكتب الكود المعروض أعلاه وسيتصل حسابك فوراً!</p>
                      </div>
                    </div>

                    <div v-else class="space-y-3">
                      <label class="block text-xs font-medium text-slate-300">
                        رقم الهاتف (مع مفتاح الدولة بدون أصفار إضافية):
                      </label>
                      <input
                        v-model="phoneNumber"
                        type="text"
                        dir="ltr"
                        placeholder="201012345678"
                        class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-white placeholder-slate-500 font-mono focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                      />
                      <p class="text-[11px] text-slate-400">
                        مثال لمصر: <span class="font-mono text-slate-300">2010xxxxxxxx</span> | السعودية: <span class="font-mono text-slate-300">9665xxxxxxxx</span>
                      </p>
                      <p v-if="pairingError" class="text-xs text-rose-400">{{ pairingError }}</p>
                    </div>
                  </div>
                </div>
              </div>

              <div class="mt-6 pt-5 border-t border-slate-800 flex items-center justify-between">
                <button
                  v-if="whatsapp?.status !== 'connected' && connectMode === 'qr'"
                  type="button"
                  :disabled="isGeneratingQr"
                  @click="generateWhatsAppQr"
                  class="cursor-pointer w-full py-3 px-4 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 disabled:opacity-50 text-white transition flex items-center justify-center gap-2 shadow-sm"
                >
                  <Loader2 v-if="isGeneratingQr" class="w-4 h-4 animate-spin" />
                  <RefreshCw v-else-if="qrCodeData" class="w-4 h-4" />
                  <QrCode v-else class="w-4 h-4" />
                  <span>{{ isGeneratingQr ? 'جاري الاتصال وتوليد الرمز...' : qrCodeData ? 'تحديث رمز الـ QR يدوياً' : 'توليد كود الـ QR للربط' }}</span>
                </button>

                <button
                  v-else-if="whatsapp?.status !== 'connected' && connectMode === 'phone'"
                  type="button"
                  :disabled="isRequestingPairingCode"
                  @click="requestPairingCode"
                  class="cursor-pointer w-full py-3 px-4 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 disabled:opacity-50 text-white transition flex items-center justify-center gap-2 shadow-sm"
                >
                  <Loader2 v-if="isRequestingPairingCode" class="w-4 h-4 animate-spin" />
                  <Smartphone v-else class="w-4 h-4" />
                  <span>{{ isRequestingPairingCode ? 'جاري طلب الكود من واتساب...' : pairingCode ? 'طلب كود جديد' : 'الحصول على كود الربط' }}</span>
                </button>

                <button
                  v-else
                  type="button"
                  @click="disconnectChannel('whatsapp', 'قناة واتساب')"
                  class="cursor-pointer py-2 px-3 text-xs font-bold text-rose-400 hover:bg-rose-950/40 rounded-xl transition"
                >
                  فصل الاتصال
                </button>
              </div>
            </div>

            <!-- 2. Telegram Card -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl flex flex-col justify-between">
              <div>
                <div class="flex items-start justify-between gap-4">
                  <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-slate-800 text-slate-200 flex items-center justify-center font-bold border border-slate-700">
                      <Send class="w-6 h-6" />
                    </div>
                    <div>
                      <h3 class="font-bold text-base text-white">تيليجرام (Telegram)</h3>
                      <p class="text-xs text-slate-400">ربط فوري وتلقائي عبر Webhook</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      @click="openGuideModal('telegram')"
                      class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 transition"
                    >
                      <HelpCircle class="w-3.5 h-3.5 text-sky-400" />
                      <span>طريقة الربط</span>
                    </button>
                    <span
                      class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap shrink-0"
                      :class="telegram?.status === 'connected' ? 'bg-emerald-950/80 text-emerald-300 border border-emerald-800' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="telegram?.status === 'connected' ? 'bg-emerald-400 animate-pulse' : 'bg-slate-500'"></span>
                      <span>{{ telegram?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}</span>
                    </span>
                  </div>
                </div>

                <div class="mt-6">
                  <div v-if="telegram?.status === 'connected'" class="p-5 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between">
                    <div>
                      <span class="text-xs text-slate-500 block">البوت المتصل:</span>
                      <span class="font-bold text-sm text-blue-400">@{{ telegram.bot_username }}</span>
                    </div>
                    <button
                      type="button"
                      @click="disconnectChannel('telegram', 'بوت تيليجرام')"
                      class="cursor-pointer text-xs font-bold text-rose-400 hover:underline"
                    >
                      فصل البوت
                    </button>
                  </div>

                  <form v-else @submit.prevent="connectTelegram" class="space-y-4">
                    <div>
                      <label for="bot_token" class="block text-xs font-bold text-slate-300">
                        رمز البوت (Telegram Bot Token)
                      </label>
                      <input
                        id="bot_token"
                        v-model="telegramBotToken"
                        type="text"
                        dir="ltr"
                        autocomplete="off"
                        class="mt-1.5 block w-full rounded-xl text-xs font-mono px-3.5 py-3 bg-slate-950 border border-slate-800 text-slate-100 placeholder-slate-600 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                        placeholder="7123456789:AAH7Xxxxx..."
                        required
                      />
                      <InputError class="mt-1.5" :message="telegramErrors.bot_token" />
                      <p class="text-[11px] text-slate-500 mt-1.5">احصل على التوكن من خلال محادثة @BotFather داخل تيليجرام.</p>
                    </div>
                    <button
                      type="submit"
                      :disabled="telegramProcessing"
                      class="cursor-pointer w-full flex items-center justify-center gap-2 bg-blue-600 hover:bg-blue-500 text-white py-3 rounded-xl text-xs font-bold transition shadow-sm disabled:opacity-50"
                    >
                      <Loader2 v-if="telegramProcessing" class="w-4 h-4 animate-spin" />
                      <span>اختبار التوكن وتفعيل البوت</span>
                    </button>
                  </form>
                </div>
              </div>
            </div>

            <!-- 3. Facebook Card (1-Click OAuth ONLY) -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl flex flex-col justify-between">
              <div>
                <div class="flex items-start justify-between gap-4">
                  <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-[#1877F2]/10 text-[#1877F2] flex items-center justify-center font-bold border border-[#1877F2]/20">
                      <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                      </svg>
                    </div>
                    <div>
                      <h3 class="font-bold text-base text-white">صفحة فيسبوك (Facebook)</h3>
                      <p class="text-xs text-slate-400">استقبال الرسائل والـ Comment-to-DM</p>
                    </div>
                  </div>
                  <span
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap shrink-0"
                    :class="facebook?.status === 'connected' ? 'bg-emerald-950/80 text-emerald-300 border border-emerald-800' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="facebook?.status === 'connected' ? 'bg-emerald-400 animate-pulse' : 'bg-slate-500'"></span>
                    <span>{{ facebook?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}</span>
                  </span>
                </div>

                <div class="mt-6">
                  <div v-if="facebook?.status === 'connected'" class="p-5 rounded-xl bg-slate-950 border border-slate-800 space-y-4">
                    <div class="flex items-center justify-between">
                      <div class="flex items-center gap-3">
                        <img
                          v-if="facebook.avatar_url"
                          :src="facebook.avatar_url"
                          :alt="facebook.page_name"
                          class="w-11 h-11 rounded-full object-cover border border-blue-500/40 bg-slate-800"
                        />
                        <div
                          v-else
                          class="w-11 h-11 rounded-full bg-blue-600/20 text-[#1877F2] flex items-center justify-center font-bold text-base border border-blue-500/30"
                        >
                          {{ facebook.page_name?.charAt(0) || 'F' }}
                        </div>
                        <div>
                          <span class="text-[11px] text-slate-500 block">الصفحة المربوطة:</span>
                          <span class="font-bold text-sm text-blue-400">{{ facebook.page_name }}</span>
                          <span class="text-[10px] text-slate-500 block font-mono">ID: {{ facebook.page_id }}</span>
                        </div>
                      </div>
                      <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-950/80 text-blue-300 border border-blue-800 shrink-0">
                        <ShieldCheck class="w-3 h-3 text-blue-400" />
                        <span>نشط</span>
                      </span>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-slate-800/80 text-xs">
                      <button
                        type="button"
                        :disabled="connectingMeta"
                        @click="connectMetaOAuth"
                        class="cursor-pointer font-bold text-blue-400 hover:text-blue-300 hover:underline flex items-center gap-1.5"
                      >
                        <RefreshCw class="w-3.5 h-3.5" />
                        <span>إعادة الربط / تغيير الصفحة</span>
                      </button>
                      <button
                        type="button"
                        @click="disconnectChannel('facebook', 'صفحة فيسبوك')"
                        class="cursor-pointer font-bold text-rose-400 hover:underline"
                      >
                        فصل القناة
                      </button>
                    </div>
                  </div>

                  <div v-else class="p-6 rounded-xl bg-slate-950 border border-slate-800 text-center space-y-4">
                    <div class="w-12 h-12 mx-auto rounded-full bg-[#1877F2]/10 text-[#1877F2] flex items-center justify-center">
                      <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                      </svg>
                    </div>
                    <div>
                      <h4 class="text-sm font-bold text-white">ربط فيسبوك عبر Meta OAuth 2.0</h4>
                      <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto leading-relaxed">
                        اربط صفحة فيسبوك الرسمية وحساب إنستجرام للأعمال المرتبط بها بأمان بضغطة زر واحدة.
                      </p>
                    </div>
                    <button
                      type="button"
                      :disabled="connectingMeta"
                      @click="connectMetaOAuth"
                      class="cursor-pointer w-full py-3 px-4 rounded-xl text-xs font-bold text-white bg-[#1877F2] hover:bg-[#166fe5] transition flex items-center justify-center gap-2 shadow-lg shadow-blue-500/20 disabled:opacity-50"
                    >
                      <Loader2 v-if="connectingMeta" class="w-4 h-4 animate-spin" />
                      <span>ربط فيسبوك وإنستجرام عبر Meta</span>
                    </button>
                  </div>

                  <!-- Facebook Comment-to-DM -->
                  <div v-if="facebook?.status === 'connected'" class="mt-4 p-4 rounded-xl bg-slate-950/90 border border-slate-800/80 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                      <div class="flex items-center gap-2">
                        <MessageCircle class="w-4 h-4 text-blue-400" />
                        <h4 class="text-xs font-bold text-slate-200">الرد التلقائي على التعليقات (Comment-to-DM)</h4>
                      </div>
                      <label class="relative inline-flex items-center cursor-pointer">
                        <input v-model="fbCommentForm.comment_reply_enabled" type="checkbox" class="sr-only peer" />
                        <div class="w-9 h-5 bg-slate-800 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                      </label>
                    </div>

                    <form @submit.prevent="saveCommentSettings('facebook')" class="space-y-3">
                      <div class="grid grid-cols-2 gap-2 p-1 bg-slate-950/80 rounded-xl border border-slate-800 text-xs">
                        <label
                          class="flex items-center justify-center gap-1.5 py-1.5 px-2 rounded-lg cursor-pointer transition font-semibold text-[11px]"
                          :class="fbCommentForm.comment_reply_mode === 'fixed' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-slate-200'"
                        >
                          <input v-model="fbCommentForm.comment_reply_mode" type="radio" value="fixed" class="sr-only" />
                          <span>نص ثابت</span>
                        </label>
                        <label
                          class="flex items-center justify-center gap-1.5 py-1.5 px-2 rounded-lg cursor-pointer transition font-semibold text-[11px]"
                          :class="fbCommentForm.comment_reply_mode === 'ai' ? 'bg-purple-600 text-white shadow' : 'text-slate-400 hover:text-slate-200'"
                        >
                          <input v-model="fbCommentForm.comment_reply_mode" type="radio" value="ai" class="sr-only" />
                          <Sparkles class="w-3.5 h-3.5" />
                          <span>ذكاء اصطناعي (AI)</span>
                        </label>
                      </div>

                      <div v-if="fbCommentForm.comment_reply_mode === 'fixed'">
                        <label class="text-[11px] font-bold text-slate-300">الرد العام على التعليق</label>
                        <textarea
                          v-model="fbCommentForm.comment_reply_text"
                          rows="2"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-900 border border-slate-800 text-slate-100"
                        ></textarea>
                        <InputError class="mt-1" :message="fbCommentErrors.comment_reply_text" />
                      </div>

                      <div>
                        <label class="text-[11px] font-bold text-slate-300">الرسالة الخاصة في الخاص (DM)</label>
                        <textarea
                          v-model="fbCommentForm.dm_message_text"
                          rows="2"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-900 border border-slate-800 text-slate-100"
                        ></textarea>
                        <InputError class="mt-1" :message="fbCommentErrors.dm_message_text" />
                      </div>

                      <div>
                        <label class="text-[11px] font-bold text-slate-300">فلتر الكلمات المفتاحية (اختياري)</label>
                        <input
                          v-model="fbCommentForm.comment_keywords"
                          type="text"
                          placeholder="سعر, بكام, تفاصيل"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-900 border border-slate-800 text-slate-100"
                        />
                        <InputError class="mt-1" :message="fbCommentErrors.comment_keywords" />
                      </div>

                      <button
                        type="submit"
                        :disabled="savingFbComment"
                        class="cursor-pointer w-full py-2.5 px-3 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white transition flex items-center justify-center gap-1.5"
                      >
                        <Loader2 v-if="savingFbComment" class="w-3.5 h-3.5 animate-spin" />
                        <Save v-else class="w-3.5 h-3.5" />
                        <span>حفظ إعدادات تعليقات فيسبوك</span>
                      </button>
                    </form>
                  </div>
                </div>
              </div>
            </div>

            <!-- 4. Instagram Card (1-Click OAuth ONLY) -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl flex flex-col justify-between">
              <div>
                <div class="flex items-start justify-between gap-4">
                  <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-pink-500/10 text-pink-400 flex items-center justify-center font-bold border border-pink-500/20">
                      <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24">
                        <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                      </svg>
                    </div>
                    <div>
                      <h3 class="font-bold text-base text-white">إنستجرام دايركت (Instagram)</h3>
                      <p class="text-xs text-slate-400">رسائل Direct + التعليقات عبر Meta OAuth</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      @click="openGuideModal('instagram')"
                      class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 transition"
                    >
                      <HelpCircle class="w-3.5 h-3.5 text-pink-400" />
                      <span>طريقة الربط</span>
                    </button>
                    <span
                      class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap shrink-0"
                      :class="instagram?.status === 'connected' ? 'bg-emerald-950/80 text-emerald-300 border border-emerald-800' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="instagram?.status === 'connected' ? 'bg-emerald-400 animate-pulse' : 'bg-slate-500'"></span>
                      <span>{{ instagram?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}</span>
                    </span>
                  </div>
                </div>

                <div class="mt-6">
                  <div v-if="instagram?.status === 'connected'" class="p-5 rounded-xl bg-slate-950 border border-slate-800 space-y-4">
                    <div class="flex items-center justify-between">
                      <div class="flex items-center gap-3">
                        <img
                          v-if="instagram.avatar_url"
                          :src="instagram.avatar_url"
                          :alt="instagram.username"
                          class="w-11 h-11 rounded-full object-cover border border-pink-500/40 bg-slate-800"
                        />
                        <div
                          v-else
                          class="w-11 h-11 rounded-full bg-gradient-to-tr from-yellow-500 via-pink-500 to-purple-600 text-white flex items-center justify-center font-bold text-sm"
                        >
                          IG
                        </div>
                        <div>
                          <span class="text-[11px] text-slate-500 block">حساب إنستجرام المربوط:</span>
                          <span class="font-bold text-sm text-pink-400 font-mono">@{{ instagram.username || instagram.instagram_account_id }}</span>
                        </div>
                      </div>
                      <button
                        type="button"
                        @click="disconnectChannel('instagram', 'حساب إنستجرام')"
                        class="cursor-pointer font-bold text-xs text-rose-400 hover:underline"
                      >
                        فصل القناة
                      </button>
                    </div>
                  </div>

                  <div v-else class="p-6 rounded-xl bg-slate-950 border border-slate-800 text-center space-y-4">
                    <div class="w-12 h-12 mx-auto rounded-full bg-pink-500/10 text-pink-400 flex items-center justify-center">
                      <Sparkles class="w-6 h-6" />
                    </div>
                    <div>
                      <h4 class="text-sm font-bold text-white">ربط إنستجرام للأعمال عبر Meta OAuth 2.0</h4>
                      <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto leading-relaxed">
                        اربط حساب إنستجرام للأعمال المرتبط بصفحتك على فيسبوك تلقائياً بضغطة زر واحدة.
                      </p>
                    </div>
                    <button
                      type="button"
                      :disabled="connectingMeta"
                      @click="connectMetaOAuth"
                      class="cursor-pointer w-full py-3 px-4 rounded-xl text-xs font-bold text-white bg-[#1877F2] hover:bg-[#166fe5] transition flex items-center justify-center gap-2 shadow-lg shadow-blue-500/20 disabled:opacity-50"
                    >
                      <Loader2 v-if="connectingMeta" class="w-4 h-4 animate-spin" />
                      <span>ربط فيسبوك وإنستجرام عبر Meta</span>
                    </button>
                  </div>

                  <!-- Instagram Comment-to-DM -->
                  <div v-if="instagram?.status === 'connected'" class="mt-4 p-4 rounded-xl bg-slate-950/90 border border-slate-800/80 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                      <div class="flex items-center gap-2">
                        <MessageCircle class="w-4 h-4 text-pink-400" />
                        <h4 class="text-xs font-bold text-slate-200">الرد التلقائي على تعليقات إنستجرام (Comment-to-DM)</h4>
                      </div>
                      <label class="relative inline-flex items-center cursor-pointer">
                        <input v-model="igCommentForm.comment_reply_enabled" type="checkbox" class="sr-only peer" />
                        <div class="w-9 h-5 bg-slate-800 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-pink-600"></div>
                      </label>
                    </div>

                    <form @submit.prevent="saveCommentSettings('instagram')" class="space-y-3">
                      <div class="grid grid-cols-2 gap-2 p-1 bg-slate-950/80 rounded-xl border border-slate-800 text-xs">
                        <label
                          class="flex items-center justify-center gap-1.5 py-1.5 px-2 rounded-lg cursor-pointer transition font-semibold text-[11px]"
                          :class="igCommentForm.comment_reply_mode === 'fixed' ? 'bg-pink-600 text-white shadow' : 'text-slate-400 hover:text-slate-200'"
                        >
                          <input v-model="igCommentForm.comment_reply_mode" type="radio" value="fixed" class="sr-only" />
                          <span>نص ثابت</span>
                        </label>
                        <label
                          class="flex items-center justify-center gap-1.5 py-1.5 px-2 rounded-lg cursor-pointer transition font-semibold text-[11px]"
                          :class="igCommentForm.comment_reply_mode === 'ai' ? 'bg-purple-600 text-white shadow' : 'text-slate-400 hover:text-slate-200'"
                        >
                          <input v-model="igCommentForm.comment_reply_mode" type="radio" value="ai" class="sr-only" />
                          <Sparkles class="w-3.5 h-3.5" />
                          <span>ذكاء اصطناعي (AI)</span>
                        </label>
                      </div>

                      <div v-if="igCommentForm.comment_reply_mode === 'fixed'">
                        <label class="text-[11px] font-bold text-slate-300">الرد العام على التعليق</label>
                        <textarea
                          v-model="igCommentForm.comment_reply_text"
                          rows="2"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-900 border border-slate-800 text-slate-100"
                        ></textarea>
                        <InputError class="mt-1" :message="igCommentErrors.comment_reply_text" />
                      </div>

                      <div>
                        <label class="text-[11px] font-bold text-slate-300">الرسالة الخاصة في الدايركت (DM)</label>
                        <textarea
                          v-model="igCommentForm.dm_message_text"
                          rows="2"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-900 border border-slate-800 text-slate-100"
                        ></textarea>
                        <InputError class="mt-1" :message="igCommentErrors.dm_message_text" />
                      </div>

                      <div>
                        <label class="text-[11px] font-bold text-slate-300">فلتر الكلمات المفتاحية (اختياري)</label>
                        <input
                          v-model="igCommentForm.comment_keywords"
                          type="text"
                          placeholder="سعر, بكام, تفاصيل"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-900 border border-slate-800 text-slate-100"
                        />
                        <InputError class="mt-1" :message="igCommentErrors.comment_keywords" />
                      </div>

                      <button
                        type="submit"
                        :disabled="savingIgComment"
                        class="cursor-pointer w-full py-2.5 px-3 rounded-xl text-xs font-bold bg-pink-600 hover:bg-pink-500 text-white transition flex items-center justify-center gap-1.5"
                      >
                        <Loader2 v-if="savingIgComment" class="w-3.5 h-3.5 animate-spin" />
                        <Save v-else class="w-3.5 h-3.5" />
                        <span>حفظ إعدادات تعليقات إنستجرام</span>
                      </button>
                    </form>
                  </div>
                </div>
              </div>
            </div>

            <!-- 5. TikTok Business Card -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl flex flex-col justify-between lg:col-span-2">
              <div>
                <div class="flex items-start justify-between gap-4">
                  <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-cyan-950/40 text-cyan-400 flex items-center justify-center font-bold border border-cyan-800/40 shrink-0">
                      <Video class="w-6 h-6" />
                    </div>
                    <div>
                      <h3 class="font-bold text-base text-white">تيك توك للأعمال (TikTok Business)</h3>
                      <p class="text-xs text-slate-400">ربط مباشر للرسائل الخاصة والرد التلقائي على التعليقات عبر TikTok OAuth v2</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      @click="openGuideModal('tiktok')"
                      class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 transition"
                    >
                      <HelpCircle class="w-3.5 h-3.5 text-cyan-400" />
                      <span>طريقة الربط</span>
                    </button>
                    <span
                      class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold shrink-0 whitespace-nowrap"
                      :class="tiktok?.status === 'connected' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                    >
                      <span class="w-2 h-2 rounded-full" :class="tiktok?.status === 'connected' ? 'bg-emerald-500' : 'bg-slate-500'"></span>
                      {{ tiktok?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
                    </span>
                  </div>
                </div>

                <div v-if="tiktok?.status === 'connected'" class="mt-6 space-y-6">
                  <div class="p-4 rounded-xl bg-slate-950/60 border border-slate-800 flex items-center justify-between flex-wrap gap-4">
                    <div class="flex items-center gap-3">
                      <img v-if="tiktok.avatar_url" :src="tiktok.avatar_url" class="w-10 h-10 rounded-full border border-slate-700 object-cover" />
                      <div v-else class="w-10 h-10 rounded-full bg-cyan-600/30 text-cyan-400 flex items-center justify-center font-bold">TT</div>
                      <div>
                        <div class="font-bold text-sm text-white">{{ tiktok.display_name || tiktok.username || 'حساب تيك توك' }}</div>
                        <div class="text-xs font-mono text-cyan-400">@{{ tiktok.username || tiktok.open_id }}</div>
                      </div>
                    </div>

                    <button
                      type="button"
                      @click="disconnectChannel('tiktok', 'حساب تيك توك للأعمال')"
                      class="cursor-pointer px-4 py-2 rounded-xl text-xs font-bold text-rose-400 hover:bg-rose-500/10 border border-rose-500/30 transition"
                    >
                      فصل حساب تيك توك
                    </button>
                  </div>

                  <div class="pt-4 border-t border-slate-800/80">
                    <h4 class="text-xs font-bold text-white mb-3">إعدادات الرد التلقائي على تعليقات تيك توك:</h4>
                    <form @submit.prevent="saveCommentSettings('tiktok')" class="space-y-3">
                      <div class="flex items-center gap-2">
                        <input
                          id="tiktok_comment_reply_enabled"
                          v-model="tiktokCommentForm.comment_reply_enabled"
                          type="checkbox"
                          class="rounded bg-slate-950 border-slate-700 text-cyan-600 focus:ring-cyan-500"
                        />
                        <label for="tiktok_comment_reply_enabled" class="text-xs font-semibold text-slate-300 cursor-pointer">
                          تفعيل الرد التلقائي العام والخاص على تعليقات فيديوهات تيك توك
                        </label>
                      </div>

                      <div class="grid grid-cols-2 gap-2 p-1 bg-slate-950/80 rounded-xl border border-slate-800 text-xs">
                        <label
                          class="flex items-center justify-center gap-1.5 py-1.5 px-2 rounded-lg cursor-pointer transition font-semibold text-[11px]"
                          :class="tiktokCommentForm.comment_reply_mode === 'fixed' ? 'bg-cyan-600 text-white shadow' : 'text-slate-400 hover:text-slate-200'"
                        >
                          <input v-model="tiktokCommentForm.comment_reply_mode" type="radio" value="fixed" class="sr-only" />
                          <span>نص ثابت</span>
                        </label>
                        <label
                          class="flex items-center justify-center gap-1.5 py-1.5 px-2 rounded-lg cursor-pointer transition font-semibold text-[11px]"
                          :class="tiktokCommentForm.comment_reply_mode === 'ai' ? 'bg-purple-600 text-white shadow' : 'text-slate-400 hover:text-slate-200'"
                        >
                          <input v-model="tiktokCommentForm.comment_reply_mode" type="radio" value="ai" class="sr-only" />
                          <Sparkles class="w-3.5 h-3.5" />
                          <span>ذكاء اصطناعي (AI)</span>
                        </label>
                      </div>

                      <div v-if="tiktokCommentForm.comment_reply_mode === 'fixed'">
                        <label class="text-[11px] font-bold text-slate-300">الرد العام على التعليق</label>
                        <textarea
                          v-model="tiktokCommentForm.comment_reply_text"
                          rows="2"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-950 border border-slate-800 text-slate-100"
                        ></textarea>
                        <InputError class="mt-1" :message="tiktokCommentErrors.comment_reply_text" />
                      </div>

                      <div>
                        <label class="text-[11px] font-bold text-slate-300">الرسالة الخاصة (DM)</label>
                        <textarea
                          v-model="tiktokCommentForm.dm_message_text"
                          rows="2"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-950 border border-slate-800 text-slate-100"
                        ></textarea>
                        <InputError class="mt-1" :message="tiktokCommentErrors.dm_message_text" />
                      </div>

                      <div>
                        <label class="text-[11px] font-bold text-slate-300">فلتر الكلمات المفتاحية (اختياري)</label>
                        <input
                          v-model="tiktokCommentForm.comment_keywords"
                          type="text"
                          placeholder="سعر, تفاصيل"
                          class="mt-1 block w-full rounded-xl text-xs px-3 py-2 bg-slate-950 border border-slate-800 text-slate-100"
                        />
                        <InputError class="mt-1" :message="tiktokCommentErrors.comment_keywords" />
                      </div>

                      <button
                        type="submit"
                        :disabled="savingTikTokComment"
                        class="cursor-pointer w-full py-2.5 px-3 rounded-xl text-xs font-bold bg-cyan-600 hover:bg-cyan-500 text-white transition flex items-center justify-center gap-1.5"
                      >
                        <Loader2 v-if="savingTikTokComment" class="w-3.5 h-3.5 animate-spin" />
                        <Save v-else class="w-3.5 h-3.5" />
                        <span>حفظ إعدادات تعليقات تيك توك</span>
                      </button>
                    </form>
                  </div>
                </div>

                <div v-else class="mt-6 p-6 rounded-xl bg-slate-950 border border-slate-800 text-center space-y-4">
                  <div class="w-12 h-12 mx-auto rounded-full bg-cyan-500/10 text-cyan-400 flex items-center justify-center">
                    <Video class="w-6 h-6" />
                  </div>
                  <div>
                    <h4 class="text-sm font-bold text-white">ربط حساب تيك توك للأعمال بضغطة زر</h4>
                    <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto leading-relaxed">
                      استقبل الرسائل الخاصة ورد تلقائياً على تعليقات فيديوهاتك عبر TikTok OAuth v2 مع PKCE.
                    </p>
                  </div>
                  <button
                    type="button"
                    :disabled="connectingTikTok"
                    @click="connectTikTokOAuth"
                    class="cursor-pointer inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl text-xs font-bold text-slate-950 bg-cyan-400 hover:bg-cyan-300 transition shadow-lg shadow-cyan-500/20 disabled:opacity-50"
                  >
                    <Loader2 v-if="connectingTikTok" class="w-4 h-4 animate-spin" />
                    <span>تسجيل الدخول والربط عبر TikTok OAuth</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </template>

        <!-- ================= TAB 2: CENTRALIZED GROQ AI ================= -->
        <div v-else-if="activeTab === 'ai'" class="space-y-6">
          <div class="bg-gradient-to-l from-violet-950/60 via-slate-900 to-slate-900 border border-violet-700/40 rounded-2xl p-6 shadow-xl">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
              <div class="flex items-start gap-3.5">
                <div class="w-12 h-12 rounded-2xl bg-violet-600/20 border border-violet-500/30 flex items-center justify-center text-violet-400 shrink-0">
                  <Bot class="w-6 h-6" />
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-extrabold text-white flex items-center gap-2">
                    <span>المساعد الذكي (Groq Cloud AI)</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                      مفتاح مدمج ومستضاف مركزياً
                    </span>
                  </h2>
                  <p class="text-xs text-slate-400 mt-1 max-w-2xl leading-relaxed">
                    يرد الذكاء الاصطناعي تلقائياً على عملائك لمتجر <strong class="text-white">{{ business.name }}</strong> دون الحاجة لإدخال أي API Key خاص.
                  </p>
                </div>
              </div>

              <div class="flex items-center gap-3 bg-slate-950/80 px-4 py-3 rounded-2xl border border-slate-800 shrink-0">
                <span class="text-xs font-bold" :class="aiForm.ai_enabled ? 'text-emerald-400' : 'text-slate-400'">
                  {{ aiForm.ai_enabled ? 'الذكاء الاصطناعي مفعّل' : 'الذكاء الاصطناعي معطّل' }}
                </span>
                <label class="relative inline-flex items-center cursor-pointer select-none">
                  <input v-model="aiForm.ai_enabled" type="checkbox" class="sr-only peer" />
                  <div class="w-12 h-6 bg-slate-800 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-violet-600"></div>
                </label>
              </div>
            </div>
          </div>

          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 shadow-xl">
            <div class="flex items-center justify-between gap-2 mb-3">
              <div class="flex items-center gap-2">
                <Tag class="w-4 h-4 text-violet-400" />
                <h3 class="text-xs sm:text-sm font-bold text-white">نماذج برومبت جاهزة بنقرة واحدة (Quick Presets)</h3>
              </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
              <button
                type="button"
                @click="applyPreset('shoes')"
                class="p-3 rounded-xl bg-slate-950 hover:bg-violet-950/30 border border-slate-800 hover:border-violet-500/50 text-start transition cursor-pointer"
              >
                <div class="font-bold text-xs text-white">متجر أحذية</div>
                <p class="text-[10px] text-slate-400 mt-1">مقاسات EU، شحن 48h</p>
              </button>
              <button
                type="button"
                @click="applyPreset('clothes')"
                class="p-3 rounded-xl bg-slate-950 hover:bg-violet-950/30 border border-slate-800 hover:border-violet-500/50 text-start transition cursor-pointer"
              >
                <div class="font-bold text-xs text-white">متجر ملابس</div>
                <p class="text-[10px] text-slate-400 mt-1">مقاسات S-3XL، استبدال</p>
              </button>
              <button
                type="button"
                @click="applyPreset('electronics')"
                class="p-3 rounded-xl bg-slate-950 hover:bg-violet-950/30 border border-slate-800 hover:border-violet-500/50 text-start transition cursor-pointer"
              >
                <div class="font-bold text-xs text-white">إلكترونيات</div>
                <p class="text-[10px] text-slate-400 mt-1">ضمان عامين، شحن مؤمّن</p>
              </button>
              <button
                type="button"
                @click="applyPreset('general')"
                class="p-3 rounded-xl bg-slate-950 hover:bg-violet-950/30 border border-slate-800 hover:border-violet-500/50 text-start transition cursor-pointer"
              >
                <div class="font-bold text-xs text-white">متجر عام</div>
                <p class="text-[10px] text-slate-400 mt-1">ترحيب وإجابات سريعة</p>
              </button>
            </div>
          </div>

          <form @submit.prevent="saveAiSettings" class="space-y-6">
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl space-y-6">
              <div class="border-b border-slate-800 pb-4 flex items-center justify-between">
                <h3 class="text-sm font-bold text-white flex items-center gap-2">
                  <Sliders class="w-4 h-4 text-violet-400" />
                  <span>نموذج Groq ونبرة الذكاء الاصطناعي لمتجر {{ business.name }}</span>
                </h3>
                <span class="text-[11px] font-semibold text-amber-400 bg-amber-500/10 px-2 py-0.5 rounded-md border border-amber-500/20">
                  GROQ Direct API
                </span>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label class="block text-xs font-bold text-slate-300 mb-2">نموذج GROQ للذكاء الاصطناعي</label>
                  <select
                    v-model="aiForm.ai_model"
                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-xs sm:text-sm text-slate-200 focus:outline-none focus:border-violet-500"
                  >
                    <option value="llama-3.3-70b-versatile">Llama 3.3 70B Versatile (الأقوى والأعلى ذكاءً)</option>
                    <option value="llama-3.1-8b-instant">Llama 3.1 8B Instant (فائق السرعة وأقل استهلاكاً)</option>
                  </select>
                  <InputError class="mt-1" :message="aiErrors.ai_model" />
                </div>

                <div>
                  <label class="block text-xs font-bold text-slate-300 mb-2">مهلة قبل الرد الذكي (بالثواني: 0 إلى 60)</label>
                  <input
                    v-model.number="aiForm.reply_delay_seconds"
                    type="number"
                    min="0"
                    max="60"
                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-xs sm:text-sm text-slate-200 focus:outline-none focus:border-violet-500"
                  />
                  <InputError class="mt-1" :message="aiErrors.reply_delay_seconds" />
                </div>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-300 mb-2">شخصية ونبرة المساعد (Persona & Tone)</label>
                <textarea
                  v-model="aiForm.ai_personality"
                  rows="3"
                  class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3.5 text-xs sm:text-sm text-slate-200 focus:outline-none focus:border-violet-500"
                ></textarea>
                <InputError class="mt-1" :message="aiErrors.ai_personality" />
              </div>

              <div>
                <div class="flex items-center justify-between mb-2">
                  <label class="block text-xs font-bold text-slate-300">البرومبت وتعليمات المتجر (Store Prompt & Guidelines)</label>
                  <span class="text-[11px] font-mono text-slate-500">{{ (aiForm.ai_instructions || '').length }} حرف</span>
                </div>
                <textarea
                  v-model="aiForm.ai_instructions"
                  rows="6"
                  placeholder="الأسعار، مناطق الشحن، سياسة الاسترجاع..."
                  class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3.5 text-xs font-mono text-slate-200 focus:outline-none focus:border-violet-500"
                ></textarea>
                <InputError class="mt-1" :message="aiErrors.ai_instructions" />
              </div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl space-y-6">
              <div>
                <label class="block text-xs font-bold text-slate-300 mb-3">تفعيل الرد الآلي على القنوات التالية:</label>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                  <button
                    v-for="p in [
                      { id: 'whatsapp', label: 'واتساب', active: 'bg-emerald-950/30 border-emerald-600/60 text-emerald-300', iconColor: 'text-emerald-400' },
                      { id: 'telegram', label: 'تيليجرام', active: 'bg-sky-950/30 border-sky-600/60 text-sky-300', iconColor: 'text-sky-400' },
                      { id: 'facebook', label: 'فيسبوك', active: 'bg-blue-950/30 border-blue-600/60 text-blue-300', iconColor: 'text-blue-400' },
                      { id: 'instagram', label: 'إنستجرام', active: 'bg-pink-950/30 border-pink-600/60 text-pink-300', iconColor: 'text-pink-400' },
                      { id: 'tiktok', label: 'تيك توك', active: 'bg-cyan-950/30 border-cyan-500/60 text-cyan-300', iconColor: 'text-cyan-400' },
                    ]"
                    :key="p.id"
                    type="button"
                    @click="toggleAiPlatform(p.id)"
                    class="p-3 rounded-xl border flex items-center justify-between text-xs font-bold transition cursor-pointer"
                    :class="aiForm.auto_reply_platforms.includes(p.id) ? p.active : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-slate-200'"
                  >
                    <span>{{ p.label }}</span>
                    <CheckCircle2 v-if="aiForm.auto_reply_platforms.includes(p.id)" class="w-4 h-4" :class="p.iconColor" />
                  </button>
                </div>
              </div>

              <div class="pt-2 border-t border-slate-800 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div>
                  <span class="text-xs font-bold text-slate-200 block">تقييد الردود بساعات العمل فقط</span>
                  <span class="text-[11px] text-slate-400">إذا تم التعطيل، سيرد المساعد التلقائي على مدار 24 ساعة يومياً.</span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer select-none shrink-0">
                  <input v-model="aiForm.working_hours_only" type="checkbox" class="sr-only peer" />
                  <div class="w-12 h-6 bg-slate-800 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500"></div>
                </label>
              </div>

              <div v-if="aiForm.working_hours_only" class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1.5">بداية العمل (0-23)</label>
                  <input
                    v-model.number="aiForm.work_start_hour"
                    type="number"
                    min="0"
                    max="23"
                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-xs text-slate-200"
                  />
                </div>
                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1.5">نهاية العمل (0-23)</label>
                  <input
                    v-model.number="aiForm.work_end_hour"
                    type="number"
                    min="0"
                    max="23"
                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-xs text-slate-200"
                  />
                </div>
              </div>
            </div>

            <div class="flex items-center justify-between gap-4 pt-2">
              <div class="text-xs text-slate-400">
                يتم حفظ التعديلات فوراً لمتجر <span class="font-bold text-white">{{ business.name }}</span>.
              </div>
              <button
                type="submit"
                :disabled="savingAi"
                class="cursor-pointer inline-flex items-center gap-2 px-6 py-3.5 bg-violet-600 hover:bg-violet-500 text-white font-bold rounded-xl text-xs sm:text-sm transition shadow-lg shadow-violet-600/30 disabled:opacity-50"
              >
                <Loader2 v-if="savingAi" class="w-4 h-4 animate-spin" />
                <Save v-else class="w-4 h-4" />
                <span>{{ savingAi ? 'جاري الحفظ...' : `حفظ إعدادات المساعد لمتجر ${business.name}` }}</span>
              </button>
            </div>
          </form>
        </div>

        <!-- ================= TAB 3: STATIC AUTO-REPLY RULES ================= -->
        <div v-else-if="activeTab === 'auto_reply'" class="max-w-5xl mx-auto space-y-6">
          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
              <h2 class="text-base font-bold text-white flex flex-wrap items-center gap-2">
                <Zap class="w-5 h-5 text-amber-400 shrink-0" />
                <span>قواعد الرد الآلي الذكية والكلمات الدلالية</span>
                <span class="text-xs px-2.5 py-0.5 rounded-full bg-amber-500/10 text-amber-300 border border-amber-500/20 font-mono">
                  {{ autoReplyRules.length }} قواعد
                </span>
              </h2>
              <p class="text-xs text-slate-400 mt-1 max-w-2xl leading-relaxed">
                تُنفذ هذه القواعد ذات الأولوية أولاً قبل استهلاك رصيد الذكاء الاصطناعي.
              </p>
            </div>

            <button
              type="button"
              @click="openNewRuleModal"
              class="cursor-pointer shrink-0 inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-400 hover:to-orange-400 text-slate-950 font-bold rounded-xl text-xs shadow-lg shadow-amber-500/20 transition"
            >
              <Plus class="w-4 h-4" />
              <span>إضافة قاعدة رد جديدة</span>
            </button>
          </div>

          <div v-if="autoReplyRules.length === 0" class="bg-slate-900/60 border border-dashed border-slate-800 rounded-2xl p-12 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400 mb-4">
              <Sparkles class="w-7 h-7" />
            </div>
            <h3 class="text-sm font-bold text-white">لا توجد أي قواعد رد مضافة لمتجر {{ business.name }}</h3>
            <p class="text-xs text-slate-400 mt-1.5 max-w-md mx-auto leading-relaxed">
              أضف قاعدتك الأولى للرد الفوري على استفسارات الأسعار والعروض والترحيب.
            </p>
            <button
              type="button"
              @click="openNewRuleModal"
              class="cursor-pointer mt-5 inline-flex items-center gap-2 px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl text-xs transition"
            >
              <Plus class="w-4 h-4" />
              <span>إنشاء أول قاعدة الآن</span>
            </button>
          </div>

          <div v-else class="space-y-4">
            <div
              v-for="rule in autoReplyRules"
              :key="rule.id"
              class="bg-slate-900 border rounded-2xl p-5 transition shadow-lg hover:border-slate-700"
              :class="rule.is_active ? 'border-slate-800' : 'border-slate-800/60 opacity-60'"
            >
              <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 border-b border-slate-800/80 pb-3">
                <div class="flex items-center gap-2.5 flex-wrap">
                  <span class="font-bold text-sm text-white">{{ rule.name }}</span>
                  <span
                    class="text-[11px] px-2 py-0.5 rounded-full font-medium"
                    :class="{
                      'bg-slate-800 text-slate-300': rule.platform === 'all',
                      'bg-emerald-950/60 text-emerald-300 border border-emerald-800/40': rule.platform === 'whatsapp',
                      'bg-sky-950/60 text-sky-300 border border-sky-800/40': rule.platform === 'telegram',
                      'bg-blue-950/60 text-blue-300 border border-blue-800/40': rule.platform === 'facebook',
                      'bg-pink-950/60 text-pink-300 border border-pink-800/40': rule.platform === 'instagram',
                      'bg-cyan-950/60 text-cyan-300 border border-cyan-800/40': rule.platform === 'tiktok',
                    }"
                  >
                    {{ rule.platform === 'all' ? 'جميع المنصات' : rule.platform }}
                  </span>
                  <span class="text-[11px] px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 font-medium">
                    {{
                      rule.trigger_type === 'keyword'
                        ? 'كلمة دلالية'
                        : rule.trigger_type === 'welcome'
                          ? 'ترحيب عميل جديد'
                          : rule.trigger_type === 'fallback'
                            ? 'رد بديل (خارج التغطية)'
                            : 'رد على تعليق'
                    }}
                  </span>
                  <span v-if="rule.match_type && rule.trigger_type !== 'welcome' && rule.trigger_type !== 'fallback'" class="text-[10px] font-mono text-slate-500">
                    [{{ rule.match_type }}]
                  </span>
                  <span class="text-[10px] font-mono text-amber-400/80 bg-amber-950/40 px-1.5 py-0.5 rounded">
                    أولوية: {{ rule.priority }}
                  </span>
                </div>

                <div class="flex items-center gap-3 shrink-0 self-end sm:self-auto">
                  <button
                    type="button"
                    @click="toggleRule(rule)"
                    class="cursor-pointer text-xs font-semibold px-2.5 py-1 rounded-lg transition"
                    :class="rule.is_active ? 'bg-emerald-950/50 text-emerald-400 border border-emerald-800/50' : 'bg-slate-800 text-slate-400'"
                  >
                    {{ rule.is_active ? 'مفعلة' : 'معطلة' }}
                  </button>
                  <button
                    type="button"
                    @click="openEditRuleModal(rule)"
                    class="cursor-pointer p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition"
                    title="تعديل القاعدة"
                  >
                    <Edit class="w-3.5 h-3.5" />
                  </button>
                  <button
                    type="button"
                    @click="deleteRule(rule)"
                    class="cursor-pointer p-1.5 rounded-lg bg-red-950/40 hover:bg-red-900/60 text-red-400 hover:text-red-200 transition"
                    title="حذف القاعدة"
                  >
                    <Trash2 class="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>

              <div v-if="rule.keywords && rule.keywords.length > 0" class="mt-3 flex items-center gap-1.5 flex-wrap">
                <span class="text-[11px] text-slate-500">الكلمات:</span>
                <span
                  v-for="(kw, idx) in rule.keywords"
                  :key="idx"
                  class="text-[11px] font-mono bg-slate-950 border border-slate-800 text-slate-300 px-2 py-0.5 rounded-md"
                >
                  {{ kw }}
                </span>
              </div>

              <div class="mt-3 grid grid-cols-1 gap-2 text-xs">
                <div class="p-3 bg-slate-950/70 border border-slate-800/80 rounded-xl text-slate-300 whitespace-pre-line leading-relaxed">
                  <span class="text-[10px] block text-slate-500 font-bold mb-1">
                    {{ rule.trigger_type === 'comment' ? 'نص الرد العام على التعليق:' : 'نص الرد التلقائي:' }}
                  </span>
                  {{ rule.reply_text }}
                </div>
                <div v-if="rule.private_dm_text" class="p-3 bg-slate-950/70 border border-cyan-900/40 rounded-xl text-cyan-200 whitespace-pre-line leading-relaxed">
                  <span class="text-[10px] block text-cyan-500 font-bold mb-1">نص الرسالة الخاصة (DM):</span>
                  {{ rule.private_dm_text }}
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Add / Edit Auto-Reply Rule Modal -->
      <div
        v-if="isRuleModalOpen"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm overflow-y-auto"
        @click.self="isRuleModalOpen = false"
      >
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-xl p-6 shadow-2xl space-y-5 my-8">
          <div class="flex items-center justify-between border-b border-slate-800 pb-3">
            <h3 class="text-base font-bold text-white flex items-center gap-2">
              <Zap class="w-4 h-4 text-amber-400" />
              <span>{{ editingRuleId ? 'تعديل قاعدة الرد الآلي' : 'إضافة قاعدة رد آلي جديدة' }}</span>
            </h3>
            <button type="button" @click="isRuleModalOpen = false" class="cursor-pointer text-slate-400 hover:text-white p-1 rounded-lg transition">
              <X class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveRule" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-300 mb-1.5">اسم القاعدة *</label>
              <input
                v-model="ruleForm.name"
                type="text"
                required
                placeholder="مثال: استفسار الأسعار / تفاصيل الشحن"
                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-200 focus:outline-none focus:border-amber-500"
              />
              <InputError class="mt-1" :message="ruleErrors.name" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">القناة المستهدفة</label>
                <select v-model="ruleForm.platform" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-200">
                  <option value="all">جميع المنصات (All)</option>
                  <option value="whatsapp">واتساب (WhatsApp)</option>
                  <option value="telegram">تيليجرام (Telegram)</option>
                  <option value="facebook">فيسبوك (Facebook)</option>
                  <option value="instagram">إنستجرام (Instagram)</option>
                  <option value="tiktok">تيك توك (TikTok)</option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">نوع المشغل</label>
                <select v-model="ruleForm.trigger_type" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-200">
                  <option value="keyword">كلمات دلالية (Keyword)</option>
                  <option value="welcome">رسالة ترحيب (First Contact)</option>
                  <option value="fallback">رد بديل خارج التغطية (Fallback)</option>
                  <option value="comment">رد على تعليق منشور (Comment)</option>
                </select>
              </div>
            </div>

            <div v-if="ruleForm.trigger_type === 'keyword' || ruleForm.trigger_type === 'comment'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">نوع التطابق</label>
                <select v-model="ruleForm.match_type" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-200">
                  <option value="contains">يتضمن الكلمة (Contains)</option>
                  <option value="exact">تطابق تام للرسالة (Exact)</option>
                  <option value="starts_with">تبدأ بالكلمة (Starts With)</option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">الأولوية (1 إلى 100)</label>
                <input
                  v-model.number="ruleForm.priority"
                  type="number"
                  min="1"
                  max="100"
                  class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-200"
                />
                <InputError class="mt-1" :message="ruleErrors.priority" />
              </div>
            </div>

            <div v-if="ruleForm.trigger_type === 'keyword' || ruleForm.trigger_type === 'comment'">
              <label class="block text-xs font-bold text-slate-300 mb-1.5">الكلمات الدلالية (مفصولة بفواصل)</label>
              <input
                v-model="ruleForm.keywords"
                type="text"
                placeholder="مثال: سعر, اسعار, كام, بكام"
                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-200"
              />
              <InputError class="mt-1" :message="ruleErrors.keywords" />
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-300 mb-1.5">
                {{ ruleForm.trigger_type === 'comment' ? 'نص الرد العام على التعليق *' : 'نص الرد التلقائي *' }}
              </label>
              <textarea
                v-model="ruleForm.reply_text"
                rows="4"
                required
                class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-slate-200"
              ></textarea>
              <InputError class="mt-1" :message="ruleErrors.reply_text" />
            </div>

            <div v-if="ruleForm.trigger_type === 'comment'">
              <label class="block text-xs font-bold text-slate-300 mb-1.5">نص الرسالة الخاصة (Private DM)</label>
              <textarea
                v-model="ruleForm.private_dm_text"
                rows="3"
                placeholder="مرحباً {name}! تفضل تفاصيل المنتج على الخاص..."
                class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-slate-200"
              ></textarea>
              <InputError class="mt-1" :message="ruleErrors.private_dm_text" />
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-800">
              <button
                type="button"
                @click="isRuleModalOpen = false"
                class="cursor-pointer px-4 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold rounded-xl transition"
              >
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="savingRule"
                class="cursor-pointer inline-flex items-center gap-2 px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-bold rounded-xl transition disabled:opacity-50"
              >
                <Loader2 v-if="savingRule" class="w-4 h-4 animate-spin" />
                <span>{{ savingRule ? 'جاري الحفظ...' : editingRuleId ? 'تحديث القاعدة' : 'إنشاء القاعدة' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <ChannelGuideModal
        :show="showGuideModal"
        :initial-channel="activeGuideChannel"
        :business="business"
        @close="showGuideModal = false"
      />

      <MetaAssetSelectorModal
        :show="showMetaAssetModal"
        :accounts="metaAccounts"
        :business-id="business.id"
        @saved="loadChannels"
        @close="showMetaAssetModal = false"
      />
    </AppShellLayout>
  </ion-page>
</template>
