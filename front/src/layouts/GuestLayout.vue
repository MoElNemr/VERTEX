<script setup>
import ApplicationLogo from '@/components/ApplicationLogo.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import { ArrowRight, ShieldCheck, Zap } from 'lucide-vue-next';
import { isNativePlatform } from '@/services/platform';

const isNative = isNativePlatform();
</script>

<template>
  <div
    class="min-h-dvh-screen flex flex-col justify-center items-center bg-[var(--bg-canvas)] text-[var(--text-primary)] relative overflow-x-hidden p-4 sm:p-6 pt-safe pb-safe selection:bg-indigo-600 selection:text-white font-sans"
    dir="rtl"
  >
    <div
      class="absolute inset-0 bg-[linear-gradient(to_right,var(--grid-line)_1px,transparent_1px),linear-gradient(to_bottom,var(--grid-line)_1px,transparent_1px)] bg-[size:3rem_3rem] pointer-events-none"
      aria-hidden="true"
    ></div>
    <div
      class="absolute -top-32 start-1/2 -translate-x-1/2 w-80 sm:w-96 h-80 sm:h-96 bg-indigo-500/12 dark:bg-indigo-600/20 rounded-full blur-[120px] pointer-events-none"
      aria-hidden="true"
    ></div>
    <div
      class="absolute -bottom-32 end-4 sm:end-10 w-80 sm:w-96 h-80 sm:h-96 bg-purple-500/10 dark:bg-purple-600/15 rounded-full blur-[140px] pointer-events-none"
      aria-hidden="true"
    ></div>

    <div
      class="w-full max-w-md flex items-center gap-3 mb-5 z-10"
      :class="isNative ? 'justify-end' : 'justify-between'"
    >
      <router-link
        v-if="!isNative"
        :to="{ name: 'welcome' }"
        class="inline-flex items-center gap-2 min-h-[44px] px-3 py-2 -ms-2 rounded-xl text-sm font-semibold text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition group"
      >
        <ArrowRight class="w-4 h-4 group-hover:translate-x-0.5 transition shrink-0" aria-hidden="true" />
        <span>العودة للرئيسية</span>
      </router-link>

      <div class="flex items-center gap-2 shrink-0">
        <span
          dir="ltr"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-mono font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 shrink-0"
        >
          <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" aria-hidden="true"></span>
          <span>Vertex Cloud</span>
        </span>
        <ThemeToggle variant="compact" />
      </div>
    </div>

    <div class="mb-6 text-center z-10">
      <component
        :is="isNative ? 'div' : 'router-link'"
        v-bind="isNative ? {} : { to: { name: 'welcome' } }"
        class="inline-flex items-center gap-3 group"
      >
        <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shadow-sm group-hover:scale-105 transition">
          <ApplicationLogo class="h-6 w-auto fill-current" />
        </div>
        <div class="text-start" dir="ltr">
          <span class="font-extrabold text-lg text-[var(--text-primary)] block leading-tight">VERTEX</span>
          <span class="text-xs font-mono text-[var(--text-secondary)] block">Omnichannel Cloud</span>
        </div>
      </component>
    </div>

    <div class="w-full max-w-md rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] p-5 sm:p-8 z-10 relative overflow-hidden">
      <div class="absolute top-0 inset-x-0 h-0.5 bg-gradient-to-r from-transparent via-indigo-500/70 to-transparent" aria-hidden="true"></div>
      <slot />
    </div>

    <div class="mt-6 text-center text-[var(--text-secondary)] text-xs z-10 flex flex-wrap items-center justify-center gap-4">
      <span class="flex items-center gap-1.5">
        <ShieldCheck class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
        <span>تشفير آمن للبيانات</span>
      </span>
      <span class="text-[var(--text-muted)]" aria-hidden="true">•</span>
      <span class="flex items-center gap-1.5">
        <Zap class="w-4 h-4 text-amber-500 dark:text-amber-400 shrink-0" aria-hidden="true" />
        <span>سرعة استجابة فورية</span>
      </span>
    </div>
  </div>
</template>
