<script setup>
defineProps({
  message: {
    type: [String, Array],
    default: '',
  },
});
</script>

<template>
  <div v-show="message">
    <p class="text-xs text-rose-400 mt-1">
      {{ Array.isArray(message) ? message[0] : message }}
    </p>
  </div>
</template>
