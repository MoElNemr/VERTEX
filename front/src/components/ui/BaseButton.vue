<script setup>
import { computed } from 'vue';
import { Loader2 } from 'lucide-vue-next';

const props = defineProps({
  variant: {
    type: String,
    default: 'primary',
    validator: (v) => ['primary', 'secondary', 'ghost', 'danger', 'soft'].includes(v),
  },
  size: {
    type: String,
    default: 'md',
    validator: (v) => ['sm', 'md', 'lg'].includes(v),
  },
  type: {
    type: String,
    default: 'button',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  block: {
    type: Boolean,
    default: false,
  },
});

const variantClass = computed(() => {
  switch (props.variant) {
    case 'secondary':
      return 'bg-[var(--bg-surface)] hover:bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-strong)] shadow-xs';
    case 'ghost':
      return 'bg-transparent hover:bg-[var(--bg-elevated)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent';
    case 'danger':
      return 'bg-rose-600 hover:bg-rose-500 active:bg-rose-700 text-white border border-rose-600/30 shadow-sm shadow-rose-500/20';
    case 'soft':
      return 'bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-300 dark:border-indigo-500/30';
    case 'primary':
    default:
      return 'bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white border border-transparent shadow-sm shadow-indigo-500/25';
  }
});

const sizeClass = computed(() => {
  switch (props.size) {
    case 'sm':
      return 'min-h-[44px] sm:min-h-[38px] px-3.5 py-2 text-sm gap-2';
    case 'lg':
      return 'min-h-[48px] px-5 py-3 text-sm sm:text-base gap-2';
    case 'md':
    default:
      return 'min-h-[44px] px-4 py-2.5 text-sm gap-2';
  }
});
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    class="inline-flex items-center justify-center rounded-xl font-semibold transition-all duration-150 active:scale-[0.98] select-none cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100 whitespace-nowrap"
    :class="[variantClass, sizeClass, block ? 'w-full' : '']"
  >
    <Loader2 v-if="loading" class="w-4 h-4 animate-spin shrink-0" aria-hidden="true" />
    <slot />
  </button>
</template>
