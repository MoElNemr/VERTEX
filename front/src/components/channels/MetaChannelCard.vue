<script setup>
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { getClientMode, openExternalUrl } from '@/services/platform';
import {
  HelpCircle,
  MessageCircle,
  RefreshCw,
  Save,
  ShieldCheck,
  Sparkles,
} from 'lucide-vue-next';

const props = defineProps({
  businessId: {
    type: [Number, String],
    required: true,
  },
  facebook: {
    type: Object,
    default: null,
  },
  instagram: {
    type: Object,
    default: null,
  },
});

const emit = defineEmits(['open-guide', 'disconnect']);

const connectingMeta = ref(false);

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

function hydrateCommentForm(channel, defaults) {
  return {
    comment_reply_enabled: Boolean(channel?.comment_reply_enabled),
    comment_reply_mode: channel?.comment_reply_mode || 'fixed',
    comment_reply_text: channel?.comment_reply_text || defaults.replyText,
    dm_message_text: channel?.dm_message_text || defaults.dmText,
    comment_keywords: Array.isArray(channel?.comment_keywords)
      ? channel.comment_keywords.join(', ')
      : channel?.comment_keywords || '',
  };
}

watch(
  () => props.facebook,
  (fb) => {
    fbCommentForm.value = hydrateCommentForm(fb, {
      replyText: 'تم الرد على الخاص بنجاح! راجع رسائلك 📩',
      dmText: 'أهلاً بك {name}! بخصوص استفسارك على المنشور، تفضل تفاصيل العرض...',
    });
  },
  { immediate: true }
);

watch(
  () => props.instagram,
  (ig) => {
    igCommentForm.value = hydrateCommentForm(ig, {
      replyText: 'تم الرد في الخاص بنجاح! راجع الدايركت 📩',
      dmText: 'مرحباً {name}! تفضل تفاصيل المنتج والعرض المتاح حالياً...',
    });
  },
  { immediate: true }
);

async function connectMetaOAuth() {
  if (connectingMeta.value || !props.businessId) {
    return;
  }
  connectingMeta.value = true;
  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/meta/oauth-url`, {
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

async function saveCommentSettings(platform) {
  const formMap = {
    facebook: { form: fbCommentForm, errors: fbCommentErrors, saving: savingFbComment },
    instagram: { form: igCommentForm, errors: igCommentErrors, saving: savingIgComment },
  };
  const ctx = formMap[platform];
  ctx.saving.value = true;
  ctx.errors.value = {};

  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/comment-settings`, {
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
</script>

<template>
  <div class="lg:col-span-2 grid grid-cols-1 lg:grid-cols-2 gap-6">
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
          <BaseBadge :tone="props.facebook?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="props.facebook?.status === 'connected'">
            {{ props.facebook?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
          </BaseBadge>
        </div>

        <div class="mt-6">
          <div v-if="props.facebook?.status === 'connected'" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
            <div class="flex items-center justify-between gap-3">
              <div class="flex items-center gap-3 min-w-0">
                <img
                  v-if="props.facebook.avatar_url"
                  :src="props.facebook.avatar_url"
                  :alt="props.facebook.page_name"
                  class="w-12 h-12 rounded-full object-cover border border-indigo-300 dark:border-indigo-500/40 bg-[var(--bg-surface)] shrink-0"
                />
                <div
                  v-else
                  class="w-12 h-12 rounded-full bg-[#1877F2]/10 text-[#1877F2] dark:text-blue-400 flex items-center justify-center font-bold text-base border border-[#1877F2]/25 shrink-0"
                >
                  {{ props.facebook.page_name?.charAt(0) || 'F' }}
                </div>
                <div class="min-w-0">
                  <span class="text-xs text-[var(--text-secondary)] block">الصفحة المربوطة:</span>
                  <span class="font-bold text-sm text-[var(--accent-primary)] block truncate">{{ props.facebook.page_name }}</span>
                  <span class="text-xs text-[var(--text-muted)] block font-mono" dir="ltr">ID: {{ props.facebook.page_id }}</span>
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
                @click="emit('disconnect', { channel: 'facebook', label: 'صفحة فيسبوك' })"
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
          <div v-if="props.facebook?.status === 'connected'" class="mt-4 p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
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
              @click="emit('open-guide', 'instagram')"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
            >
              <HelpCircle class="w-4 h-4 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true" />
              <span>طريقة الربط</span>
            </button>
            <BaseBadge :tone="props.instagram?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="props.instagram?.status === 'connected'">
              {{ props.instagram?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
            </BaseBadge>
          </div>
        </div>

        <div class="mt-6">
          <div v-if="props.instagram?.status === 'connected'" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
              <img
                v-if="props.instagram.avatar_url"
                :src="props.instagram.avatar_url"
                :alt="props.instagram.username"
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
                <span class="font-bold text-sm text-pink-600 dark:text-pink-300 font-mono block truncate" dir="ltr">@{{ props.instagram.username || props.instagram.instagram_account_id }}</span>
              </div>
            </div>
            <BaseButton variant="danger" size="sm" @click="emit('disconnect', { channel: 'instagram', label: 'حساب إنستجرام' })">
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
          <div v-if="props.instagram?.status === 'connected'" class="mt-4 p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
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
  </div>
</template>
