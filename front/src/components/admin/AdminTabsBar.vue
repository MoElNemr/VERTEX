<script setup>
defineProps({
  tabs: {
    type: Array,
    required: true,
  },
  modelValue: {
    type: String,
    required: true,
  },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
  <div class="flex items-center gap-1.5 overflow-x-auto pb-1 border-b border-[var(--border-subtle)]" role="tablist">
    <button
      v-for="tab in tabs"
      :key="tab.id"
      type="button"
      role="tab"
      :aria-selected="modelValue === tab.id"
      @click="emit('update:modelValue', tab.id)"
      class="relative min-h-[44px] inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs sm:text-sm font-semibold border transition shrink-0 cursor-pointer whitespace-nowrap"
      :class="modelValue === tab.id
        ? 'bg-[var(--accent-primary)] text-white border-[var(--accent-primary)] shadow-sm shadow-indigo-500/20'
        : 'bg-[var(--bg-surface)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)] hover:border-[var(--border-strong)] hover:bg-[var(--bg-elevated)]'"
    >
      <component v-if="tab.icon" :is="tab.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
      <span>{{ tab.label }}</span>
      <span
        v-if="tab.badge !== undefined && tab.badge !== null"
        class="px-1.5 py-0.5 rounded-full text-[11px] font-mono leading-none"
        :class="modelValue === tab.id ? 'bg-white/20 text-white' : 'bg-[var(--bg-elevated)] text-[var(--text-primary)]'"
        dir="ltr"
      >
        {{ tab.badge }}
      </span>
      <span
        v-if="tab.dirty"
        class="w-2.5 h-2.5 rounded-full bg-amber-400 ring-2 ring-amber-400/35 animate-pulse shrink-0"
        title="توجد تعديلات غير محفوظة"
        aria-label="توجد تعديلات غير محفوظة"
      />
    </button>
  </div>
</template>
