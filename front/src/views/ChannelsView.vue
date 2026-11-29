<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import QRCode from 'qrcode';
import ChannelGuideModal from '@/components/ChannelGuideModal.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import MetaAssetSelectorModal from '@/components/MetaAssetSelectorModal.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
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

onIonViewWillEnter(() => {
  document.title = business.value?.name
    ? `إعدادات القنوات - ${business.value.name}`
    : 'إعدادات القنوات والأتمتة - Vertex';
});

onMounted(() => {
  document.title = 'إعدادات القنوات والأتمتة - Vertex';
  loadChannels();
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="handleBusinessSwitch">
      <!-- Top Header & Navigation Tabs -->
      <div class="border-b border-[var(--border-subtle)] bg-[var(--bg-surface-glass)] backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
          <nav class="flex flex-wrap items-center gap-2 text-xs font-semibold text-[var(--text-secondary)] mb-3" aria-label="مسار التنقل">
            <router-link :to="{ name: 'businesses.index' }" class="hover:text-[var(--accent-primary)] transition">المتاجر</router-link>
            <span class="text-[var(--text-muted)]" aria-hidden="true">/</span>
            <span class="text-[var(--text-primary)]">{{ business.name }}</span>
            <span class="text-[var(--text-muted)]" aria-hidden="true">/</span>
            <span class="text-[var(--accent-primary)]">إعدادات القنوات</span>
          </nav>

          <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-1.5">
              <BaseBadge tone="primary">متجر: {{ business.name }}</BaseBadge>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">
                {{
                  activeTab === 'channels'
                    ? 'ربط القنوات والمنصات'
                    : activeTab === 'ai'
                      ? 'إعدادات المساعد الذكي والبرومبت'
                      : 'قواعد الرد الآلي المخصصة'
                }}
              </h1>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed max-w-2xl">
                {{
                  activeTab === 'channels'
                    ? `قم بربط وتفعيل حسابات واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك لمتجر ${business.name}.`
                    : activeTab === 'ai'
                      ? `تخصيص البرومبت، النبرة، وقواعد الرد الآلي بالذكاء الاصطناعي عبر Groq لمتجر ${business.name}.`
                      : `إدارة قواعد الرد بالكلمات الدلالية، الردود التلقائية، ورسائل التعليقات لمتجر ${business.name}.`
                }}
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
              <BaseButton size="md" @click="openGuideModal('facebook')">
                <HelpCircle class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>دليل وخطوات ربط القنوات</span>
              </BaseButton>

              <router-link
                v-if="authStore.isOwner"
                :to="{ name: 'businesses.index' }"
                class="min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition whitespace-nowrap"
              >
                <span>العودة للمتاجر</span>
                <ArrowRight class="w-4 h-4 shrink-0" aria-hidden="true" />
              </router-link>
            </div>
          </div>

          <!-- Section Tabs (Scrollable 44px+ strip on mobile) -->
          <div class="mt-6 flex items-center gap-2 sm:gap-3 pt-1 overflow-x-auto" role="tablist" aria-label="تبويبات إعدادات القنوات">
            <button
              type="button"
              @click="activeTab = 'channels'"
              :aria-pressed="activeTab === 'channels'"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 rounded-t-xl"
              :class="activeTab === 'channels'
                ? 'border-indigo-600 dark:border-indigo-400 text-indigo-700 dark:text-indigo-300 bg-indigo-50/90 dark:bg-indigo-500/15'
                : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <Layers class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>قنوات التواصل</span>
            </button>

            <button
              type="button"
              @click="activeTab = 'ai'"
              :aria-pressed="activeTab === 'ai'"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 rounded-t-xl"
              :class="activeTab === 'ai'
                ? 'border-violet-600 dark:border-violet-400 text-violet-700 dark:text-violet-300 bg-violet-50/90 dark:bg-violet-500/15'
                : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <Sparkles class="w-4 h-4 text-violet-600 dark:text-violet-300 shrink-0" aria-hidden="true" />
              <span>المساعد الذكي (Groq AI)</span>
              <span
                class="px-2 py-0.5 text-xs rounded-full font-semibold border"
                :class="aiForm.ai_enabled
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                  : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'"
              >
                {{ aiForm.ai_enabled ? 'مفعل' : 'معطل' }}
              </span>
            </button>

            <button
              type="button"
              @click="activeTab = 'auto_reply'"
              :aria-pressed="activeTab === 'auto_reply'"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 rounded-t-xl"
              :class="activeTab === 'auto_reply'
                ? 'border-emerald-600 dark:border-emerald-400 text-emerald-700 dark:text-emerald-300 bg-emerald-50/90 dark:bg-emerald-500/15'
                : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <Zap class="w-4 h-4 text-emerald-600 dark:text-emerald-300 shrink-0" aria-hidden="true" />
              <span>الردود الآلية (Auto-Reply)</span>
              <span class="px-2 py-0.5 text-xs rounded-full font-semibold bg-[var(--bg-elevated)] text-[var(--text-secondary)] border border-[var(--border-subtle)]" dir="ltr">
                {{ autoReplyRules.length }}
              </span>
            </button>
          </div>
        </div>
      </div>

      <div v-if="loading" class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <SkeletonLoader :rows="4" />
      </div>

      <div v-else class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <!-- ================= TAB 1: CHANNELS ================= -->
        <template v-if="activeTab === 'channels'">
          <BaseCard class="mb-6 bg-gradient-to-br from-indigo-50/90 via-[var(--bg-surface)] to-sky-50/70 dark:from-indigo-950/45 dark:via-[var(--bg-surface)] dark:to-sky-950/35 border-indigo-200 dark:border-indigo-500/30 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5">
              <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
                <HelpCircle class="w-6 h-6" aria-hidden="true" />
              </div>
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">دليل وخطوات ربط القنوات والمنصات</h2>
                  <BaseBadge tone="primary">دليل تفصيلي</BaseBadge>
                </div>
                <p class="text-sm text-[var(--text-secondary)] mt-1 leading-relaxed">
                  تعرف على خطوات ربط واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك عبر OAuth 2.0 وتفعيل الرد التلقائي.
                </p>
              </div>
            </div>
            <BaseButton class="w-full sm:w-auto shrink-0" @click="openGuideModal('facebook')">
              <HelpCircle class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>فتح دليل الربط</span>
            </BaseButton>
          </BaseCard>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- 1. WhatsApp Card -->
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
                      @click="openGuideModal('whatsapp')"
                      class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
                    >
                      <HelpCircle class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                      <span>طريقة الربط</span>
                    </button>
                    <BaseBadge :tone="whatsapp?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="whatsapp?.status === 'connected'">
                      {{ whatsapp?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
                    </BaseBadge>
                  </div>
                </div>

                <div v-if="whatsapp?.status !== 'connected'" class="mt-5 flex items-center bg-[var(--bg-elevated)] p-1 rounded-xl border border-[var(--border-subtle)] text-sm">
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
                  <div v-if="whatsapp?.status === 'connected'" class="space-y-3 py-2">
                    <div class="inline-flex p-3.5 rounded-full bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30">
                      <CheckCircle2 class="w-8 h-8" aria-hidden="true" />
                    </div>
                    <h4 class="font-semibold text-[var(--text-primary)] text-base">واتساب متصل ويعمل لايف</h4>
                    <p class="text-sm text-[var(--text-secondary)] font-mono" dir="ltr">{{ whatsapp.phone_number || 'الرقم متصل' }}</p>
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
                  v-if="whatsapp?.status !== 'connected' && connectMode === 'qr'"
                  block
                  :loading="isGeneratingQr"
                  @click="generateWhatsAppQr"
                >
                  <RefreshCw v-if="!isGeneratingQr && qrCodeData" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <QrCode v-else-if="!isGeneratingQr" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>{{ isGeneratingQr ? 'جاري الاتصال وتوليد الرمز...' : qrCodeData ? 'تحديث رمز الـ QR يدوياً' : 'توليد كود الـ QR للربط' }}</span>
                </BaseButton>

                <BaseButton
                  v-else-if="whatsapp?.status !== 'connected' && connectMode === 'phone'"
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
                  @click="disconnectChannel('whatsapp', 'قناة واتساب')"
                >
                  فصل الاتصال
                </BaseButton>
              </div>
            </BaseCard>

            <!-- 2. Telegram Card -->
            <BaseCard class="flex flex-col justify-between">
              <div>
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div class="flex items-center gap-3.5 min-w-0">
                    <div class="w-12 h-12 rounded-2xl bg-sky-50 text-sky-600 border border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/25 flex items-center justify-center shrink-0">
                      <Send class="w-6 h-6" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                      <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">تيليجرام (Telegram)</h3>
                      <p class="text-xs text-[var(--text-secondary)] mt-0.5">ربط فوري وتلقائي عبر Webhook</p>
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                      type="button"
                      @click="openGuideModal('telegram')"
                      class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
                    >
                      <HelpCircle class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true" />
                      <span>طريقة الربط</span>
                    </button>
                    <BaseBadge :tone="telegram?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="telegram?.status === 'connected'">
                      {{ telegram?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
                    </BaseBadge>
                  </div>
                </div>

                <div class="mt-6">
                  <div v-if="telegram?.status === 'connected'" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <span class="text-xs text-[var(--text-secondary)] block">البوت المتصل:</span>
                      <span class="font-bold text-base text-sky-600 dark:text-sky-300 font-mono" dir="ltr">@{{ telegram.bot_username }}</span>
                    </div>
                    <BaseButton variant="danger" size="sm" @click="disconnectChannel('telegram', 'بوت تيليجرام')">
                      فصل البوت
                    </BaseButton>
                  </div>

                  <form v-else @submit.prevent="connectTelegram" class="space-y-4">
                    <div>
                      <InputLabel for="bot_token" value="رمز البوت (Telegram Bot Token)" />
                      <TextInput
                        id="bot_token"
                        v-model="telegramBotToken"
                        type="text"
                        dir="ltr"
                        autocomplete="off"
                        class="mt-1.5 font-mono"
                        :invalid="Boolean(telegramErrors.bot_token)"
                        placeholder="7123456789:AAH7Xxxxx..."
                        required
                      />
                      <InputError class="mt-1.5" :message="telegramErrors.bot_token" />
                      <p class="text-xs text-[var(--text-secondary)] mt-1.5">احصل على التوكن من خلال محادثة <span dir="ltr" class="font-mono text-[var(--text-primary)]">@BotFather</span> داخل تيليجرام.</p>
                    </div>
                    <BaseButton type="submit" block :loading="telegramProcessing">
                      اختبار التوكن وتفعيل البوت
                    </BaseButton>
                  </form>
                </div>
              </div>
            </BaseCard>

            <!-- 3. Facebook Card (1-Click OAuth ONLY) -->
            <BaseCard class="flex flex-col justify-between">
              <div>
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div class="flex items-center gap-3.5 min-w-0">
                    <div class="w-12 h-12 rounded-2xl bg-[#1877F2]/10 text-[#1877F2] border border-[#1877F2]/25 dark:bg-[#1877F2]/15 dark:text-blue-400 dark:border-[#1877F2]/30 flex items-center justify-center shrink-0">
                      <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                      </svg>
                    </div>
                    <div class="min-w-0">
                      <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">صفحة فيسبوك (Facebook)</h3>
                      <p class="text-xs text-[var(--text-secondary)] mt-0.5">استقبال الرسائل والـ Comment-to-DM</p>
                    </div>
                  </div>
                  <BaseBadge :tone="facebook?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="facebook?.status === 'connected'">
                    {{ facebook?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
                  </BaseBadge>
                </div>

                <div class="mt-6">
                  <div v-if="facebook?.status === 'connected'" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
                    <div class="flex items-center justify-between gap-3">
                      <div class="flex items-center gap-3 min-w-0">
                        <img
                          v-if="facebook.avatar_url"
                          :src="facebook.avatar_url"
                          :alt="facebook.page_name"
                          class="w-12 h-12 rounded-full object-cover border border-indigo-300 dark:border-indigo-500/40 bg-[var(--bg-surface)] shrink-0"
                        />
                        <div
                          v-else
                          class="w-12 h-12 rounded-full bg-[#1877F2]/10 text-[#1877F2] dark:text-blue-400 flex items-center justify-center font-bold text-base border border-[#1877F2]/25 shrink-0"
                        >
                          {{ facebook.page_name?.charAt(0) || 'F' }}
                        </div>
                        <div class="min-w-0">
                          <span class="text-xs text-[var(--text-secondary)] block">الصفحة المربوطة:</span>
                          <span class="font-bold text-sm text-[var(--accent-primary)] block truncate">{{ facebook.page_name }}</span>
                          <span class="text-xs text-[var(--text-muted)] block font-mono" dir="ltr">ID: {{ facebook.page_id }}</span>
                        </div>
                      </div>
                      <BaseBadge tone="primary" class="shrink-0">
                        <ShieldCheck class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>نشط</span>
                      </BaseBadge>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-[var(--border-subtle)] text-sm">
                      <button
                        type="button"
                        :disabled="connectingMeta"
                        @click="connectMetaOAuth"
                        class="cursor-pointer min-h-[44px] px-3 rounded-xl font-semibold text-indigo-600 hover:text-indigo-700 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:text-indigo-200 dark:hover:bg-indigo-500/10 flex items-center gap-1.5 transition"
                      >
                        <RefreshCw class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>إعادة الربط / تغيير الصفحة</span>
                      </button>
                      <button
                        type="button"
                        @click="disconnectChannel('facebook', 'صفحة فيسبوك')"
                        class="cursor-pointer min-h-[44px] px-3 rounded-xl font-semibold text-rose-600 hover:text-rose-700 hover:bg-rose-50 dark:text-rose-300 dark:hover:text-rose-200 dark:hover:bg-rose-500/10 transition"
                      >
                        فصل القناة
                      </button>
                    </div>
                  </div>

                  <div v-else class="p-6 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-center space-y-4">
                    <div class="w-12 h-12 mx-auto rounded-full bg-[#1877F2]/10 text-[#1877F2] dark:text-blue-400 flex items-center justify-center">
                      <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                      </svg>
                    </div>
                    <div>
                      <h4 class="text-sm font-semibold text-[var(--text-primary)]">ربط فيسبوك عبر Meta OAuth 2.0</h4>
                      <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-sm mx-auto leading-relaxed">
                        اربط صفحة فيسبوك الرسمية وحساب إنستجرام للأعمال المرتبط بها بأمان بضغطة زر واحدة.
                      </p>
                    </div>
                    <BaseButton block :loading="connectingMeta" @click="connectMetaOAuth">
                      ربط فيسبوك وإنستجرام عبر Meta
                    </BaseButton>
                  </div>

                  <!-- Facebook Comment-to-DM -->
                  <div v-if="facebook?.status === 'connected'" class="mt-4 p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
                    <div class="flex items-center justify-between gap-3 pb-3 border-b border-[var(--border-subtle)]">
                      <div class="flex items-center gap-2 min-w-0">
                        <MessageCircle class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
                        <h4 class="text-sm font-semibold text-[var(--text-primary)]">الرد التلقائي على التعليقات (Comment-to-DM)</h4>
                      </div>
                      <label class="relative inline-flex items-center justify-center min-w-[48px] min-h-[44px] cursor-pointer shrink-0">
                        <input v-model="fbCommentForm.comment_reply_enabled" type="checkbox" class="sr-only peer" aria-label="تفعيل الرد التلقائي على تعليقات فيسبوك" />
                        <div class="relative w-11 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                      </label>
                    </div>

                    <form @submit.prevent="saveCommentSettings('facebook')" class="space-y-3.5">
                      <div class="grid grid-cols-2 gap-2 p-1 bg-[var(--bg-surface)] rounded-xl border border-[var(--border-subtle)] text-sm">
                        <label
                          class="min-h-[44px] flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg cursor-pointer transition font-semibold"
                          :class="fbCommentForm.comment_reply_mode === 'fixed' ? 'bg-[var(--accent-primary)] text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                        >
                          <input v-model="fbCommentForm.comment_reply_mode" type="radio" value="fixed" class="sr-only" />
                          <span>نص ثابت</span>
                        </label>
                        <label
                          class="min-h-[44px] flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg cursor-pointer transition font-semibold"
                          :class="fbCommentForm.comment_reply_mode === 'ai' ? 'bg-purple-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                        >
                          <input v-model="fbCommentForm.comment_reply_mode" type="radio" value="ai" class="sr-only" />
                          <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
                          <span>ذكاء اصطناعي</span>
                        </label>
                      </div>

                      <div v-if="fbCommentForm.comment_reply_mode === 'fixed'">
                        <InputLabel for="fb-reply-text" value="الرد العام على التعليق" />
                        <textarea
                          id="fb-reply-text"
                          v-model="fbCommentForm.comment_reply_text"
                          rows="2"
                          class="mt-1.5 block w-full rounded-xl text-sm px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-subtle)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-indigo-500/25"
                        ></textarea>
                        <InputError class="mt-1" :message="fbCommentErrors.comment_reply_text" />
                      </div>

                      <div>
                        <InputLabel for="fb-dm-text" value="الرسالة الخاصة في الخاص (DM)" />
                        <textarea
                          id="fb-dm-text"
                          v-model="fbCommentForm.dm_message_text"
                          rows="2"
                          class="mt-1.5 block w-full rounded-xl text-sm px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-subtle)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-indigo-500/25"
                        ></textarea>
                        <InputError class="mt-1" :message="fbCommentErrors.dm_message_text" />
                      </div>

                      <div>
                        <InputLabel for="fb-keywords" value="فلتر الكلمات المفتاحية (اختياري)" />
                        <TextInput
                          id="fb-keywords"
                          v-model="fbCommentForm.comment_keywords"
                          type="text"
                          placeholder="سعر, بكام, تفاصيل"
                          class="mt-1.5"
                        />
                        <InputError class="mt-1" :message="fbCommentErrors.comment_keywords" />
                      </div>

                      <BaseButton type="submit" block :loading="savingFbComment">
                        <Save v-if="!savingFbComment" class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>حفظ إعدادات تعليقات فيسبوك</span>
                      </BaseButton>
                    </form>
                  </div>
                </div>
              </div>
            </BaseCard>

            <!-- 4. Instagram Card (1-Click OAuth ONLY) -->
            <BaseCard class="flex flex-col justify-between">
              <div>
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div class="flex items-center gap-3.5 min-w-0">
                    <div class="w-12 h-12 rounded-2xl bg-pink-50 text-pink-600 border border-pink-200 dark:bg-pink-500/15 dark:text-pink-300 dark:border-pink-500/25 flex items-center justify-center shrink-0">
                      <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                      </svg>
                    </div>
                    <div class="min-w-0">
                      <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">إنستجرام دايركت (Instagram)</h3>
                      <p class="text-xs text-[var(--text-secondary)] mt-0.5">رسائل Direct + التعليقات عبر Meta OAuth</p>
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                      type="button"
                      @click="openGuideModal('instagram')"
                      class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
                    >
                      <HelpCircle class="w-4 h-4 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true" />
                      <span>طريقة الربط</span>
                    </button>
                    <BaseBadge :tone="instagram?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="instagram?.status === 'connected'">
                      {{ instagram?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
                    </BaseBadge>
                  </div>
                </div>

                <div class="mt-6">
                  <div v-if="instagram?.status === 'connected'" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                      <img
                        v-if="instagram.avatar_url"
                        :src="instagram.avatar_url"
                        :alt="instagram.username"
                        class="w-12 h-12 rounded-full object-cover border border-pink-300 dark:border-pink-500/40 bg-[var(--bg-surface)] shrink-0"
                      />
                      <div
                        v-else
                        class="w-12 h-12 rounded-full bg-gradient-to-tr from-yellow-500 via-pink-500 to-purple-600 text-white flex items-center justify-center font-bold text-sm shrink-0"
                      >
                        IG
                      </div>
                      <div class="min-w-0">
                        <span class="text-xs text-[var(--text-secondary)] block">حساب إنستجرام المربوط:</span>
                        <span class="font-bold text-sm text-pink-600 dark:text-pink-300 font-mono block truncate" dir="ltr">@{{ instagram.username || instagram.instagram_account_id }}</span>
                      </div>
                    </div>
                    <BaseButton variant="danger" size="sm" @click="disconnectChannel('instagram', 'حساب إنستجرام')">
                      فصل القناة
                    </BaseButton>
                  </div>

                  <div v-else class="p-6 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-center space-y-4">
                    <div class="w-12 h-12 mx-auto rounded-full bg-pink-50 text-pink-600 dark:bg-pink-500/15 dark:text-pink-300 flex items-center justify-center">
                      <Sparkles class="w-6 h-6" aria-hidden="true" />
                    </div>
                    <div>
                      <h4 class="text-sm font-semibold text-[var(--text-primary)]">ربط إنستجرام للأعمال عبر Meta OAuth 2.0</h4>
                      <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-sm mx-auto leading-relaxed">
                        اربط حساب إنستجرام للأعمال المرتبط بصفحتك على فيسبوك تلقائياً بضغطة زر واحدة.
                      </p>
                    </div>
                    <BaseButton block :loading="connectingMeta" @click="connectMetaOAuth">
                      ربط فيسبوك وإنستجرام عبر Meta
                    </BaseButton>
                  </div>

                  <!-- Instagram Comment-to-DM -->
                  <div v-if="instagram?.status === 'connected'" class="mt-4 p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
                    <div class="flex items-center justify-between gap-3 pb-3 border-b border-[var(--border-subtle)]">
                      <div class="flex items-center gap-2 min-w-0">
                        <MessageCircle class="w-4 h-4 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true" />
                        <h4 class="text-sm font-semibold text-[var(--text-primary)]">الرد التلقائي على تعليقات إنستجرام</h4>
                      </div>
                      <label class="relative inline-flex items-center justify-center min-w-[48px] min-h-[44px] cursor-pointer shrink-0">
                        <input v-model="igCommentForm.comment_reply_enabled" type="checkbox" class="sr-only peer" aria-label="تفعيل الرد على تعليقات إنستجرام" />
                        <div class="relative w-11 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-pink-600"></div>
                      </label>
                    </div>

                    <form @submit.prevent="saveCommentSettings('instagram')" class="space-y-3.5">
                      <div class="grid grid-cols-2 gap-2 p-1 bg-[var(--bg-surface)] rounded-xl border border-[var(--border-subtle)] text-sm">
                        <label
                          class="min-h-[44px] flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg cursor-pointer transition font-semibold"
                          :class="igCommentForm.comment_reply_mode === 'fixed' ? 'bg-pink-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                        >
                          <input v-model="igCommentForm.comment_reply_mode" type="radio" value="fixed" class="sr-only" />
                          <span>نص ثابت</span>
                        </label>
                        <label
                          class="min-h-[44px] flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg cursor-pointer transition font-semibold"
                          :class="igCommentForm.comment_reply_mode === 'ai' ? 'bg-purple-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                        >
                          <input v-model="igCommentForm.comment_reply_mode" type="radio" value="ai" class="sr-only" />
                          <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
                          <span>ذكاء اصطناعي</span>
                        </label>
                      </div>

                      <div v-if="igCommentForm.comment_reply_mode === 'fixed'">
                        <InputLabel for="ig-reply-text" value="الرد العام على التعليق" />
                        <textarea
                          id="ig-reply-text"
                          v-model="igCommentForm.comment_reply_text"
                          rows="2"
                          class="mt-1.5 block w-full rounded-xl text-sm px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-subtle)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-pink-500 focus:ring-2 focus:ring-pink-500/20"
                        ></textarea>
                        <InputError class="mt-1" :message="igCommentErrors.comment_reply_text" />
                      </div>

                      <div>
                        <InputLabel for="ig-dm-text" value="الرسالة الخاصة في الدايركت (DM)" />
                        <textarea
                          id="ig-dm-text"
                          v-model="igCommentForm.dm_message_text"
                          rows="2"
                          class="mt-1.5 block w-full rounded-xl text-sm px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-subtle)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-pink-500 focus:ring-2 focus:ring-pink-500/20"
                        ></textarea>
                        <InputError class="mt-1" :message="igCommentErrors.dm_message_text" />
                      </div>

                      <div>
                        <InputLabel for="ig-keywords" value="فلتر الكلمات المفتاحية (اختياري)" />
                        <TextInput
                          id="ig-keywords"
                          v-model="igCommentForm.comment_keywords"
                          type="text"
                          placeholder="سعر, بكام, تفاصيل"
                          class="mt-1.5"
                        />
                        <InputError class="mt-1" :message="igCommentErrors.comment_keywords" />
                      </div>

                      <BaseButton type="submit" block :loading="savingIgComment">
                        <Save v-if="!savingIgComment" class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>حفظ إعدادات تعليقات إنستجرام</span>
                      </BaseButton>
                    </form>
                  </div>
                </div>
              </div>
            </BaseCard>

            <!-- 5. TikTok Business Card -->
            <BaseCard class="lg:col-span-2">
              <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-center gap-3.5 min-w-0">
                  <div class="w-12 h-12 rounded-2xl bg-cyan-50 text-cyan-700 border border-cyan-200 dark:bg-cyan-500/15 dark:text-cyan-300 dark:border-cyan-500/25 flex items-center justify-center shrink-0">
                    <Video class="w-6 h-6" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">تيك توك للأعمال (TikTok Business)</h3>
                    <p class="text-sm text-[var(--text-secondary)] mt-0.5 leading-relaxed">ربط مباشر للرسائل الخاصة والرد التلقائي على التعليقات عبر TikTok OAuth v2</p>
                  </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                  <button
                    type="button"
                    @click="openGuideModal('tiktok')"
                    class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
                  >
                    <HelpCircle class="w-4 h-4 text-cyan-600 dark:text-cyan-400 shrink-0" aria-hidden="true" />
                    <span>طريقة الربط</span>
                  </button>
                  <BaseBadge :tone="tiktok?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="tiktok?.status === 'connected'">
                    {{ tiktok?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
                  </BaseBadge>
                </div>
              </div>

              <div v-if="tiktok?.status === 'connected'" class="mt-6 space-y-6">
                <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-4">
                  <div class="flex items-center gap-3">
                    <img v-if="tiktok.avatar_url" :src="tiktok.avatar_url" alt="" class="w-11 h-11 rounded-full border border-[var(--border-subtle)] object-cover shrink-0" />
                    <div v-else class="w-11 h-11 rounded-full bg-cyan-50 text-cyan-700 dark:bg-cyan-500/25 dark:text-cyan-300 flex items-center justify-center font-bold shrink-0">TT</div>
                    <div>
                      <div class="font-semibold text-sm text-[var(--text-primary)]">{{ tiktok.display_name || tiktok.username || 'حساب تيك توك' }}</div>
                      <div class="text-xs font-mono text-cyan-700 dark:text-cyan-300" dir="ltr">@{{ tiktok.username || tiktok.open_id }}</div>
                    </div>
                  </div>

                  <BaseButton variant="danger" size="sm" @click="disconnectChannel('tiktok', 'حساب تيك توك للأعمال')">
                    فصل حساب تيك توك
                  </BaseButton>
                </div>

                <div class="pt-4 border-t border-[var(--border-subtle)]">
                  <h4 class="text-sm font-semibold text-[var(--text-primary)] mb-3">إعدادات الرد التلقائي على تعليقات تيك توك:</h4>
                  <form @submit.prevent="saveCommentSettings('tiktok')" class="space-y-4">
                    <label class="flex items-center gap-3 min-h-[44px] cursor-pointer">
                      <input
                        id="tiktok_comment_reply_enabled"
                        v-model="tiktokCommentForm.comment_reply_enabled"
                        type="checkbox"
                        class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-cyan-600 focus:ring-cyan-500 w-5 h-5 shrink-0 cursor-pointer"
                      />
                      <span class="text-sm font-semibold text-[var(--text-primary)]">
                        تفعيل الرد التلقائي العام والخاص على تعليقات فيديوهات تيك توك
                      </span>
                    </label>

                    <div class="grid grid-cols-2 gap-2 p-1 bg-[var(--bg-elevated)] rounded-xl border border-[var(--border-subtle)] text-sm max-w-md">
                      <label
                        class="min-h-[44px] flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg cursor-pointer transition font-semibold"
                        :class="tiktokCommentForm.comment_reply_mode === 'fixed' ? 'bg-cyan-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                      >
                        <input v-model="tiktokCommentForm.comment_reply_mode" type="radio" value="fixed" class="sr-only" />
                        <span>نص ثابت</span>
                      </label>
                      <label
                        class="min-h-[44px] flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg cursor-pointer transition font-semibold"
                        :class="tiktokCommentForm.comment_reply_mode === 'ai' ? 'bg-purple-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
                      >
                        <input v-model="tiktokCommentForm.comment_reply_mode" type="radio" value="ai" class="sr-only" />
                        <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>ذكاء اصطناعي</span>
                      </label>
                    </div>

                    <div v-if="tiktokCommentForm.comment_reply_mode === 'fixed'">
                      <InputLabel for="tt-reply-text" value="الرد العام على التعليق" />
                      <textarea
                        id="tt-reply-text"
                        v-model="tiktokCommentForm.comment_reply_text"
                        rows="2"
                        class="mt-1.5 block w-full rounded-xl text-sm px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-subtle)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/20"
                      ></textarea>
                      <InputError class="mt-1" :message="tiktokCommentErrors.comment_reply_text" />
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <InputLabel for="tt-dm-text" value="الرسالة الخاصة (DM)" />
                        <textarea
                          id="tt-dm-text"
                          v-model="tiktokCommentForm.dm_message_text"
                          rows="2"
                          class="mt-1.5 block w-full rounded-xl text-sm px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-subtle)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/20"
                        ></textarea>
                        <InputError class="mt-1" :message="tiktokCommentErrors.dm_message_text" />
                      </div>

                      <div>
                        <InputLabel for="tt-keywords" value="فلتر الكلمات المفتاحية (اختياري)" />
                        <TextInput
                          id="tt-keywords"
                          v-model="tiktokCommentForm.comment_keywords"
                          type="text"
                          placeholder="سعر, تفاصيل"
                          class="mt-1.5"
                        />
                        <InputError class="mt-1" :message="tiktokCommentErrors.comment_keywords" />
                      </div>
                    </div>

                    <BaseButton type="submit" :loading="savingTikTokComment">
                      <Save v-if="!savingTikTokComment" class="w-4 h-4 shrink-0" aria-hidden="true" />
                      <span>حفظ إعدادات تعليقات تيك توك</span>
                    </BaseButton>
                  </form>
                </div>
              </div>

              <div v-else class="mt-6 p-6 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-center space-y-4">
                <div class="w-12 h-12 mx-auto rounded-full bg-cyan-50 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300 flex items-center justify-center">
                  <Video class="w-6 h-6" aria-hidden="true" />
                </div>
                <div>
                  <h4 class="text-base font-semibold text-[var(--text-primary)]">ربط حساب تيك توك للأعمال بضغطة زر</h4>
                  <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-md mx-auto leading-relaxed">
                    استقبل الرسائل الخاصة ورد تلقائياً على تعليقات فيديوهاتك عبر TikTok OAuth v2 مع PKCE.
                  </p>
                </div>
                <BaseButton :loading="connectingTikTok" @click="connectTikTokOAuth">
                  تسجيل الدخول والربط عبر TikTok OAuth
                </BaseButton>
              </div>
            </BaseCard>
          </div>
        </template>

        <!-- ================= TAB 2: CENTRALIZED GROQ AI ================= -->
        <div v-else-if="activeTab === 'ai'" class="space-y-6">
          <BaseCard class="bg-gradient-to-br from-violet-50/90 via-[var(--bg-surface)] to-[var(--bg-surface)] dark:from-violet-950/45 dark:via-[var(--bg-surface)] dark:to-[var(--bg-surface)] border-violet-200 dark:border-violet-500/30">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
              <div class="flex items-start gap-3.5">
                <div class="w-12 h-12 rounded-2xl bg-violet-100 text-violet-600 border border-violet-200 dark:bg-violet-500/20 dark:text-violet-300 dark:border-violet-500/30 flex items-center justify-center shrink-0">
                  <Bot class="w-6 h-6" aria-hidden="true" />
                </div>
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">المساعد الذكي (Groq Cloud AI)</h2>
                    <BaseBadge tone="success">مفتاح مستضاف مركزياً</BaseBadge>
                  </div>
                  <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-2xl leading-relaxed">
                    يرد الذكاء الاصطناعي تلقائياً على عملائك لمتجر <strong class="text-[var(--text-primary)]">{{ business.name }}</strong> دون الحاجة لإدخال أي API Key خاص.
                  </p>
                </div>
              </div>

              <div class="flex items-center justify-between md:justify-end gap-3 bg-[var(--bg-elevated)] px-4 py-2.5 rounded-2xl border border-[var(--border-subtle)] shrink-0">
                <span class="text-sm font-semibold" :class="aiForm.ai_enabled ? 'text-emerald-700 dark:text-emerald-300' : 'text-[var(--text-secondary)]'">
                  {{ aiForm.ai_enabled ? 'الذكاء الاصطناعي مفعّل' : 'الذكاء الاصطناعي معطّل' }}
                </span>
                <label class="relative inline-flex items-center justify-center min-w-[52px] min-h-[44px] cursor-pointer select-none">
                  <input v-model="aiForm.ai_enabled" type="checkbox" class="sr-only peer" aria-label="تفعيل المساعد الذكي" />
                  <div class="relative w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-violet-600"></div>
                </label>
              </div>
            </div>
          </BaseCard>

          <BaseCard class="space-y-4">
            <div class="flex items-center gap-2">
              <Tag class="w-4 h-4 text-violet-600 dark:text-violet-300 shrink-0" aria-hidden="true" />
              <h3 class="text-sm font-semibold text-[var(--text-primary)]">نماذج برومبت جاهزة بنقرة واحدة (Quick Presets)</h3>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <button
                type="button"
                @click="applyPreset('shoes')"
                class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
              >
                <div class="font-semibold text-sm text-[var(--text-primary)]">متجر أحذية</div>
                <p class="text-xs text-[var(--text-secondary)] mt-1">مقاسات EU، شحن 48h</p>
              </button>
              <button
                type="button"
                @click="applyPreset('clothes')"
                class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
              >
                <div class="font-semibold text-sm text-[var(--text-primary)]">متجر ملابس</div>
                <p class="text-xs text-[var(--text-secondary)] mt-1">مقاسات S-3XL، استبدال</p>
              </button>
              <button
                type="button"
                @click="applyPreset('electronics')"
                class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
              >
                <div class="font-semibold text-sm text-[var(--text-primary)]">إلكترونيات</div>
                <p class="text-xs text-[var(--text-secondary)] mt-1">ضمان عامين، شحن مؤمّن</p>
              </button>
              <button
                type="button"
                @click="applyPreset('general')"
                class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
              >
                <div class="font-semibold text-sm text-[var(--text-primary)]">متجر عام</div>
                <p class="text-xs text-[var(--text-secondary)] mt-1">ترحيب وإجابات سريعة</p>
              </button>
            </div>
          </BaseCard>

          <form @submit.prevent="saveAiSettings" class="space-y-6">
            <BaseCard class="space-y-6">
              <div class="border-b border-[var(--border-subtle)] pb-4 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-base font-semibold text-[var(--text-primary)] flex items-center gap-2">
                  <Sliders class="w-4 h-4 text-violet-600 dark:text-violet-300 shrink-0" aria-hidden="true" />
                  <span>نموذج Groq ونبرة الذكاء الاصطناعي لمتجر {{ business.name }}</span>
                </h3>
                <BaseBadge tone="warning">GROQ Direct API</BaseBadge>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <InputLabel for="ai-model" value="نموذج GROQ للذكاء الاصطناعي" class="mb-1.5" />
                  <BaseSelect id="ai-model" v-model="aiForm.ai_model" :invalid="Boolean(aiErrors.ai_model)">
                    <option value="llama-3.3-70b-versatile">Llama 3.3 70B Versatile (الأقوى والأعلى ذكاءً)</option>
                    <option value="llama-3.1-8b-instant">Llama 3.1 8B Instant (فائق السرعة وأقل استهلاكاً)</option>
                  </BaseSelect>
                  <InputError class="mt-1" :message="aiErrors.ai_model" />
                </div>

                <div>
                  <InputLabel for="ai-delay" value="مهلة قبل الرد الذكي (بالثواني: 0 إلى 60)" class="mb-1.5" />
                  <TextInput
                    id="ai-delay"
                    v-model.number="aiForm.reply_delay_seconds"
                    type="number"
                    min="0"
                    max="60"
                    :invalid="Boolean(aiErrors.reply_delay_seconds)"
                  />
                  <InputError class="mt-1" :message="aiErrors.reply_delay_seconds" />
                </div>
              </div>

              <div>
                <InputLabel for="ai-personality" value="شخصية ونبرة المساعد (Persona & Tone)" class="mb-1.5" />
                <textarea
                  id="ai-personality"
                  v-model="aiForm.ai_personality"
                  rows="3"
                  class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-violet-500/25 focus:border-violet-500 transition"
                ></textarea>
                <InputError class="mt-1" :message="aiErrors.ai_personality" />
              </div>

              <div>
                <div class="flex items-center justify-between mb-1.5">
                  <InputLabel for="ai-instructions" value="البرومبت وتعليمات المتجر (Store Prompt & Guidelines)" />
                  <span class="text-xs font-mono text-[var(--text-secondary)]">{{ (aiForm.ai_instructions || '').length }} حرف</span>
                </div>
                <textarea
                  id="ai-instructions"
                  v-model="aiForm.ai_instructions"
                  rows="6"
                  placeholder="الأسعار، مناطق الشحن، سياسة الاسترجاع..."
                  class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm font-mono text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-violet-500/25 focus:border-violet-500 transition"
                ></textarea>
                <InputError class="mt-1" :message="aiErrors.ai_instructions" />
              </div>
            </BaseCard>

            <BaseCard class="space-y-6">
              <div>
                <span class="block text-sm font-semibold text-[var(--text-primary)] mb-3">تفعيل الرد الآلي على القنوات التالية:</span>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                  <button
                    v-for="p in [
                      { id: 'whatsapp', label: 'واتساب', active: 'bg-emerald-50 border-emerald-300 text-emerald-800 dark:bg-emerald-500/15 dark:border-emerald-500/50 dark:text-emerald-200', iconColor: 'text-emerald-600 dark:text-emerald-400' },
                      { id: 'telegram', label: 'تيليجرام', active: 'bg-sky-50 border-sky-300 text-sky-800 dark:bg-sky-500/15 dark:border-sky-500/50 dark:text-sky-200', iconColor: 'text-sky-600 dark:text-sky-400' },
                      { id: 'facebook', label: 'فيسبوك', active: 'bg-indigo-50 border-indigo-300 text-indigo-800 dark:bg-indigo-500/15 dark:border-indigo-500/50 dark:text-indigo-200', iconColor: 'text-indigo-600 dark:text-indigo-400' },
                      { id: 'instagram', label: 'إنستجرام', active: 'bg-pink-50 border-pink-300 text-pink-800 dark:bg-pink-500/15 dark:border-pink-500/50 dark:text-pink-200', iconColor: 'text-pink-600 dark:text-pink-400' },
                      { id: 'tiktok', label: 'تيك توك', active: 'bg-cyan-50 border-cyan-300 text-cyan-800 dark:bg-cyan-500/15 dark:border-cyan-500/50 dark:text-cyan-200', iconColor: 'text-cyan-600 dark:text-cyan-400' },
                    ]"
                    :key="p.id"
                    type="button"
                    @click="toggleAiPlatform(p.id)"
                    :aria-pressed="aiForm.auto_reply_platforms.includes(p.id)"
                    class="min-h-[48px] p-3 rounded-xl border flex items-center justify-between text-sm font-semibold transition cursor-pointer"
                    :class="aiForm.auto_reply_platforms.includes(p.id)
                      ? p.active
                      : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:border-[var(--border-strong)]'"
                  >
                    <span>{{ p.label }}</span>
                    <CheckCircle2 v-if="aiForm.auto_reply_platforms.includes(p.id)" class="w-4 h-4 shrink-0" :class="p.iconColor" aria-hidden="true" />
                  </button>
                </div>
              </div>

              <div class="pt-4 border-t border-[var(--border-subtle)] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div>
                  <span class="text-sm font-semibold text-[var(--text-primary)] block">تقييد الردود بساعات العمل فقط</span>
                  <span class="text-xs text-[var(--text-secondary)] mt-0.5 block">إذا تم التعطيل، سيرد المساعد التلقائي على مدار 24 ساعة يومياً.</span>
                </div>
                <label class="relative inline-flex items-center justify-center min-w-[52px] min-h-[44px] cursor-pointer select-none shrink-0">
                  <input v-model="aiForm.working_hours_only" type="checkbox" class="sr-only peer" aria-label="تقييد الردود بساعات العمل" />
                  <div class="relative w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500"></div>
                </label>
              </div>

              <div v-if="aiForm.working_hours_only" class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                <div>
                  <InputLabel for="work-start" value="بداية العمل (0-23)" class="mb-1.5" />
                  <TextInput id="work-start" v-model.number="aiForm.work_start_hour" type="number" min="0" max="23" />
                </div>
                <div>
                  <InputLabel for="work-end" value="نهاية العمل (0-23)" class="mb-1.5" />
                  <TextInput id="work-end" v-model.number="aiForm.work_end_hour" type="number" min="0" max="23" />
                </div>
              </div>
            </BaseCard>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4 pt-1">
              <div class="text-sm text-[var(--text-secondary)]">
                يتم حفظ التعديلات فوراً لمتجر <strong class="text-[var(--text-primary)]">{{ business.name }}</strong>.
              </div>
              <BaseButton type="submit" size="lg" :loading="savingAi">
                <Save v-if="!savingAi" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>{{ savingAi ? 'جاري الحفظ...' : `حفظ إعدادات المساعد لـ ${business.name}` }}</span>
              </BaseButton>
            </div>
          </form>
        </div>

        <!-- ================= TAB 3: STATIC AUTO-REPLY RULES ================= -->
        <div v-else-if="activeTab === 'auto_reply'" class="max-w-5xl mx-auto space-y-6">
          <BaseCard class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                <Zap class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
                <span>قواعد الرد الآلي الذكية والكلمات الدلالية</span>
                <BaseBadge tone="warning">{{ autoReplyRules.length }} قواعد</BaseBadge>
              </h2>
              <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-2xl leading-relaxed">
                تُنفذ هذه القواعد ذات الأولوية أولاً قبل استهلاك رصيد الذكاء الاصطناعي.
              </p>
            </div>

            <BaseButton class="w-full sm:w-auto shrink-0" @click="openNewRuleModal">
              <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>إضافة قاعدة رد جديدة</span>
            </BaseButton>
          </BaseCard>

          <EmptyState
            v-if="autoReplyRules.length === 0"
            :title="`لا توجد أي قواعد رد مضافة لـ ${business.name}`"
            description="أضف قاعدتك الأولى للرد الفوري على استفسارات الأسعار والعروض والترحيب."
          >
            <template #icon>
              <Sparkles class="w-6 h-6 text-amber-600 dark:text-amber-400" aria-hidden="true" />
            </template>
            <template #action>
              <BaseButton @click="openNewRuleModal">
                <Plus class="w-4 h-4" aria-hidden="true" />
                <span>إنشاء أول قاعدة الآن</span>
              </BaseButton>
            </template>
          </EmptyState>

          <div v-else class="space-y-4">
            <BaseCard
              v-for="rule in autoReplyRules"
              :key="rule.id"
              :class="rule.is_active ? '' : 'opacity-65'"
            >
              <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 border-b border-[var(--border-subtle)] pb-3.5">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="font-semibold text-base text-[var(--text-primary)]">{{ rule.name }}</span>
                  <span
                    class="text-xs px-2.5 py-0.5 rounded-full font-semibold border"
                    :class="{
                      'bg-[var(--bg-elevated)] text-[var(--text-primary)] border-[var(--border-subtle)]': rule.platform === 'all',
                      'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30': rule.platform === 'whatsapp',
                      'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30': rule.platform === 'telegram',
                      'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30': rule.platform === 'facebook',
                      'bg-pink-50 text-pink-700 border-pink-200 dark:bg-pink-500/15 dark:text-pink-300 dark:border-pink-500/30': rule.platform === 'instagram',
                      'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-500/15 dark:text-cyan-300 dark:border-cyan-500/30': rule.platform === 'tiktok',
                    }"
                  >
                    {{ rule.platform === 'all' ? 'جميع المنصات' : rule.platform }}
                  </span>
                  <BaseBadge tone="neutral">
                    {{
                      rule.trigger_type === 'keyword'
                        ? 'كلمة دلالية'
                        : rule.trigger_type === 'welcome'
                          ? 'ترحيب عميل جديد'
                          : rule.trigger_type === 'fallback'
                            ? 'رد بديل (خارج التغطية)'
                            : 'رد على تعليق'
                    }}
                  </BaseBadge>
                  <span v-if="rule.match_type && rule.trigger_type !== 'welcome' && rule.trigger_type !== 'fallback'" class="text-xs font-mono text-[var(--text-secondary)]" dir="ltr">
                    [{{ rule.match_type }}]
                  </span>
                  <BaseBadge tone="warning">أولوية: {{ rule.priority }}</BaseBadge>
                </div>

                <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                  <button
                    type="button"
                    @click="toggleRule(rule)"
                    class="cursor-pointer min-h-[44px] text-xs font-semibold px-3.5 py-2 rounded-xl transition border"
                    :class="rule.is_active
                      ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                      : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'"
                  >
                    {{ rule.is_active ? 'مفعلة' : 'معطلة' }}
                  </button>
                  <button
                    type="button"
                    @click="openEditRuleModal(rule)"
                    class="cursor-pointer min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
                    title="تعديل القاعدة"
                    aria-label="تعديل القاعدة"
                  >
                    <Edit class="w-4 h-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    @click="deleteRule(rule)"
                    class="cursor-pointer min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 transition"
                    title="حذف القاعدة"
                    aria-label="حذف القاعدة"
                  >
                    <Trash2 class="w-4 h-4" aria-hidden="true" />
                  </button>
                </div>
              </div>

              <div v-if="rule.keywords && rule.keywords.length > 0" class="mt-3.5 flex items-center gap-2 flex-wrap">
                <span class="text-xs text-[var(--text-secondary)]">الكلمات:</span>
                <span
                  v-for="(kw, idx) in rule.keywords"
                  :key="idx"
                  class="text-xs font-mono bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-[var(--text-primary)] px-2.5 py-1 rounded-lg"
                >
                  {{ kw }}
                </span>
              </div>

              <div class="mt-3.5 grid grid-cols-1 gap-3 text-sm">
                <div class="p-3.5 bg-[var(--bg-elevated)] border border-[var(--border-subtle)] rounded-xl text-[var(--text-primary)] whitespace-pre-line leading-relaxed">
                  <span class="text-xs block text-[var(--text-secondary)] font-semibold mb-1">
                    {{ rule.trigger_type === 'comment' ? 'نص الرد العام على التعليق:' : 'نص الرد التلقائي:' }}
                  </span>
                  {{ rule.reply_text }}
                </div>
                <div v-if="rule.private_dm_text" class="p-3.5 bg-cyan-50/70 dark:bg-cyan-500/10 border border-cyan-200 dark:border-cyan-500/30 rounded-xl text-cyan-950 dark:text-cyan-100 whitespace-pre-line leading-relaxed">
                  <span class="text-xs block text-cyan-700 dark:text-cyan-300 font-semibold mb-1">نص الرسالة الخاصة (DM):</span>
                  {{ rule.private_dm_text }}
                </div>
              </div>
            </BaseCard>
          </div>
        </div>
      </div>

      <!-- Add / Edit Auto-Reply Rule Modal (Bottom Sheet on Mobile) -->
      <BaseModal :show="isRuleModalOpen" max-width="xl" @close="isRuleModalOpen = false">
        <template #header>
          <div class="flex items-center gap-2.5 min-w-0">
            <div class="p-2 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30 shrink-0">
              <Zap class="w-4 h-4" aria-hidden="true" />
            </div>
            <h2 class="text-base font-semibold text-[var(--text-primary)] truncate">
              {{ editingRuleId ? 'تعديل قاعدة الرد الآلي' : 'إضافة قاعدة رد آلي جديدة' }}
            </h2>
          </div>
        </template>

        <form id="auto-reply-rule-form" @submit.prevent="saveRule" class="space-y-4">
          <div>
            <InputLabel for="rule-name" value="اسم القاعدة *" class="mb-1.5" />
            <TextInput
              id="rule-name"
              v-model="ruleForm.name"
              type="text"
              required
              placeholder="مثال: استفسار الأسعار / تفاصيل الشحن"
              :invalid="Boolean(ruleErrors.name)"
            />
            <InputError class="mt-1" :message="ruleErrors.name" />
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="rule-platform" value="القناة المستهدفة" class="mb-1.5" />
              <BaseSelect id="rule-platform" v-model="ruleForm.platform">
                <option value="all">جميع المنصات (All)</option>
                <option value="whatsapp">واتساب (WhatsApp)</option>
                <option value="telegram">تيليجرام (Telegram)</option>
                <option value="facebook">فيسبوك (Facebook)</option>
                <option value="instagram">إنستجرام (Instagram)</option>
                <option value="tiktok">تيك توك (TikTok)</option>
              </BaseSelect>
            </div>

            <div>
              <InputLabel for="rule-trigger" value="نوع المشغل" class="mb-1.5" />
              <BaseSelect id="rule-trigger" v-model="ruleForm.trigger_type">
                <option value="keyword">كلمات دلالية (Keyword)</option>
                <option value="welcome">رسالة ترحيب (First Contact)</option>
                <option value="fallback">رد بديل خارج التغطية (Fallback)</option>
                <option value="comment">رد على تعليق منشور (Comment)</option>
              </BaseSelect>
            </div>
          </div>

          <div v-if="ruleForm.trigger_type === 'keyword' || ruleForm.trigger_type === 'comment'" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="rule-match" value="نوع التطابق" class="mb-1.5" />
              <BaseSelect id="rule-match" v-model="ruleForm.match_type">
                <option value="contains">يتضمن الكلمة (Contains)</option>
                <option value="exact">تطابق تام للرسالة (Exact)</option>
                <option value="starts_with">تبدأ بالكلمة (Starts With)</option>
              </BaseSelect>
            </div>

            <div>
              <InputLabel for="rule-priority" value="الأولوية (1 إلى 100)" class="mb-1.5" />
              <TextInput
                id="rule-priority"
                v-model.number="ruleForm.priority"
                type="number"
                min="1"
                max="100"
                :invalid="Boolean(ruleErrors.priority)"
              />
              <InputError class="mt-1" :message="ruleErrors.priority" />
            </div>
          </div>

          <div v-if="ruleForm.trigger_type === 'keyword' || ruleForm.trigger_type === 'comment'">
            <InputLabel for="rule-keywords" value="الكلمات الدلالية (مفصولة بفواصل)" class="mb-1.5" />
            <TextInput
              id="rule-keywords"
              v-model="ruleForm.keywords"
              type="text"
              placeholder="مثال: سعر, اسعار, كام, بكام"
              :invalid="Boolean(ruleErrors.keywords)"
            />
            <InputError class="mt-1" :message="ruleErrors.keywords" />
          </div>

          <div>
            <InputLabel
              for="rule-reply-text"
              :value="ruleForm.trigger_type === 'comment' ? 'نص الرد العام على التعليق *' : 'نص الرد التلقائي *'"
              class="mb-1.5"
            />
            <textarea
              id="rule-reply-text"
              v-model="ruleForm.reply_text"
              rows="4"
              required
              class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-[var(--accent-primary)] transition"
            ></textarea>
            <InputError class="mt-1" :message="ruleErrors.reply_text" />
          </div>

          <div v-if="ruleForm.trigger_type === 'comment'">
            <InputLabel for="rule-dm-text" value="نص الرسالة الخاصة (Private DM)" class="mb-1.5" />
            <textarea
              id="rule-dm-text"
              v-model="ruleForm.private_dm_text"
              rows="3"
              placeholder="مرحباً {name}! تفضل تفاصيل المنتج على الخاص..."
              class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-[var(--accent-primary)] transition"
            ></textarea>
            <InputError class="mt-1" :message="ruleErrors.private_dm_text" />
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="isRuleModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="auto-reply-rule-form" :loading="savingRule">
              {{ savingRule ? 'جاري الحفظ...' : editingRuleId ? 'تحديث القاعدة' : 'إنشاء القاعدة' }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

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
