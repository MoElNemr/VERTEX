<script setup>
import BaseModal from '@/components/ui/BaseModal.vue';

defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  maxWidth: {
    type: String,
    default: '2xl',
  },
  closeable: {
    type: Boolean,
    default: true,
  },
});

const emit = defineEmits(['close']);
</script>

<template>
  <BaseModal :show="show" :max-width="maxWidth" :closeable="closeable" :padded="false" @close="emit('close')">
    <slot />
  </BaseModal>
</template>
