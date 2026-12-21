<script setup>
import { formatFileSize } from '@/composables/useMediaUpload';
import {
  Camera as CameraIcon,
  FileText,
  Loader2,
  Paperclip,
  Send,
  Sparkles,
  X,
  Zap,
} from 'lucide-vue-next';

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  isReadOnly: {
    type: Boolean,
    default: false,
  },
  isOwner: {
    type: Boolean,
    default: false,
  },
  selectedFile: {
    type: Object,
    default: null,
  },
  selectedFilePreviewUrl: {
    type: String,
    default: null,
  },
  quickReplies: {
    type: Array,
    default: () => [],
  },
  isSuggestingAi: {
    type: Boolean,
    default: false,
  },
  isSending: {
    type: Boolean,
    default: false,
  },
  setAttachmentInput: {
    type: Function,
    default: null,
  },
  setCameraFallbackInput: {
    type: Function,
    default: null,
  },
});

const emit = defineEmits([
  'update:modelValue',
  'send',
  'typing',
  'clear-file',
  'insert-quick-reply',
  'suggest-ai',
  'trigger-file-picker',
  'trigger-camera-capture',
  'file-select',
]);
</script>

<template>
  <div class="shrink-0 p-3 sm:p-4 border-t border-[var(--border-subtle)] bg-[var(--bg-surface)] space-y-2.5">
    <div
      v-if="props.isReadOnly"
      class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-900 dark:text-amber-100 text-xs sm:text-sm"
    >
      <span>وضع القراءة فقط — اشتراكك غير نشط حالياً ولا يمكن إرسال ردود جديدة.</span>
      <router-link
        v-if="props.isOwner"
        :to="{ name: 'subscription.index' }"
        class="min-h-[44px] inline-flex items-center px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 dark:bg-amber-500 dark:hover:bg-amber-400 text-white dark:text-slate-950 font-semibold text-sm transition shrink-0"
      >
        تجديد الباقة
      </router-link>
    </div>

    <div v-if="props.selectedFile" class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--accent-primary)]/40 text-xs">
      <div class="flex items-center gap-3 min-w-0">
        <img
          v-if="props.selectedFilePreviewUrl"
          :src="props.selectedFilePreviewUrl"
          alt="معاينة المرفق"
          class="w-11 h-11 rounded-xl object-cover border border-[var(--border-subtle)] shrink-0"
        />
        <FileText v-else class="w-5 h-5 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
        <div class="min-w-0">
          <p class="text-sm text-[var(--text-primary)] font-semibold truncate">{{ props.selectedFile.name }}</p>
          <p class="text-xs text-[var(--text-secondary)] font-mono" dir="ltr">{{ formatFileSize(props.selectedFile.size) }}</p>
        </div>
      </div>
      <button
        type="button"
        @click="emit('clear-file')"
        aria-label="إزالة الملف المرفق"
        class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-surface)] transition cursor-pointer shrink-0"
      >
        <X class="w-4 h-4" aria-hidden="true" />
      </button>
    </div>

    <!-- Quick Replies & AI Suggest Strip -->
    <div class="flex items-center justify-between gap-2 overflow-x-auto pb-0.5">
      <div v-if="props.quickReplies.length > 0" class="flex items-center gap-2 overflow-x-auto">
        <span class="text-xs font-semibold text-[var(--text-secondary)] shrink-0 flex items-center gap-1">
          <Zap class="w-3.5 h-3.5 text-amber-500" aria-hidden="true" />
          <span class="hidden sm:inline">ردود سريعة:</span>
        </span>
        <button
          v-for="qr in props.quickReplies"
          :key="qr.id"
          type="button"
          :disabled="props.isReadOnly"
          @click="emit('insert-quick-reply', qr.body)"
          class="cursor-pointer min-h-[44px] sm:min-h-[38px] text-xs font-medium px-3.5 py-2 rounded-full bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-subtle)] whitespace-nowrap transition disabled:opacity-50"
        >
          {{ qr.title }}
        </button>
      </div>
      <div v-else></div>

      <button
        type="button"
        :disabled="props.isSuggestingAi || props.isReadOnly"
        @click="emit('suggest-ai')"
        class="cursor-pointer shrink-0 min-h-[44px] sm:min-h-[38px] text-xs px-3.5 py-2 rounded-full bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:hover:bg-purple-500/25 dark:text-purple-200 dark:border-purple-500/35 flex items-center gap-1.5 transition disabled:opacity-50 font-semibold"
      >
        <Sparkles class="w-3.5 h-3.5" aria-hidden="true" />
        <span>{{ props.isSuggestingAi ? 'جاري التفكير...' : 'اقتراح رد ذكي' }}</span>
      </button>
    </div>

    <form @submit.prevent="emit('send')" class="flex items-end gap-2 sm:gap-3">
      <input
        :ref="(el) => props.setAttachmentInput?.(el)"
        type="file"
        class="hidden"
        accept="image/jpeg,image/png,image/webp,image/gif,audio/mpeg,audio/ogg,audio/mp4,audio/wav,audio/webm,video/mp4,application/pdf"
        @change="emit('file-select', $event)"
      />
      <input
        :ref="(el) => props.setCameraFallbackInput?.(el)"
        type="file"
        class="hidden"
        accept="image/*"
        capture="environment"
        @change="emit('file-select', $event)"
      />

      <button
        type="button"
        :disabled="props.isSending || props.isReadOnly"
        @click="emit('trigger-file-picker')"
        class="cursor-pointer min-w-[44px] min-h-[44px] w-11 h-11 sm:w-12 sm:h-12 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-[var(--border-strong)] flex items-center justify-center transition disabled:opacity-50 shrink-0"
        title="إرفاق ملف (حتى 15MB)"
        aria-label="إرفاق ملف"
      >
        <Paperclip class="w-4 h-4 sm:w-5 sm:h-5" aria-hidden="true" />
      </button>

      <button
        type="button"
        :disabled="props.isSending || props.isReadOnly"
        @click="emit('trigger-camera-capture')"
        class="cursor-pointer min-w-[44px] min-h-[44px] w-11 h-11 sm:w-12 sm:h-12 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-[var(--border-strong)] flex items-center justify-center transition disabled:opacity-50 shrink-0"
        title="التقاط أو اختيار صورة"
        aria-label="التقاط أو اختيار صورة"
      >
        <CameraIcon class="w-4 h-4 sm:w-5 sm:h-5" aria-hidden="true" />
      </button>

      <textarea
        :value="props.modelValue"
        :disabled="props.isReadOnly"
        @input="emit('update:modelValue', $event.target.value); emit('typing')"
        @keydown.enter.exact.prevent="emit('send')"
        rows="1"
        placeholder="اكتب ردك هنا... (Enter للإرسال)"
        class="flex-1 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] px-3.5 py-2.5 leading-relaxed min-h-[44px] max-h-32 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] resize-none transition disabled:opacity-50"
      ></textarea>

      <button
        type="submit"
        :disabled="(!props.modelValue.trim() && !props.selectedFile) || props.isSending || props.isReadOnly"
        aria-label="إرسال الرسالة"
        class="cursor-pointer min-w-[44px] min-h-[44px] h-11 sm:h-12 px-4 sm:px-6 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm flex items-center justify-center gap-2 transition disabled:opacity-50 shadow-sm shadow-indigo-500/25 shrink-0"
      >
        <Loader2 v-if="props.isSending" class="w-4 h-4 animate-spin" aria-hidden="true" />
        <template v-else>
          <span class="hidden sm:inline">إرسال</span>
          <Send class="w-4 h-4" aria-hidden="true" />
        </template>
      </button>
    </form>
  </div>
</template>
