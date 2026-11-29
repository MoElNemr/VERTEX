<script setup>
import { computed } from 'vue';
import { Sun, Moon, Monitor } from 'lucide-vue-next';
import { useThemeStore } from '@/stores/theme';

const props = defineProps({
  variant: {
    type: String,
    default: 'compact',
    validator: (v) => ['compact', 'segmented'].includes(v),
  },
});

const themeStore = useThemeStore();

const options = [
  { value: 'light', label: 'فاتح', icon: Sun },
  { value: 'dark', label: 'داكن', icon: Moon },
  { value: 'system', label: 'تلقائي', icon: Monitor },
];

const toggleLabel = computed(() =>
  themeStore.isDark ? 'التبديل إلى الوضع الفاتح' : 'التبديل إلى الوضع الداكن'
);
</script>

<template>
  <button
    v-if="variant === 'compact'"
    type="button"
    @click="themeStore.toggle()"
    :aria-label="toggleLabel"
    :title="toggleLabel"
    class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition-all duration-150 active:scale-[0.98] cursor-pointer shrink-0"
  >
    <Sun v-if="themeStore.isDark" class="w-5 h-5 text-amber-400" aria-hidden="true" />
    <Moon v-else class="w-5 h-5 text-indigo-600" aria-hidden="true" />
  </button>

  <div
    v-else
    class="grid grid-cols-3 gap-1 p-1 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]"
    role="group"
    aria-label="اختيار المظهر"
  >
    <button
      v-for="opt in options"
      :key="opt.value"
      type="button"
      @click="themeStore.setMode(opt.value)"
      :aria-pressed="themeStore.mode === opt.value"
      class="min-h-[44px] sm:min-h-[38px] flex items-center justify-center gap-1.5 px-2 rounded-lg text-xs font-semibold transition-all duration-150 cursor-pointer"
      :class="
        themeStore.mode === opt.value
          ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs'
          : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'
      "
    >
      <component :is="opt.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
      <span>{{ opt.label }}</span>
    </button>
  </div>
</template>
