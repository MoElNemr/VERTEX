<script setup>
import { computed, ref, watch } from 'vue';
import Modal from '@/components/Modal.vue';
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
  X,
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
  <Modal :show="show" max-width="3xl" @close="closeModal">
    <div class="flex flex-col h-[85vh] max-h-[85vh] overflow-hidden text-slate-100">
      <div class="shrink-0 px-6 py-5 border-b border-slate-800 bg-slate-950/70 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <div
            class="w-10 h-10 rounded-xl flex items-center justify-center font-bold border"
            :class="{
              'bg-emerald-950/60 border-emerald-800/60 text-emerald-400': selectedChannel === 'whatsapp',
              'bg-sky-950/60 border-sky-800/60 text-sky-400': selectedChannel === 'telegram',
              'bg-blue-950/60 border-blue-800/60 text-blue-400': selectedChannel === 'facebook',
              'bg-pink-950/60 border-pink-800/60 text-pink-400': selectedChannel === 'instagram',
              'bg-cyan-950/60 border-cyan-800/60 text-cyan-400': selectedChannel === 'tiktok',
            }"
          >
            <MessageCircle v-if="selectedChannel === 'whatsapp'" class="w-5 h-5" />
            <Send v-else-if="selectedChannel === 'telegram'" class="w-5 h-5" />
            <Video v-else-if="selectedChannel === 'tiktok'" class="w-5 h-5" />
            <svg v-else-if="selectedChannel === 'facebook'" class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
              <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
            </svg>
            <svg v-else-if="selectedChannel === 'instagram'" class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
              <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
            </svg>
          </div>
          <div>
            <h2 class="text-lg font-extrabold text-white">دليل وطريقة ربط القنوات</h2>
            <p class="text-xs text-slate-400">خطوات واضحة للحصول على البيانات وربط حساباتك بنجاح</p>
          </div>
        </div>

        <button
          type="button"
          @click="closeModal"
          class="cursor-pointer text-slate-400 hover:text-white p-2 rounded-xl hover:bg-slate-800 transition"
        >
          <X class="w-5 h-5" />
        </button>
      </div>

      <!-- Tabs -->
      <div class="shrink-0 px-6 pt-3 bg-slate-950/40 border-b border-slate-800 flex flex-wrap items-center gap-2">
        <button
          v-for="tab in [
            { id: 'facebook', label: 'فيسبوك (Facebook)', activeClass: 'border-blue-500 text-blue-400' },
            { id: 'instagram', label: 'إنستجرام (Instagram)', activeClass: 'border-pink-500 text-pink-400' },
            { id: 'whatsapp', label: 'واتساب (WhatsApp)', activeClass: 'border-emerald-500 text-emerald-400' },
            { id: 'telegram', label: 'تيليجرام (Telegram)', activeClass: 'border-sky-500 text-sky-400' },
            { id: 'tiktok', label: 'تيك توك (TikTok)', activeClass: 'border-cyan-500 text-cyan-400' },
          ]"
          :key="tab.id"
          type="button"
          @click="selectedChannel = tab.id"
          class="cursor-pointer pb-2.5 px-3 text-xs font-bold border-b-2 transition flex items-center gap-1.5 whitespace-nowrap"
          :class="selectedChannel === tab.id ? tab.activeClass : 'border-transparent text-slate-400 hover:text-slate-200'"
        >
          <span>{{ tab.label }}</span>
        </button>
      </div>

      <!-- Body -->
      <div class="flex-1 min-h-0 px-6 py-6 overflow-y-auto space-y-6 text-sm">
        <!-- Facebook -->
        <div v-if="selectedChannel === 'facebook'" class="space-y-6">
          <div class="p-4 rounded-xl bg-gradient-to-r from-blue-950/40 via-indigo-950/30 to-slate-900 border border-blue-600/40 text-blue-200 space-y-2">
            <div class="flex items-center gap-2">
              <span class="px-2 py-0.5 rounded text-[10px] font-black bg-blue-500 text-white uppercase tracking-wider">الربط الرسمي المعتمد</span>
              <h4 class="font-bold text-white text-sm">الربط التلقائي بضغطة زر (1-Click Meta OAuth 2.0)</h4>
            </div>
            <p class="text-xs text-blue-200/90 leading-relaxed">
              لا حاجة لإنشاء توكن يدوي أو الدخول إلى أدوات المطورين. اضغط على زر "ربط فيسبوك وإنستجرام عبر Meta" في بطاقة القناة؛ وسيتم ربط الصفحة والاشتراك في الـ Webhook تلقائياً وبأمان.
            </p>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <div class="flex items-center gap-2">
              <span class="w-6 h-6 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-black">1</span>
              <h3 class="font-bold text-white text-sm">التأكد من صلاحية إدارة الصفحة</h3>
            </div>
            <p class="text-xs text-slate-400 leading-relaxed">
              تأكد من أن حساب فيسبوك يملك صلاحية التحكم الكامل (Full Control / Admin) على الصفحة في Meta Business Suite.
            </p>
            <button
              type="button"
              @click="openExternalUrl('https://business.facebook.com/latest/settings/pages')"
              class="inline-flex items-center gap-1.5 text-xs text-blue-400 hover:text-blue-300 font-bold cursor-pointer"
            >
              <span>فتح صفحات Meta Business Suite</span>
              <ExternalLink class="w-3.5 h-3.5" />
            </button>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <div class="flex items-center gap-2">
              <span class="w-6 h-6 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-black">2</span>
              <h3 class="font-bold text-white text-sm">تفويض الصلاحيات واختيار الصفحة</h3>
            </div>
            <ol class="list-decimal list-inside space-y-1.5 text-xs text-slate-300 leading-relaxed">
              <li>اضغط على زر "ربط فيسبوك وإنستجرام عبر Meta".</li>
              <li>وافق على صلاحيات الرسائل والتعليقات واختر الصفحة المطلوبة.</li>
              <li>بعد العودة إلى فيرتكس، اختر الصفحة واضغط "تأكيد وربط القنوات".</li>
            </ol>

            <div class="space-y-1.5 pt-1">
              <div class="flex items-center justify-between">
                <label class="text-[11px] font-bold text-slate-300">الصلاحيات المعتمدة في OAuth:</label>
                <button
                  type="button"
                  @click="copyToClipboard(fbPermissions, 'fb_perm')"
                  class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-400 hover:text-blue-300 transition cursor-pointer"
                >
                  <Check v-if="copiedKey === 'fb_perm'" class="w-3.5 h-3.5 text-emerald-400" />
                  <Copy v-else class="w-3.5 h-3.5" />
                  <span>{{ copiedKey === 'fb_perm' ? 'تم النسخ' : 'نسخ الصلاحيات' }}</span>
                </button>
              </div>
              <div class="p-2.5 rounded-lg bg-slate-900 border border-slate-800 text-[11px] font-mono text-slate-300 break-all select-all">
                {{ fbPermissions }}
              </div>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <div class="flex items-center gap-2">
              <span class="w-6 h-6 rounded-full bg-blue-600 text-white flex items-center justify-center text-xs font-black">3</span>
              <h3 class="font-bold text-white text-sm">الربط التلقائي للـ Webhook</h3>
            </div>
            <div class="flex items-center justify-between text-[11px] mb-1 font-bold text-slate-300">
              <span>عنوان الويب هوك الخاص بالمتجر (Callback URL):</span>
              <button
                type="button"
                @click="copyToClipboard(metaWebhookUrl, 'meta_url')"
                class="inline-flex items-center gap-1 text-blue-400 hover:text-blue-300 cursor-pointer"
              >
                <Check v-if="copiedKey === 'meta_url'" class="w-3.5 h-3.5 text-emerald-400" />
                <Copy v-else class="w-3.5 h-3.5" />
                <span>{{ copiedKey === 'meta_url' ? 'تم النسخ' : 'نسخ الرابط' }}</span>
              </button>
            </div>
            <div class="p-2.5 rounded-lg bg-slate-900 border border-slate-800 text-[11px] font-mono text-blue-300 select-all break-all">
              {{ metaWebhookUrl }}
            </div>
          </div>
        </div>

        <!-- Instagram -->
        <div v-else-if="selectedChannel === 'instagram'" class="space-y-6">
          <div class="p-4 rounded-xl bg-gradient-to-r from-pink-950/40 via-purple-950/30 to-slate-900 border border-pink-600/40 text-pink-200 space-y-2">
            <h4 class="font-bold text-white text-sm">الربط التلقائي بضغطة زر (1-Click Meta OAuth)</h4>
            <p class="text-xs text-pink-200/90 leading-relaxed">
              بعد ضبط حساب إنستجرام كحساب أعمال مرتبط بصفحة فيسبوك، اضغط "ربط فيسبوك وإنستجرام عبر Meta" ليتم ربط الحساب تلقائياً دون إدخال أي معرفات أو توكن يدوي.
            </p>
          </div>

          <div class="p-4 rounded-xl bg-slate-950/60 border border-slate-800 text-slate-300 flex items-start gap-3">
            <Info class="w-5 h-5 text-pink-400 shrink-0 mt-0.5" />
            <div class="text-xs space-y-1">
              <p class="font-bold text-white">متطلبات الربط عبر Meta OAuth:</p>
              <p class="text-slate-400 leading-relaxed">
                يجب أن يكون الحساب حساب أعمال (Business Account) ومرتبطاً بصفحة فيسبوك داخل Meta Business Suite مع تفعيل السماح بالوصول للرسائل.
              </p>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <h3 class="font-bold text-white text-sm">1. تفعيل الوصول للرسائل من تطبيق إنستجرام</h3>
            <ol class="list-decimal list-inside space-y-1.5 text-xs text-slate-300 leading-relaxed">
              <li>الإعدادات والخصوصية &gt; نوع الحساب &gt; التبديل إلى حساب احترافي / تجاري.</li>
              <li>الرسائل والردود على القصص &gt; أدوات التحكم في الرسائل.</li>
              <li>تفعيل زر السماح بالوصول إلى الرسائل (Allow access to messages).</li>
            </ol>
            <button
              type="button"
              @click="openExternalUrl('https://business.facebook.com/latest/settings/instagram_account')"
              class="inline-flex items-center gap-1.5 text-xs text-pink-400 hover:text-pink-300 font-bold cursor-pointer"
            >
              <span>فتح حسابات إنستجرام في Meta Business Suite</span>
              <ExternalLink class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <!-- WhatsApp -->
        <div v-else-if="selectedChannel === 'whatsapp'" class="space-y-6">
          <div class="p-4 rounded-xl bg-emerald-950/30 border border-emerald-800/40 text-emerald-200 flex items-start gap-3">
            <MessageCircle class="w-5 h-5 text-emerald-400 shrink-0 mt-0.5" />
            <div class="text-xs space-y-1">
              <p class="font-bold">طريقتان سهلتان لربط رقم واتساب:</p>
              <p class="text-emerald-300/90 leading-relaxed">
                يمكنك الربط إما بمسح رمز QR بكاميرا الهاتف، أو باستخدام كود الربط الرقمي المكون من 8 خانات بدون الحاجة للكاميرا.
              </p>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <div class="flex items-center gap-2">
              <QrCode class="w-5 h-5 text-emerald-400" />
              <h3 class="font-bold text-white text-sm">الطريقة الأولى: مسح رمز QR</h3>
            </div>
            <ol class="list-decimal list-inside space-y-1.5 text-xs text-slate-300 leading-relaxed">
              <li>اضغط "مسح رمز QR" ثم "توليد كود الـ QR للربط".</li>
              <li>افتح واتساب &gt; الأجهزة المرتبطة &gt; ربط جهاز ثم امسح الرمز.</li>
            </ol>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <div class="flex items-center gap-2">
              <Smartphone class="w-5 h-5 text-emerald-400" />
              <h3 class="font-bold text-white text-sm">الطريقة الثانية: كود الربط برقم الهاتف (8 أرقام)</h3>
            </div>
            <ol class="list-decimal list-inside space-y-1.5 text-xs text-slate-300 leading-relaxed">
              <li>أدخل رقم الهاتف مع مفتاح الدولة بدون أصفار إضافية (مثال: 201012345678).</li>
              <li>اضغط "الحصول على كود الربط" وأدخله في واتساب عبر "الربط برقم الهاتف بدلاً من ذلك".</li>
            </ol>
          </div>
        </div>

        <!-- Telegram -->
        <div v-else-if="selectedChannel === 'telegram'" class="space-y-6">
          <div class="p-4 rounded-xl bg-sky-950/30 border border-sky-800/40 text-sky-200 flex items-start gap-3">
            <Send class="w-5 h-5 text-sky-400 shrink-0 mt-0.5" />
            <div class="text-xs space-y-1">
              <p class="font-bold">ربط تيليجرام خلال دقيقة واحدة:</p>
              <p class="text-sky-300/90 leading-relaxed">تحتاج فقط إلى توكن بوت تيليجرام من @BotFather.</p>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-4">
            <h3 class="font-bold text-white text-sm">خطوات إنشاء البوت في تيليجرام</h3>
            <ol class="list-decimal list-inside space-y-2 text-xs text-slate-300 leading-relaxed">
              <li>
                افتح
                <button
                  type="button"
                  @click="openExternalUrl('https://t.me/BotFather')"
                  class="text-sky-400 font-bold underline inline-flex items-center gap-1 mx-1 cursor-pointer"
                >
                  <span>@BotFather</span>
                  <ExternalLink class="w-3 h-3" />
                </button>
                في تيليجرام.
              </li>
              <li>
                أرسل الأمر
                <code class="px-2 py-0.5 rounded bg-slate-900 border border-slate-800 text-sky-400 font-mono font-bold mx-1">/newbot</code>
                <button type="button" @click="copyToClipboard('/newbot', 'tg_cmd')" class="text-[11px] text-slate-400 hover:text-white inline-flex items-center gap-1 cursor-pointer">
                  <Check v-if="copiedKey === 'tg_cmd'" class="w-3 h-3 text-emerald-400" />
                  <Copy v-else class="w-3 h-3" />
                  <span>نسخ</span>
                </button>
              </li>
              <li>اختر اسماً ومعرفاً ينتهي بـ <code class="text-sky-400">bot</code> ثم الصق التوكن في بطاقة تيليجرام.</li>
            </ol>
            <div class="p-3 rounded-lg bg-emerald-950/20 border border-emerald-800/40 text-emerald-300 text-xs flex items-center gap-2">
              <CheckCircle2 class="w-4 h-4 text-emerald-400 shrink-0" />
              <span>يقوم فيرتكس بضبط الـ Webhook تلقائياً فور إدخال التوكن الصحيح.</span>
            </div>
          </div>
        </div>

        <!-- TikTok -->
        <div v-else-if="selectedChannel === 'tiktok'" class="space-y-6">
          <div class="p-4 rounded-xl bg-cyan-950/30 border border-cyan-800/40 text-cyan-200 flex items-start gap-3">
            <Sparkles class="w-5 h-5 text-cyan-400 shrink-0 mt-0.5" />
            <div class="text-xs space-y-1">
              <span class="font-bold text-white block text-sm">ربط رسمي بضغطة زر واحدة (1-Click TikTok OAuth v2)</span>
              <p class="leading-relaxed">يتم ربط حساب تيك توك للأعمال رسمياً عبر بروتوكول OAuth مع PKCE دون نسخ أي مفاتيح يدوية.</p>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3">
            <h4 class="text-sm font-bold text-white">متطلبات حساب تيك توك للأعمال</h4>
            <p class="text-xs text-slate-300 leading-relaxed">
              تأكد من تحويل حسابك إلى Business Account وتفعيل استلام الرسائل المباشرة في إعدادات الخصوصية داخل تطبيق تيك توك.
            </p>
          </div>
        </div>
      </div>

      <div class="shrink-0 px-6 py-4 border-t border-slate-800 bg-slate-950/70 flex items-center justify-between">
        <span class="text-xs text-slate-400">
          <span class="text-white font-bold">{{ business.name?.startsWith('متجر') ? business.name : `متجر: ${business.name}` }}</span>
        </span>
        <button
          type="button"
          @click="closeModal"
          class="cursor-pointer px-5 py-2.5 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white transition shadow-sm"
        >
          فهمت الخطوات، العودة للربط
        </button>
      </div>
    </div>
  </Modal>
</template>
