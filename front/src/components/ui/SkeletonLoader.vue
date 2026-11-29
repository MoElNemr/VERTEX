<script setup>
defineProps({
  rows: {
    type: Number,
    default: 3,
  },
});
</script>

<template>
  <div class="space-y-3" aria-busy="true" aria-label="جاري التحميل">
    <div
      v-for="i in rows"
      :key="i"
      class="rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] p-4 sm:p-5 animate-pulse space-y-3"
    >
      <div class="flex items-center justify-between gap-3">
        <div class="h-4 w-1/3 rounded-lg bg-[var(--bg-elevated)]"></div>
        <div class="h-6 w-20 rounded-full bg-[var(--bg-elevated)]"></div>
      </div>
      <div class="h-3.5 w-2/3 rounded-lg bg-[var(--bg-elevated)]"></div>
    </div>
  </div>
</template>
