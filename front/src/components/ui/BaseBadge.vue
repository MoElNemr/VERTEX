<script setup>
import { computed } from 'vue';

const props = defineProps({
  tone: {
    type: String,
    default: 'neutral',
    validator: (v) => ['neutral', 'primary', 'success', 'warning', 'danger', 'purple', 'cyan', 'sky'].includes(v),
  },
  dot: {
    type: Boolean,
    default: false,
  },
  pulse: {
    type: Boolean,
    default: false,
  },
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['sm', 'md'].includes(v),
  },
});

const toneClasses = computed(() => {
  switch (props.tone) {
    case 'primary':
      return {
        wrap: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
        dot: 'bg-indigo-500 dark:bg-indigo-400',
      };
    case 'success':
      return {
        wrap: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        dot: 'bg-emerald-500 dark:bg-emerald-400',
      };
    case 'warning':
      return {
        wrap: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
        dot: 'bg-amber-500 dark:bg-amber-400',
      };
    case 'danger':
      return {
        wrap: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
        dot: 'bg-rose-500 dark:bg-rose-400',
      };
    case 'purple':
      return {
        wrap: 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-500/30',
        dot: 'bg-purple-500 dark:bg-purple-400',
      };
    case 'cyan':
    case 'sky':
      return {
        wrap: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30',
        dot: 'bg-sky-500 dark:bg-sky-400',
      };
    case 'neutral':
    default:
      return {
        wrap: 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]',
        dot: 'bg-[var(--text-muted)]',
      };
  }
});
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full border font-semibold whitespace-nowrap text-xs"
    :class="[
      toneClasses.wrap,
      size === 'md' ? 'px-3 py-1' : 'px-2.5 py-0.5',
    ]"
  >
    <span
      v-if="dot"
      class="w-2 h-2 rounded-full shrink-0"
      :class="[toneClasses.dot, pulse ? 'animate-pulse' : '']"
      aria-hidden="true"
    />
    <slot />
  </span>
</template>
