<script setup>
import BaseButton from '@/components/ui/BaseButton.vue';

defineProps({
  type: {
    type: String,
    default: 'button',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
});
</script>

<template>
  <BaseButton :type="type" variant="secondary" size="md" :disabled="disabled" :loading="loading">
    <slot />
  </BaseButton>
</template>
