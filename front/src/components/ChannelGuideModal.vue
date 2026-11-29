<script setup>
import { computed, ref, watch } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import { getApiBaseUrl } from '@/services/api';
import { showToast } from '@/services/notifications';
import { openExternalUrl } from '@/services/platform';
import {
  Check,
  CheckCircle2,
  Copy,
  ExternalLink,
  Info,
  MessageCircle,
  QrCode,
  Send,
  Smartphone,
  Sparkles,
  Video,
} from 'lucide-vue-next';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  initialChannel: {
    type: String,
    default: 'facebook',
  },
  business: {
    type: Object,
    required: true,
  },
});

const emit = defineEmits(['close']);

const selectedChannel = ref(props.initialChannel || 'facebook');
const copiedKey = ref('');

watch(
  () => props.initialChannel,
  (newVal) => {
    if (newVal) {
      selectedChannel.value = newVal;
    }
  }
);

async function copyToClipboard(text, key) {
  if (!text) return;
  try {
    await navigator.clipboard.writeText(String(text));
    copiedKey.value = key;
    showToast('تم النسخ بنجاح.');
    setTimeout(() => {
      if (copiedKey.value === key) {
        copiedKey.value = '';
      }
    }, 2000);
  } catch {
    showToast('تعذر النسخ التلقائي.', 'warning');
  }
}

const apiBaseUrl = computed(() => getApiBaseUrl());
const metaWebhookUrl = computed(() => `${apiBaseUrl.value}/webhooks/meta/${props.business.id}`);

const fbPermissions =
  'pages_show_list, pages_read_engagement, pages_manage_metadata, pages_messaging, instagram_basic, instagram_manage_messages, instagram_manage_comments, public_profile, email';

function closeModal() {
  emit('close');
}
</script>

<template>
  <BaseModal :show="show" max-width="3xl" :padded="false" @close="closeModal">
    <template #header>
      <div class="flex items-center gap-3 min-w-0">
        <div
          class="w-10 h-10 rounded-xl flex items-center justify-center font-bold border shrink-0"
          :class="{
            'bg-emerald-50 border-emerald-200 text-emerald-600 dark:bg-emerald-500/15 dark:border-emerald-500/30 dark:text-emerald-300': selectedChannel === 'whatsapp',
            'bg-sky-50 border-sky-200 text-sky-600 dark:bg-sky-500/15 dark:border-sky-500/30 dark:text-sky-300': selectedChannel === 'telegram',
            'bg-blue-50 border-blue-200 text-blue-600 dark:bg-blue-500/15 dark:border-blue-500/30 dark:text-blue-300': selectedChannel === 'facebook',
            'bg-pink-50 border-pink-200 text-pink-600 dark:bg-pink-500/15 dark:border-pink-500/30 dark:text-pink-300': selectedChannel === 'instagram',
            'bg-cyan-50 border-cyan-200 text-cyan-600 dark:bg-cyan-500/15 dark:border-cyan-500/30 dark:text-cyan-300': selectedChannel === 'tiktok',
          }"
        >
          <MessageCircle v-if="selectedChannel === 'whatsapp'" class="w-5 h-5" aria-hidden="true" />
          <Send v-else-if="selectedChannel === 'telegram'" class="w-5 h-5" aria-hidden="true" />
          <Video v-else-if="selectedChannel === 'tiktok'" class="w-5 h-5" aria-hidden="true" />
          <svg v-else-if="selectedChannel === 'facebook'" class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
          </svg>
          <svg v-else-if="selectedChannel === 'instagram'" class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
          </svg>
        </div>
        <div class="min-w-0">
          <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">دليل وطريقة ربط القنوات</h2>
          <p class="text-xs text-[var(--text-secondary)] truncate mt-0.5">خطوات واضحة للحصول على البيانات وربط حساباتك بنجاح</p>
        </div>
      </div>
    </template>

    <!-- Channel Tabs -->
    <div class="px-4 sm:px-6 pt-2 bg-[var(--bg-elevated)] border-b border-[var(--border-subtle)] flex items-center gap-2 overflow-x-auto">
      <button
        v-for="tab in [
          { id: 'facebook', label: 'فيسبوك (Facebook)', activeClass: 'border-blue-600 text-blue-700 dark:border-blue-500 dark:text-blue-300' },
          { id: 'instagram', label: 'إنستجرام (Instagram)', activeClass: 'border-pink-600 text-pink-700 dark:border-pink-500 dark:text-pink-300' },
          { id: 'whatsapp', label: 'واتساب (WhatsApp)', activeClass: 'border-emerald-600 text-emerald-700 dark:border-emerald-500 dark:text-emerald-300' },
          { id: 'telegram', label: 'تيليجرام (Telegram)', activeClass: 'border-sky-600 text-sky-700 dark:border-sky-500 dark:text-sky-300' },
          { id: 'tiktok', label: 'تيك توك (TikTok)', activeClass: 'border-cyan-600 text-cyan-700 dark:border-cyan-500 dark:text-cyan-300' },
        ]"
        :key="tab.id"
        type="button"
        @click="selectedChannel = tab.id"
        class="cursor-pointer min-h-[44px] pb-2 px-3 text-sm font-semibold border-b-2 transition flex items-center gap-1.5 whitespace-nowrap shrink-0"
        :class="selectedChannel === tab.id ? tab.activeClass : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)]'"
      >
        <span>{{ tab.label }}</span>
      </button>
    </div>

    <!-- Scrollable Body -->
    <div class="p-4 sm:p-6 space-y-5 text-sm">
      <!-- Facebook -->
      <div v-if="selectedChannel === 'facebook'" class="space-y-5">
        <div class="p-4 rounded-xl bg-blue-50 dark:bg-blue-500/15 border border-blue-200 dark:border-blue-500/30 text-blue-900 dark:text-blue-100 space-y-2">
          <div class="flex flex-wrap items-center gap-2">
            <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold bg-blue-600 text-white">الربط الرسمي المعتمد</span>
            <h3 class="font-semibold text-sm">الربط التلقائي بضغطة زر (Meta OAuth 2.0)</h3>
          </div>
          <p class="text-sm text-blue-800 dark:text-blue-100/90 leading-relaxed">
            لا حاجة لإنشاء توكن يدوي. اضغط على زر "ربط فيسبوك وإنستجرام عبر Meta" في بطاقة القناة؛ وسيتم ربط الصفحة والـ Webhook تلقائياً وبأمان.
          </p>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <div class="flex items-center gap-2.5">
            <span class="w-7 h-7 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-bold shrink-0">1</span>
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">التأكد من صلاحية إدارة الصفحة</h3>
          </div>
          <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
            تأكد من أن حساب فيسبوك يملك صلاحية التحكم الكامل (Full Control / Admin) على الصفحة في Meta Business Suite.
          </p>
          <button
            type="button"
            @click="openExternalUrl('https://business.facebook.com/latest/settings/pages')"
            class="min-h-[44px] inline-flex items-center gap-1.5 text-sm text-[var(--accent-primary)] hover:underline font-semibold cursor-pointer"
          >
            <span>فتح صفحات Meta Business Suite</span>
            <ExternalLink class="w-4 h-4 shrink-0" aria-hidden="true" />
          </button>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <div class="flex items-center gap-2.5">
            <span class="w-7 h-7 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-bold shrink-0">2</span>
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">تفويض الصلاحيات واختيار الصفحة</h3>
          </div>
          <ol class="list-decimal list-inside space-y-1.5 text-sm text-[var(--text-secondary)] leading-relaxed">
            <li>اضغط على زر "ربط فيسبوك وإنستجرام عبر Meta".</li>
            <li>وافق على صلاحيات الرسائل والتعليقات واختر الصفحة المطلوبة.</li>
            <li>بعد العودة إلى فيرتكس، اختر الصفحة واضغط "تأكيد وربط القنوات".</li>
          </ol>

          <div class="space-y-2 pt-1">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-semibold text-[var(--text-secondary)]">الصلاحيات المعتمدة في OAuth:</span>
              <button
                type="button"
                @click="copyToClipboard(fbPermissions, 'fb_perm')"
                class="min-h-[44px] inline-flex items-center gap-1.5 px-2.5 text-xs font-semibold text-[var(--accent-primary)] hover:underline transition cursor-pointer"
              >
                <Check v-if="copiedKey === 'fb_perm'" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                <Copy v-else class="w-4 h-4" aria-hidden="true" />
                <span>{{ copiedKey === 'fb_perm' ? 'تم النسخ' : 'نسخ الصلاحيات' }}</span>
              </button>
            </div>
            <div class="p-3 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)] break-all select-all" dir="ltr">
              {{ fbPermissions }}
            </div>
          </div>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <div class="flex items-center gap-2.5">
            <span class="w-7 h-7 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-bold shrink-0">3</span>
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">الربط التلقائي للـ Webhook</h3>
          </div>
          <div class="flex items-center justify-between gap-2 text-xs font-semibold text-[var(--text-secondary)]">
            <span>عنوان الويب هوك الخاص بالمتجر (Callback URL):</span>
            <button
              type="button"
              @click="copyToClipboard(metaWebhookUrl, 'meta_url')"
              class="min-h-[44px] inline-flex items-center gap-1.5 px-2.5 text-[var(--accent-primary)] hover:underline cursor-pointer shrink-0"
            >
              <Check v-if="copiedKey === 'meta_url'" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
              <Copy v-else class="w-4 h-4" aria-hidden="true" />
              <span>{{ copiedKey === 'meta_url' ? 'تم النسخ' : 'نسخ الرابط' }}</span>
            </button>
          </div>
          <div class="p-3 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--accent-primary)] select-all break-all" dir="ltr">
            {{ metaWebhookUrl }}
          </div>
        </div>
      </div>

      <!-- Instagram -->
      <div v-else-if="selectedChannel === 'instagram'" class="space-y-5">
        <div class="p-4 rounded-xl bg-pink-50 dark:bg-pink-500/15 border border-pink-200 dark:border-pink-500/30 text-pink-900 dark:text-pink-100 space-y-2">
          <h3 class="font-semibold text-sm">الربط التلقائي بضغطة زر (Meta OAuth)</h3>
          <p class="text-sm text-pink-800 dark:text-pink-100/90 leading-relaxed">
            بعد ضبط حساب إنستجرام كحساب أعمال مرتبط بصفحة فيسبوك، اضغط "ربط فيسبوك وإنستجرام عبر Meta" ليتم ربط الحساب تلقائياً.
          </p>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-start gap-3">
          <Info class="w-5 h-5 text-pink-600 dark:text-pink-400 shrink-0 mt-0.5" aria-hidden="true" />
          <div class="text-sm space-y-1">
            <p class="font-semibold text-[var(--text-primary)]">متطلبات الربط عبر Meta OAuth:</p>
            <p class="text-[var(--text-secondary)] leading-relaxed">
              يجب أن يكون الحساب حساب أعمال (Business Account) ومرتبطاً بصفحة فيسبوك داخل Meta Business Suite مع تفعيل السماح بالوصول للرسائل.
            </p>
          </div>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <h3 class="font-semibold text-[var(--text-primary)] text-sm">تفعيل الوصول للرسائل من تطبيق إنستجرام</h3>
          <ol class="list-decimal list-inside space-y-1.5 text-sm text-[var(--text-secondary)] leading-relaxed">
            <li>الإعدادات والخصوصية &gt; نوع الحساب &gt; التبديل إلى حساب احترافي / تجاري.</li>
            <li>الرسائل والردود على القصص &gt; أدوات التحكم في الرسائل.</li>
            <li>تفعيل زر السماح بالوصول إلى الرسائل (Allow access to messages).</li>
          </ol>
          <button
            type="button"
            @click="openExternalUrl('https://business.facebook.com/latest/settings/instagram_account')"
            class="min-h-[44px] inline-flex items-center gap-1.5 text-sm text-pink-600 dark:text-pink-300 hover:underline font-semibold cursor-pointer"
          >
            <span>فتح حسابات إنستجرام في Meta Business Suite</span>
            <ExternalLink class="w-4 h-4 shrink-0" aria-hidden="true" />
          </button>
        </div>
      </div>

      <!-- WhatsApp -->
      <div v-else-if="selectedChannel === 'whatsapp'" class="space-y-5">
        <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 text-emerald-900 dark:text-emerald-100 flex items-start gap-3">
          <MessageCircle class="w-5 h-5 text-emerald-600 dark:text-emerald-300 shrink-0 mt-0.5" aria-hidden="true" />
          <div class="text-sm space-y-1">
            <p class="font-bold">طريقتان سهلتان لربط رقم واتساب:</p>
            <p class="text-emerald-800 dark:text-emerald-200/90 leading-relaxed">
              يمكنك الربط إما بمسح رمز QR بكاميرا الهاتف، أو باستخدام كود الربط الرقمي المكون من 8 خانات بدون الحاجة للكاميرا.
            </p>
          </div>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <div class="flex items-center gap-2">
            <QrCode class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">الطريقة الأولى: مسح رمز QR</h3>
          </div>
          <ol class="list-decimal list-inside space-y-1.5 text-sm text-[var(--text-secondary)] leading-relaxed">
            <li>اضغط "مسح رمز QR" ثم "توليد كود الـ QR للربط".</li>
            <li>افتح واتساب &gt; الأجهزة المرتبطة &gt; ربط جهاز ثم امسح الرمز.</li>
          </ol>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <div class="flex items-center gap-2">
            <Smartphone class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">الطريقة الثانية: كود الربط برقم الهاتف (8 أرقام)</h3>
          </div>
          <ol class="list-decimal list-inside space-y-1.5 text-sm text-[var(--text-secondary)] leading-relaxed">
            <li>أدخل رقم الهاتف مع مفتاح الدولة بدون أصفار إضافية (مثال: <span class="font-mono text-[var(--text-primary)]" dir="ltr">201012345678</span>).</li>
            <li>اضغط "الحصول على كود الربط" وأدخله في واتساب عبر "الربط برقم الهاتف بدلاً من ذلك".</li>
          </ol>
        </div>
      </div>

      <!-- Telegram -->
      <div v-else-if="selectedChannel === 'telegram'" class="space-y-5">
        <div class="p-4 rounded-xl bg-sky-50 dark:bg-sky-500/10 border border-sky-200 dark:border-sky-500/30 text-sky-900 dark:text-sky-100 flex items-start gap-3">
          <Send class="w-5 h-5 text-sky-600 dark:text-sky-300 shrink-0 mt-0.5" aria-hidden="true" />
          <div class="text-sm space-y-1">
            <p class="font-bold">ربط تيليجرام خلال دقيقة واحدة:</p>
            <p class="text-sky-800 dark:text-sky-200/90 leading-relaxed">تحتاج فقط إلى توكن بوت تيليجرام من @BotFather.</p>
          </div>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-4">
          <h3 class="font-semibold text-[var(--text-primary)] text-sm">خطوات إنشاء البوت في تيليجرام</h3>
          <ol class="list-decimal list-inside space-y-2 text-sm text-[var(--text-secondary)] leading-relaxed">
            <li>
              افتح
              <button
                type="button"
                @click="openExternalUrl('https://t.me/BotFather')"
                class="min-h-[44px] text-sky-600 dark:text-sky-300 font-semibold underline inline-flex items-center gap-1 mx-1 cursor-pointer"
              >
                <span dir="ltr">@BotFather</span>
                <ExternalLink class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
              </button>
              في تيليجرام.
            </li>
            <li>
              أرسل الأمر
              <code class="px-2 py-0.5 rounded bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-sky-700 dark:text-sky-300 font-mono font-bold mx-1" dir="ltr">/newbot</code>
              <button type="button" @click="copyToClipboard('/newbot', 'tg_cmd')" class="min-h-[44px] text-xs text-[var(--text-primary)] hover:underline inline-flex items-center gap-1 cursor-pointer px-2">
                <Check v-if="copiedKey === 'tg_cmd'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                <span>نسخ</span>
              </button>
            </li>
            <li>اختر اسماً ومعرفاً ينتهي بـ <code class="text-sky-700 dark:text-sky-300 font-bold" dir="ltr">bot</code> ثم الصق التوكن في بطاقة تيليجرام.</li>
          </ol>
          <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/25 text-emerald-800 dark:text-emerald-200 text-sm flex items-center gap-2">
            <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>يقوم فيرتكس بضبط الـ Webhook تلقائياً فور إدخال التوكن الصحيح.</span>
          </div>
        </div>
      </div>

      <!-- TikTok -->
      <div v-else-if="selectedChannel === 'tiktok'" class="space-y-5">
        <div class="p-4 rounded-xl bg-cyan-50 dark:bg-cyan-500/10 border border-cyan-200 dark:border-cyan-500/30 text-cyan-900 dark:text-cyan-100 flex items-start gap-3">
          <Sparkles class="w-5 h-5 text-cyan-600 dark:text-cyan-300 shrink-0 mt-0.5" aria-hidden="true" />
          <div class="text-sm space-y-1">
            <span class="font-bold block">ربط رسمي بضغطة زر واحدة (TikTok OAuth v2)</span>
            <p class="leading-relaxed">يتم ربط حساب تيك توك للأعمال رسمياً عبر بروتوكول OAuth مع PKCE دون نسخ أي مفاتيح يدوية.</p>
          </div>
        </div>

        <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2.5">
          <h3 class="text-sm font-semibold text-[var(--text-primary)]">متطلبات حساب تيك توك للأعمال</h3>
          <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
            تأكد من تحويل حسابك إلى Business Account وتفعيل استلام الرسائل المباشرة في إعدادات الخصوصية داخل تطبيق تيك توك.
          </p>
        </div>
      </div>
    </div>

    <template #footer>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <span class="text-sm text-[var(--text-secondary)]">
          <strong class="text-[var(--text-primary)]">{{ business.name?.startsWith('متجر') ? business.name : `متجر: ${business.name}` }}</strong>
        </span>
        <BaseButton @click="closeModal">
          فهمت الخطوات، العودة للربط
        </BaseButton>
      </div>
    </template>
  </BaseModal>
</template>
