<script setup>
import { ref, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent } from '@ionic/vue';
import { useAuthStore } from '@/stores/auth';
import { useBusinessStore } from '@/stores/business';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { navigateFromNotificationData } from '@/services/pushNotifications';
import ApplicationLogo from '@/components/ApplicationLogo.vue';
import NotificationPreferencesCard from '@/components/notifications/NotificationPreferencesCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import {
  Bell,
  CheckCheck,
  LayoutDashboard,
  Inbox,
  Users,
  Package,
  ShoppingBag,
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
  UserCircle2,
} from 'lucide-vue-next';

defineProps({
  fullHeight: {
    type: Boolean,
    default: false,
  },
  scrollableIonContent: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['business-switched']);

const notifModalOpen = ref(false);
const notifTab = ref('list');
const notifLoading = ref(false);
const notificationsList = ref([]);
const unreadNotificationsCount = computed(() => Number(authStore.unreadNotificationsCount || 0));

const dismissedAnnouncementKey = ref(
  typeof window !== 'undefined' ? sessionStorage.getItem('vertex_dismissed_announcement') || '' : ''
);
const announcementSignature = computed(() => {
  const ann = authStore.announcement;
  if (!ann?.enabled || !ann?.text) return '';
  return `${ann.type || 'info'}:${ann.text}`;
});
const showAnnouncementBanner = computed(() => {
  return Boolean(announcementSignature.value) && dismissedAnnouncementKey.value !== announcementSignature.value;
});
const announcementBannerClass = computed(() => {
  const t = authStore.announcement?.type || 'info';
  if (t === 'danger') {
    return 'bg-rose-50 dark:bg-rose-950/75 border-rose-200 dark:border-rose-500/35 text-rose-900 dark:text-rose-100';
  }
  if (t === 'warning') {
    return 'bg-amber-50 dark:bg-amber-950/75 border-amber-200 dark:border-amber-500/35 text-amber-900 dark:text-amber-100';
  }
  return 'bg-sky-50 dark:bg-sky-950/75 border-sky-200 dark:border-sky-500/35 text-sky-900 dark:text-sky-100';
});
function dismissAnnouncement() {
  dismissedAnnouncementKey.value = announcementSignature.value;
  if (typeof window !== 'undefined') {
    sessionStorage.setItem('vertex_dismissed_announcement', announcementSignature.value);
  }
}

async function fetchNotifications() {
  notifLoading.value = true;
  try {
    const { data } = await api.get('/notifications');
    const payload = data?.data || {};
    notificationsList.value = payload.notifications?.data || [];
    if (payload.unread_count !== undefined) {
      authStore.unreadNotificationsCount = Number(payload.unread_count || 0);
    }
    if (payload.preferences) {
      authStore.notificationPreferences = payload.preferences;
    }
  } catch {
    showToast('تعذر تحميل الإشعارات.', 'error');
  } finally {
    notifLoading.value = false;
  }
}

function openNotificationsModal() {
  notifTab.value = 'list';
  notifModalOpen.value = true;
  fetchNotifications();
}

async function markAllNotificationsRead() {
  try {
    await api.post('/notifications/read-all');
    authStore.unreadNotificationsCount = 0;
    notificationsList.value = notificationsList.value.map((n) => ({
      ...n,
      read_at: n.read_at || new Date().toISOString(),
    }));
    showToast('تم تحديد جميع الإشعارات كمقروءة.');
  } catch {
    showToast('تعذر تحديث حالة الإشعارات.', 'error');
  }
}

async function handleNotificationClick(notif) {
  try {
    if (!notif.read_at) {
      const { data } = await api.patch(`/notifications/${notif.id}/read`);
      notif.read_at = new Date().toISOString();
      if (data?.data?.unread_count !== undefined) {
        authStore.unreadNotificationsCount = Number(data.data.unread_count || 0);
      }
    }
  } catch {
    // ignore read error and proceed to navigation
  }
  notifModalOpen.value = false;
  await navigateFromNotificationData(notif.data || { type: notif.type, business_id: notif.business_id }, router, authStore);
}

function notifTypeLabel(type) {
  const map = {
    message: 'رسالة',
    escalation: 'تصعيد عاجل',
    order: 'طلب جديد',
    billing: 'المحفظة',
    broadcast: 'إعلان',
  };
  return map[type] || 'إشعار';
}

function notifTypeTone(type) {
  if (type === 'escalation') return 'danger';
  if (type === 'order') return 'success';
  if (type === 'billing') return 'warning';
  if (type === 'broadcast') return 'purple';
  return 'primary';
}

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
  <div class="flex bg-[var(--bg-canvas)] text-[var(--text-primary)] font-sans h-dvh-screen overflow-hidden selection:bg-indigo-600 selection:text-white" dir="rtl">
    <!-- Desktop Sidebar -->
    <aside
      class="hidden md:flex flex-col shrink-0 bg-[var(--bg-surface)] border-e border-[var(--border-subtle)] h-full sticky top-0 z-30 select-none transition-all duration-300 ease-in-out"
      :class="isSidebarCollapsed ? 'w-0 border-transparent opacity-0 overflow-hidden pointer-events-none' : 'w-64'"
    >
      <div class="p-4 border-b border-[var(--border-subtle)]">
        <div class="flex items-center justify-between gap-2">
          <router-link :to="{ name: 'dashboard' }" class="flex items-center gap-2.5 group min-w-0">
            <ApplicationLogo class="h-7 w-auto fill-current text-[var(--accent-primary)] transition group-hover:scale-105 shrink-0" />
            <div dir="ltr" class="min-w-0">
              <span class="font-extrabold text-sm text-[var(--text-primary)] block leading-tight">VERTEX</span>
              <span class="text-xs font-mono text-[var(--text-muted)] block leading-tight">Cloud v2.4</span>
            </div>
          </router-link>

          <button
            type="button"
            @click="openNotificationsModal"
            aria-label="الإشعارات"
            title="الإشعارات"
            class="relative min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
          >
            <Bell class="w-4 h-4" aria-hidden="true" />
            <span
              v-if="unreadNotificationsCount > 0"
              class="absolute top-1.5 end-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-mono font-bold flex items-center justify-center"
            >
              {{ unreadNotificationsCount > 99 ? '99+' : unreadNotificationsCount }}
            </span>
          </button>

          <button
            type="button"
            @click="toggleSidebar"
            aria-label="إخفاء القائمة الجانبية"
            title="إخفاء القائمة الجانبية"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
          >
            <PanelRightClose class="w-4 h-4" aria-hidden="true" />
          </button>
        </div>

        <!-- Business Switcher -->
        <div v-if="businesses.length > 0" class="mt-3.5 relative">
          <button
            type="button"
            @click="isBusinessDropdownOpen = !isBusinessDropdownOpen"
            :aria-expanded="isBusinessDropdownOpen"
            class="w-full min-h-[44px] flex items-center justify-between px-3 py-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition cursor-pointer text-start"
            :class="{ 'ring-2 ring-[var(--accent-soft)] border-[var(--accent-primary)]': isBusinessDropdownOpen }"
          >
            <div class="flex items-center gap-2 min-w-0">
              <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0" aria-hidden="true"></span>
              <span class="text-sm font-semibold text-[var(--text-primary)] truncate">
                {{ currentBusiness ? currentBusiness.name : 'اختر المتجر' }}
              </span>
            </div>
            <Loader2 v-if="switchingBusinessId" class="w-4 h-4 text-[var(--accent-primary)] animate-spin shrink-0" aria-hidden="true" />
            <ChevronDown
              v-else
              class="w-4 h-4 text-[var(--text-secondary)] transition shrink-0"
              :class="{ 'rotate-180': isBusinessDropdownOpen }"
              aria-hidden="true"
            />
          </button>

          <div
            v-if="isBusinessDropdownOpen"
            class="fixed inset-0 z-40"
            @click="isBusinessDropdownOpen = false"
          ></div>

          <div
            v-if="isBusinessDropdownOpen"
            class="absolute z-50 mt-2 w-full rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-strong)] shadow-[var(--shadow-modal)] p-2 start-0 overflow-hidden"
          >
            <div class="px-2.5 py-1.5 text-xs font-semibold text-[var(--text-muted)] border-b border-[var(--border-subtle)]">
              المتاجر التابعة لك
            </div>
            <div class="max-h-52 overflow-y-auto py-1.5 space-y-1">
              <button
                v-for="b in businesses"
                :key="b.id"
                type="button"
                @click="handleSwitchBusiness(b.id)"
                class="w-full min-h-[44px] flex items-center justify-between px-3 py-2 rounded-xl text-sm transition cursor-pointer text-start"
                :class="currentBusiness?.id === b.id ? 'bg-[var(--accent-primary)] text-white font-semibold' : 'text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
              >
                <span class="truncate">{{ b.name }}</span>
                <Check v-if="currentBusiness?.id === b.id" class="w-4 h-4 shrink-0" aria-hidden="true" />
              </button>
            </div>
            <div v-if="authStore.isOwner" class="pt-1.5 mt-1 border-t border-[var(--border-subtle)]">
              <router-link
                :to="{ name: 'businesses.index' }"
                @click="isBusinessDropdownOpen = false"
                class="w-full min-h-[44px] flex items-center justify-between px-3 py-2 rounded-xl text-sm font-semibold text-[var(--accent-primary)] hover:bg-[var(--bg-elevated)] transition"
              >
                <span>إدارة كافة المتاجر</span>
                <ArrowUpRight class="w-4 h-4" aria-hidden="true" />
              </router-link>
            </div>
          </div>
        </div>
      </div>

      <!-- Navigation Links -->
      <nav class="flex-1 overflow-y-auto p-3 space-y-5" aria-label="القائمة الجانبية">
        <div class="space-y-1">
          <span class="px-3 text-xs font-semibold text-[var(--text-muted)] block mb-1.5">
            التسويق والأداء
          </span>
          <router-link
            :to="{ name: 'dashboard' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('dashboard') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <LayoutDashboard class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>لوحة المؤشرات</span>
          </router-link>
        </div>

        <div class="space-y-1">
          <span class="px-3 text-xs font-semibold text-[var(--text-muted)] block mb-1.5">
            صندوق المحادثات
          </span>
          <router-link
            :to="{ name: 'inbox.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('inbox') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Inbox class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>صندوق الوارد الموحد</span>
          </router-link>

          <router-link
            :to="{ name: 'contacts.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('contacts') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Users class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>سجل جهات الاتصال</span>
          </router-link>

          <router-link
            :to="{ name: 'products.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('products') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Package class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>كتالوج المنتجات</span>
          </router-link>

          <router-link
            :to="{ name: 'orders.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('orders') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <ShoppingBag class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>الطلبات</span>
          </router-link>
        </div>

        <div class="space-y-1">
          <span class="px-3 text-xs font-semibold text-[var(--text-muted)] block mb-1.5">
            الإعدادات والربط
          </span>

          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id } }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('channels') && route.query?.tab !== 'ai' ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Radio class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>قنوات التواصل</span>
          </router-link>

          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'businesses.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('businesses') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Store class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>إدارة المتاجر</span>
          </router-link>

          <router-link
            v-if="authStore.canManageTeam"
            :to="{ name: 'team.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('team') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <ShieldCheck class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>فريق العمل</span>
          </router-link>

          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id }, query: { tab: 'ai' } }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="route.query?.tab === 'ai' ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Sparkles class="w-4 h-4 shrink-0 text-amber-500 dark:text-amber-400" aria-hidden="true" />
            <span>المساعد الذكي (AI)</span>
          </router-link>

          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'subscription.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('subscription') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <Crown class="w-4 h-4 shrink-0 text-amber-500 dark:text-amber-400" aria-hidden="true" />
            <span>الباقة والاشتراك</span>
          </router-link>

          <router-link
            :to="{ name: 'guide.index' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition"
            :class="isRouteActive('guide') ? 'bg-[var(--accent-primary)] text-white font-semibold shadow-sm shadow-indigo-500/25' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
          >
            <BookOpen class="w-4 h-4 shrink-0 text-sky-500 dark:text-sky-400" aria-hidden="true" />
            <span>دليل الاستخدام</span>
          </router-link>

          <router-link
            v-if="authStore.isSuperAdmin"
            :to="{ name: 'admin.overview' }"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-amber-800 dark:text-amber-300 bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/10 dark:hover:bg-amber-500/20 border border-amber-200 dark:border-amber-500/30 transition"
          >
            <Crown class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>لوحة الإدارة العليا</span>
          </router-link>
        </div>
      </nav>

      <!-- Dual Quota Bars (Regular + AI) -->
      <div v-if="quota" class="p-3.5 border-t border-[var(--border-subtle)] bg-[var(--bg-elevated)]/55 text-xs space-y-3">
        <div>
          <div class="flex items-center justify-between gap-2 mb-1.5">
            <span class="text-[var(--text-secondary)] font-medium">كوتة الرسائل</span>
            <span class="font-mono font-bold text-[var(--text-primary)]" dir="ltr">
              {{ quota.is_unlimited ? '∞' : `${quota.used} / ${quota.limit || 0}` }}
            </span>
          </div>
          <div v-if="!quota.is_unlimited" class="w-full bg-[var(--bg-canvas)] border border-[var(--border-subtle)] h-2 rounded-full overflow-hidden">
            <div
              class="h-full rounded-full transition-all duration-300"
              :class="(quota.used / (quota.limit || 1)) >= 0.9 ? 'bg-rose-500' : 'bg-indigo-600 dark:bg-indigo-500'"
              :style="{ width: Math.min(100, Math.round((quota.used / (quota.limit || 1)) * 100)) + '%' }"
            ></div>
          </div>
          <div v-else class="text-xs text-emerald-700 dark:text-emerald-400 font-medium">غير محدودة</div>
        </div>

        <div>
          <div class="flex items-center justify-between gap-2 mb-1.5">
            <span class="text-purple-700 dark:text-purple-300 font-medium">كوتة الذكاء (AI)</span>
            <span class="font-mono font-bold text-purple-800 dark:text-purple-200" dir="ltr">
              {{ quota.ai_is_unlimited ? '∞' : `${quota.ai_used || 0} / ${quota.ai_limit || 0}` }}
            </span>
          </div>
          <div v-if="!quota.ai_is_unlimited" class="w-full bg-[var(--bg-canvas)] border border-[var(--border-subtle)] h-2 rounded-full overflow-hidden">
            <div
              class="h-full rounded-full transition-all duration-300 bg-purple-600 dark:bg-purple-500"
              :style="{ width: Math.min(100, Math.round(((quota.ai_used || 0) / (quota.ai_limit || 1)) * 100)) + '%' }"
            ></div>
          </div>
          <div v-else class="text-xs text-purple-700 dark:text-purple-300 font-medium">غير محدودة</div>
        </div>
      </div>

      <!-- Theme Switcher & User Profile -->
      <div class="p-3 border-t border-[var(--border-subtle)] bg-[var(--bg-surface)] space-y-2.5">
        <ThemeToggle variant="segmented" />

        <div class="flex items-center justify-between gap-2 p-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'profile.edit' }"
            class="flex items-center gap-2.5 min-w-0 min-h-[44px] flex-1 hover:opacity-90 transition"
          >
            <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/35 text-indigo-700 dark:text-indigo-300 flex items-center justify-center font-bold text-xs shrink-0">
              {{ authStore.user?.name?.charAt(0) || 'U' }}
            </div>
            <div class="min-w-0 text-start">
              <span class="font-bold text-xs text-[var(--text-primary)] block truncate">{{ authStore.user?.name }}</span>
              <span class="text-xs text-[var(--text-secondary)] block truncate">المالك</span>
            </div>
          </router-link>
          <div v-else class="flex items-center gap-2.5 min-w-0 min-h-[44px] flex-1">
            <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/35 text-indigo-700 dark:text-indigo-300 flex items-center justify-center font-bold text-xs shrink-0">
              {{ authStore.user?.name?.charAt(0) || 'U' }}
            </div>
            <div class="min-w-0 text-start">
              <span class="font-bold text-xs text-[var(--text-primary)] block truncate">{{ authStore.user?.name }}</span>
              <span class="text-xs text-[var(--text-secondary)] block truncate">عضو فريق</span>
            </div>
          </div>

          <button
            type="button"
            @click="handleLogout"
            aria-label="تسجيل الخروج"
            title="تسجيل الخروج"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition cursor-pointer shrink-0"
          >
            <LogOut class="w-4 h-4" aria-hidden="true" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Mobile Top Bar -->
    <div class="md:hidden fixed top-0 inset-x-0 z-40 bg-[var(--bg-surface-glass)] backdrop-blur-xl border-b border-[var(--border-subtle)] pt-safe">
      <div class="h-14 flex items-center justify-between px-3 gap-2">
        <button
          type="button"
          @click="isMobileNavOpen = !isMobileNavOpen"
          class="min-w-[44px] min-h-[44px] flex items-center justify-center text-[var(--text-primary)] rounded-xl hover:bg-[var(--bg-elevated)] cursor-pointer shrink-0"
          aria-label="القائمة الرئيسية"
          :aria-expanded="isMobileNavOpen"
        >
          <Menu class="w-6 h-6" aria-hidden="true" />
        </button>

        <router-link :to="{ name: 'dashboard' }" class="flex items-center gap-2 min-h-[44px] px-2">
          <ApplicationLogo class="h-6 w-auto fill-current text-[var(--accent-primary)] shrink-0" />
          <span dir="ltr" class="font-black text-sm text-[var(--text-primary)]">VERTEX</span>
        </router-link>

        <div class="flex items-center gap-1.5 min-w-0">
          <button
            type="button"
            @click="openNotificationsModal"
            aria-label="الإشعارات"
            class="relative min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] cursor-pointer shrink-0"
          >
            <Bell class="w-5 h-5" aria-hidden="true" />
            <span
              v-if="unreadNotificationsCount > 0"
              class="absolute top-1.5 end-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-mono font-bold flex items-center justify-center"
            >
              {{ unreadNotificationsCount > 99 ? '99+' : unreadNotificationsCount }}
            </span>
          </button>
          <ThemeToggle variant="compact" />
          <div class="hidden xs:flex sm:flex items-center gap-1.5 min-w-0 max-w-[120px] px-2.5 py-1.5 rounded-full bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0" aria-hidden="true"></span>
            <span class="text-xs font-semibold text-[var(--text-primary)] truncate">
              {{ currentBusiness?.name || 'اختر المتجر' }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- Mobile Slide-Over Drawer -->
    <div
      v-if="isMobileNavOpen"
      class="md:hidden fixed inset-0 z-50 bg-[var(--scrim-overlay)] backdrop-blur-sm flex"
      role="dialog"
      aria-modal="true"
      aria-label="قائمة التنقل"
    >
      <div class="w-80 max-w-[85vw] bg-[var(--bg-surface)] border-e border-[var(--border-subtle)] h-full flex flex-col p-4 pt-safe pb-safe ps-safe space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
          <div class="flex items-center gap-2.5">
            <ApplicationLogo class="h-6 w-auto fill-current text-[var(--accent-primary)]" />
            <span dir="ltr" class="font-black text-sm text-[var(--text-primary)]">VERTEX</span>
          </div>
          <button
            type="button"
            @click="isMobileNavOpen = false"
            aria-label="إغلاق القائمة"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center text-[var(--text-secondary)] hover:text-[var(--text-primary)] rounded-xl hover:bg-[var(--bg-elevated)] cursor-pointer"
          >
            <X class="w-5 h-5" aria-hidden="true" />
          </button>
        </div>

        <div v-if="businesses.length > 0" class="border-b border-[var(--border-subtle)] pb-3">
          <span class="text-xs font-semibold text-[var(--text-muted)] block mb-2">
            {{ businesses.length > 1 ? 'تبديل المتجر' : 'المتجر النشط' }}
          </span>
          <div class="max-h-36 overflow-y-auto space-y-1.5">
            <button
              v-for="b in businesses"
              :key="b.id"
              type="button"
              @click="handleSwitchBusiness(b.id)"
              class="w-full min-h-[44px] flex items-center justify-between px-3 py-2 rounded-xl text-sm transition text-start cursor-pointer"
              :class="currentBusiness?.id === b.id ? 'bg-[var(--accent-primary)] text-white font-semibold' : 'text-[var(--text-primary)] bg-[var(--bg-elevated)] hover:border-[var(--border-strong)]'"
            >
              <span class="truncate">{{ b.name }}</span>
              <Check v-if="currentBusiness?.id === b.id" class="w-4 h-4 shrink-0" aria-hidden="true" />
            </button>
          </div>
        </div>

        <nav class="flex-1 overflow-y-auto space-y-1 text-sm" aria-label="روابط التطبيق">
          <router-link :to="{ name: 'dashboard' }" @click="isMobileNavOpen = false" class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium">
            <LayoutDashboard class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
            <span>لوحة المؤشرات</span>
          </router-link>
          <router-link :to="{ name: 'inbox.index' }" @click="isMobileNavOpen = false" class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium">
            <Inbox class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>صندوق الوارد</span>
          </router-link>
          <router-link :to="{ name: 'contacts.index' }" @click="isMobileNavOpen = false" class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium">
            <Users class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true" />
            <span>جهات الاتصال</span>
          </router-link>
          <router-link :to="{ name: 'products.index' }" @click="isMobileNavOpen = false" class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium">
            <Package class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
            <span>كتالوج المنتجات</span>
          </router-link>
          <router-link :to="{ name: 'orders.index' }" @click="isMobileNavOpen = false" class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium">
            <ShoppingBag class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
            <span>الطلبات</span>
          </router-link>
          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id } }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium"
          >
            <Radio class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
            <span>قنوات التواصل</span>
          </router-link>
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'businesses.index' }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium"
          >
            <Store class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
            <span>إدارة المتاجر</span>
          </router-link>
          <router-link
            v-if="authStore.canManageTeam"
            :to="{ name: 'team.index' }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium"
          >
            <ShieldCheck class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>فريق العمل</span>
          </router-link>
          <router-link
            v-if="currentBusiness && authStore.canManageChannels"
            :to="{ name: 'channels.index', params: { businessId: currentBusiness.id }, query: { tab: 'ai' } }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-amber-700 dark:text-amber-300 hover:bg-[var(--bg-elevated)] font-medium"
          >
            <Sparkles class="w-4 h-4 text-amber-500 dark:text-amber-400 shrink-0" aria-hidden="true" />
            <span>المساعد الذكي (AI)</span>
          </router-link>
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'subscription.index' }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium"
          >
            <Crown class="w-4 h-4 text-amber-500 dark:text-amber-400 shrink-0" aria-hidden="true" />
            <span>الاشتراك والباقات</span>
          </router-link>
          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'profile.edit' }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] font-medium"
          >
            <UserCircle2 class="w-4 h-4 text-[var(--text-secondary)] shrink-0" aria-hidden="true" />
            <span>الملف الشخصي</span>
          </router-link>
          <router-link
            :to="{ name: 'guide.index' }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-sky-700 dark:text-sky-300 hover:bg-[var(--bg-elevated)] font-medium"
          >
            <BookOpen class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true" />
            <span>دليل الاستخدام والتشغيل</span>
          </router-link>
          <router-link
            v-if="authStore.isSuperAdmin"
            :to="{ name: 'admin.overview' }"
            @click="isMobileNavOpen = false"
            class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-xl text-amber-800 dark:text-amber-300 bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/10 dark:hover:bg-amber-500/20 font-semibold border border-amber-200 dark:border-amber-500/30"
          >
            <Crown class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>لوحة الإدارة العليا</span>
          </router-link>
        </nav>

        <ThemeToggle variant="segmented" />

        <div v-if="quota" class="p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs space-y-2">
          <div class="flex items-center justify-between gap-2">
            <span class="text-[var(--text-secondary)]">كوتة الرسائل</span>
            <span class="font-mono font-bold text-[var(--text-primary)]" dir="ltr">
              {{ quota.is_unlimited ? 'غير محدودة' : `${quota.used} / ${quota.limit || 0}` }}
            </span>
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="text-purple-700 dark:text-purple-300">كوتة الذكاء (AI)</span>
            <span class="font-mono font-bold text-purple-800 dark:text-purple-200" dir="ltr">
              {{ quota.ai_is_unlimited ? 'غير محدودة' : `${quota.ai_used || 0} / ${quota.ai_limit || 0}` }}
            </span>
          </div>
        </div>

        <div class="border-t border-[var(--border-subtle)] pt-3">
          <button
            type="button"
            @click="handleLogout"
            class="w-full min-h-[44px] flex items-center justify-center gap-2 py-2.5 px-4 text-sm font-semibold text-rose-700 dark:text-rose-300 bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/10 dark:hover:bg-rose-500/20 border border-rose-200 dark:border-rose-500/25 rounded-xl cursor-pointer transition"
          >
            <LogOut class="w-4 h-4" aria-hidden="true" />
            <span>تسجيل الخروج</span>
          </button>
        </div>
      </div>
      <div class="flex-1" @click="isMobileNavOpen = false"></div>
    </div>

    <!-- Main Content Area -->
    <div
      class="flex-1 flex flex-col min-w-0 min-h-0 h-full overflow-hidden pt-[calc(3.5rem+env(safe-area-inset-top,0px))] md:pt-0"
    >
      <div
        v-if="isSidebarCollapsed"
        class="hidden md:flex items-center justify-between px-4 py-2 bg-[var(--bg-surface)] border-b border-[var(--border-subtle)] shrink-0"
      >
        <button
          type="button"
          @click="toggleSidebar"
          title="إظهار القائمة الجانبية"
          class="min-h-[44px] inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-subtle)] text-sm font-semibold transition cursor-pointer"
        >
          <PanelRightOpen class="w-4 h-4 text-[var(--accent-primary)]" aria-hidden="true" />
          <span>إظهار القائمة</span>
        </button>

        <div class="flex items-center gap-3">
          <span class="text-sm font-semibold text-[var(--text-secondary)]">{{ currentBusiness?.name || '' }}</span>
          <ThemeToggle variant="compact" />
        </div>
      </div>

      <!-- Global Announcement Banner -->
      <div
        v-if="showAnnouncementBanner"
        class="shrink-0 border-b px-4 py-2.5 flex items-center justify-between gap-3 text-sm"
        :class="announcementBannerClass"
        role="status"
      >
        <span class="font-medium leading-relaxed">{{ authStore.announcement.text }}</span>
        <button
          type="button"
          @click="dismissAnnouncement"
          aria-label="إغلاق الإعلان"
          class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg hover:bg-black/5 dark:hover:bg-white/10 transition cursor-pointer shrink-0"
        >
          <X class="w-4 h-4" aria-hidden="true" />
        </button>
      </div>

      <!-- Read-Only Subscription Banner -->
      <div
        v-if="authStore.isReadOnly"
        class="shrink-0 bg-amber-50 dark:bg-amber-950/75 border-b border-amber-200 dark:border-amber-500/30 px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 text-sm text-amber-900 dark:text-amber-100"
      >
        <span class="font-medium leading-relaxed">انتهى اشتراكك. حسابك حالياً في وضع القراءة فقط، يرجى تجديد الباقة للمتابعة.</span>
        <router-link
          v-if="authStore.isOwner"
          :to="{ name: 'subscription.index' }"
          class="min-h-[44px] inline-flex items-center justify-center px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 dark:bg-amber-500 dark:hover:bg-amber-400 text-white dark:text-slate-950 text-sm font-semibold transition shrink-0"
        >
          تجديد الباقة الآن
        </router-link>
      </div>

      <header v-if="$slots.header" class="relative z-30 shrink-0 bg-[var(--bg-surface-glass)] border-b border-[var(--border-subtle)] backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 py-3.5 sm:px-6 lg:px-8">
          <slot name="header" />
        </div>
      </header>

      <main
        class="flex-1 flex flex-col min-w-0 min-h-0"
        :class="
          fullHeight
            ? 'overflow-hidden pb-[calc(4rem+env(safe-area-inset-bottom,0px))] md:pb-0'
            : scrollableIonContent
              ? 'overflow-hidden'
              : 'overflow-y-auto pb-[calc(4.5rem+env(safe-area-inset-bottom,0px))] md:pb-0'
        "
      >
        <ion-content v-if="!fullHeight && scrollableIonContent" class="vertex-ion-content flex-1 min-h-0">
          <slot name="refresher" />
          <slot />
        </ion-content>
        <slot v-else />
      </main>
    </div>

    <!-- Mobile Bottom Navigation Bar -->
    <nav
      class="md:hidden fixed bottom-0 inset-x-0 bg-[var(--bg-surface-glass)] backdrop-blur-xl border-t border-[var(--border-subtle)] z-40 pb-safe"
      aria-label="التنقل السفلي"
    >
      <div class="h-16 flex items-center justify-around px-2 gap-1">
        <router-link
          :to="{ name: 'dashboard' }"
          class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 flex-1 px-1 py-1 rounded-xl transition"
          :class="isRouteActive('dashboard') ? 'bg-[var(--accent-soft)] text-[var(--accent-primary)] font-semibold' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
        >
          <LayoutDashboard class="w-5 h-5" aria-hidden="true" />
          <span class="text-xs leading-none">الرئيسية</span>
        </router-link>

        <router-link
          :to="{ name: 'inbox.index' }"
          class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 flex-1 px-1 py-1 rounded-xl transition"
          :class="isRouteActive('inbox') ? 'bg-[var(--accent-soft)] text-[var(--accent-primary)] font-semibold' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
        >
          <Inbox class="w-5 h-5" aria-hidden="true" />
          <span class="text-xs leading-none">الوارد</span>
        </router-link>

        <router-link
          v-if="currentBusiness && authStore.canManageChannels"
          :to="{ name: 'channels.index', params: { businessId: currentBusiness.id } }"
          class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 flex-1 px-1 py-1 rounded-xl transition"
          :class="isRouteActive('channels') ? 'bg-[var(--accent-soft)] text-[var(--accent-primary)] font-semibold' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
        >
          <Radio class="w-5 h-5" aria-hidden="true" />
          <span class="text-xs leading-none">القنوات</span>
        </router-link>

        <router-link
          :to="{ name: 'contacts.index' }"
          class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 flex-1 px-1 py-1 rounded-xl transition"
          :class="isRouteActive('contacts') ? 'bg-[var(--accent-soft)] text-[var(--accent-primary)] font-semibold' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
        >
          <Users class="w-5 h-5" aria-hidden="true" />
          <span class="text-xs leading-none">العملاء</span>
        </router-link>

        <button
          type="button"
          @click="isMobileNavOpen = true"
          class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 flex-1 px-1 py-1 rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition cursor-pointer"
          aria-label="المزيد من الخيارات"
        >
          <Menu class="w-5 h-5" aria-hidden="true" />
          <span class="text-xs leading-none">المزيد</span>
        </button>
      </div>
    </nav>

    <!-- In-App Notification Center Modal -->
    <BaseModal :show="notifModalOpen" max-width="lg" title="مركز الإشعارات" @close="notifModalOpen = false">
      <div class="space-y-4">
        <div class="flex items-center justify-between gap-2 border-b border-[var(--border-subtle)] pb-2">
          <div class="flex items-center gap-1.5">
            <button
              type="button"
              @click="notifTab = 'list'"
              class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-semibold cursor-pointer transition"
              :class="notifTab === 'list' ? 'bg-[var(--accent-primary)] text-white' : 'text-[var(--text-secondary)] hover:bg-[var(--bg-elevated)]'"
            >
              الإشعارات ({{ unreadNotificationsCount }})
            </button>
            <button
              type="button"
              @click="notifTab = 'prefs'"
              class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-semibold cursor-pointer transition"
              :class="notifTab === 'prefs' ? 'bg-[var(--accent-primary)] text-white' : 'text-[var(--text-secondary)] hover:bg-[var(--bg-elevated)]'"
            >
              التفضيلات
            </button>
          </div>
          <BaseButton
            v-if="notifTab === 'list' && unreadNotificationsCount > 0"
            size="sm"
            variant="soft"
            @click="markAllNotificationsRead"
          >
            <CheckCheck class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>قراءة الكل</span>
          </BaseButton>
        </div>

        <div v-if="notifTab === 'list'" class="max-h-[60vh] overflow-y-auto space-y-2">
          <div v-if="notifLoading" class="py-8 text-center text-sm text-[var(--text-secondary)]">
            جاري التحميل...
          </div>
          <div v-else-if="notificationsList.length === 0" class="py-10 text-center text-sm text-[var(--text-secondary)]">
            لا توجد إشعارات حالياً.
          </div>
          <button
            v-for="notif in notificationsList"
            :key="notif.id"
            type="button"
            @click="handleNotificationClick(notif)"
            class="w-full text-start p-3.5 rounded-xl border transition cursor-pointer space-y-1.5"
            :class="notif.read_at
              ? 'bg-[var(--bg-surface)] border-[var(--border-subtle)] opacity-80'
              : 'bg-[var(--bg-elevated)] border-[var(--accent-primary)]/40'"
          >
            <div class="flex items-center justify-between gap-2">
              <BaseBadge :tone="notifTypeTone(notif.type)">{{ notifTypeLabel(notif.type) }}</BaseBadge>
              <span class="text-[11px] font-mono text-[var(--text-muted)]">
                {{ notif.created_at ? new Date(notif.created_at).toLocaleString('ar-EG') : '' }}
              </span>
            </div>
            <div class="text-sm font-bold text-[var(--text-primary)]">{{ notif.title }}</div>
            <div class="text-xs text-[var(--text-secondary)] leading-relaxed">{{ notif.body }}</div>
          </button>
        </div>

        <NotificationPreferencesCard v-else />
      </div>
    </BaseModal>
  </div>
</template>
