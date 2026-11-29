<script setup>
defineProps({
  padded: {
    type: Boolean,
    default: true,
  },
  interactive: {
    type: Boolean,
    default: false,
  },
  glass: {
    type: Boolean,
    default: false,
  },
});
</script>

<template>
  <div
    class="rounded-2xl border border-[var(--border-subtle)] shadow-[var(--shadow-card)]"
    :class="[
      glass ? 'bg-[var(--bg-surface-glass)] backdrop-blur-md' : 'bg-[var(--bg-surface)]',
      padded ? 'p-4 sm:p-6' : '',
      interactive ? 'transition-all duration-150 hover:border-[var(--border-strong)] hover:-translate-y-0.5' : '',
    ]"
  >
    <slot />
  </div>
</template>
