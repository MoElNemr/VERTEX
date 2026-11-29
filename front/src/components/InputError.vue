<script setup>
defineProps({
  message: {
    type: [String, Array],
    default: '',
  },
});
</script>

<template>
  <div v-show="message" role="alert" aria-live="polite">
    <p class="text-xs font-medium text-rose-600 dark:text-rose-400 mt-1.5 leading-relaxed">
      {{ Array.isArray(message) ? message[0] : message }}
    </p>
  </div>
</template>
