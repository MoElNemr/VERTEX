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
import { HelpCircle, Save, Sparkles, Video } from 'lucide-vue-next';

const props = defineProps({
  businessId: {
    type: [Number, String],
    required: true,
  },
  tiktok: {
    type: Object,
    default: null,
  },
});

const emit = defineEmits(['open-guide', 'disconnect']);

const connectingTikTok = ref(false);
const tiktokCommentForm = ref({
  comment_reply_enabled: false,
  comment_reply_mode: 'fixed',
  comment_reply_text: 'شكراً لتواصلك معنا! راجع الرسائل الخاصة 📩',
  dm_message_text: 'أهلاً بك {name}! تفضل تفاصيل العرض والطلب المتاح حالياً...',
  comment_keywords: '',
});
const tiktokCommentErrors = ref({});
const savingTikTokComment = ref(false);

watch(
  () => props.tiktok,
  (tt) => {
    tiktokCommentForm.value = {
      comment_reply_enabled: Boolean(tt?.comment_reply_enabled),
      comment_reply_mode: tt?.comment_reply_mode || 'fixed',
      comment_reply_text: tt?.comment_reply_text || 'شكراً لتواصلك معنا! راجع الرسائل الخاصة 📩',
      dm_message_text: tt?.dm_message_text || 'أهلاً بك {name}! تفضل تفاصيل العرض والطلب المتاح حالياً...',
      comment_keywords: Array.isArray(tt?.comment_keywords)
        ? tt.comment_keywords.join(', ')
        : tt?.comment_keywords || '',
    };
  },
  { immediate: true }
);

async function connectTikTokOAuth() {
  if (connectingTikTok.value || !props.businessId) {
    return;
  }
  connectingTikTok.value = true;
  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/tiktok/oauth-url`, {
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

async function saveTikTokCommentSettings() {
  savingTikTokComment.value = true;
  tiktokCommentErrors.value = {};
  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/comment-settings`, {
      platform: 'tiktok',
      ...tiktokCommentForm.value,
    });
    showToast(data?.message || 'تم حفظ إعدادات الرد على التعليقات بنجاح.');
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      tiktokCommentErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر حفظ إعدادات التعليقات.', 'error');
    }
  } finally {
    savingTikTokComment.value = false;
  }
}
</script>

<template>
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
          @click="emit('open-guide', 'tiktok')"
          class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
        >
          <HelpCircle class="w-4 h-4 text-cyan-600 dark:text-cyan-400 shrink-0" aria-hidden="true" />
          <span>طريقة الربط</span>
        </button>
        <BaseBadge :tone="props.tiktok?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="props.tiktok?.status === 'connected'">
          {{ props.tiktok?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
        </BaseBadge>
      </div>
    </div>

    <div v-if="props.tiktok?.status === 'connected'" class="mt-6 space-y-6">
      <div class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
          <img v-if="props.tiktok.avatar_url" :src="props.tiktok.avatar_url" alt="" class="w-11 h-11 rounded-full border border-[var(--border-subtle)] object-cover shrink-0" />
          <div v-else class="w-11 h-11 rounded-full bg-cyan-50 text-cyan-700 dark:bg-cyan-500/25 dark:text-cyan-300 flex items-center justify-center font-bold shrink-0">TT</div>
          <div>
            <div class="font-semibold text-sm text-[var(--text-primary)]">{{ props.tiktok.display_name || props.tiktok.username || 'حساب تيك توك' }}</div>
            <div class="text-xs font-mono text-cyan-700 dark:text-cyan-300" dir="ltr">@{{ props.tiktok.username || props.tiktok.open_id }}</div>
          </div>
        </div>

        <BaseButton variant="danger" size="sm" @click="emit('disconnect', { channel: 'tiktok', label: 'حساب تيك توك للأعمال' })">
          فصل حساب تيك توك
        </BaseButton>
      </div>

      <div class="pt-4 border-t border-[var(--border-subtle)]">
        <h4 class="text-sm font-semibold text-[var(--text-primary)] mb-3">إعدادات الرد التلقائي على تعليقات تيك توك:</h4>
        <form @submit.prevent="saveTikTokCommentSettings" class="space-y-4">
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
</template>
