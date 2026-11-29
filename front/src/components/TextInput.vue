<script setup>
import { ref } from 'vue';
import BaseInput from '@/components/ui/BaseInput.vue';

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

const inputRef = ref(null);
defineExpose({ focus: () => inputRef.value?.focus() });
</script>

<template>
  <BaseInput ref="inputRef" v-model="model" :invalid="invalid" v-bind="$attrs" />
</template>
