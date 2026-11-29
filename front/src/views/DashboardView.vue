<script setup>
import { computed, onMounted, ref } from 'vue';
import { IonPage } from '@ionic/vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import {
  Activity,
  ArrowUpRight,
  BarChart3,
  CheckCircle2,
  ChevronRight,
  Clock,
  Layers,
  Loader2,
  MessageSquare,
  Radio,
  Send,
  Sparkles,
  Users,
  Zap,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const loading = ref(true);
const payload = ref({
  business: { name: 'المتجر' },
  channelsCount: 0,
  autoRepliesCount: 0,
  quota: {
    limit: null,
    used: 0,
    remaining: null,
    resets_at: null,
    is_unlimited: false,
    ai_used: 0,
    ai_limit: null,
    ai_is_unlimited: false,
  },
  stats: {
    total_contacts: 0,
    contacts_today: 0,
    contacts_this_week: 0,
    total_conversations: 0,
    open: 0,
    closed: 0,
    pending: 0,
    unread: 0,
    total_messages: 0,
    messages_today: 0,
    messages_this_week: 0,
    incoming_messages: 0,
    outgoing_messages: 0,
    avg_response_minutes: 0,
    by_platform: {},
  },
  marketing: {
    total_recipients: 0,
    messages_sent: 0,
    messages_failed: 0,
    delivery_rate: 0,
    platform_distribution: {},
    time_series: [],
  },
  teamPerformance: [],
});

const activeMetric = ref('messages');
const hoveredIndex = ref(null);

const business = computed(() => payload.value.business || authStore.currentBusiness || { name: 'المتجر' });
const stats = computed(() => payload.value.stats || {});
const marketing = computed(() => payload.value.marketing || {});
const quota = computed(() => payload.value.quota || {});
const channelsCount = computed(() => payload.value.channelsCount || 0);
const autoRepliesCount = computed(() => payload.value.autoRepliesCount || 0);
const teamPerformance = computed(() => payload.value.teamPerformance || []);

const timeSeries = computed(() => marketing.value?.time_series || []);

const maxDailyMessages = computed(() => {
  const list = timeSeries.value;
  if (!list || list.length === 0) return 0;
  return Math.max(...list.map((i) => i.messages || 0));
});

const avgDailyMessages = computed(() => {
  const list = timeSeries.value;
  if (!list || list.length === 0) return '0.0';
  const sum = list.reduce((acc, i) => acc + (i.messages || 0), 0);
  return (sum / list.length).toFixed(1);
});

const chartPoints = computed(() => {
  const list = timeSeries.value;
  if (!list || list.length === 0) return { path: '', area: '', points: [] };

  const width = 640;
  const height = 180;
  const padX = 20;
  const padY = 20;

  const values = list.map((item) => {
    if (activeMetric.value === 'messages') return item.messages || 0;
    if (activeMetric.value === 'conversations') return item.conversations || 0;
    return item.contacts || 0;
  });

  const minVal = Math.min(...values);
  const maxVal = Math.max(...values, 1);
  const stepX = (width - padX * 2) / Math.max(1, list.length - 1);

  const pts = values.map((val, idx) => {
    const x = padX + idx * stepX;
    const normalized = (val - minVal) / Math.max(1, maxVal - minVal);
    const y = height - padY - normalized * (height - padY * 2);
    return { x: Math.round(x * 10) / 10, y: Math.round(y * 10) / 10, val, raw: list[idx] };
  });

  if (pts.length === 0) return { path: '', area: '', points: [] };

  let path = `M ${pts[0].x} ${pts[0].y}`;
  for (let i = 1; i < pts.length; i++) {
    const prev = pts[i - 1];
    const curr = pts[i];
    const cp1x = prev.x + (curr.x - prev.x) / 2;
    const cp1y = prev.y;
    const cp2x = prev.x + (curr.x - prev.x) / 2;
    const cp2y = curr.y;
    path += ` C ${cp1x} ${cp1y}, ${cp2x} ${cp2y}, ${curr.x} ${curr.y}`;
  }

  const last = pts[pts.length - 1];
  const first = pts[0];
  const area = `${path} L ${last.x} ${height} L ${first.x} ${height} Z`;

  return { path, area, points: pts };
});

const platformsList = computed(() => {
  const dist = marketing.value?.platform_distribution || {};
  return [
    {
      key: 'whatsapp',
      name: 'WhatsApp',
      share: dist.whatsapp?.share ?? 0,
      count: dist.whatsapp?.count ?? 0,
      newThisWeek: dist.whatsapp?.new_this_week ?? 0,
      color: 'bg-emerald-500',
      badgeBg: 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400',
    },
    {
      key: 'facebook',
      name: 'Facebook',
      share: dist.facebook?.share ?? 0,
      count: dist.facebook?.count ?? 0,
      newThisWeek: dist.facebook?.new_this_week ?? 0,
      color: 'bg-blue-600',
      badgeBg: 'bg-blue-500/10 border-blue-500/20 text-blue-400',
    },
    {
      key: 'instagram',
      name: 'Instagram',
      share: dist.instagram?.share ?? 0,
      count: dist.instagram?.count ?? 0,
      newThisWeek: dist.instagram?.new_this_week ?? 0,
      color: 'bg-gradient-to-r from-pink-500 to-rose-500',
      badgeBg: 'bg-pink-500/10 border-pink-500/20 text-pink-400',
    },
    {
      key: 'telegram',
      name: 'Telegram',
      share: dist.telegram?.share ?? 0,
      count: dist.telegram?.count ?? 0,
      newThisWeek: dist.telegram?.new_this_week ?? 0,
      color: 'bg-sky-500',
      badgeBg: 'bg-sky-500/10 border-sky-500/20 text-sky-400',
    },
    {
      key: 'tiktok',
      name: 'TikTok',
      share: dist.tiktok?.share ?? 0,
      count: dist.tiktok?.count ?? 0,
      newThisWeek: dist.tiktok?.new_this_week ?? 0,
      color: 'bg-cyan-500',
      badgeBg: 'bg-cyan-500/10 border-cyan-500/20 text-cyan-400',
    },
  ];
});

async function loadDashboard() {
  loading.value = true;
  try {
    const { data } = await api.get('/dashboard');
    if (data?.data) {
      payload.value = data.data;
      document.title = `لوحة التحكم والتحليلات - ${payload.value.business?.name || 'المتجر'}`;
    }
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل بيانات لوحة التحكم.', 'error');
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  document.title = 'لوحة التحكم - Vertex';
  loadDashboard();
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="loadDashboard">
      <template #header>
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
          <div>
            <div class="flex flex-wrap items-center gap-2.5">
              <h1 class="text-lg font-bold text-slate-100 tracking-tight font-sans">
                لوحة مؤشرات الأداء والقنوات
              </h1>
              <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-mono font-medium bg-blue-500/10 text-blue-400 border border-blue-500/20 whitespace-nowrap shrink-0">
                <span class="w-1.5 h-1.5 rounded-full bg-blue-400 animate-pulse"></span>
                {{ business.name }}
              </span>
            </div>
            <p class="text-xs text-slate-400 mt-0.5 font-sans">
              تحليلات الأداء الفعلية، معدل تسليم الرسائل، وتوزيع القنوات
            </p>
          </div>

          <div class="flex items-center flex-wrap gap-2 shrink-0">
            <router-link
              v-if="business.id && authStore.canManageChannels"
              :to="{ name: 'channels.index', params: { businessId: business.id } }"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700/80 transition whitespace-nowrap"
            >
              <Radio class="w-3.5 h-3.5 text-blue-400" />
              <span>إدارة القنوات</span>
            </router-link>

            <router-link
              v-if="business.id && authStore.canManageChannels"
              :to="{ name: 'channels.index', params: { businessId: business.id }, query: { tab: 'auto_reply' } }"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700/80 transition whitespace-nowrap"
            >
              <Sparkles class="w-3.5 h-3.5 text-purple-400" />
              <span>الردود التلقائية والـ AI</span>
            </router-link>

            <router-link
              :to="{ name: 'inbox.index' }"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-600 hover:bg-blue-500 text-white transition shadow-sm whitespace-nowrap"
            >
              <MessageSquare class="w-3.5 h-3.5" />
              <span>صندوق الوارد</span>
            </router-link>
          </div>
        </div>
      </template>

      <div v-if="loading" class="max-w-7xl mx-auto p-6 flex items-center justify-center min-h-[300px]">
        <div class="flex items-center gap-2 text-xs text-slate-400">
          <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
          <span>جاري تحميل إحصائيات المتجر...</span>
        </div>
      </div>

      <div v-else class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 space-y-5 w-full">
        <!-- 1. HIGH-DENSITY KPI STRIP -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
          <!-- Contacts -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 transition hover:border-slate-700">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium text-slate-400">جهات الاتصال والجمهور</span>
              <span class="inline-flex items-center gap-0.5 text-[11px] font-mono font-semibold text-emerald-400 bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20">
                <Users class="w-3 h-3" />
                +{{ stats.contacts_this_week || 0 }} هذا الأسبوع
              </span>
            </div>
            <div class="mt-2.5 flex items-baseline gap-2">
              <span class="text-2xl font-bold font-mono text-white tracking-tight">{{ Number(stats.total_contacts || 0).toLocaleString() }}</span>
              <span class="text-[11px] text-slate-500">عميل مسجل</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-800/80 flex items-center justify-between text-[11px] text-slate-400">
              <span>مسجلين اليوم:</span>
              <span class="font-mono text-slate-200 font-semibold">{{ stats.contacts_today || 0 }} عميل</span>
            </div>
          </div>

          <!-- Messages & Real Delivery Rate -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 transition hover:border-slate-700">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium text-slate-400">إجمالي الرسائل والتسليم</span>
              <span class="inline-flex items-center gap-0.5 text-[11px] font-mono font-semibold text-blue-400 bg-blue-500/10 px-1.5 py-0.5 rounded border border-blue-500/20">
                <CheckCircle2 class="w-3 h-3" />
                تسليم {{ marketing.delivery_rate ?? 0 }}%
              </span>
            </div>
            <div class="mt-2.5 flex items-baseline gap-2">
              <span class="text-2xl font-bold font-mono text-white tracking-tight">{{ Number(stats.total_messages || 0).toLocaleString() }}</span>
              <span class="text-[11px] text-slate-500">رسالة ({{ stats.messages_today || 0 }} اليوم)</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-800/80 flex items-center justify-between text-[11px] text-slate-400">
              <span>الصادرة: <span class="font-mono text-slate-200 font-semibold">{{ Number(stats.outgoing_messages || 0).toLocaleString() }}</span></span>
              <span>فاشلة: <span class="font-mono text-rose-400 font-semibold">{{ Number(marketing.messages_failed || 0).toLocaleString() }}</span></span>
            </div>
          </div>

          <!-- Plan Quota -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 transition hover:border-slate-700">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium text-slate-400">باقة الرسائل والصلاحية</span>
              <span class="inline-flex items-center gap-0.5 text-[11px] font-mono font-semibold text-purple-400 bg-purple-500/10 px-1.5 py-0.5 rounded border border-purple-500/20">
                <Zap class="w-3 h-3" />
                {{ quota.is_unlimited ? 'غير محدود' : ((quota.remaining !== null && quota.remaining !== undefined ? quota.remaining : 0) + ' متبقي') }}
              </span>
            </div>
            <div class="mt-2.5 flex items-baseline gap-2">
              <span class="text-2xl font-bold font-mono text-white tracking-tight">
                {{ quota.is_unlimited ? '∞' : Number(quota.used || 0).toLocaleString() }}
              </span>
              <span class="text-[11px] text-slate-500">مستهلك هذا الشهر</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-800/80 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400">
              <span class="whitespace-nowrap">الحد الشهري: <span class="font-mono text-slate-200 font-semibold">{{ quota.is_unlimited ? 'غير محدود' : Number(quota.limit || 0).toLocaleString() }}</span></span>
              <span class="whitespace-nowrap">تجديد الباقة: <span class="font-mono text-emerald-400 font-semibold inline-block" dir="ltr">{{ quota.resets_at || 'نهاية الشهر' }}</span></span>
            </div>
          </div>

          <!-- Conversations & Response Time -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 transition hover:border-slate-700">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium text-slate-400">المحادثات وسرعة الرد</span>
              <span class="inline-flex items-center gap-0.5 text-[11px] font-mono font-semibold text-emerald-400 bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20">
                <Clock class="w-3 h-3" />
                {{ stats.open || 0 }} مفتوحة
              </span>
            </div>
            <div class="mt-2.5 flex items-baseline gap-2">
              <span class="text-2xl font-bold font-mono text-white tracking-tight">{{ Number(stats.total_conversations || 0).toLocaleString() }}</span>
              <span class="text-[11px] text-slate-500">محادثة</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-800/80 flex items-center justify-between text-[11px]">
              <span class="text-slate-400">متوسط أول استجابة:</span>
              <span class="font-mono text-blue-400 font-bold">{{ stats.avg_response_minutes > 0 ? stats.avg_response_minutes + ' دقيقة' : '—' }}</span>
            </div>
          </div>
        </div>

        <!-- 2. CHART & PLATFORM DISTRIBUTION -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
          <div class="lg:col-span-8 bg-slate-900/85 border border-slate-800/90 rounded-xl p-5 flex flex-col justify-between">
            <div>
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-800/80 pb-3.5">
                <div>
                  <h3 class="text-xs font-bold text-white uppercase tracking-wider font-mono flex items-center gap-2">
                    <BarChart3 class="w-4 h-4 text-blue-400" />
                    <span>حركة التفاعل والمراسلات (14 يوماً)</span>
                  </h3>
                  <p class="text-[11px] text-slate-400 mt-0.5">
                    بيانات فعلية من واقع الرسائل والمحادثات وجهات الاتصال اليومية
                  </p>
                </div>

                <div class="inline-flex rounded-lg bg-slate-950 p-0.5 border border-slate-800">
                  <button
                    type="button"
                    @click="activeMetric = 'messages'; hoveredIndex = null"
                    class="px-2.5 py-1 text-[11px] font-medium rounded-md transition cursor-pointer"
                    :class="activeMetric === 'messages' ? 'bg-blue-600 text-white font-bold' : 'text-slate-400 hover:text-white'"
                  >
                    الرسائل
                  </button>
                  <button
                    type="button"
                    @click="activeMetric = 'conversations'; hoveredIndex = null"
                    class="px-2.5 py-1 text-[11px] font-medium rounded-md transition cursor-pointer"
                    :class="activeMetric === 'conversations' ? 'bg-blue-600 text-white font-bold' : 'text-slate-400 hover:text-white'"
                  >
                    المحادثات
                  </button>
                  <button
                    type="button"
                    @click="activeMetric = 'contacts'; hoveredIndex = null"
                    class="px-2.5 py-1 text-[11px] font-medium rounded-md transition cursor-pointer"
                    :class="activeMetric === 'contacts' ? 'bg-blue-600 text-white font-bold' : 'text-slate-400 hover:text-white'"
                  >
                    جهات الاتصال
                  </button>
                </div>
              </div>

              <div class="mt-4 relative" dir="ltr">
                <div
                  v-if="hoveredIndex !== null && chartPoints.points[hoveredIndex]"
                  class="pointer-events-none absolute -top-2 z-20 -translate-x-1/2 px-2.5 py-1.5 rounded-lg bg-slate-950/95 border border-blue-500/50 shadow-xl text-[11px] font-mono text-white whitespace-nowrap"
                  :style="{ left: `${(chartPoints.points[hoveredIndex].x / 640) * 100}%` }"
                >
                  <span class="text-slate-400">{{ chartPoints.points[hoveredIndex].raw?.short }}: </span>
                  <span class="font-bold text-blue-400">{{ chartPoints.points[hoveredIndex].val }}</span>
                </div>

                <div class="w-full h-44">
                  <svg viewBox="0 0 640 180" preserveAspectRatio="none" class="w-full h-full overflow-visible">
                    <defs>
                      <linearGradient id="electricBlueGradient" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#3B82F6" stop-opacity="0.30" />
                        <stop offset="100%" stop-color="#3B82F6" stop-opacity="0.00" />
                      </linearGradient>
                    </defs>

                    <line x1="20" y1="30" x2="620" y2="30" stroke="#1E293B" stroke-dasharray="3 3" stroke-width="1" />
                    <line x1="20" y1="80" x2="620" y2="80" stroke="#1E293B" stroke-dasharray="3 3" stroke-width="1" />
                    <line x1="20" y1="130" x2="620" y2="130" stroke="#1E293B" stroke-dasharray="3 3" stroke-width="1" />

                    <path v-if="chartPoints.area" :d="chartPoints.area" fill="url(#electricBlueGradient)" />
                    <path
                      v-if="chartPoints.path"
                      :d="chartPoints.path"
                      fill="none"
                      stroke="#3B82F6"
                      stroke-width="2.5"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                    />

                    <g v-for="(p, i) in chartPoints.points" :key="i">
                      <circle
                        :cx="p.x"
                        :cy="p.y"
                        :r="hoveredIndex === i ? 5 : 3.5"
                        class="transition-all duration-150 cursor-pointer"
                        :class="hoveredIndex === i ? 'fill-blue-400 stroke-white stroke-2' : 'fill-slate-900 stroke-blue-500 stroke-2'"
                        @mouseenter="hoveredIndex = i"
                        @mouseleave="hoveredIndex = null"
                        @click="hoveredIndex = hoveredIndex === i ? null : i"
                      />
                    </g>
                  </svg>
                </div>

                <div class="flex justify-between text-[10px] font-mono text-slate-500 mt-2 px-3">
                  <span v-for="(item, i) in timeSeries.filter((_, idx) => idx % 2 === 0)" :key="i">
                    {{ item.short }}
                  </span>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-800/80 grid grid-cols-3 gap-2 text-center text-xs">
              <div class="p-2 rounded bg-slate-950/60 border border-slate-800/60">
                <span class="text-[10px] text-slate-500 block">أعلى نشاط يومي</span>
                <span class="font-mono font-bold text-white text-xs">{{ maxDailyMessages }} رسالة</span>
              </div>
              <div class="p-2 rounded bg-slate-950/60 border border-slate-800/60">
                <span class="text-[10px] text-slate-500 block">متوسط الرسائل اليومي</span>
                <span class="font-mono font-bold text-blue-400 text-xs">{{ avgDailyMessages }} رسالة</span>
              </div>
              <div class="p-2 rounded bg-slate-950/60 border border-slate-800/60">
                <span class="text-[10px] text-slate-500 block">قواعد الرد الآلي النشطة</span>
                <span class="font-mono font-bold text-emerald-400 text-xs">{{ autoRepliesCount }} قاعدة</span>
              </div>
            </div>
          </div>

          <div class="lg:col-span-4 bg-slate-900/85 border border-slate-800/90 rounded-xl p-5 flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between border-b border-slate-800/80 pb-3">
                <div>
                  <h3 class="text-xs font-bold text-white uppercase tracking-wider font-mono flex items-center gap-2">
                    <Layers class="w-4 h-4 text-pink-400" />
                    <span>توزيع منصات التواصل</span>
                  </h3>
                  <p class="text-[11px] text-slate-400 mt-0.5">توزيع جهات الاتصال على القنوات</p>
                </div>
                <span class="text-[11px] font-mono text-slate-500">5 قنوات</span>
              </div>

              <div class="mt-4 space-y-3.5">
                <div v-for="p in platformsList" :key="p.key" class="space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                      <span class="font-bold text-slate-200">{{ p.name }}</span>
                      <span class="text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded border" :class="p.badgeBg">
                        {{ p.newThisWeek > 0 ? `+${p.newThisWeek} هذا الأسبوع` : (p.count > 0 ? 'نشط' : 'لا يوجد عملاء') }}
                      </span>
                    </div>
                    <div class="flex items-center gap-2">
                      <span class="font-mono text-slate-400 text-[11px]">{{ p.count }} عميل</span>
                      <span class="font-mono font-bold text-white text-xs">{{ p.share }}%</span>
                    </div>
                  </div>

                  <div class="h-2 w-full bg-slate-950 rounded-full overflow-hidden p-0.5 border border-slate-800">
                    <div class="h-full rounded-full transition-all duration-500" :class="p.color" :style="{ width: `${p.share}%` }"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-3 border-t border-slate-800/80 flex items-center justify-between text-xs">
              <span class="text-[11px] text-slate-400">حالة الربط البرمجي:</span>
              <router-link
                v-if="business.id && authStore.canManageChannels"
                :to="{ name: 'channels.index', params: { businessId: business.id } }"
                class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-400 hover:text-blue-300 transition"
              >
                <span>إعدادات القنوات</span>
                <ArrowUpRight class="w-3 h-3" />
              </router-link>
            </div>
          </div>
        </div>

        <!-- 3. OMNICHANNEL & AUTOMATION ENGINE -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
          <!-- Channels Card -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <div class="p-2 rounded-lg bg-blue-500/10 border border-blue-500/20 text-blue-400">
                    <Radio class="w-4 h-4" />
                  </div>
                  <div>
                    <h4 class="text-xs font-bold text-white">القنوات ومنصات التواصل</h4>
                    <p class="text-[10px] text-slate-400">ربط موحد للرسائل والتعليقات</p>
                  </div>
                </div>
                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-blue-500/10 text-blue-400 border border-blue-500/20">
                  {{ channelsCount }} متصلة
                </span>
              </div>

              <div class="mt-3.5 space-y-2 text-xs">
                <div class="flex items-center justify-between py-1 border-b border-slate-800/60 text-slate-400 text-[11px]">
                  <span>المنصات المدعومة:</span>
                  <span class="font-bold text-white">WhatsApp, Meta, TikTok, Telegram</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-slate-800/60 text-slate-400 text-[11px]">
                  <span>حالة مزامنة الويب هوك:</span>
                  <span class="font-mono font-bold text-emerald-400">فورية (Realtime)</span>
                </div>
                <div class="flex items-center justify-between py-1 text-slate-400 text-[11px]">
                  <span>نسبة نجاح التسليم الفعلية:</span>
                  <span class="font-mono font-bold text-emerald-400">{{ marketing.delivery_rate ?? 0 }}%</span>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-800/80">
              <router-link
                v-if="business.id && authStore.canManageChannels"
                :to="{ name: 'channels.index', params: { businessId: business.id } }"
                class="w-full flex items-center justify-center gap-1.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition"
              >
                <span>فتح إدارة القنوات</span>
                <ArrowUpRight class="w-3.5 h-3.5" />
              </router-link>
            </div>
          </div>

          <!-- Groq AI Card -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <div class="p-2 rounded-lg bg-purple-500/10 border border-purple-500/20 text-purple-400">
                    <Sparkles class="w-4 h-4" />
                  </div>
                  <div>
                    <h4 class="text-xs font-bold text-white">الردود الذكية و Groq AI</h4>
                    <p class="text-[10px] text-slate-400">رد تلقائي وتفريغ صوتي Whisper</p>
                  </div>
                </div>
                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-purple-500/10 text-purple-400 border border-purple-500/20">
                  {{ autoRepliesCount }} قاعدة
                </span>
              </div>

              <div class="mt-3.5 space-y-2 text-xs">
                <div class="flex items-center justify-between py-1 border-b border-slate-800/60 text-slate-400 text-[11px]">
                  <span>محرك المطابقة:</span>
                  <span class="font-mono text-purple-300">Exact + Contains + StartsWith</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-slate-800/60 text-slate-400 text-[11px]">
                  <span>دعم تعليقات السوشيال:</span>
                  <span class="font-bold text-emerald-400">رد عام + رسالة خاصة (DM)</span>
                </div>
                <div class="flex items-center justify-between py-1 text-slate-400 text-[11px]">
                  <span>محرك الذكاء الاصطناعي:</span>
                  <span class="font-mono font-bold text-cyan-400">Groq Llama 3.3 / 3.1</span>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-800/80">
              <router-link
                v-if="business.id && authStore.canManageChannels"
                :to="{ name: 'channels.index', params: { businessId: business.id }, query: { tab: 'ai' } }"
                class="w-full flex items-center justify-center gap-1.5 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-500 text-white font-bold text-xs transition"
              >
                <span>إعداد Groq AI والردود</span>
                <ArrowUpRight class="w-3.5 h-3.5" />
              </router-link>
            </div>
          </div>

          <!-- Dual Quota Card -->
          <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4 flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between border-b border-slate-800/80 pb-2.5">
                <div class="flex items-center gap-2">
                  <Zap class="w-4 h-4 text-emerald-400" />
                  <h4 class="text-xs font-bold text-white">سعة استهلاك الرسائل</h4>
                </div>
                <span class="text-[10px] font-mono text-emerald-400 font-semibold">
                  {{ quota.is_unlimited ? 'سعة غير محدودة' : (quota.remaining ?? 0) + ' متبقي' }}
                </span>
              </div>

              <div class="mt-3.5 space-y-2.5 text-xs">
                <div class="p-2.5 rounded-lg bg-slate-950/70 border border-slate-800/80">
                  <div class="flex items-center justify-between text-[11px] mb-1.5">
                    <span class="text-slate-400">الرسائل الاعتيادية (بشري + ردود):</span>
                    <span class="font-mono font-bold text-white">
                      {{ quota.used || 0 }} / {{ quota.is_unlimited ? '∞' : (quota.limit || 0) }}
                    </span>
                  </div>
                  <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                    <div
                      class="h-full bg-blue-500 transition-all duration-500"
                      :style="{ width: quota.is_unlimited ? '10%' : Math.min(100, Math.round(((quota.used || 0) / (quota.limit || 1)) * 100)) + '%' }"
                    ></div>
                  </div>
                </div>

                <div class="p-2.5 rounded-lg bg-slate-950/70 border border-purple-800/40">
                  <div class="flex items-center justify-between text-[11px] mb-1.5">
                    <span class="text-purple-300 flex items-center gap-1">
                      <Sparkles class="w-3 h-3 text-purple-400" />
                      <span>رسائل الذكاء الاصطناعي (Groq AI):</span>
                    </span>
                    <span class="font-mono font-bold text-purple-200">
                      {{ quota.ai_used || 0 }} / {{ quota.ai_is_unlimited ? '∞' : (quota.ai_limit || 0) }}
                    </span>
                  </div>
                  <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                    <div
                      class="h-full bg-purple-500 transition-all duration-500"
                      :style="{ width: quota.ai_is_unlimited ? '10%' : Math.min(100, Math.round(((quota.ai_used || 0) / (quota.ai_limit || 1)) * 100)) + '%' }"
                    ></div>
                  </div>
                </div>

                <div class="flex items-center justify-between py-1 text-slate-400 text-[11px]">
                  <span>تاريخ تجديد الباقة:</span>
                  <span class="font-mono text-slate-300">{{ quota.resets_at || 'نهاية دورة الفاتورة' }}</span>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-800/80 flex justify-end">
              <router-link
                :to="{ name: 'inbox.index' }"
                class="w-full flex items-center justify-center gap-1.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700/80 font-bold text-xs transition"
              >
                <span>فتح صندوق الوارد والمحادثات</span>
                <ChevronRight class="w-3.5 h-3.5" />
              </router-link>
            </div>
          </div>
        </div>

        <!-- 4. TEAM PERFORMANCE -->
        <div class="bg-slate-900/85 border border-slate-800/90 rounded-xl p-4">
          <div class="flex items-center justify-between border-b border-slate-800/80 pb-3">
            <div class="flex items-center gap-2">
              <Users class="w-4 h-4 text-purple-400" />
              <div>
                <h3 class="text-xs font-bold text-white uppercase tracking-wider font-mono">
                  سرعة الفريق واستجابة الوكلاء
                </h3>
                <p class="text-[11px] text-slate-400">توزيع المحادثات ومعالجة طلبات العملاء عبر الفريق</p>
              </div>
            </div>
            <router-link
              v-if="authStore.canManageTeam"
              :to="{ name: 'team.index' }"
              class="text-xs text-blue-400 hover:text-blue-300 font-semibold flex items-center gap-1"
            >
              <span>إدارة الفريق</span>
              <ArrowUpRight class="w-3.5 h-3.5" />
            </router-link>
          </div>

          <div class="mt-3 overflow-x-auto">
            <table class="w-full text-start text-xs">
              <thead class="text-slate-500 border-b border-slate-800/80 uppercase font-semibold text-[11px]">
                <tr>
                  <th class="py-2 px-3 text-start">عضو الفريق</th>
                  <th class="py-2 px-3 text-start">الدور</th>
                  <th class="py-2 px-3 text-end">المحادثات المنجزة</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60 text-slate-300">
                <tr v-if="teamPerformance.length === 0">
                  <td colspan="3" class="py-6 text-center text-slate-500">لا يوجد أعضاء في الفريق حالياً.</td>
                </tr>
                <tr v-for="(member, idx) in teamPerformance" :key="idx" class="hover:bg-slate-800/30 transition">
                  <td class="py-2.5 px-3">
                    <div class="flex items-center gap-2.5">
                      <div class="w-6 h-6 rounded-lg bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-slate-200 text-xs">
                        {{ member.name.charAt(0).toUpperCase() }}
                      </div>
                      <span class="font-bold text-white text-xs">{{ member.name }}</span>
                    </div>
                  </td>
                  <td class="py-2.5 px-3">
                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-800 text-slate-400 border border-slate-700/80">
                      {{ member.role === 'admin' ? 'مسؤول' : member.role === 'supervisor' ? 'مشرف' : 'وكيل' }}
                    </span>
                  </td>
                  <td class="py-2.5 px-3 text-end font-mono font-bold text-white">{{ member.handled }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </AppShellLayout>
  </ion-page>
</template>
