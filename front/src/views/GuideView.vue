<script setup>
import { computed, onMounted, ref } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import {
  BookOpen,
  CreditCard,
  Globe,
  HelpCircle,
  ImageIcon,
  MessageCircle,
  MessageSquare,
  Radio,
  Sparkles,
  Volume2,
  Zap,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const businessFromApi = ref(null);
const activeSection = ref('quickstart');

const business = computed(() => businessFromApi.value || authStore.currentBusiness || null);

const sections = [
  { id: 'quickstart', title: 'البداية السريعة', icon: Zap },
  { id: 'channels', title: 'ربط القنوات (5 منصات)', icon: Radio },
  { id: 'ai', title: 'الذكاء الاصطناعي والأتمتة', icon: Sparkles },
  { id: 'inbox', title: 'صندوق الوارد والوسائط', icon: MessageSquare },
  { id: 'billing', title: 'الباقات والدفع عبر فوري', icon: CreditCard },
  { id: 'faq', title: 'الأسئلة الشائعة وحل المشاكل', icon: HelpCircle },
];

async function loadGuideContext() {
  try {
    const { data } = await api.get('/guide');
    businessFromApi.value = data?.data?.business || null;
  } catch {
    businessFromApi.value = null;
  }
}

onIonViewWillEnter(() => {
  document.title = 'دليل الاستخدام والتشغيل - Vertex';
});

onMounted(() => {
  document.title = 'دليل الاستخدام والتشغيل - Vertex';
  loadGuideContext();
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="loadGuideContext">
      <template #header>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-[var(--accent-primary)] shrink-0">
              <BookOpen class="w-5 h-5" aria-hidden="true" />
            </div>
            <div>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">
                دليل الاستخدام والتشغيل الشامل
              </h1>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                تعلم كيفية إدارة متاجرك، ربط القنوات، تشغيل الردود الذكية، وإتقان صندوق الوارد الموحد
              </p>
            </div>
          </div>

          <div v-if="business && authStore.canManageChannels" class="flex items-center shrink-0">
            <router-link
              :to="{ name: 'channels.index', params: { businessId: business.id } }"
              class="min-h-[44px] w-full sm:w-auto inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white transition shadow-sm shadow-indigo-500/20"
            >
              الذهاب لربط القنوات ←
            </router-link>
          </div>
        </div>
      </template>

      <div class="max-w-6xl mx-auto p-4 sm:p-6 lg:p-8 space-y-6 w-full">
        <div class="flex items-center gap-2 overflow-x-auto pb-2 border-b border-[var(--border-subtle)]" role="tablist" aria-label="أقسام دليل الاستخدام">
          <button
            v-for="sec in sections"
            :key="sec.id"
            type="button"
            @click="activeSection = sec.id"
            :aria-pressed="activeSection === sec.id"
            class="min-h-[44px] px-4 py-2.5 rounded-xl text-sm font-semibold transition shrink-0 flex items-center gap-2 border cursor-pointer"
            :class="activeSection === sec.id
              ? 'bg-[var(--accent-primary)] text-white border-transparent shadow-xs'
              : 'bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
          >
            <component :is="sec.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>{{ sec.title }}</span>
          </button>
        </div>

        <!-- 1: QUICKSTART -->
        <div v-if="activeSection === 'quickstart'" class="space-y-6 text-start">
          <BaseCard class="space-y-5">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Zap class="w-5 h-5 text-amber-500 dark:text-amber-400 shrink-0" aria-hidden="true" />
              <span>ما هي منصة VERTEX؟ وكيف تبدأ في 5 دقائق؟</span>
            </h2>
            <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
              منصة <strong class="text-[var(--text-primary)]">VERTEX</strong> هي نظام تشغيل موحد للتجارة عبر المحادثات (Conversational Commerce).
              تجمع لك كافة رسائل عملائك من 5 منصات (واتساب، فيسبوك، إنستجرام، تيك توك، تيليجرام) في شاشة واحدة متجاوبة على هاتفك، مع مساعد ذكي يعمل على مدار الساعة.
            </p>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2.5">
                <span class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/20 text-[var(--accent-primary)] border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center font-bold text-sm">1</span>
                <h3 class="text-sm font-semibold text-[var(--text-primary)]">أنشئ متجرك أو تنقل بين متاجرك</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">يمكنك إدارة عدة متاجر لحسابك والتبديل بينها بنقرة واحدة من القائمة الجانبية.</p>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2.5">
                <span class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30 flex items-center justify-center font-bold text-sm">2</span>
                <h3 class="text-sm font-semibold text-[var(--text-primary)]">اربط قنوات التواصل</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">امسح كود واتساب واربط فيسبوك وإنستجرام وتيك توك بضغطة زر واحدة.</p>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2.5">
                <span class="w-8 h-8 rounded-xl bg-purple-50 dark:bg-purple-500/20 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-500/30 flex items-center justify-center font-bold text-sm">3</span>
                <h3 class="text-sm font-semibold text-[var(--text-primary)]">ابدأ الرد التلقائي والمبيعات</h3>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">استقبل جميع الرسائل، الصور، والتسجيلات الصوتية في صندوق الوارد الموحد فورياً.</p>
              </div>
            </div>
          </BaseCard>
        </div>

        <!-- 2: CHANNELS -->
        <div v-else-if="activeSection === 'channels'" class="space-y-4 text-start">
          <BaseCard class="space-y-6">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Radio class="w-5 h-5 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
              <span>دليل ربط القنوات خطوة بخطوة</span>
            </h2>

            <div class="p-4 rounded-xl bg-emerald-50/70 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/25 space-y-2.5">
              <div class="flex items-center gap-2 text-sm font-bold text-emerald-800 dark:text-emerald-300">
                <MessageCircle class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>1. واتساب (WhatsApp Web / Baileys):</span>
              </div>
              <ul class="list-disc list-inside text-sm text-[var(--text-primary)] space-y-1.5 leading-relaxed">
                <li>توجه لصفحة <strong>القنوات</strong> ثم اختر تبويب واتساب.</li>
                <li><strong>طريقة الـ QR:</strong> اضغط "توليد رمز QR"، ثم افتح واتساب على هاتفك ← الأجهزة المرتبطة ← امسح الرمز بكاميرا الهاتف.</li>
                <li><strong>طريقة كود الاقتران (Pairing Code):</strong> اكتب رقم هاتفك مع كود الدولة (مثال: <code class="font-mono text-emerald-700 dark:text-emerald-300 font-bold" dir="ltr">201012345678</code>)، وسيظهر لك كود من 8 أرقام تدخله في إشعار الواتساب.</li>
              </ul>
            </div>

            <div class="p-4 rounded-xl bg-blue-50/70 dark:bg-blue-500/10 border border-blue-200 dark:border-blue-500/25 space-y-2.5">
              <div class="flex items-center gap-2 text-sm font-bold text-blue-800 dark:text-blue-300">
                <Globe class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>2. فيسبوك ماسنجر وإنستجرام (Meta OAuth 2.0):</span>
              </div>
              <ul class="list-disc list-inside text-sm text-[var(--text-primary)] space-y-1.5 leading-relaxed">
                <li>اضغط زر <strong>"ربط فيسبوك وإنستجرام عبر Meta"</strong>.</li>
                <li>حدد الصفحات وحسابات إنستجرام للأعمال (Instagram Professional/Creator) التي ترغب بربطها.</li>
                <li>وافق على الصلاحيات، وسيتم ربط استقبال الرسائل والتعليقات فورياً دون الحاجة لكتابة أكواد أو Webhooks يدوية.</li>
              </ul>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div class="p-4 rounded-xl bg-cyan-50/70 dark:bg-cyan-500/10 border border-cyan-200 dark:border-cyan-500/25 space-y-2">
                <div class="text-sm font-bold text-cyan-800 dark:text-cyan-300">3. تيك توك للأعمال (TikTok):</div>
                <p class="text-sm text-[var(--text-primary)] leading-relaxed">
                  اضغط "ربط تيك توك" للموافقة على مزامنة الرسائل المباشرة والتعليقات على فيديوهاتك.
                </p>
              </div>
              <div class="p-4 rounded-xl bg-sky-50/70 dark:bg-sky-500/10 border border-sky-200 dark:border-sky-500/25 space-y-2">
                <div class="text-sm font-bold text-sky-800 dark:text-sky-300">4. تيليجرام (Telegram Bot):</div>
                <p class="text-sm text-[var(--text-primary)] leading-relaxed">
                  أنشئ بوتاً عبر BotFather على تيليجرام، وانسخ الـ Token وضعه في خانة تيليجرام واضغط "اختبار التوكن وتفعيل البوت".
                </p>
              </div>
            </div>
          </BaseCard>
        </div>

        <!-- 3: AI -->
        <div v-else-if="activeSection === 'ai'" class="space-y-4 text-start">
          <BaseCard class="space-y-5">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Sparkles class="w-5 h-5 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
              <span>الذكاء الاصطناعي المركزي (Groq AI) والأتمتة</span>
            </h2>

            <div class="p-4 rounded-xl bg-purple-50 dark:bg-purple-500/15 border border-purple-200 dark:border-purple-500/30 text-sm text-purple-900 dark:text-purple-100 leading-relaxed">
              مفتاح الذكاء الاصطناعي مزود مركزياً من المنصة: لا تحتاج لشراء أي مفاتيح خارجية. كل ما عليك هو تفعيل المساعد وتحديد شخصية متجرك.
            </div>

            <div class="space-y-3">
              <h3 class="text-sm font-semibold text-[var(--text-primary)]">كيف تضبط مساعد الذكاء الاصطناعي لمتجرك؟</h3>
              <ol class="list-decimal list-inside text-sm text-[var(--text-secondary)] space-y-1.5 leading-relaxed">
                <li>انتقل لتبويب <strong>"المساعد الذكي (AI)"</strong> في صفحة القنوات.</li>
                <li>فعل خيار <strong>"تفعيل المساعد الذكي"</strong>.</li>
                <li><strong>نبرة المتجر:</strong> اكتب أسلوب التحدث المفضل لعملائك (مثال: "ودود، مصري لطيف، يستخدم إيموجيز").</li>
                <li><strong>تعليمات وسياسات المتجر:</strong> اكتب مواعيد العمل، مدة الشحن، شروط الاسترجاع والاستبدال، والأسعار.</li>
                <li>حدد القنوات التي ترغب أن يرد عليها الـ AI تلقائياً (مثلاً واتساب وإنستجرام فقط).</li>
              </ol>
            </div>

            <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
              <h3 class="text-sm font-semibold text-[var(--text-primary)]">الرد على التعليقات (Comment-to-DM):</h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed">يمكنك اختيار الرد على تعليقات فيسبوك وإنستجرام وتيك توك بـ:</p>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div class="p-3.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] space-y-1">
                  <span class="font-bold text-[var(--accent-primary)] block">الرد بنص ثابت:</span>
                  <span class="text-[var(--text-secondary)]">قالب نصي محدد مع إرسال تفاصيل العرض في الخاص فوراً.</span>
                </div>
                <div class="p-3.5 rounded-xl bg-[var(--bg-surface)] border border-purple-200 dark:border-purple-500/25 space-y-1">
                  <span class="font-bold text-purple-700 dark:text-purple-300 block">الرد بذكاء اصطناعي (AI):</span>
                  <span class="text-[var(--text-secondary)]">يقرأ الـ AI تعليق العميل ويرد عليه برد فريد وجذاب يدعوه للخاص.</span>
                </div>
              </div>
            </div>
          </BaseCard>
        </div>

        <!-- 4: INBOX & MEDIA -->
        <div v-else-if="activeSection === 'inbox'" class="space-y-4 text-start">
          <BaseCard class="space-y-5">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <MessageSquare class="w-5 h-5 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
              <span>إتقان صندوق الوارد الموحد ودعم الوسائط</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center gap-2 text-sm font-bold text-emerald-700 dark:text-emerald-300">
                  <Volume2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>الرسائل والتسجيلات الصوتية + تفريغ Whisper</span>
                </div>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  عندما يرسل العميل تسجيلاً صوتياً على واتساب أو تيليجرام أو إنستجرام، يظهر مشغل صوتي مع تفريغ نصي تلقائي داخل الشات.
                </p>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center gap-2 text-sm font-bold text-[var(--accent-primary)]">
                  <ImageIcon class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>الوسائط والصور وعارض ملء الشاشة</span>
                </div>
                <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                  يمكنك التقاط صورة مباشرة بالكاميرا أو رفع ملفات حتى 15 ميجابايت مع روابط موقعة آمنة تُنظف تلقائياً بعد 3 أيام لحماية السيرفر.
                </p>
              </div>
            </div>

            <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
              <h3 class="text-sm font-semibold text-[var(--text-primary)] flex items-center gap-2">
                <Sparkles class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
                <span>تلخيص المحادثة بالذكاء الاصطناعي (AI Summary)</span>
              </h3>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
                إذا دخل موظف جديد على محادثة طويلة مع عميل، يضغط على زر
                <strong class="text-purple-700 dark:text-purple-300">"تلخيص"</strong>
                ليحصل في ثانيتين على ملخص شامل لطلب العميل وموقفه.
              </p>
            </div>
          </BaseCard>
        </div>

        <!-- 5: BILLING -->
        <div v-else-if="activeSection === 'billing'" class="space-y-4 text-start">
          <BaseCard class="space-y-5">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <CreditCard class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
              <span>الباقات، الحصص، وطرق الدفع عبر فوري (Fawry)</span>
            </h2>

            <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
              <h3 class="text-sm font-semibold text-[var(--text-primary)]">الفرق بين حصة الرسائل وحصة الـ AI:</h3>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div class="p-3.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] space-y-1">
                  <div class="font-bold text-emerald-700 dark:text-emerald-300">1. حصة الرسائل الاعتيادية:</div>
                  <p class="text-[var(--text-secondary)] leading-relaxed">تُخصم فقط عند إرسال رسالة من موظف دعم بشري أو رد بقاعدة نصية ثابتة.</p>
                </div>
                <div class="p-3.5 rounded-xl bg-[var(--bg-surface)] border border-purple-200 dark:border-purple-500/25 space-y-1">
                  <div class="font-bold text-purple-700 dark:text-purple-300">2. حصة الذكاء الاصطناعي (AI):</div>
                  <p class="text-[var(--text-secondary)] leading-relaxed">تُخصم حصرياً عند قيام محرك Groq AI بتوليد رد ذكي تلقائي على رسالة أو تعليق.</p>
                </div>
              </div>
            </div>

            <div class="space-y-2 text-sm text-[var(--text-secondary)]">
              <h3 class="font-semibold text-[var(--text-primary)]">طرق السداد المعتمدة عبر فوري:</h3>
              <ul class="list-disc list-inside space-y-1.5 leading-relaxed">
                <li><strong>كود فوري (Fawry Ref):</strong> احصل على كود دفع صالح لمدة 48 ساعة وسدد في أي كشك أو سوبرماركت به ماكينة فوري.</li>
                <li><strong>المحافظ الإلكترونية:</strong> (فودافون كاش، أورنج كاش، اتصالات كاش، وي باي، إنستاباي).</li>
                <li><strong>البطاقات البنكية (Visa / MasterCard):</strong> سداد فوري بالجنيه المصري دون أي عمولات بالدولار.</li>
              </ul>
            </div>
          </BaseCard>
        </div>

        <!-- 6: FAQS -->
        <div v-else-if="activeSection === 'faq'" class="space-y-4 text-start">
          <BaseCard class="space-y-4">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <HelpCircle class="w-5 h-5 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true" />
              <span>الأسئلة الشائعة واستكشاف الأخطاء</span>
            </h2>

            <div class="space-y-3 text-sm">
              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                <div class="font-semibold text-[var(--text-primary)]">س: هل يمكنني تشغيل المنصة واستقبال الرسائل بالكامل من هاتفي؟</div>
                <p class="text-[var(--text-secondary)] leading-relaxed">
                  ج: نعم 100%! تطبيق VERTEX يعمل على الويب وهواتف Android و iOS بسلاسة تامة.
                </p>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                <div class="font-semibold text-[var(--text-primary)]">س: ماذا يحدث إذا نفدت حصة رسائل الذكاء الاصطناعي؟</div>
                <p class="text-[var(--text-secondary)] leading-relaxed">
                  ج: لا يتوقف الشات مع عملائك نهائياً! يتم تحويل المحادثات فورياً لموظفي الدعم البشريين مع إشعارك بإمكانية ترقية الباقة.
                </p>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                <div class="font-semibold text-[var(--text-primary)]">س: ما سبب فصل جلسة واتساب أحياناً؟</div>
                <p class="text-[var(--text-secondary)] leading-relaxed">
                  ج: مثل WhatsApp Web تماماً، إذا تم تسجيل الخروج من هاتفك، يكفيك إعادة مسح الرمز QR أو استخدام كود الاقتران لاستعادة الاتصال بلحظة.
                </p>
              </div>
            </div>
          </BaseCard>
        </div>
      </div>
    </AppShellLayout>
  </ion-page>
</template>
