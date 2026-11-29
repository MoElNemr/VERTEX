<script setup>
import { computed } from 'vue';

const emit = defineEmits(['update:checked']);

const props = defineProps({
  checked: {
    type: [Array, Boolean],
    required: true,
  },
  value: {
    default: null,
  },
});

const proxyChecked = computed({
  get() {
    return props.checked;
  },
  set(val) {
    emit('update:checked', val);
  },
});
</script>

<template>
  <input
    v-model="proxyChecked"
    type="checkbox"
    :value="value"
    class="w-5 h-5 rounded-md border-[var(--border-strong)] bg-[var(--bg-input)] text-indigo-600 dark:text-indigo-500 shadow-xs focus:ring-2 focus:ring-[var(--accent-soft)] focus:ring-offset-0 cursor-pointer shrink-0"
  />
</template>
