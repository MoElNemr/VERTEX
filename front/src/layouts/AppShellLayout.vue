<script setup>
import { ref, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useBusinessStore } from '@/stores/business';
import { showToast } from '@/services/notifications';
import ApplicationLogo from '@/components/ApplicationLogo.vue';
import {
  LayoutDashboard,
  Inbox,
  Users,
  Store,
  Radio,
  ShieldCheck,
  Sparkles,
  ChevronDown,
  Check,
  ArrowUpRight,
  Loader2,
  Menu,
  X,
  LogOut,
  Crown,
  PanelRightClose,
  PanelRightOpen,
  BookOpen,
} from 'lucide-vue-next';

const props = defineProps({
  fullHeight: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['business-switched']);

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const businessStore = useBusinessStore();

const isSidebarCollapsed = ref(
  typeof window !== 'undefined' ? localStorage.getItem('vertex_sidebar_collapsed') === 'true' : false
);
const isMobileNavOpen = ref(false);
const isBusinessDropdownOpen = ref(false);

const currentBusiness = computed(() => authStore.currentBusiness);
const businesses = computed(() => authStore.businesses || []);
const quota = computed(() => authStore.messageQuota);
const switchingBusinessId = computed(() => businessStore.switchingId);

function toggleSidebar() {
  isSidebarCollapsed.value = !isSidebarCollapsed.value;
  if (typeof window !== 'undefined') {
    localStorage.setItem('vertex_sidebar_collapsed', isSidebarCollapsed.value ? 'true' : 'false');
  }
}

function isRouteActive(namePrefix) {
  return String(route.name || '').startsWith(namePrefix);
}

async function handleSwitchBusiness(id) {
  if (switchingBusinessId.value) return;
  isBusinessDropdownOpen.value = false;
  isMobileNavOpen.value = false;
  try {
    await businessStore.switchBusiness(id);
    showToast(`تم التحويل إلى متجر ${authStore.currentBusiness?.name || ''}`, 'success');
    emit('business-switched', id);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تبديل المتجر.', 'error');
  }
}

async function handleLogout() {
  isMobileNavOpen.value = false;
  await authStore.logout();
  router.replace({ name: 'login' });
}
</script>

<template>
  <div
    class="flex bg-slate-950 text-slate-100 font-sans"
    :class="fullHeight ? 'h-screen h-[100dvh] overflow-hidden' : 'min-h-screen'"
  >
    <!-- Desktop Sidebar -->
    <aside
      class="hidden md:flex flex-col shrink-0 bg-slate-900/95 border-e border-slate-800/90 h-screen sticky top-0 z-30 select-none transition-all duration-300 ease-in-out"
      :class="isSidebarCollapsed ? 'w-0 border-transparent opacity-0 overflow-hidden pointer-events-none' : 'w-64'"
    >
      <div class="p-4 border-b border-slate-800/80">
        <div class="flex items-center justify-between">
          <router-link :to="{ name: 'dashboard' }" class="flex items-center gap-2.5 group">
            <ApplicationLogo class="h-7 w-auto fill-current text-blue-500 transition group-hover:scale-105" />
            <div>
              <span class="font-extrabold text-sm tracking-tight text-white block">VERTEX</span>
              <span class="text-[10px] font-mono text-slate-400 block -mt-0.5">Marketing Cloud</span>
            </div>
          </router-link>

          <div class="flex items-center gap-1.5">
            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-blue-500/10 text-blue-400 border border-blue-500/20">
              v2.4
            </span>
            <button
              type="button"
              @click="toggleSidebar"
              class="p-1 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer"
              title="إخفاء القائمة الجانبية"
            >
              <PanelRightClose class="w-4 h-4" />
            </button>
          </div>
        </div>

        <!-- Business Switcher -->
        <div v-if="businesses.length > 0" class="mt-3 relative">
          <button
            type="button"
            @click="isBusinessDropdownOpen = !isBusinessDropdownOpen"
            class="w-full flex items-center justify-between p-2 rounded-xl bg-slate-950/80 border border-slate-800 hover:border-slate-700 transition cursor-pointer text-start"
            :class="{ 'ring-1 ring-blue-500/50 border-blue-500/80': isBusinessDropdownOpen }"
          >
            <div class="flex items-center gap-2 min-w-0">
              <span class="w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
              <span class="text-xs font-bold text-slate-200 truncate">
                {{ currentBusiness ? currentBusiness.name : 'اختر المتجر' }}
              </span>
            </div>
            <Loader2 v-if="switchingBusinessId" class="w-3.5 h-3.5 text-blue-400 animate-spin shrink-0" />
            <ChevronDown
              v-else
              class="w-3.5 h-3.5 text-slate-400 transition shrink-0"
              :class="{ 'rotate-180': isBusinessDropdownOpen }"
            />
          </button>

          <div
            v-if="isBusinessDropdownOpen"
            class="fixed inset-0 z-40"
            @click="isBusinessDropdownOpen = false"
          ></div>

          <div
            v-if="isBusinessDropdownOpen"
            class="absolute z-50 mt-1.5 w-full rounded-xl bg-slate-900 border border-slate-700 shadow-2xl p-1.5 start-0 overflow-hidden"
          >
            <div class="px-2 py-1 text-[10px] font-mono font-semibold text-slate-400 uppercase tracking-wider border-b border-slate-800">
              المتاجر التابعة لك
            </div>
            <div class="max-h-48 overflow-y-auto p-1 space-y-1">
              <button
                v-for="b in businesses"
                :key="b.id"
                type="button"
                @click="handleSwitchBusiness(b.id)"
                class="w-full flex items-center justify-between p-1.5 rounded-lg text-xs transition cursor-pointer text-start"
                :class="currentBusiness?.id === b.id ? 'bg-blue-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-800'"
              >
                <span class="truncate">{{ b.name }}</span>
                <Check v-if="currentBusiness?.id === b.id" class="w-3.5 h-3.5 shrink-0" />
              </button>
            </div>
            <div v-if="authStore.isOwner" class="pt-1 mt-1 border-t border-slate-800">
              <router-link
                :to="{ name: 'businesses.index' }"
                @click="isBusinessDropdownOpen = false"
                class="w-full flex items-center justify-between px-2 py-1 text-[11px] font-semibold text-blue-400 hover:text-blue-300"
              >
                <span>إدارة كافة المتاجر</span>
                <ArrowUpRight class="w-3 h-3" />
              </router-link>
            </div>
          </div>
        </div>
      </div>

      <!-- Navigation Links -->
      <div class="flex-1 overflow-y-auto p-3 space-y-5 text-xs">
        <div class="space-y-1">
          <span class="px-2.5 text-[10px] font-mono font-semibold text-slate-500 uppercase tracking-wider block mb-1">
            التسويق والأداء
          </span>
          <router-link
            :to="{ name: 'dashboard' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('dashboard') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <LayoutDashboard class="w-4 h-4 shrink-0" />
            <span>لوحة المؤشرات</span>
          </router-link>
        </div>

        <div class="space-y-1">
          <span class="px-2.5 text-[10px] font-mono font-semibold text-slate-500 uppercase tracking-wider block mb-1">
            صندوق المحادثات
          </span>
          <router-link
            :to="{ name: 'inbox.index' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('inbox') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <Inbox class="w-4 h-4 shrink-0" />
            <span>صندوق الوارد الموحد</span>
          </router-link>

          <router-link
            :to="{ name: 'contacts.index' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('contacts') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <Users class="w-4 h-4 shrink-0" />
            <span>سجل جهات الاتصال</span>
          </router-link>
        </div>

        <div class="space-y-1">
          <span class="px-2.5 text-[10px] font-mono font-semibold text-slate-500 uppercase tracking-wider block mb-1">
            الإعدادات والربط
          </span>

          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id } }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('channels') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <Radio class="w-4 h-4 shrink-0" />
            <span>قنوات التواصل</span>
          </router-link>

          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'businesses.index' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('businesses') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <Store class="w-4 h-4 shrink-0" />
            <span>إدارة المتاجر</span>
          </router-link>

          <router-link
            v-if="authStore.canManageTeam"
            :to="{ name: 'team.index' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('team') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <ShieldCheck class="w-4 h-4 shrink-0" />
            <span>فريق العمل</span>
          </router-link>

          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id }, query: { tab: 'ai' } }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="route.query?.tab === 'ai' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <Sparkles class="w-4 h-4 shrink-0 text-amber-400" />
            <span>المساعد الذكي (AI)</span>
          </router-link>

          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'subscription.index' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('subscription') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <Crown class="w-4 h-4 shrink-0 text-amber-400" />
            <span>الباقة والاشتراك</span>
          </router-link>

          <router-link
            :to="{ name: 'guide.index' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-medium transition"
            :class="isRouteActive('guide') ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60'"
          >
            <BookOpen class="w-4 h-4 shrink-0 text-sky-400" />
            <span>دليل الاستخدام</span>
          </router-link>

          <router-link
            v-if="authStore.isSuperAdmin"
            :to="{ name: 'admin.overview' }"
            class="flex items-center gap-2.5 px-3 py-2 rounded-lg font-bold text-amber-400 hover:bg-amber-500/10 border border-amber-500/30 transition"
          >
            <Crown class="w-4 h-4 shrink-0" />
            <span>لوحة الإدارة العليا</span>
          </router-link>
        </div>
      </div>

      <!-- Dual Quota Bars (Regular + AI) -->
      <div v-if="quota" class="p-3 border-t border-slate-800/80 bg-slate-950/40 text-[11px] space-y-2.5">
        <div>
          <div class="flex items-center justify-between mb-1">
            <span class="text-slate-400 font-medium">كوتة الرسائل الشهرية</span>
            <span class="font-mono font-bold text-white" dir="ltr">
              {{ quota.is_unlimited ? 'غير محدودة' : `${quota.used} / ${quota.limit || 0}` }}
            </span>
          </div>
          <div v-if="!quota.is_unlimited" class="w-full bg-slate-800 h-1.5 rounded-full overflow-hidden">
            <div
              class="h-full rounded-full transition-all duration-300"
              :class="(quota.used / (quota.limit || 1)) >= 0.9 ? 'bg-rose-500' : 'bg-blue-500'"
              :style="{ width: Math.min(100, Math.round((quota.used / (quota.limit || 1)) * 100)) + '%' }"
            ></div>
          </div>
          <div v-if="!quota.is_unlimited && quota.remaining !== null" class="flex justify-between text-[9px] text-slate-500 mt-1">
            <span>متبقي: {{ quota.remaining }}</span>
            <span v-if="quota.resets_at">تتجدد: {{ quota.resets_at }}</span>
          </div>
        </div>

        <div>
          <div class="flex items-center justify-between mb-1">
            <span class="text-purple-300 font-medium">كوتة الذكاء الاصطناعي (AI)</span>
            <span class="font-mono font-bold text-purple-200" dir="ltr">
              {{ quota.ai_is_unlimited ? 'غير محدودة' : `${quota.ai_used || 0} / ${quota.ai_limit || 0}` }}
            </span>
          </div>
          <div v-if="!quota.ai_is_unlimited" class="w-full bg-slate-800 h-1.5 rounded-full overflow-hidden">
            <div
              class="h-full rounded-full transition-all duration-300 bg-purple-500"
              :style="{ width: Math.min(100, Math.round(((quota.ai_used || 0) / (quota.ai_limit || 1)) * 100)) + '%' }"
            ></div>
          </div>
        </div>
      </div>

      <!-- User Profile & Logout -->
      <div class="p-3 border-t border-slate-800/80 bg-slate-900/60">
        <div class="flex items-center justify-between p-2 rounded-xl bg-slate-950/60 border border-slate-800">
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'profile.edit' }"
            class="flex items-center gap-2 min-w-0 hover:opacity-85 transition"
          >
            <div class="w-7 h-7 rounded-lg bg-blue-600/30 border border-blue-500/40 text-blue-400 flex items-center justify-center font-bold text-xs shrink-0">
              {{ authStore.user?.name?.charAt(0) || 'U' }}
            </div>
            <div class="min-w-0 text-start">
              <span class="font-bold text-xs text-white block truncate">{{ authStore.user?.name }}</span>
              <span class="text-[10px] text-slate-400 block truncate">المالك</span>
            </div>
          </router-link>
          <div v-else class="flex items-center gap-2 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-blue-600/30 border border-blue-500/40 text-blue-400 flex items-center justify-center font-bold text-xs shrink-0">
              {{ authStore.user?.name?.charAt(0) || 'U' }}
            </div>
            <div class="min-w-0 text-start">
              <span class="font-bold text-xs text-white block truncate">{{ authStore.user?.name }}</span>
              <span class="text-[10px] text-slate-400 block truncate">عضو فريق</span>
            </div>
          </div>

          <button
            type="button"
            @click="handleLogout"
            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-rose-500/10 transition cursor-pointer"
            title="تسجيل الخروج"
          >
            <LogOut class="w-4 h-4" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Mobile Top Bar -->
    <div class="md:hidden fixed top-0 inset-x-0 z-40 bg-slate-900 border-b border-slate-800 h-14 flex items-center justify-between px-3 pt-safe">
      <button
        type="button"
        @click="isMobileNavOpen = !isMobileNavOpen"
        class="p-2 -ms-1 text-slate-300 hover:text-white rounded-lg active:bg-slate-800 cursor-pointer"
        aria-label="القائمة الرئيسية"
      >
        <Menu class="w-6 h-6" />
      </button>

      <router-link :to="{ name: 'dashboard' }" class="flex items-center gap-2">
        <ApplicationLogo class="h-6 w-auto fill-current text-blue-500" />
        <span class="font-black text-sm tracking-tight text-white">VERTEX</span>
      </router-link>

      <div class="flex items-center gap-1.5 min-w-0 max-w-[120px]">
        <span class="w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
        <span class="text-xs font-bold text-slate-300 truncate">
          {{ currentBusiness?.name || 'اختر المتجر' }}
        </span>
      </div>
    </div>

    <!-- Mobile Drawer -->
    <div v-if="isMobileNavOpen" class="md:hidden fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex">
      <div class="w-72 max-w-[82vw] bg-slate-900 border-e border-slate-800 h-full flex flex-col p-4 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
          <div class="flex items-center gap-2">
            <ApplicationLogo class="h-6 w-auto fill-current text-blue-500" />
            <span class="font-black text-sm text-white">VERTEX</span>
          </div>
          <button
            type="button"
            @click="isMobileNavOpen = false"
            class="p-1.5 text-slate-400 hover:text-white rounded-lg active:bg-slate-800 cursor-pointer"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <div v-if="businesses.length > 1" class="border-b border-slate-800 pb-3">
          <label class="text-[10px] font-mono text-slate-400 uppercase tracking-wider block mb-1.5">تبديل المتجر</label>
          <div class="max-h-32 overflow-y-auto space-y-1">
            <button
              v-for="b in businesses"
              :key="b.id"
              type="button"
              @click="handleSwitchBusiness(b.id)"
              class="w-full flex items-center justify-between p-2 rounded-lg text-xs transition text-start cursor-pointer"
              :class="currentBusiness?.id === b.id ? 'bg-blue-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-800'"
            >
              <span class="truncate">{{ b.name }}</span>
              <Check v-if="currentBusiness?.id === b.id" class="w-3.5 h-3.5 shrink-0" />
            </button>
          </div>
        </div>

        <div class="flex-1 overflow-y-auto space-y-1.5 text-xs">
          <router-link :to="{ name: 'dashboard' }" @click="isMobileNavOpen = false" class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold">
            لوحة المؤشرات
          </router-link>
          <router-link :to="{ name: 'inbox.index' }" @click="isMobileNavOpen = false" class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold">
            صندوق الوارد
          </router-link>
          <router-link :to="{ name: 'contacts.index' }" @click="isMobileNavOpen = false" class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold">
            جهات الاتصال
          </router-link>
          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id } }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold"
          >
            قنوات التواصل
          </router-link>
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'businesses.index' }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold"
          >
            إدارة المتاجر
          </router-link>
          <router-link
            v-if="authStore.canManageTeam"
            :to="{ name: 'team.index' }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold"
          >
            فريق العمل
          </router-link>
          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id }, query: { tab: 'ai' } }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-amber-300 hover:bg-slate-800 font-bold"
          >
            المساعد الذكي (AI)
          </router-link>
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'subscription.index' }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold"
          >
            الاشتراك والباقات
          </router-link>
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'profile.edit' }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-slate-300 hover:bg-slate-800 font-bold"
          >
            الملف الشخصي
          </router-link>
          <router-link
            :to="{ name: 'guide.index' }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-sky-400 hover:bg-slate-800 font-bold"
          >
            دليل الاستخدام والتشغيل
          </router-link>
          <router-link
            v-if="authStore.isSuperAdmin"
            :to="{ name: 'admin.overview' }"
            @click="isMobileNavOpen = false"
            class="block p-2.5 rounded-lg text-amber-400 hover:bg-amber-500/10 font-bold border border-amber-500/30"
          >
            لوحة الإدارة العليا (Super Admin)
          </router-link>
        </div>

        <div v-if="quota" class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 text-[11px] space-y-2">
          <div>
            <div class="flex items-center justify-between mb-1">
              <span class="text-slate-400">كوتة الرسائل</span>
              <span class="font-mono font-bold text-white" dir="ltr">
                {{ quota.is_unlimited ? 'غير محدودة' : `${quota.used} / ${quota.limit || 0}` }}
              </span>
            </div>
            <div v-if="!quota.is_unlimited" class="w-full bg-slate-800 h-1.5 rounded-full overflow-hidden">
              <div
                class="h-full rounded-full"
                :class="(quota.used / (quota.limit || 1)) >= 0.9 ? 'bg-rose-500' : 'bg-blue-500'"
                :style="{ width: Math.min(100, Math.round((quota.used / (quota.limit || 1)) * 100)) + '%' }"
              ></div>
            </div>
          </div>
          <div>
            <div class="flex items-center justify-between mb-1">
              <span class="text-purple-300">كوتة الذكاء (AI)</span>
              <span class="font-mono font-bold text-purple-200" dir="ltr">
                {{ quota.ai_is_unlimited ? 'غير محدودة' : `${quota.ai_used || 0} / ${quota.ai_limit || 0}` }}
              </span>
            </div>
            <div v-if="!quota.ai_is_unlimited" class="w-full bg-slate-800 h-1.5 rounded-full overflow-hidden">
              <div
                class="h-full rounded-full bg-purple-500"
                :style="{ width: Math.min(100, Math.round(((quota.ai_used || 0) / (quota.ai_limit || 1)) * 100)) + '%' }"
              ></div>
            </div>
          </div>
        </div>

        <div class="border-t border-slate-800 pt-3">
          <button
            type="button"
            @click="handleLogout"
            class="w-full py-2 text-center text-xs font-bold text-rose-400 hover:bg-rose-500/10 rounded-lg cursor-pointer"
          >
            تسجيل الخروج
          </button>
        </div>
      </div>
      <div class="flex-1" @click="isMobileNavOpen = false"></div>
    </div>

    <!-- Main Content Area -->
    <div
      class="flex-1 flex flex-col min-w-0"
      :class="[fullHeight ? 'h-[calc(100dvh-3.5rem)] md:h-full overflow-hidden' : 'min-h-screen', 'md:mt-0 mt-14']"
    >
      <div
        v-if="isSidebarCollapsed"
        class="hidden md:flex items-center justify-between px-4 py-2 bg-slate-900/90 border-b border-slate-800/80 shrink-0"
      >
        <button
          type="button"
          @click="toggleSidebar"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white border border-slate-700 text-xs font-bold transition cursor-pointer"
          title="إظهار القائمة الجانبية"
        >
          <PanelRightOpen class="w-4 h-4 text-blue-400" />
          <span>إظهار القائمة</span>
        </button>
        <span class="text-xs font-semibold text-slate-400">{{ currentBusiness?.name || '' }}</span>
      </div>

      <!-- Read-Only Subscription Banner -->
      <div
        v-if="authStore.isReadOnly"
        class="shrink-0 bg-amber-950/60 border-b border-amber-700/50 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-amber-200"
      >
        <span>انتهى اشتراكك. حسابك حالياً في وضع القراءة فقط، يرجى تجديد الباقة للمتابعة.</span>
        <router-link
          v-if="authStore.isOwner"
          :to="{ name: 'subscription.index' }"
          class="px-3 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold transition shrink-0"
        >
          تجديد الباقة الآن
        </router-link>
      </div>

      <header v-if="$slots.header" class="shrink-0 bg-slate-900/60 border-b border-slate-800/80 backdrop-blur-sm">
        <div class="max-w-7xl mx-auto px-4 py-3 sm:px-6 lg:px-8">
          <slot name="header" />
        </div>
      </header>

      <main
        class="flex-1 flex flex-col min-w-0"
        :class="fullHeight ? 'min-h-0 overflow-hidden pb-16 md:pb-0' : 'overflow-y-auto pb-16 md:pb-0'"
      >
        <slot />
      </main>
    </div>

    <!-- Mobile Bottom Navigation Bar -->
    <nav class="md:hidden fixed bottom-0 inset-x-0 h-16 bg-slate-900/95 backdrop-blur-md border-t border-slate-800 z-40 flex items-center justify-around px-2 pb-safe">
      <router-link
        :to="{ name: 'dashboard' }"
        class="flex flex-col items-center justify-center gap-1 flex-1 py-1 transition"
        :class="isRouteActive('dashboard') ? 'text-blue-400 font-bold' : 'text-slate-400 hover:text-slate-200'"
      >
        <LayoutDashboard class="w-5 h-5" />
        <span class="text-[10px]">الرئيسية</span>
      </router-link>

      <router-link
        :to="{ name: 'inbox.index' }"
        class="flex flex-col items-center justify-center gap-1 flex-1 py-1 transition"
        :class="isRouteActive('inbox') ? 'text-blue-400 font-bold' : 'text-slate-400 hover:text-slate-200'"
      >
        <Inbox class="w-5 h-5" />
        <span class="text-[10px]">الوارد</span>
      </router-link>

      <router-link
        v-if="currentBusiness && authStore.canManageChannels"
        :to="{ name: 'channels.index', params: { businessId: currentBusiness.id } }"
        class="flex flex-col items-center justify-center gap-1 flex-1 py-1 transition"
        :class="isRouteActive('channels') ? 'text-blue-400 font-bold' : 'text-slate-400 hover:text-slate-200'"
      >
        <Radio class="w-5 h-5" />
        <span class="text-[10px]">القنوات</span>
      </router-link>

      <router-link
        :to="{ name: 'contacts.index' }"
        class="flex flex-col items-center justify-center gap-1 flex-1 py-1 transition"
        :class="isRouteActive('contacts') ? 'text-blue-400 font-bold' : 'text-slate-400 hover:text-slate-200'"
      >
        <Users class="w-5 h-5" />
        <span class="text-[10px]">العملاء</span>
      </router-link>

      <button
        type="button"
        @click="isMobileNavOpen = true"
        class="flex flex-col items-center justify-center gap-1 flex-1 py-1 text-slate-400 hover:text-slate-200 transition cursor-pointer"
      >
        <Menu class="w-5 h-5" />
        <span class="text-[10px]">المزيد</span>
      </button>
    </nav>
  </div>
</template>
