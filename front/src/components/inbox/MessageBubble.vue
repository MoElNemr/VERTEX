<script setup>
import { ref, watch } from 'vue';
import { formatTime } from '@/composables/useInbox';
import { formatFileSize } from '@/composables/useMediaUpload';
import {
  AlertCircle,
  Check,
  CheckCheck,
  Clock,
  Download,
  FileText,
  ImageIcon,
  Pause,
  Play,
  RotateCcw,
} from 'lucide-vue-next';

const props = defineProps({
  msg: {
    type: Object,
    required: true,
  },
  contactName: {
    type: String,
    default: 'العميل',
  },
  currentPlayingAudioId: {
    type: [Number, String],
    default: null,
  },
  audioProgress: {
    type: Number,
    default: 0,
  },
  currentAudioTime: {
    type: String,
    default: '0:00',
  },
  isReadOnly: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['open-image', 'toggle-audio', 'open-document', 'retry-message']);

const isImageBroken = ref(false);

watch(
  () => props.msg?.id,
  () => {
    isImageBroken.value = false;
  }
);

function getPrimaryAttachment(msg) {
  if (msg?.attachments && msg.attachments.length > 0) {
    return msg.attachments[0];
  }
  return null;
}

function isAttachmentExpired(msg) {
  const att = getPrimaryAttachment(msg);
  return Boolean(att?.is_expired);
}

function getMediaUrl(msg, expectedType) {
  const att = getPrimaryAttachment(msg);
  if (att) {
    if (att.is_expired) {
      return null;
    }
    if (!expectedType || att.file_type === expectedType || msg.type === expectedType) {
      return att.signed_preview_url || att.url || null;
    }
  }
  if (msg?.metadata?.media_url) {
    if (!expectedType || msg.type === expectedType) {
      return msg.metadata.media_url;
    }
  }
  return null;
}

function isMediaOnlyPlaceholder(msg) {
  return (
    ['[صورة]', '[تسجيل صوتي]', '[مقطع فيديو]', '[رسالة وسائط]', '[مستند]'].includes(msg.body) &&
    (msg.type !== 'text' || Boolean(getPrimaryAttachment(msg)) || Boolean(getMediaUrl(msg)))
  );
}
</script>

<template>
  <div
    class="flex flex-col"
    :class="['agent', 'bot'].includes(props.msg.sender_type) ? 'items-end' : 'items-start'"
  >
    <span class="text-xs text-[var(--text-muted)] mb-1.5 px-1 font-medium">
      {{
        props.msg.sender_type === 'bot'
          ? 'المساعد الآلي (Bot)'
          : props.msg.sender_type === 'agent'
            ? props.msg.sender_agent?.name || 'فريق الدعم'
            : props.contactName || 'العميل'
      }}
    </span>

    <div
      class="max-w-[85%] sm:max-w-lg rounded-2xl px-4 py-3 text-sm leading-relaxed shadow-xs"
      :class="
        ['agent', 'bot'].includes(props.msg.sender_type)
          ? props.msg.sender_type === 'bot'
            ? 'bg-gradient-to-br from-indigo-600 to-purple-600 text-white rounded-se-sm shadow-indigo-500/15'
            : 'bg-[var(--accent-primary)] text-white rounded-se-sm shadow-indigo-500/15'
          : 'bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] rounded-ss-sm'
      "
    >
      <div
        v-if="isAttachmentExpired(props.msg)"
        class="mb-2 px-3 py-2 rounded-xl border border-dashed text-xs"
        :class="
          ['agent', 'bot'].includes(props.msg.sender_type)
            ? 'border-white/30 bg-white/10 text-white/95'
            : 'border-[var(--border-strong)] bg-[var(--bg-elevated)] text-[var(--text-secondary)]'
        "
      >
        تم حذف الوسائط تلقائياً بعد مرور 3 أيام
      </div>

      <div v-else-if="getMediaUrl(props.msg, 'image')" class="mb-2">
        <div
          v-if="isImageBroken"
          class="px-3 py-2.5 rounded-xl border text-xs flex items-center gap-2"
          :class="
            ['agent', 'bot'].includes(props.msg.sender_type)
              ? 'bg-white/15 border-white/25 text-white'
              : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-secondary)]'
          "
        >
          <ImageIcon class="w-4 h-4 opacity-80 shrink-0" aria-hidden="true" />
          <span>تعذر تحميل الصورة</span>
        </div>
        <img
          v-else
          :src="getMediaUrl(props.msg, 'image')"
          alt="صورة مرسلة"
          class="max-w-[230px] sm:max-w-[290px] max-h-[280px] rounded-xl object-cover cursor-pointer hover:opacity-95 transition shadow-sm border border-[var(--border-subtle)]"
          loading="lazy"
          @error="isImageBroken = true"
          @click="emit('open-image', getMediaUrl(props.msg, 'image'))"
        />
      </div>

      <div v-else-if="getMediaUrl(props.msg, 'audio')" class="mb-2 w-[235px] sm:w-[270px] max-w-full">
        <div
          class="flex items-center gap-3 p-2.5 rounded-xl border"
          :class="
            ['agent', 'bot'].includes(props.msg.sender_type)
              ? 'bg-black/20 border-white/20 text-white'
              : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-primary)]'
          "
        >
          <button
            type="button"
            @click="emit('toggle-audio', { id: props.msg.id, url: getMediaUrl(props.msg, 'audio') })"
            :aria-label="props.currentPlayingAudioId === props.msg.id ? 'إيقاف المقطع الصوتي' : 'تشغيل المقطع الصوتي'"
            class="cursor-pointer min-w-[44px] min-h-[44px] w-11 h-11 rounded-full flex items-center justify-center shrink-0 shadow-xs transition"
            :class="
              ['agent', 'bot'].includes(props.msg.sender_type)
                ? 'bg-white hover:bg-indigo-50 text-indigo-700'
                : 'bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white'
            "
          >
            <Pause v-if="props.currentPlayingAudioId === props.msg.id" class="w-4 h-4" aria-hidden="true" />
            <Play v-else class="w-4 h-4 ms-0.5" aria-hidden="true" />
          </button>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between text-xs opacity-90 mb-1.5 font-mono">
              <span>تسجيل صوتي</span>
              <span dir="ltr">{{ props.currentPlayingAudioId === props.msg.id ? props.currentAudioTime : '0:00' }}</span>
            </div>
            <div
              class="w-full h-2 rounded-full overflow-hidden"
              :class="['agent', 'bot'].includes(props.msg.sender_type) ? 'bg-white/25' : 'bg-[var(--border-strong)]'"
            >
              <div
                class="h-full rounded-full transition-all duration-150"
                :class="['agent', 'bot'].includes(props.msg.sender_type) ? 'bg-white' : 'bg-[var(--accent-primary)]'"
                :style="{ width: (props.currentPlayingAudioId === props.msg.id ? props.audioProgress : 0) + '%' }"
              ></div>
            </div>
          </div>
        </div>
      </div>

      <div v-else-if="getMediaUrl(props.msg, 'video')" class="mb-2">
        <video
          controls
          :src="getMediaUrl(props.msg, 'video')"
          class="max-w-[230px] sm:max-w-[290px] rounded-xl shadow-sm border border-[var(--border-subtle)]"
        ></video>
      </div>

      <div v-else-if="getMediaUrl(props.msg, 'document')" class="mb-2">
        <button
          type="button"
          @click="emit('open-document', getMediaUrl(props.msg, 'document'))"
          class="w-full min-h-[44px] flex items-center gap-3 p-3 rounded-xl border transition text-start cursor-pointer"
          :class="
            ['agent', 'bot'].includes(props.msg.sender_type)
              ? 'bg-white/15 hover:bg-white/25 border-white/20 text-white'
              : 'bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] border-[var(--border-subtle)] text-[var(--text-primary)]'
          "
        >
          <FileText
            class="w-5 h-5 shrink-0"
            :class="['agent', 'bot'].includes(props.msg.sender_type) ? 'text-white' : 'text-[var(--accent-primary)]'"
            aria-hidden="true"
          />
          <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold truncate">{{ getPrimaryAttachment(props.msg)?.file_name || 'مستند مرفق' }}</p>
            <p v-if="getPrimaryAttachment(props.msg)?.file_size" class="text-xs opacity-80 font-mono" dir="ltr">
              {{ formatFileSize(getPrimaryAttachment(props.msg).file_size) }}
            </p>
          </div>
          <Download class="w-4 h-4 shrink-0 opacity-85" aria-hidden="true" />
        </button>
      </div>

      <div
        v-if="props.msg.metadata?.transcript"
        class="mb-2 p-2.5 rounded-xl border text-xs leading-relaxed"
        :class="
          ['agent', 'bot'].includes(props.msg.sender_type)
            ? 'bg-black/15 border-white/15 text-white/95'
            : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-primary)]'
        "
      >
        <span class="font-bold opacity-90">النص المفرغ: </span>
        <span>{{ props.msg.metadata.transcript }}</span>
      </div>

      <p v-if="props.msg.body && !isMediaOnlyPlaceholder(props.msg)" class="selectable whitespace-pre-wrap break-words">{{ props.msg.body }}</p>
    </div>

    <div class="flex items-center gap-1.5 text-xs text-[var(--text-muted)] mt-1.5 px-1">
      <span dir="ltr" class="font-mono">{{ formatTime(props.msg.created_at) }}</span>
      <template v-if="['agent', 'bot'].includes(props.msg.sender_type)">
        <Clock v-if="props.msg.status === 'pending'" class="w-3.5 h-3.5 text-[var(--text-muted)] animate-pulse" title="جاري الإرسال..." />
        <Check v-else-if="props.msg.status === 'sent'" class="w-3.5 h-3.5 text-[var(--text-muted)]" title="تم الإرسال" />
        <CheckCheck v-else-if="props.msg.status !== 'failed'" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" title="تم التسليم" />
      </template>
      <template v-if="props.msg.status === 'failed'">
        <span
          class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold"
          :title="props.msg.metadata?.error || 'فشل الإرسال'"
        >
          <AlertCircle class="w-3.5 h-3.5" aria-hidden="true" />
          <span>فشل الإرسال</span>
        </span>
        <button
          type="button"
          :disabled="props.isReadOnly || Boolean(props.msg._retrying)"
          @click="emit('retry-message', props.msg)"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 font-semibold transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
          title="إعادة المحاولة"
        >
          <RotateCcw class="w-3 h-3" aria-hidden="true" />
          <span>إعادة المحاولة</span>
        </button>
      </template>
    </div>
  </div>
</template>
