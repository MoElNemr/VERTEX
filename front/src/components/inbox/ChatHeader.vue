<script setup>
import { ref } from 'vue';
import {
  getPlatformBadgeColor,
  getPlatformName,
  isConvAiEnabled,
  isConvAiPaused,
} from '@/composables/useInbox';
import {
  ArrowLeftRight,
  Bot,
  Check,
  ChevronRight,
  Maximize2,
  Minimize2,
  MoreVertical,
  RotateCcw,
  Sparkles,
} from 'lucide-vue-next';

const props = defineProps({
  activeConv: {
    type: Object,
    required: true,
  },
  isConvListHidden: {
    type: Boolean,
    default: false,
  },
  isTogglingAi: {
    type: Boolean,
    default: false,
  },
  isReadOnly: {
    type: Boolean,
    default: false,
  },
  isAssigning: {
    type: Boolean,
    default: false,
  },
  isSummarizingAi: {
    type: Boolean,
    default: false,
  },
  canViewAllConversations: {
    type: Boolean,
    default: false,
  },
  teamMembers: {
    type: Array,
    default: () => [],
  },
  otherBusinesses: {
    type: Array,
    default: () => [],
  },
  nowTimestamp: {
    type: Number,
    default: () => Date.now(),
  },
  typingActorName: {
    type: String,
    default: null,
  },
});

const emit = defineEmits([
  'back-to-list',
  'show-conv-list',
  'toggle-conv-list',
  'toggle-ai',
  'assign-agent',
  'summarize',
  'open-transfer',
  'update-status',
]);

const isMobileActionsMenuOpen = ref(false);
</script>

<template>
  <header class="min-h-[68px] px-3 sm:px-5 py-2.5 border-b border-[var(--border-subtle)] flex items-center justify-between gap-2 bg-[var(--bg-surface-glass)] backdrop-blur-md shrink-0 relative z-20">
    <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
      <button
        type="button"
        @click="emit('back-to-list')"
        class="md:hidden min-w-[44px] min-h-[44px] -ms-1 flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
        title="الرجوع لقائمة المحادثات"
        aria-label="الرجوع لقائمة المحادثات"
      >
        <ChevronRight class="w-5 h-5" aria-hidden="true" />
      </button>

      <button
        v-if="props.isConvListHidden"
        type="button"
        @click="emit('show-conv-list')"
        class="hidden md:inline-flex min-w-[44px] min-h-[44px] -ms-1 items-center justify-center rounded-xl text-[var(--accent-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
        title="إظهار قائمة المحادثات"
        aria-label="إظهار قائمة المحادثات"
      >
        <ChevronRight class="w-5 h-5" aria-hidden="true" />
      </button>

      <div class="relative shrink-0">
        <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center font-bold text-[var(--text-primary)] text-sm">
          {{ props.activeConv.contact?.name ? props.activeConv.contact.name.charAt(0).toUpperCase() : 'ع' }}
        </div>
        <div
          class="absolute -bottom-1 -start-1 w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold ring-2 ring-[var(--bg-surface)]"
          :class="getPlatformBadgeColor(props.activeConv.platform)"
        >
          {{ (props.activeConv.platform || 'w').charAt(0).toUpperCase() }}
        </div>
      </div>

      <div class="min-w-0 flex-1">
        <h2 class="text-sm sm:text-base font-bold text-[var(--text-primary)] truncate">
          {{ props.activeConv.contact?.name || props.activeConv.contact?.phone || 'محادثة نشطة' }}
        </h2>
        <div class="flex items-center gap-2 text-xs text-[var(--text-secondary)] truncate mt-0.5">
          <span
            v-if="props.typingActorName"
            class="inline-flex items-center gap-1.5 text-[var(--accent-primary)] font-semibold truncate"
            aria-live="polite"
          >
            <span class="inline-flex items-center gap-0.5 shrink-0" aria-hidden="true">
              <span class="w-1.5 h-1.5 rounded-full bg-[var(--accent-primary)] animate-bounce [animation-delay:0ms]"></span>
              <span class="w-1.5 h-1.5 rounded-full bg-[var(--accent-primary)] animate-bounce [animation-delay:150ms]"></span>
              <span class="w-1.5 h-1.5 rounded-full bg-[var(--accent-primary)] animate-bounce [animation-delay:300ms]"></span>
            </span>
            <span class="truncate">{{ props.typingActorName }} يكتب الآن...</span>
          </span>
          <template v-else>
            <span class="shrink-0">عبر {{ getPlatformName(props.activeConv.platform) }}</span>
            <span v-if="props.activeConv.contact?.platform_sender_id" class="hidden sm:inline" aria-hidden="true">•</span>
            <span class="hidden sm:inline font-mono text-[var(--text-muted)] truncate max-w-[140px]" dir="ltr">{{ props.activeConv.contact?.platform_sender_id }}</span>
            <span
              class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold shrink-0 border"
              :class="
                props.activeConv.status === 'open'
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                  : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'
              "
            >
              {{ props.activeConv.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
            </span>
          </template>
        </div>
      </div>
    </div>

    <!-- Desktop Actions -->
    <div class="hidden md:flex items-center gap-2 flex-wrap justify-end shrink-0">
      <button
        type="button"
        :disabled="props.isTogglingAi || props.isReadOnly"
        @click="emit('toggle-ai')"
        class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold border transition flex items-center gap-1.5 whitespace-nowrap disabled:opacity-50"
        :class="
          !isConvAiEnabled(props.activeConv)
            ? 'bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-secondary)] border-[var(--border-subtle)]'
            : isConvAiPaused(props.activeConv, props.nowTimestamp)
              ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:hover:bg-amber-500/25 dark:text-amber-200 dark:border-amber-500/30'
              : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-300 dark:border-emerald-500/30'
        "
      >
        <Bot class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>
          {{ !isConvAiEnabled(props.activeConv) ? 'AI معطّل' : isConvAiPaused(props.activeConv, props.nowTimestamp) ? 'AI متوقف (بشري)' : 'AI مفعّل' }}
        </span>
      </button>

      <div v-if="props.canViewAllConversations && props.teamMembers.length > 0" class="flex items-center">
        <select
          :value="props.activeConv.assigned_to || ''"
          :disabled="props.isAssigning || props.isReadOnly"
          @change="emit('assign-agent', $event.target.value)"
          aria-label="إسناد المحادثة لوكيل"
          class="min-h-[40px] bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] text-sm rounded-xl px-3 py-1.5 focus:border-[var(--accent-primary)] focus:outline-none cursor-pointer max-w-[165px] truncate disabled:opacity-50"
        >
          <option value="">غير مسندة</option>
          <option v-for="tm in props.teamMembers" :key="tm.id" :value="tm.id">
            {{ tm.name }} ({{ tm.role === 'admin' ? 'مسؤول' : tm.role === 'supervisor' ? 'مشرف' : 'وكيل' }})
          </option>
        </select>
      </div>

      <button
        type="button"
        :disabled="props.isSummarizingAi"
        @click="emit('summarize')"
        class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:hover:bg-purple-500/25 dark:text-purple-200 dark:border-purple-500/30 transition flex items-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
      >
        <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>{{ props.isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص' }}</span>
      </button>

      <button
        v-if="props.otherBusinesses.length > 0 && !props.isReadOnly"
        type="button"
        @click="emit('open-transfer')"
        class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-200 dark:border-indigo-500/30 transition flex items-center gap-1.5 whitespace-nowrap"
      >
        <ArrowLeftRight class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>تحويل</span>
      </button>

      <button
        v-if="props.activeConv.status === 'open'"
        type="button"
        :disabled="props.isReadOnly"
        @click="emit('update-status', 'closed')"
        class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] transition flex items-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
      >
        <Check class="w-4 h-4 text-[var(--text-secondary)] shrink-0" aria-hidden="true" />
        <span>إغلاق</span>
      </button>
      <button
        v-else
        type="button"
        :disabled="props.isReadOnly"
        @click="emit('update-status', 'open')"
        class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-300 dark:border-emerald-500/30 transition flex items-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
      >
        <RotateCcw class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>إعادة فتح</span>
      </button>

      <button
        type="button"
        @click="emit('toggle-conv-list')"
        class="hidden md:inline-flex min-w-[44px] min-h-[44px] items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
        :title="props.isConvListHidden ? 'عرض القائمة' : 'توسيع مساحة الدردشة'"
        :aria-label="props.isConvListHidden ? 'عرض قائمة المحادثات' : 'إخفاء قائمة المحادثات'"
      >
        <Maximize2 v-if="!props.isConvListHidden" class="w-4 h-4" aria-hidden="true" />
        <Minimize2 v-else class="w-4 h-4" aria-hidden="true" />
      </button>
    </div>

    <!-- Mobile Compact Actions (strict 44px+ touch targets) -->
    <div class="flex md:hidden items-center gap-1.5 shrink-0">
      <button
        type="button"
        :disabled="props.isTogglingAi || props.isReadOnly"
        @click="emit('toggle-ai')"
        :aria-label="!isConvAiEnabled(props.activeConv) ? 'تفعيل الذكاء الاصطناعي' : 'إيقاف الذكاء الاصطناعي'"
        class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border transition cursor-pointer disabled:opacity-50"
        :class="
          !isConvAiEnabled(props.activeConv)
            ? 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'
            : isConvAiPaused(props.activeConv, props.nowTimestamp)
              ? 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-200 dark:border-amber-500/35'
              : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/35'
        "
      >
        <Bot class="w-5 h-5" aria-hidden="true" />
      </button>

      <button
        v-if="props.activeConv.status === 'open'"
        type="button"
        :disabled="props.isReadOnly"
        @click="emit('update-status', 'closed')"
        class="cursor-pointer min-h-[44px] px-3 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] flex items-center gap-1.5 disabled:opacity-50"
      >
        <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
        <span>إغلاق</span>
      </button>
      <button
        v-else
        type="button"
        :disabled="props.isReadOnly"
        @click="emit('update-status', 'open')"
        class="cursor-pointer min-h-[44px] px-3 rounded-xl text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-300 dark:border-emerald-500/35 flex items-center gap-1.5 disabled:opacity-50"
      >
        <RotateCcw class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>فتح</span>
      </button>

      <div class="relative">
        <button
          type="button"
          @click="isMobileActionsMenuOpen = !isMobileActionsMenuOpen"
          aria-label="خيارات المحادثة"
          :aria-expanded="isMobileActionsMenuOpen"
          class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer"
        >
          <MoreVertical class="w-5 h-5" aria-hidden="true" />
        </button>

        <div v-if="isMobileActionsMenuOpen" class="fixed inset-0 z-30 bg-[var(--scrim-overlay)]" @click="isMobileActionsMenuOpen = false"></div>

        <div
          v-if="isMobileActionsMenuOpen"
          class="absolute end-0 top-full mt-2 w-72 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-strong)] shadow-[var(--shadow-modal)] p-2.5 z-40 space-y-2 text-sm"
        >
          <button
            type="button"
            :disabled="props.isTogglingAi || props.isReadOnly"
            @click="emit('toggle-ai'); isMobileActionsMenuOpen = false"
            class="w-full min-h-[44px] flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl text-start transition font-semibold border disabled:opacity-50 cursor-pointer"
            :class="
              !isConvAiEnabled(props.activeConv)
                ? 'bg-[var(--bg-elevated)] text-[var(--text-primary)] border-[var(--border-subtle)]'
                : isConvAiPaused(props.activeConv, props.nowTimestamp)
                  ? 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-200 dark:border-amber-500/30'
                  : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
            "
          >
            <span class="flex items-center gap-2.5">
              <Bot class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ !isConvAiEnabled(props.activeConv) ? 'تفعيل الرد الآلي' : isConvAiPaused(props.activeConv, props.nowTimestamp) ? 'استئناف AI فوراً' : 'إيقاف الرد الآلي' }}</span>
            </span>
          </button>

          <div v-if="props.canViewAllConversations && props.teamMembers.length > 0" class="space-y-1.5 pt-1">
            <label class="text-xs font-semibold text-[var(--text-secondary)] block px-1">إسناد لوكيل:</label>
            <select
              :value="props.activeConv.assigned_to || ''"
              :disabled="props.isAssigning || props.isReadOnly"
              @change="emit('assign-agent', $event.target.value); isMobileActionsMenuOpen = false"
              class="w-full min-h-[44px] bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] text-sm rounded-xl px-3 py-2"
            >
              <option value="">غير مسندة</option>
              <option v-for="tm in props.teamMembers" :key="tm.id" :value="tm.id">
                {{ tm.name }}
              </option>
            </select>
          </div>

          <button
            type="button"
            :disabled="props.isSummarizingAi"
            @click="emit('summarize'); isMobileActionsMenuOpen = false"
            class="w-full min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-start text-purple-700 dark:text-purple-200 hover:bg-purple-50 dark:hover:bg-purple-500/15 transition font-semibold cursor-pointer"
          >
            <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>{{ props.isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص بالذكاء الاصطناعي' }}</span>
          </button>

          <button
            v-if="props.otherBusinesses.length > 0 && !props.isReadOnly"
            type="button"
            @click="emit('open-transfer'); isMobileActionsMenuOpen = false"
            class="w-full min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-start text-indigo-700 dark:text-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 transition font-semibold cursor-pointer"
          >
            <ArrowLeftRight class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>تحويل لمتجر آخر</span>
          </button>
        </div>
      </div>
    </div>
  </header>
</template>
