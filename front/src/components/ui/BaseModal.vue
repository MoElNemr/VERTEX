<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  title: {
    type: String,
    default: '',
  },
  subtitle: {
    type: String,
    default: '',
  },
  maxWidth: {
    type: String,
    default: '2xl',
  },
  closeable: {
    type: Boolean,
    default: true,
  },
  padded: {
    type: Boolean,
    default: true,
  },
});

const emit = defineEmits(['close']);

const close = () => {
  if (props.closeable) {
    emit('close');
  }
};

const closeOnEscape = (e) => {
  if (e.key === 'Escape' && props.show) {
    close();
  }
};

onMounted(() => document.addEventListener('keydown', closeOnEscape));
onUnmounted(() => {
  document.removeEventListener('keydown', closeOnEscape);
  document.body.style.overflow = '';
});

watch(
  () => props.show,
  (val) => {
    document.body.style.overflow = val ? 'hidden' : '';
  },
  { immediate: true }
);

const maxWidthClass = computed(() => {
  return (
    {
      sm: 'sm:max-w-sm',
      md: 'sm:max-w-md',
      lg: 'sm:max-w-lg',
      xl: 'sm:max-w-xl',
      '2xl': 'sm:max-w-2xl',
      '3xl': 'sm:max-w-3xl',
      '4xl': 'sm:max-w-4xl',
      '5xl': 'sm:max-w-5xl',
      full: 'sm:max-w-full',
    }[props.maxWidth] || 'sm:max-w-2xl'
  );
});
</script>

<template>
  <Teleport to="body">
    <Transition
      enter-active-class="ease-out duration-200"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="ease-in duration-150"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-6 overflow-hidden"
        dir="rtl"
        aria-modal="true"
        role="dialog"
      >
        <div
          class="fixed inset-0 bg-[var(--scrim-overlay)] backdrop-blur-sm transition-opacity cursor-pointer"
          @click="close"
        />

        <Transition
          enter-active-class="ease-out duration-200"
          enter-from-class="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
          enter-to-class="opacity-100 translate-y-0 sm:scale-100"
          leave-active-class="ease-in duration-150"
          leave-from-class="opacity-100 translate-y-0 sm:scale-100"
          leave-to-class="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
        >
          <div
            v-if="show"
            class="relative z-10 w-full flex flex-col max-h-[90dvh] rounded-t-3xl sm:rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-[var(--text-primary)] shadow-[var(--shadow-modal)] transition-all overflow-hidden pb-safe"
            :class="maxWidthClass"
            @click.stop
          >
            <!-- Mobile sheet drag indicator -->
            <div class="sm:hidden flex justify-center pt-2.5 pb-1 shrink-0" aria-hidden="true">
              <span class="w-10 h-1 rounded-full bg-[var(--border-strong)]"></span>
            </div>

            <div
              v-if="title || $slots.header"
              class="flex items-center justify-between gap-3 px-4 py-3.5 sm:px-6 sm:py-4 border-b border-[var(--border-subtle)] shrink-0"
            >
              <slot name="header">
                <div class="min-w-0">
                  <h3 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">{{ title }}</h3>
                  <p v-if="subtitle" class="text-xs text-[var(--text-secondary)] mt-0.5 truncate">{{ subtitle }}</p>
                </div>
              </slot>
              <button
                v-if="closeable"
                type="button"
                @click="close"
                aria-label="إغلاق"
                class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
              >
                <X class="w-5 h-5" aria-hidden="true" />
              </button>
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain" :class="padded ? 'p-4 sm:p-6' : ''">
              <slot />
            </div>

            <div
              v-if="$slots.footer"
              class="px-4 py-3.5 sm:px-6 sm:py-4 border-t border-[var(--border-subtle)] bg-[var(--bg-elevated)]/60 shrink-0"
            >
              <slot name="footer" />
            </div>
          </div>
        </Transition>
      </div>
    </Transition>
  </Teleport>
</template>
