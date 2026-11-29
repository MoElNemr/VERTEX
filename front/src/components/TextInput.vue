<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
  type: [String, Number],
  default: '',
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
    class="rounded-xl border border-slate-700 bg-slate-950 text-slate-100 placeholder-slate-500 shadow-sm focus:border-blue-500 focus:ring-blue-500"
  />
</template>
