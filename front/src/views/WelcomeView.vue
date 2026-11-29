<script setup>
import { computed, onMounted, ref } from 'vue';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import ApplicationLogo from '@/components/ApplicationLogo.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import {
  Sparkles,
  ShieldCheck,
  Zap,
  Send,
  Repeat,
  Inbox,
  MessageSquare,
  CheckCircle2,
  ArrowLeft,
  Users,
  Check,
  ChevronDown,
  Smartphone,
  Globe,
  Bot,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const faqOpen = ref([0]);
const plans = ref([]);
const loadingPlans = ref(false);

const dashboardRoute = computed(() => {
  if (authStore.isSuperAdmin) return { name: 'admin.overview' };
  if (authStore.isTeam) return { name: 'inbox.index' };
  return { name: 'dashboard' };
});

function setPageTitle() {
  document.title = 'Vertex - منصة أتمتة خدمة العملاء والمحادثات الموحدة عبر 5 قنوات';
}

function toggleFaq(index) {
  if (faqOpen.value.includes(index)) {
    faqOpen.value = faqOpen.value.filter((i) => i !== index);
  } else {
    faqOpen.value.push(index);
  }
}

function scrollToSection(id) {
  const el = document.getElementById(id);
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}

const faqs = [
  {
    q: 'كيف تضمن منصة Vertex حماية رقم الواتساب من الحظر؟',
    a: 'نستخدم نظام ردود تفاعلية ومحاكاة بشرية متقدمة (Human-like Typing Presence) مع الردود الواردة حصراً، مما يحاكي السلوك البشري الطبيعي تماماً ويمنع خوارزميات واتساب من رصد أي نشاط غير مرغوب به.',
  },
  {
    q: 'هل يمكن ربط أكثر من منصة معاً لنفس المتجر؟',
    a: 'نعم! يمكنك ربط واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك في متجر واحد، والرد على جميع الرسائل والتعليقات الواردة من صندوق وارد موحد دون الحاجة لفتح كل تطبيق على حدة.',
  },
  {
    q: 'هل يمكن لفريق العمل العمل معي على نفس الحساب؟',
    a: 'بالتأكيد، يمكنك إضافة أعضاء فريق بصلاحيات محددة (مسؤول، مشرف، وكيل دعم) وتعيين المحادثات لهم وتتبع أدائهم بدقة.',
  },
  {
    q: 'كيف يعمل الرد الآلي بالذكاء الاصطناعي؟',
    a: 'يمكنك تفعيل الرد الآلي خارج ساعات العمل أو على مدار الساعة، حيث يقوم المساعد الذكي بالرد على أسئلة العملاء واستفسارات المنتجات بأسلوب طبيعي ومخصص لمتجرك.',
  },
];

onIonViewWillEnter(setPageTitle);

onMounted(async () => {
  setPageTitle();
  loadingPlans.value = true;
  try {
    const { data } = await api.get('/public/plans');
    plans.value = data?.data?.plans || [];
    if (typeof data?.data?.google_auth_enabled === 'boolean') {
      authStore.googleAuthEnabled = data.data.google_auth_enabled;
    }
  } catch {
    plans.value = [];
  } finally {
    loadingPlans.value = false;
  }
});
</script>

<template>
  <ion-page>
    <ion-content :fullscreen="true">
      <div
        class="min-h-dvh-screen bg-[var(--bg-canvas)] text-[var(--text-primary)] font-sans selection:bg-indigo-600 selection:text-white relative overflow-x-hidden pb-safe"
        dir="rtl"
      >
        <div
          class="absolute inset-0 bg-[linear-gradient(to_right,var(--grid-line)_1px,transparent_1px),linear-gradient(to_bottom,var(--grid-line)_1px,transparent_1px)] bg-[size:3.5rem_3.5rem] pointer-events-none"
          aria-hidden="true"
        ></div>
        <div
          class="absolute top-0 end-1/4 w-64 sm:w-[460px] h-64 sm:h-[460px] bg-indigo-500/10 dark:bg-indigo-600/15 rounded-full blur-[120px] pointer-events-none"
          aria-hidden="true"
        ></div>
        <div
          class="absolute top-1/3 start-4 w-56 sm:w-[420px] h-56 sm:h-[420px] bg-purple-500/10 dark:bg-purple-600/12 rounded-full blur-[130px] pointer-events-none"
          aria-hidden="true"
        ></div>

        <!-- 1. NAVIGATION BAR -->
        <header class="sticky top-0 z-40 backdrop-blur-xl bg-[var(--bg-surface-glass)] border-b border-[var(--border-subtle)] pt-safe">
          <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-2">
            <router-link :to="{ name: 'welcome' }" class="flex items-center gap-2.5 group min-w-0 shrink-0">
              <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/35 flex items-center justify-center text-[var(--accent-primary)] group-hover:scale-105 transition shadow-xs shrink-0">
                <ApplicationLogo class="h-5 w-auto fill-current" />
              </div>
              <div dir="ltr" class="min-w-0">
                <span class="font-black text-base text-[var(--text-primary)] block leading-tight">VERTEX</span>
                <span class="hidden sm:block text-xs font-mono text-[var(--text-muted)] leading-tight">Marketing Cloud</span>
              </div>
            </router-link>

            <nav class="hidden md:flex items-center gap-1.5 text-sm font-semibold text-[var(--text-secondary)]" aria-label="أقسام الصفحة">
              <button type="button" @click="scrollToSection('features')" class="min-h-[44px] px-3 py-2 rounded-xl hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer whitespace-nowrap">المميزات</button>
              <button type="button" @click="scrollToSection('channels')" class="min-h-[44px] px-3 py-2 rounded-xl hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer whitespace-nowrap">القنوات المدعومة</button>
              <button type="button" @click="scrollToSection('how-it-works')" class="min-h-[44px] px-3 py-2 rounded-xl hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer whitespace-nowrap">كيف يعمل؟</button>
              <button type="button" @click="scrollToSection('pricing')" class="min-h-[44px] px-3 py-2 rounded-xl hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer whitespace-nowrap">الأسعار</button>
              <button type="button" @click="scrollToSection('faq')" class="min-h-[44px] px-3 py-2 rounded-xl hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer whitespace-nowrap">الأسئلة الشائعة</button>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
              <ThemeToggle variant="compact" />

              <template v-if="authStore.isAuthenticated">
                <router-link
                  :to="dashboardRoute"
                  class="min-h-[44px] inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm shadow-sm shadow-indigo-500/25 transition whitespace-nowrap"
                >
                  <span>لوحة التحكم</span>
                  <ArrowLeft class="w-4 h-4" aria-hidden="true" />
                </router-link>
              </template>
              <template v-else>
                <router-link
                  :to="{ name: 'login' }"
                  class="min-h-[44px] inline-flex items-center px-3 sm:px-4 py-2 rounded-xl text-sm font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition whitespace-nowrap"
                >
                  دخول
                </router-link>
                <router-link
                  :to="{ name: 'register' }"
                  class="min-h-[44px] inline-flex items-center gap-1.5 px-3.5 sm:px-4 py-2 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm shadow-sm shadow-indigo-500/25 transition whitespace-nowrap"
                >
                  <span>ابدأ مجاناً</span>
                  <ArrowLeft class="w-4 h-4" aria-hidden="true" />
                </router-link>
              </template>
            </div>
          </div>
        </header>

        <!-- 2. HERO SECTION -->
        <section class="relative pt-12 pb-16 sm:pt-20 sm:pb-24 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
          <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-semibold bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-[var(--text-secondary)] mb-6 shadow-[var(--shadow-card)]">
            <span class="w-2 h-2 rounded-full bg-indigo-500 animate-pulse shrink-0" aria-hidden="true"></span>
            <span>الجيل الجديد لأتمتة خدمة العملاء والمحادثات الموحدة</span>
            <span dir="ltr" class="px-2 py-0.5 rounded-full text-xs font-mono bg-indigo-50 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 font-bold">v2.4</span>
          </div>

          <h1 class="text-3xl sm:text-5xl lg:text-6xl font-black text-[var(--text-primary)] max-w-4xl mx-auto leading-tight tracking-tight">
            منصة واحدة لتوحيد محادثات خدمة العملاء والمبيعات الذكية
          </h1>

          <p class="mt-5 text-sm sm:text-base text-[var(--text-secondary)] max-w-2xl mx-auto leading-relaxed">
            اربط <span class="text-emerald-600 dark:text-emerald-400 font-semibold">واتساب</span>، <span class="text-sky-600 dark:text-sky-400 font-semibold">تيليجرام</span>، <span class="text-indigo-600 dark:text-indigo-400 font-semibold">فيسبوك</span>، <span class="text-pink-600 dark:text-pink-400 font-semibold">إنستجرام</span>، و<span class="text-cyan-600 dark:text-cyan-400 font-semibold">تيك توك</span> في مكان واحد. ردود تلقائية ذكية بالذكاء الاصطناعي، صندوق وارد موحد، وتصدير كامل لبيانات العملاء.
          </p>

          <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-3.5">
            <router-link
              :to="authStore.isAuthenticated ? dashboardRoute : { name: 'register' }"
              class="w-full sm:w-auto min-h-[48px] inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm shadow-md shadow-indigo-500/25 transition"
            >
              <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>ابدأ تجربتك المجانية (14 يوماً مجاناً)</span>
              <ArrowLeft class="w-4 h-4 shrink-0" aria-hidden="true" />
            </router-link>

            <router-link
              :to="authStore.isAuthenticated ? dashboardRoute : { name: 'login' }"
              class="w-full sm:w-auto min-h-[48px] inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-[var(--bg-surface)] hover:bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-strong)] font-semibold text-sm shadow-xs transition"
            >
              <span>{{ authStore.isAuthenticated ? 'الانتقال للوحة التحكم' : 'دخول أصحاب المتاجر' }}</span>
            </router-link>
          </div>

          <div class="mt-8 flex flex-wrap items-center justify-center gap-4 sm:gap-6 text-xs text-[var(--text-secondary)]">
            <span class="flex items-center gap-1.5">
              <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
              <span>بدون بطاقة ائتمان</span>
            </span>
            <span class="flex items-center gap-1.5">
              <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
              <span>جاهز للعمل في دقيقتين</span>
            </span>
            <span class="flex items-center gap-1.5">
              <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
              <span>5 منصات تواصل موحدة</span>
            </span>
          </div>

          <!-- 3. INTERACTIVE HERO DASHBOARD PREVIEW -->
          <div class="mt-12 sm:mt-14 relative max-w-5xl mx-auto rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] p-2 sm:p-4 shadow-[var(--shadow-modal)]">
            <div class="rounded-xl bg-[var(--bg-canvas)] border border-[var(--border-subtle)] p-4 sm:p-6 space-y-5 text-start">
              <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-[var(--border-subtle)]">
                <div class="flex items-center gap-1.5 min-w-0">
                  <span class="w-3 h-3 rounded-full bg-rose-500 shrink-0" aria-hidden="true"></span>
                  <span class="w-3 h-3 rounded-full bg-amber-500 shrink-0" aria-hidden="true"></span>
                  <span class="w-3 h-3 rounded-full bg-emerald-500 shrink-0" aria-hidden="true"></span>
                  <span dir="ltr" class="text-xs font-mono text-[var(--text-muted)] ms-2 truncate">app.vertex.cloud/dashboard</span>
                </div>
                <BaseBadge tone="success" dot pulse>
                  <span dir="ltr">All Systems Operational</span>
                </BaseBadge>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div class="p-4 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-xs">
                  <span class="text-xs text-[var(--text-secondary)] block mb-1">سرعة الاستجابة</span>
                  <span class="text-xl font-black text-emerald-600 dark:text-emerald-400 block">فورية</span>
                  <span class="text-xs text-[var(--text-muted)] mt-1 block">تحديثات <span dir="ltr">Realtime</span> عبر <span dir="ltr">Reverb</span></span>
                </div>
                <div class="p-4 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-xs">
                  <span class="text-xs text-[var(--text-secondary)] block mb-1">الرسائل الموجهة</span>
                  <span dir="ltr" class="text-xl font-black text-[var(--text-primary)] block">14,250</span>
                  <span class="text-xs text-indigo-600 dark:text-indigo-400 mt-1 block">صندوق وارد موحد وسريع</span>
                </div>
                <div class="p-4 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-xs">
                  <span class="text-xs text-[var(--text-secondary)] block mb-1">القنوات المتصلة</span>
                  <span class="text-xl font-black text-indigo-600 dark:text-indigo-400 block">5 قنوات</span>
                  <span dir="ltr" class="text-xs text-[var(--text-muted)] mt-1 block">WA • TG • FB • IG • TT</span>
                </div>
                <div class="p-4 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-xs">
                  <span class="text-xs text-[var(--text-secondary)] block mb-1">محرك الذكاء الاصطناعي</span>
                  <span dir="ltr" class="text-xl font-black text-emerald-600 dark:text-emerald-400 block">Groq AI</span>
                  <span class="text-xs text-[var(--text-muted)] mt-1 block">ردود ذكية + تلخيص فوري</span>
                </div>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] flex flex-col md:flex-row items-start md:items-center justify-between gap-3">
                <div class="flex items-start sm:items-center gap-3">
                  <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                    <Send class="w-4 h-4" aria-hidden="true" />
                  </div>
                  <div>
                    <span class="text-sm font-semibold text-[var(--text-primary)] block">مساعد الذكاء الاصطناعي: الرد على الاستفسارات فورياً</span>
                    <span class="text-xs text-[var(--text-secondary)]">فهم طبيعي للهجات العربية وإجابة تلقائية على استفسارات الأسعار والمخزون</span>
                  </div>
                </div>
                <BaseBadge tone="success">مكتمل بنجاح (100%)</BaseBadge>
              </div>
            </div>
          </div>
        </section>

        <!-- 4. SUPPORTED PLATFORMS SECTION -->
        <section id="channels" class="py-16 bg-[var(--bg-surface)]/70 border-y border-[var(--border-subtle)]">
          <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400 block mb-2">تكامل شامل</span>
            <h2 class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] tracking-tight">5 منصات رئيسية في شاشة واحدة</h2>
            <p class="text-sm text-[var(--text-secondary)] max-w-xl mx-auto mt-2">
              تواصل مع عملائك أينما كانوا دون تشتت بين التطبيقات واللوحات المختلفة
            </p>

            <div class="mt-10 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
              <div class="p-5 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-emerald-500/50 transition text-start space-y-3 shadow-[var(--shadow-card)]">
                <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                  <MessageSquare class="w-5 h-5" aria-hidden="true" />
                </div>
                <h3 class="font-semibold text-base text-[var(--text-primary)]">واتساب (<span dir="ltr">WhatsApp</span>)</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  ربط سريع بـ <span dir="ltr">QR Code</span> أو كود الاقتران عبر <span dir="ltr">Baileys</span>. استقبال فوري للمحادثات، ردود ذكية، ومزامنة في الوقت الفعلي.
                </p>
              </div>

              <div class="p-5 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-sky-500/50 transition text-start space-y-3 shadow-[var(--shadow-card)]">
                <div class="w-11 h-11 rounded-xl bg-sky-50 dark:bg-sky-500/15 border border-sky-200 dark:border-sky-500/30 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                  <Send class="w-5 h-5" aria-hidden="true" />
                </div>
                <h3 class="font-semibold text-base text-[var(--text-primary)]">تيليجرام (<span dir="ltr">Telegram</span>)</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  ربط بوت تيليجرام برمز التوكن في ثوانٍ. استقبال المحادثات، إرسال إشعارات وتحديثات الطلبات للعملاء فورياً.
                </p>
              </div>

              <div class="p-5 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-indigo-500/50 transition text-start space-y-3 shadow-[var(--shadow-card)]">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                  <Globe class="w-5 h-5" aria-hidden="true" />
                </div>
                <h3 class="font-semibold text-base text-[var(--text-primary)]">فيسبوك ماسنجر</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  ربط صفحات فيسبوك بضغطة زر عبر <span dir="ltr">Meta OAuth</span> والرد الفوري على الرسائل وتعليقات الإعلانات.
                </p>
              </div>

              <div class="p-5 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-pink-500/50 transition text-start space-y-3 shadow-[var(--shadow-card)]">
                <div class="w-11 h-11 rounded-xl bg-pink-50 dark:bg-pink-500/15 border border-pink-200 dark:border-pink-500/30 text-pink-600 dark:text-pink-400 flex items-center justify-center">
                  <Smartphone class="w-5 h-5" aria-hidden="true" />
                </div>
                <h3 class="font-semibold text-base text-[var(--text-primary)]">إنستجرام دايركت</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  إدارة الرسائل المباشرة والاستفسارات على المنشورات والقصص، وتحويل المتابعين إلى مبيعات مؤكدة.
                </p>
              </div>

              <div class="p-5 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-cyan-500/50 transition text-start space-y-3 sm:col-span-2 lg:col-span-1 shadow-[var(--shadow-card)]">
                <div class="w-11 h-11 rounded-xl bg-cyan-50 dark:bg-cyan-500/15 border border-cyan-200 dark:border-cyan-500/30 text-cyan-600 dark:text-cyan-400 flex items-center justify-center">
                  <Zap class="w-5 h-5" aria-hidden="true" />
                </div>
                <h3 class="font-semibold text-base text-[var(--text-primary)]">تيك توك للأعمال</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  ربط رسمي عبر <span dir="ltr">TikTok OAuth v2</span> لمتابعة رسائل العملاء والرد التلقائي على تعليقات الفيديوهات.
                </p>
              </div>
            </div>
          </div>
        </section>

        <!-- 5. BENTO GRID FEATURES -->
        <section id="features" class="py-16 sm:py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div class="text-center mb-10 sm:mb-12">
            <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400 block mb-2">مميزات مصممة للمبيعات</span>
            <h2 class="text-2xl sm:text-4xl font-black text-[var(--text-primary)] tracking-tight">كل ما يحتاجه متجرك لمضاعفة أرباحه</h2>
            <p class="text-sm text-[var(--text-secondary)] max-w-xl mx-auto mt-2">
              أدوات أتمتة قوية تم بناؤها لتوفير ساعات من العمل اليدوي وحماية أرقامك وقنواتك
            </p>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6">
            <div class="md:col-span-2 p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-4">
              <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                <Inbox class="w-6 h-6" aria-hidden="true" />
              </div>
              <h3 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">صندوق الوارد الموحد (<span dir="ltr">Omnichannel Inbox</span>)</h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed max-w-xl">
                لا داعي لفتح خمسة تطبيقات ومتابعة الرسائل بشكل مشتت. يجمع لك <span dir="ltr">Vertex</span> كافة المحادثات الواردة من واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك في شاشة واحدة منظمة مع تصنيف الحالات، إسناد الوكلاء، وتحديثات فورية.
              </p>
              <div class="pt-2 flex flex-wrap gap-2 text-xs font-semibold text-[var(--text-primary)]">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]"><Check class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />تصنيف المحادثات (مفتوحة، مغلقة، معلقة)</span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]"><Check class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />إسناد وتوزيع على الفريق</span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]"><Check class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />بحث سريع في سجل الرسائل</span>
              </div>
            </div>

            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-4">
              <div class="w-12 h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                <ShieldCheck class="w-6 h-6" aria-hidden="true" />
              </div>
              <h3 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">معالجة سريعة وموثوقة للرسائل</h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                تنظيم إرسال الرسائل عبر طوابير معالجة متزامنة وتوزيع منضبط لكل جلسة واتساب لضمان استقرار الاتصال وسرعة التسليم.
              </p>
              <div dir="ltr" class="text-xs font-mono text-emerald-600 dark:text-emerald-400 font-bold">
                Realtime Queue Processing
              </div>
            </div>

            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-4">
              <div class="w-12 h-12 rounded-2xl bg-purple-50 dark:bg-purple-500/15 border border-purple-200 dark:border-purple-500/30 text-purple-600 dark:text-purple-400 flex items-center justify-center">
                <Repeat class="w-6 h-6" aria-hidden="true" />
              </div>
              <h3 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">الرد الآلي على التعليقات</h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                رد فوري على تعليقات العملاء في منشورات فيسبوك وإنستجرام وتيك توك، مع إرسال رسالة ترحيبية وتفاصيل في الخاص (<span dir="ltr">DM</span>) تلقائياً.
              </p>
            </div>

            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-4">
              <div class="w-12 h-12 rounded-2xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                <Users class="w-6 h-6" aria-hidden="true" />
              </div>
              <h3 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">إدارة وتصدير جهات الاتصال</h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                سجل عملاء منظم يجمع كافة المحادثات وتفاصيل العملاء، مع إمكانية تصدير كامل البيانات بصيغة <span dir="ltr">CSV</span> لتظل على تواصل دائم مع جمهورك.
              </p>
            </div>

            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-4">
              <div class="w-12 h-12 rounded-2xl bg-pink-50 dark:bg-pink-500/15 border border-pink-200 dark:border-pink-500/30 text-pink-600 dark:text-pink-400 flex items-center justify-center">
                <Bot class="w-6 h-6" aria-hidden="true" />
              </div>
              <h3 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">الرد الآلي بالذكاء الاصطناعي</h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                ردود ذكية على مدار 24 ساعة خارج أوقات العمل تفهم لهجة العميل، تجيب عن الأسئلة الشائعة، وتحفظ الطلبات المحتملة.
              </p>
            </div>
          </div>
        </section>

        <!-- 6. HOW IT WORKS -->
        <section id="how-it-works" class="py-16 bg-[var(--bg-surface)]/70 border-y border-[var(--border-subtle)]">
          <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400 block mb-2">سهولة وبساطة</span>
            <h2 class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] tracking-tight">ابدأ العمل في 3 خطوات فقط</h2>

            <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-5 text-start">
              <div class="p-6 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-3">
                <div class="w-9 h-9 rounded-xl bg-[var(--accent-primary)] text-white font-mono font-bold flex items-center justify-center text-sm">1</div>
                <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">أنشئ حسابك واربط قنواتك</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  امسح <span dir="ltr">QR Code</span> لربط واتساب، أدخل توكن تيليجرام، واربط فيسبوك وإنستجرام وتيك توك بضغطة زر عبر <span dir="ltr">OAuth 2.0</span>.
                </p>
              </div>

              <div class="p-6 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-3">
                <div class="w-9 h-9 rounded-xl bg-[var(--accent-primary)] text-white font-mono font-bold flex items-center justify-center text-sm">2</div>
                <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">فعل المساعد الذكي والردود التلقائية</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  حدد قواعد الرد التلقائي وخصص نبرة المساعد الذكي ليرد فورياً على رسائل واستفسارات عملائك على مدار الساعة.
                </p>
              </div>

              <div class="p-6 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-3">
                <div class="w-9 h-9 rounded-xl bg-[var(--accent-primary)] text-white font-mono font-bold flex items-center justify-center text-sm">3</div>
                <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">أدر المحادثات من صندوق الوارد الموحد</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  استقبل كل الرسائل والتعليقات في صندوق وارد متزامن وسريع يرفع رضا العملاء ويسرع إغلاق المبيعات.
                </p>
              </div>
            </div>
          </div>
        </section>

        <!-- 7. PRICING PLANS -->
        <section id="pricing" class="py-16 sm:py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
          <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400 block mb-2">باقات شفافة</span>
          <h2 class="text-2xl sm:text-4xl font-black text-[var(--text-primary)] tracking-tight">خطط أسعار تناسب حجم متجرك</h2>
          <p class="text-sm text-[var(--text-secondary)] max-w-xl mx-auto mt-2">
            اختر الخطة المناسبة لك مع إمكانية الترقية أو الإلغاء في أي وقت
          </p>

          <!-- Dynamic API Plans -->
          <div v-if="plans.length > 0" class="mt-12 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 text-start">
            <div
              v-for="(plan, idx) in plans"
              :key="plan.id"
              class="p-6 sm:p-8 rounded-2xl space-y-6 relative flex flex-col justify-between bg-[var(--bg-surface)] shadow-[var(--shadow-card)]"
              :class="plan.type === 'premium' || idx === 1
                ? 'border-2 border-[var(--accent-primary)] ring-4 ring-[var(--accent-soft)]'
                : 'border border-[var(--border-subtle)]'"
            >
              <span
                v-if="plan.type === 'premium' || idx === 1"
                class="absolute -top-3.5 start-1/2 -translate-x-1/2 px-3.5 py-1 rounded-full text-xs font-semibold bg-[var(--accent-primary)] text-white shadow-sm whitespace-nowrap"
              >
                الأكثر طلباً
              </span>

              <div class="space-y-5">
                <div>
                  <h3 class="font-semibold text-lg text-[var(--text-primary)]">{{ plan.name }}</h3>
                  <p class="text-sm text-[var(--text-secondary)] mt-1 leading-relaxed">
                    {{ plan.description || 'تشمل كافة قنوات التواصل الموحدة والردود الذكية' }}
                  </p>
                </div>

                <div class="text-3xl font-black text-[var(--text-primary)]">
                  <span dir="ltr">{{ Number(plan.price_monthly).toLocaleString() }}</span>
                  <span class="text-sm font-normal text-[var(--text-secondary)] ms-1.5">ج.م / شهرياً</span>
                </div>

                <ul class="space-y-3 text-sm text-[var(--text-primary)]">
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>{{ plan.max_businesses ? `حتى ${plan.max_businesses} متجر` : 'متاجر غير محدودة' }}</span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>
                      {{
                        plan.monthly_message_quota !== null && plan.monthly_message_quota !== undefined
                          ? `${Number(plan.monthly_message_quota).toLocaleString()} رسالة شهرياً`
                          : 'رسائل واردة وردود غير محدودة'
                      }}
                    </span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>كافة القنوات الـ 5 (واتساب، تيليجرام، فيسبوك، إنستجرام، تيك توك)</span>
                  </li>
                  <li class="flex items-center gap-2">
                    <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                    <span>الردود الذكية + <span dir="ltr">AI Auto-Reply</span> + تصدير <span dir="ltr">CSV</span></span>
                  </li>
                </ul>
              </div>

              <router-link
                :to="{ name: 'register', query: { plan_id: plan.id } }"
                class="min-h-[44px] flex items-center justify-center w-full py-2.5 px-4 rounded-xl font-semibold text-sm text-center transition"
                :class="plan.type === 'premium' || idx === 1
                  ? 'bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white shadow-sm shadow-indigo-500/25'
                  : 'bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)]'"
              >
                ابدأ تجربة الـ 14 يوماً
              </router-link>
            </div>
          </div>

          <!-- Static fallback while loading or if API returned empty -->
          <div v-else class="mt-12 grid grid-cols-1 md:grid-cols-3 gap-6 text-start">
            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-6 flex flex-col justify-between">
              <div class="space-y-4">
                <div>
                  <h3 class="font-semibold text-lg text-[var(--text-primary)]">الباقة الأساسية (<span dir="ltr">Starter</span>)</h3>
                  <p class="text-sm text-[var(--text-secondary)] mt-1">للمتاجر الناشئة وأصحاب المشاريع الفردية</p>
                </div>
                <div class="text-3xl font-black text-[var(--text-primary)]">
                  <span dir="ltr">290</span> <span class="text-sm font-normal text-[var(--text-secondary)]">ج.م / شهرياً</span>
                </div>
                <ul class="space-y-2.5 text-sm text-[var(--text-primary)]">
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>متجر واحد (1)</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>واتساب + تيليجرام</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>3,000 رسالة شهرياً</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>صندوق وارد موحد وقواعد ردود ذكية</span></li>
                </ul>
              </div>
              <router-link :to="{ name: 'register' }" class="min-h-[44px] flex items-center justify-center w-full py-2.5 px-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] border border-[var(--border-strong)] text-[var(--text-primary)] font-semibold text-sm transition">
                ابدأ الآن
              </router-link>
            </div>

            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border-2 border-[var(--accent-primary)] ring-4 ring-[var(--accent-soft)] shadow-[var(--shadow-card)] space-y-6 relative flex flex-col justify-between">
              <span class="absolute -top-3.5 start-1/2 -translate-x-1/2 px-3.5 py-1 rounded-full text-xs font-semibold bg-[var(--accent-primary)] text-white shadow-sm whitespace-nowrap">
                الأكثر طلباً
              </span>
              <div class="space-y-4">
                <div>
                  <h3 class="font-semibold text-lg text-[var(--text-primary)]">باقة النمو (<span dir="ltr">Pro</span>)</h3>
                  <p class="text-sm text-[var(--text-secondary)] mt-1">للمتاجر السريعة النمو التي تريد أقصى نتائج</p>
                </div>
                <div class="text-3xl font-black text-[var(--text-primary)]">
                  <span dir="ltr">790</span> <span class="text-sm font-normal text-[var(--text-secondary)]">ج.م / شهرياً</span>
                </div>
                <ul class="space-y-2.5 text-sm text-[var(--text-primary)]">
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>حتى 5 متاجر</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>كافة القنوات الـ 5 الموحدة</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>15,000 رسالة شهرياً</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>ردود ذكية + تصدير <span dir="ltr">CSV</span></span></li>
                </ul>
              </div>
              <router-link :to="{ name: 'register' }" class="min-h-[44px] flex items-center justify-center w-full py-2.5 px-4 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm shadow-sm shadow-indigo-500/25 transition">
                ابدأ تجربة الـ 14 يوماً
              </router-link>
            </div>

            <div class="p-6 sm:p-8 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] space-y-6 flex flex-col justify-between">
              <div class="space-y-4">
                <div>
                  <h3 class="font-semibold text-lg text-[var(--text-primary)]">باقة الشركات (<span dir="ltr">Enterprise</span>)</h3>
                  <p class="text-sm text-[var(--text-secondary)] mt-1">للوكالات الإعلانية وكبار التجار والشركات</p>
                </div>
                <div class="text-3xl font-black text-[var(--text-primary)]">
                  <span dir="ltr">1,990</span> <span class="text-sm font-normal text-[var(--text-secondary)]">ج.م / شهرياً</span>
                </div>
                <ul class="space-y-2.5 text-sm text-[var(--text-primary)]">
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>متاجر غير محدودة</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>رسائل واردة وردود غير محدودة</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>خوادم معزولة وأولوية دعم</span></li>
                  <li class="flex items-center gap-2"><Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" /><span>دعم فني مخصص ومستشار نمو</span></li>
                </ul>
              </div>
              <router-link :to="{ name: 'register' }" class="min-h-[44px] flex items-center justify-center w-full py-2.5 px-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] border border-[var(--border-strong)] text-[var(--text-primary)] font-semibold text-sm transition">
                تواصل معنا
              </router-link>
            </div>
          </div>
        </section>

        <!-- 8. FAQ SECTION -->
        <section id="faq" class="py-16 bg-[var(--bg-surface)]/70 border-t border-[var(--border-subtle)]">
          <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400 block mb-2">إجابات واضحة</span>
            <h2 class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] mb-8 tracking-tight">الأسئلة الشائعة</h2>

            <div class="space-y-3 text-start">
              <div
                v-for="(faq, i) in faqs"
                :key="i"
                class="rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-xs overflow-hidden"
              >
                <button
                  type="button"
                  @click="toggleFaq(i)"
                  :aria-expanded="faqOpen.includes(i)"
                  class="w-full min-h-[52px] p-4 sm:p-5 flex items-center justify-between gap-3 text-start cursor-pointer hover:bg-[var(--bg-elevated)] transition"
                >
                  <span class="font-semibold text-sm text-[var(--text-primary)]">{{ faq.q }}</span>
                  <ChevronDown
                    class="w-4 h-4 text-[var(--text-secondary)] transition shrink-0"
                    :class="{ 'rotate-180 text-[var(--accent-primary)]': faqOpen.includes(i) }"
                    aria-hidden="true"
                  />
                </button>
                <div v-if="faqOpen.includes(i)" class="px-4 pb-4 sm:px-5 sm:pb-5 pt-3 border-t border-[var(--border-subtle)] text-sm text-[var(--text-secondary)] leading-relaxed">
                  {{ faq.a }}
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- 9. FINAL CTA BANNER -->
        <section class="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
          <div class="p-6 sm:p-14 rounded-3xl bg-gradient-to-br from-indigo-600 to-purple-700 text-white relative overflow-hidden shadow-xl">
            <div class="relative z-10 max-w-2xl mx-auto space-y-4">
              <h2 class="text-2xl sm:text-4xl font-black text-white">
                جاهز لمضاعفة مبيعات متجرك وتوفير ساعات العمل؟
              </h2>
              <p class="text-sm sm:text-base text-indigo-100 leading-relaxed">
                انضم إلى مئات المتاجر التي تعتمد على <span dir="ltr">Vertex</span> يومياً في إدارة قنواتها والتواصل مع عملائها.
              </p>
              <div class="pt-2">
                <router-link
                  :to="{ name: 'register' }"
                  class="min-h-[48px] inline-flex items-center justify-center gap-2 px-8 py-3 rounded-xl bg-white hover:bg-indigo-50 text-indigo-700 font-bold text-sm shadow-lg transition"
                >
                  <span>ابدأ الآن مجاناً</span>
                  <ArrowLeft class="w-4 h-4" aria-hidden="true" />
                </router-link>
              </div>
            </div>
          </div>
        </section>

        <!-- 10. FOOTER -->
        <footer class="border-t border-[var(--border-subtle)] bg-[var(--bg-surface)] py-10 text-xs text-[var(--text-secondary)]">
          <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="flex flex-wrap items-center justify-center gap-2">
              <ApplicationLogo class="h-5 w-auto fill-current text-[var(--accent-primary)] shrink-0" />
              <span dir="ltr" class="font-bold text-[var(--text-primary)]">VERTEX Marketing Cloud</span>
              <span>&copy; {{ new Date().getFullYear() }} جميع الحقوق محفوظة.</span>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-2 sm:gap-4 text-sm">
              <button type="button" @click="scrollToSection('features')" class="min-h-[44px] px-3 hover:text-[var(--text-primary)] transition cursor-pointer">المميزات</button>
              <button type="button" @click="scrollToSection('pricing')" class="min-h-[44px] px-3 hover:text-[var(--text-primary)] transition cursor-pointer">الأسعار</button>
              <router-link :to="{ name: 'login' }" class="min-h-[44px] inline-flex items-center px-3 hover:text-[var(--text-primary)] transition">تسجيل الدخول</router-link>
              <router-link :to="{ name: 'register' }" class="min-h-[44px] inline-flex items-center px-3 hover:text-[var(--text-primary)] transition">إنشاء حساب</router-link>
            </div>
          </div>
        </footer>
      </div>
    </ion-content>
  </ion-page>
</template>
