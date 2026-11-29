<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { Crown, LayoutDashboard, LogOut, Menu, X, ShieldAlert } from 'lucide-vue-next';

defineProps({
  health: {
    type: Object,
    default: () => ({}),
  },
});

const router = useRouter();
const authStore = useAuthStore();
const isMobileNavOpen = ref(false);

async function handleLogout() {
  isMobileNavOpen.value = false;
  await authStore.logout();
  router.replace({ name: 'admin.login' });
}
</script>

<template>
  <div class="h-full overflow-hidden flex bg-slate-950 text-slate-100 font-sans selection:bg-purple-600 selection:text-white" dir="rtl">
    <!-- Desktop Sidebar -->
    <aside class="hidden md:flex flex-col w-64 shrink-0 bg-slate-900/95 border-e border-slate-800/90 h-screen sticky top-0 z-30 select-none">
      <div class="p-4 border-b border-slate-800/80">
        <div class="flex items-center justify-between">
          <router-link :to="{ name: 'admin.overview' }" class="flex items-center gap-2.5 group">
            <div class="w-8 h-8 rounded-xl bg-purple-600/20 border border-purple-500/30 flex items-center justify-center text-purple-400">
              <Crown class="w-4 h-4 text-amber-400" />
            </div>
            <div>
              <span class="font-extrabold text-sm tracking-tight text-white block">VERTEX ROOT</span>
              <span class="text-[10px] font-mono text-purple-400 block -mt-0.5">Command Center</span>
            </div>
          </router-link>
          <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
            MASTER
          </span>
        </div>
      </div>

      <div class="flex-1 overflow-y-auto p-3 space-y-4 text-xs">
        <div class="space-y-1">
          <span class="px-2.5 text-[10px] font-mono font-semibold text-slate-500 uppercase tracking-wider block mb-1">
            إدارة المنصة
          </span>
          <router-link
            :to="{ name: 'admin.overview' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-bold bg-gradient-to-r from-purple-900/80 to-slate-900 text-white border border-purple-500/40 shadow-sm"
          >
            <LayoutDashboard class="w-4 h-4 shrink-0 text-purple-400" />
            <span>لوحة التحكم الرئيسية</span>
          </router-link>
        </div>

        <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800/80 text-[11px] space-y-2">
          <div class="flex items-center gap-1.5 text-slate-400 font-semibold">
            <ShieldAlert class="w-3.5 h-3.5 text-amber-400" />
            <span>منطقة سيادية</span>
          </div>
          <p class="text-[10px] text-slate-500 leading-relaxed">
            أنت الآن في لوحة المالك المعزولة. أي تعديل ينعكس مباشرة على قاعدة بيانات وخوادم المنصة.
          </p>
        </div>
      </div>

      <div class="p-3 border-t border-slate-800/80 bg-slate-900/60">
        <div class="flex items-center justify-between p-2 rounded-xl bg-slate-950/60 border border-slate-800 mb-2">
          <div class="flex items-center gap-2 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-purple-600/30 border border-purple-500/40 text-purple-300 flex items-center justify-center font-bold text-xs shrink-0">
              <Crown class="w-4 h-4 text-amber-400" />
            </div>
            <div class="min-w-0 text-start">
              <span class="font-bold text-xs text-white block truncate">{{ authStore.user?.name }}</span>
              <span class="text-[10px] text-amber-400 font-mono block truncate">Super Admin (مالك)</span>
            </div>
          </div>
        </div>

        <button
          type="button"
          @click="handleLogout"
          class="w-full flex items-center justify-center gap-2 py-2 px-3 rounded-lg text-xs font-bold text-rose-400 hover:bg-rose-500/10 border border-rose-500/20 transition cursor-pointer"
        >
          <LogOut class="w-3.5 h-3.5" />
          <span>تسجيل خروج الأدمن</span>
        </button>
      </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 min-h-0 h-full overflow-hidden">
      <header class="md:hidden flex items-center justify-between p-4 bg-slate-900 border-b border-slate-800 sticky top-0 z-40">
        <div class="flex items-center gap-2">
          <button
            type="button"
            @click="isMobileNavOpen = !isMobileNavOpen"
            class="p-1.5 rounded-lg bg-slate-800 text-slate-300 hover:text-white cursor-pointer"
          >
            <Menu v-if="!isMobileNavOpen" class="w-5 h-5" />
            <X v-else class="w-5 h-5" />
          </button>
          <span class="font-extrabold text-sm text-white">VERTEX ROOT</span>
        </div>

        <button
          type="button"
          @click="handleLogout"
          class="p-1.5 rounded-lg text-rose-400 hover:bg-rose-500/10 cursor-pointer"
        >
          <LogOut class="w-4 h-4" />
        </button>
      </header>

      <!-- Mobile Slide-Over Drawer -->
      <div v-if="isMobileNavOpen" class="md:hidden fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex">
        <div class="w-72 max-w-[82vw] bg-slate-900 border-e border-slate-800 h-full flex flex-col p-4 space-y-4">
          <div class="flex items-center justify-between border-b border-slate-800 pb-3">
            <div class="flex items-center gap-2">
              <div class="w-8 h-8 rounded-xl bg-purple-600/20 border border-purple-500/30 flex items-center justify-center text-purple-400">
                <Crown class="w-4 h-4 text-amber-400" />
              </div>
              <div>
                <span class="font-extrabold text-sm text-white block">VERTEX ROOT</span>
                <span class="text-[10px] font-mono text-purple-400 block -mt-0.5">Command Center</span>
              </div>
            </div>
            <button
              type="button"
              @click="isMobileNavOpen = false"
              class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 cursor-pointer"
            >
              <X class="w-5 h-5" />
            </button>
          </div>

          <div class="flex-1 overflow-y-auto space-y-3 text-xs">
            <router-link
              :to="{ name: 'admin.overview' }"
              @click="isMobileNavOpen = false"
              class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg font-bold bg-purple-600/20 text-white border border-purple-500/30"
            >
              <LayoutDashboard class="w-4 h-4 text-purple-400" />
              <span>لوحة التحكم الرئيسية</span>
            </router-link>

            <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800/80 text-[11px] space-y-1.5">
              <div class="flex items-center gap-1.5 text-slate-300 font-semibold">
                <ShieldAlert class="w-3.5 h-3.5 text-amber-400" />
                <span>{{ authStore.user?.name }}</span>
              </div>
              <p class="text-[10px] text-slate-500">Super Admin — صلاحيات كاملة</p>
            </div>
          </div>

          <button
            type="button"
            @click="handleLogout"
            class="w-full flex items-center justify-center gap-2 py-2.5 px-3 rounded-lg text-xs font-bold text-rose-400 hover:bg-rose-500/10 border border-rose-500/20 cursor-pointer"
          >
            <LogOut class="w-4 h-4" />
            <span>تسجيل خروج الأدمن</span>
          </button>
        </div>
        <div class="flex-1" @click="isMobileNavOpen = false"></div>
      </div>

      <main class="flex-1 overflow-y-auto p-4 md:p-6">
        <slot />
      </main>
    </div>
  </div>
</template>
