<script setup>
defineProps({
  title: {
    type: String,
    required: true,
  },
  description: {
    type: String,
    default: '',
  },
});
</script>

<template>
  <div class="flex flex-col items-center justify-center text-center px-6 py-12 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)]">
    <div v-if="$slots.icon" class="w-12 h-12 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--text-secondary)] mb-3">
      <slot name="icon" />
    </div>
    <h3 class="text-base font-semibold text-[var(--text-primary)]">{{ title }}</h3>
    <p v-if="description" class="text-sm text-[var(--text-secondary)] mt-1 max-w-md leading-relaxed">
      {{ description }}
    </p>
    <div v-if="$slots.action" class="mt-4">
      <slot name="action" />
    </div>
  </div>
</template>
