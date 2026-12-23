<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import {
  Crown,
  LayoutDashboard,
  Users,
  CreditCard,
  KeyRound,
  Server,
  ShieldCheck,
  LogOut,
  Menu,
  X,
} from 'lucide-vue-next';

defineProps({
  health: {
    type: Object,
    default: () => ({}),
  },
});

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const isMobileNavOpen = ref(false);

const navItems = [
  { name: 'admin.overview', label: 'نظرة عامة', icon: LayoutDashboard },
  { name: 'admin.tenants', label: 'المستخدمون والمتاجر', icon: Users },
  { name: 'admin.finance', label: 'المالية والاشتراكات', icon: CreditCard },
  { name: 'admin.integrations', label: 'التكاملات والمفاتيح', icon: KeyRound },
  { name: 'admin.operations', label: 'العمليات والخوادم', icon: Server },
  { name: 'admin.security', label: 'الأمان والنظام', icon: ShieldCheck },
];

function isActive(name) {
  return route.name === name;
}

async function handleLogout() {
  isMobileNavOpen.value = false;
  await authStore.logout();
  router.replace({ name: 'admin.login' });
}
</script>

<template>
  <div class="h-dvh-screen overflow-hidden flex bg-[var(--bg-canvas)] text-[var(--text-primary)] font-sans selection:bg-indigo-600 selection:text-white" dir="rtl">
    <!-- Desktop Sidebar -->
    <aside class="hidden md:flex flex-col w-64 shrink-0 bg-[var(--bg-surface)] border-e border-[var(--border-subtle)] h-full sticky top-0 z-30 select-none">
      <div class="p-4 border-b border-[var(--border-subtle)]">
        <div class="flex items-center justify-between gap-2">
          <router-link :to="{ name: 'admin.overview' }" class="flex items-center gap-2.5 group min-w-0">
            <div class="w-9 h-9 rounded-xl bg-purple-50 dark:bg-purple-500/15 border border-purple-200 dark:border-purple-500/35 flex items-center justify-center shrink-0">
              <Crown class="w-4 h-4 text-amber-500 dark:text-amber-400" aria-hidden="true" />
            </div>
            <div dir="ltr" class="min-w-0">
              <span class="font-extrabold text-sm text-[var(--text-primary)] block leading-tight">VERTEX ROOT</span>
              <span class="text-xs font-mono text-indigo-600 dark:text-indigo-400 block leading-tight">Command Center</span>
            </div>
          </router-link>
          <BaseBadge tone="warning" size="sm" dir="ltr">MASTER</BaseBadge>
        </div>
      </div>

      <nav class="flex-1 overflow-y-auto p-3 space-y-1" aria-label="قائمة الإدارة العليا">
        <span class="px-3 text-xs font-semibold text-[var(--text-muted)] block mb-1.5">
          مركز القيادة
        </span>
        <router-link
          v-for="item in navItems"
          :key="item.name"
          :to="{ name: item.name }"
          class="min-h-[44px] flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition"
          :class="isActive(item.name)
            ? 'bg-[var(--accent-primary)] text-white shadow-sm shadow-indigo-500/20'
            : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
        >
          <component :is="item.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span class="truncate">{{ item.label }}</span>
        </router-link>
      </nav>

      <div class="p-3 border-t border-[var(--border-subtle)] bg-[var(--bg-surface)] space-y-2.5">
        <ThemeToggle variant="segmented" />

        <div
          class="flex items-center justify-between gap-2 p-2 rounded-xl bg-[var(--bg-elevated)] border transition"
          :class="isActive('admin.account') ? 'border-[var(--accent-primary)] ring-1 ring-[var(--accent-primary)]/25' : 'border-[var(--border-subtle)]'"
        >
          <router-link
            :to="{ name: 'admin.account' }"
            class="flex items-center gap-2.5 min-w-0 flex-1 hover:opacity-90 transition"
          >
            <div class="w-8 h-8 rounded-lg bg-purple-100 dark:bg-purple-500/20 border border-purple-200 dark:border-purple-500/35 flex items-center justify-center shrink-0">
              <Crown class="w-4 h-4 text-amber-600 dark:text-amber-400" aria-hidden="true" />
            </div>
            <div class="min-w-0 text-start">
              <span class="font-bold text-xs text-[var(--text-primary)] block truncate">{{ authStore.user?.name }}</span>
              <span class="text-xs text-[var(--text-secondary)] block truncate">الحساب الشخصي</span>
            </div>
          </router-link>

          <button
            type="button"
            @click="handleLogout"
            aria-label="تسجيل الخروج"
            title="تسجيل الخروج"
            class="min-w-[40px] min-h-[40px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition cursor-pointer shrink-0"
          >
            <LogOut class="w-4 h-4" aria-hidden="true" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 min-h-0 h-full overflow-hidden">
      <header class="md:hidden bg-[var(--bg-surface-glass)] backdrop-blur-xl border-b border-[var(--border-subtle)] sticky top-0 z-40 pt-safe">
        <div class="h-14 flex items-center justify-between px-3 gap-2">
          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="isMobileNavOpen = !isMobileNavOpen"
              aria-label="فتح قائمة الإدارة"
              :aria-expanded="isMobileNavOpen"
              class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-subtle)] cursor-pointer"
            >
              <Menu v-if="!isMobileNavOpen" class="w-5 h-5" aria-hidden="true" />
              <X v-else class="w-5 h-5" aria-hidden="true" />
            </button>
            <span dir="ltr" class="font-extrabold text-sm text-[var(--text-primary)]">VERTEX ROOT</span>
          </div>

          <div class="flex items-center gap-2">
            <ThemeToggle variant="compact" />
            <button
              type="button"
              @click="handleLogout"
              aria-label="تسجيل الخروج"
              class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 cursor-pointer"
            >
              <LogOut class="w-5 h-5" aria-hidden="true" />
            </button>
          </div>
        </div>
      </header>

      <!-- Mobile Slide-Over Drawer -->
      <div
        v-if="isMobileNavOpen"
        class="md:hidden fixed inset-0 z-50 bg-[var(--scrim-overlay)] backdrop-blur-sm flex"
        role="dialog"
        aria-modal="true"
        aria-label="قائمة الإدارة العليا"
      >
        <div class="w-80 max-w-[85vw] bg-[var(--bg-surface)] border-e border-[var(--border-subtle)] h-full flex flex-col p-4 pt-safe pb-safe ps-safe space-y-4">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <div class="flex items-center gap-2.5">
              <div class="w-9 h-9 rounded-xl bg-purple-50 dark:bg-purple-500/15 border border-purple-200 dark:border-purple-500/35 flex items-center justify-center">
                <Crown class="w-4 h-4 text-amber-500 dark:text-amber-400" aria-hidden="true" />
              </div>
              <div dir="ltr">
                <span class="font-extrabold text-sm text-[var(--text-primary)] block leading-tight">VERTEX ROOT</span>
                <span class="text-xs font-mono text-indigo-600 dark:text-indigo-400 block leading-tight">Command Center</span>
              </div>
            </div>
            <button
              type="button"
              @click="isMobileNavOpen = false"
              aria-label="إغلاق القائمة"
              class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] cursor-pointer"
            >
              <X class="w-5 h-5" aria-hidden="true" />
            </button>
          </div>

          <nav class="flex-1 overflow-y-auto space-y-1.5" aria-label="روابط الإدارة">
            <router-link
              v-for="item in navItems"
              :key="'m-' + item.name"
              :to="{ name: item.name }"
              @click="isMobileNavOpen = false"
              class="min-h-[44px] flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition"
              :class="isActive(item.name)
                ? 'bg-[var(--accent-primary)] text-white'
                : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <component :is="item.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ item.label }}</span>
            </router-link>
          </nav>

          <ThemeToggle variant="segmented" />

          <div
            class="flex items-center justify-between gap-2 p-2 rounded-xl bg-[var(--bg-elevated)] border"
            :class="isActive('admin.account') ? 'border-[var(--accent-primary)]' : 'border-[var(--border-subtle)]'"
          >
            <router-link
              :to="{ name: 'admin.account' }"
              @click="isMobileNavOpen = false"
              class="flex items-center gap-2.5 min-w-0 flex-1"
            >
              <div class="w-8 h-8 rounded-lg bg-purple-100 dark:bg-purple-500/20 border border-purple-200 dark:border-purple-500/35 flex items-center justify-center shrink-0">
                <Crown class="w-4 h-4 text-amber-600 dark:text-amber-400" aria-hidden="true" />
              </div>
              <div class="min-w-0 text-start">
                <span class="font-bold text-xs text-[var(--text-primary)] block truncate">{{ authStore.user?.name }}</span>
                <span class="text-xs text-[var(--text-secondary)] block truncate">الحساب الشخصي</span>
              </div>
            </router-link>

            <button
              type="button"
              @click="handleLogout"
              aria-label="تسجيل الخروج"
              title="تسجيل الخروج"
              class="min-w-[40px] min-h-[40px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition cursor-pointer shrink-0"
            >
              <LogOut class="w-4 h-4" aria-hidden="true" />
            </button>
          </div>
        </div>
        <div class="flex-1" @click="isMobileNavOpen = false"></div>
      </div>

      <main class="flex-1 min-h-0 overflow-y-auto p-4 md:p-6 pb-safe">
        <slot />
      </main>
    </div>
  </div>
</template>
