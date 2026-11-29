<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
  type: [String, Number],
  default: '',
});

defineProps({
  invalid: {
    type: Boolean,
    default: false,
  },
});

const input = ref(null);

onMounted(() => {
  if (input.value && input.value.hasAttribute('autofocus')) {
    input.value.focus();
  }
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
  <input
    ref="input"
    v-model="model"
    class="w-full min-h-[44px] rounded-xl border bg-[var(--bg-input)] px-3.5 py-2.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] shadow-xs transition-colors focus:outline-none focus:ring-2"
    :class="
      invalid
        ? 'border-rose-500 focus:border-rose-500 focus:ring-rose-500/20'
        : 'border-[var(--border-strong)] focus:border-[var(--accent-primary)] focus:ring-[var(--accent-soft)]'
    "
  />
</template>
