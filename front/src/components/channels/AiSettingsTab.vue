<script setup>
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import { Bot, CheckCircle2, Clock, Info, Save, Sliders, Tag } from 'lucide-vue-next';

const props = defineProps({
  business: {
    type: Object,
    required: true,
  },
  aiSetting: {
    type: Object,
    default: () => ({}),
  },
});

const emit = defineEmits(['saved']);

const authStore = useAuthStore();

const aiForm = ref({
  ai_enabled: false,
  ai_model: 'llama-3.3-70b-versatile',
  ai_personality: '',
  ai_instructions: '',
  working_hours_only: false,
  work_start_hour: 9,
  work_end_hour: 18,
  auto_reply_platforms: ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
  reply_delay_seconds: 6,
  followup_enabled: false,
  followup_delay_hours: 3,
  followup_message: '',
});
const aiErrors = ref({});
const savingAi = ref(false);

const platformToggles = [
  {
    id: 'whatsapp',
    label: 'واتساب',
    active: 'bg-emerald-50 border-emerald-300 text-emerald-800 dark:bg-emerald-500/15 dark:border-emerald-500/50 dark:text-emerald-200',
    iconColor: 'text-emerald-600 dark:text-emerald-400',
  },
  {
    id: 'telegram',
    label: 'تيليجرام',
    active: 'bg-sky-50 border-sky-300 text-sky-800 dark:bg-sky-500/15 dark:border-sky-500/50 dark:text-sky-200',
    iconColor: 'text-sky-600 dark:text-sky-400',
  },
  {
    id: 'facebook',
    label: 'فيسبوك',
    active: 'bg-indigo-50 border-indigo-300 text-indigo-800 dark:bg-indigo-500/15 dark:border-indigo-500/50 dark:text-indigo-200',
    iconColor: 'text-indigo-600 dark:text-indigo-400',
  },
  {
    id: 'instagram',
    label: 'إنستجرام',
    active: 'bg-pink-50 border-pink-300 text-pink-800 dark:bg-pink-500/15 dark:border-pink-500/50 dark:text-pink-200',
    iconColor: 'text-pink-600 dark:text-pink-400',
  },
  {
    id: 'tiktok',
    label: 'تيك توك',
    active: 'bg-cyan-50 border-cyan-300 text-cyan-800 dark:bg-cyan-500/15 dark:border-cyan-500/50 dark:text-cyan-200',
    iconColor: 'text-cyan-600 dark:text-cyan-400',
  },
];

watch(
  () => props.aiSetting,
  (ai) => {
    const src = ai || {};
    aiForm.value = {
      ai_enabled: Boolean(src.ai_enabled ?? src.is_enabled),
      ai_model: src.ai_model || src.model || 'llama-3.3-70b-versatile',
      ai_personality: src.ai_personality || '',
      ai_instructions: src.ai_instructions || src.system_prompt || '',
      working_hours_only: Boolean(src.working_hours_only),
      work_start_hour: src.work_start_hour ?? 9,
      work_end_hour: src.work_end_hour ?? 18,
      auto_reply_platforms: Array.isArray(src.auto_reply_platforms)
        ? src.auto_reply_platforms
        : ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
      reply_delay_seconds: src.reply_delay_seconds ?? 6,
      followup_enabled: Boolean(src.followup_enabled),
      followup_delay_hours: src.followup_delay_hours ?? 3,
      followup_message: src.followup_message || '',
    };
  },
  { immediate: true }
);

function toggleAiPlatform(platform) {
  const list = [...aiForm.value.auto_reply_platforms];
  const index = list.indexOf(platform);
  if (index > -1) {
    list.splice(index, 1);
  } else {
    list.push(platform);
  }
  aiForm.value.auto_reply_platforms = list;
}

function applyPreset(type) {
  const storeName = props.business.name || 'المتجر';
  if (type === 'shoes') {
    aiForm.value.ai_personality = `أنت ممثل مبيعات واستشارات خبير لمتجر الأحذية (${storeName})، تتحدث بلباقة وترحب بالعميل دائماً.`;
    aiForm.value.ai_instructions = `تعليمات وقواعد متجر الأحذية (${storeName}):\n1. المقاسات: نستخدم جدول المقاسات الأوروبية القياسية (EU 37 إلى 46).\n2. الشحن: التوصيل لكافة المحافظات خلال 24 - 48 ساعة مع ميزة معاينة المقاس قبل الدفع.\n3. الاستبدال: متاح خلال 14 يوماً بشرط عدم استخدام الحذاء خارج المنزل ووجود العلبة الأصلية.\n4. الدفع: متاح كاش عند الاستلام ومحافظ إلكترونية.`;
  } else if (type === 'clothes') {
    aiForm.value.ai_personality = `أنت مستشار موضة وممثل مبيعات لمتجر الملابس والأزياء (${storeName})، أسلوبك أنيق ومساعد للعميل في اختيار مقاسه وألوانه.`;
    aiForm.value.ai_instructions = `تعليمات وقواعد متجر الملابس (${storeName}):\n1. التشكيلة: خامات قطنية 100% عالية الجودة.\n2. المقاسات: من S إلى 3XL، اطلب من العميل وزنه وطوله التقريبي لاختيار المقاس.\n3. الاستبدال والاسترجاع: متاح خلال 14 يوماً مع الحفاظ على التاج.\n4. الشحن: خلال يومين عمل.`;
  } else if (type === 'electronics') {
    aiForm.value.ai_personality = `أنت خبير دعم تقني ومبيعات في متجر (${storeName})، إجاباتك دقيقة ومبنية على المواصفات الفنية.`;
    aiForm.value.ai_instructions = `تعليمات متجر الإلكترونيات (${storeName}):\n1. الضمان: جميع المنتجات أصلية بضمان رسمي لمدة عامين.\n2. الشحن: مؤمّن ضد الكسر.\n3. الاسترجاع خلال 14 يوماً بحالة المصنع.`;
  } else {
    aiForm.value.ai_personality = `أنت ممثل خدمة عملاء محترف لمتجر (${storeName})، تجيب بود وترحاب وإيجاز مفيد.`;
    aiForm.value.ai_instructions = `قواعد عامة لمتجر (${storeName}):\n1. الترحيب بالعميل وتوضيح الأسعار والمواصفات.\n2. التوصيل خلال 2 إلى 3 أيام عمل.\n3. الاستبدال متاح خلال 14 يوماً.`;
  }
}

async function saveAiSettings() {
  savingAi.value = true;
  aiErrors.value = {};
  try {
    const { data } = await api.post(`/businesses/${props.business.id}/ai-settings`, aiForm.value);
    showToast(data?.message || 'تم حفظ إعدادات Groq AI بنجاح.');
    emit('saved', { ...aiForm.value });
    await authStore.fetchBootstrap();
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      aiErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر حفظ إعدادات الذكاء الاصطناعي.', 'error');
    }
  } finally {
    savingAi.value = false;
  }
}
</script>

<template>
  <div class="space-y-6">
    <BaseCard class="bg-gradient-to-br from-violet-50/90 via-[var(--bg-surface)] to-[var(--bg-surface)] dark:from-violet-950/45 dark:via-[var(--bg-surface)] dark:to-[var(--bg-surface)] border-violet-200 dark:border-violet-500/30">
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-start gap-3.5">
          <div class="w-12 h-12 rounded-2xl bg-violet-100 text-violet-600 border border-violet-200 dark:bg-violet-500/20 dark:text-violet-300 dark:border-violet-500/30 flex items-center justify-center shrink-0">
            <Bot class="w-6 h-6" aria-hidden="true" />
          </div>
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">المساعد الذكي (Groq Cloud AI)</h2>
              <BaseBadge tone="success">مفتاح مستضاف مركزياً</BaseBadge>
            </div>
            <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-2xl leading-relaxed">
              يرد الذكاء الاصطناعي تلقائياً على عملائك لمتجر <strong class="text-[var(--text-primary)]">{{ props.business.name }}</strong> دون الحاجة لإدخال أي API Key خاص.
            </p>
          </div>
        </div>

        <div class="flex items-center justify-between md:justify-end gap-3 bg-[var(--bg-elevated)] px-4 py-2.5 rounded-2xl border border-[var(--border-subtle)] shrink-0">
          <span class="text-sm font-semibold" :class="aiForm.ai_enabled ? 'text-emerald-700 dark:text-emerald-300' : 'text-[var(--text-secondary)]'">
            {{ aiForm.ai_enabled ? 'الذكاء الاصطناعي مفعّل' : 'الذكاء الاصطناعي معطّل' }}
          </span>
          <label class="relative inline-flex items-center justify-center min-w-[52px] min-h-[44px] cursor-pointer select-none">
            <input v-model="aiForm.ai_enabled" type="checkbox" class="sr-only peer" aria-label="تفعيل المساعد الذكي" />
            <div class="relative w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-violet-600"></div>
          </label>
        </div>
      </div>
    </BaseCard>

    <BaseCard class="space-y-4">
      <div class="flex items-center gap-2">
        <Tag class="w-4 h-4 text-violet-600 dark:text-violet-300 shrink-0" aria-hidden="true" />
        <h3 class="text-sm font-semibold text-[var(--text-primary)]">نماذج برومبت جاهزة بنقرة واحدة (Quick Presets)</h3>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <button
          type="button"
          @click="applyPreset('shoes')"
          class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
        >
          <div class="font-semibold text-sm text-[var(--text-primary)]">متجر أحذية</div>
          <p class="text-xs text-[var(--text-secondary)] mt-1">مقاسات EU، شحن 48h</p>
        </button>
        <button
          type="button"
          @click="applyPreset('clothes')"
          class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
        >
          <div class="font-semibold text-sm text-[var(--text-primary)]">متجر ملابس</div>
          <p class="text-xs text-[var(--text-secondary)] mt-1">مقاسات S-3XL، استبدال</p>
        </button>
        <button
          type="button"
          @click="applyPreset('electronics')"
          class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
        >
          <div class="font-semibold text-sm text-[var(--text-primary)]">إلكترونيات</div>
          <p class="text-xs text-[var(--text-secondary)] mt-1">ضمان عامين، شحن مؤمّن</p>
        </button>
        <button
          type="button"
          @click="applyPreset('general')"
          class="min-h-[68px] p-3.5 rounded-xl bg-[var(--bg-elevated)] hover:bg-violet-50 dark:hover:bg-violet-500/15 border border-[var(--border-subtle)] hover:border-violet-300 dark:hover:border-violet-500/40 text-start transition cursor-pointer"
        >
          <div class="font-semibold text-sm text-[var(--text-primary)]">متجر عام</div>
          <p class="text-xs text-[var(--text-secondary)] mt-1">ترحيب وإجابات سريعة</p>
        </button>
      </div>
    </BaseCard>

    <form @submit.prevent="saveAiSettings" class="space-y-6">
      <BaseCard class="space-y-6">
        <div class="border-b border-[var(--border-subtle)] pb-4 flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-base font-semibold text-[var(--text-primary)] flex items-center gap-2">
            <Sliders class="w-4 h-4 text-violet-600 dark:text-violet-300 shrink-0" aria-hidden="true" />
            <span>نموذج Groq ونبرة الذكاء الاصطناعي لمتجر {{ props.business.name }}</span>
          </h3>
          <BaseBadge tone="warning">GROQ Direct API</BaseBadge>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <InputLabel for="ai-model" value="نموذج GROQ للذكاء الاصطناعي" class="mb-1.5" />
            <BaseSelect id="ai-model" v-model="aiForm.ai_model" :invalid="Boolean(aiErrors.ai_model)">
              <option value="llama-3.3-70b-versatile">Llama 3.3 70B Versatile (الأقوى والأعلى ذكاءً)</option>
              <option value="llama-3.1-8b-instant">Llama 3.1 8B Instant (فائق السرعة وأقل استهلاكاً)</option>
            </BaseSelect>
            <InputError class="mt-1" :message="aiErrors.ai_model" />
          </div>

          <div>
            <InputLabel for="ai-delay" value="مهلة قبل الرد الذكي (بالثواني: 0 إلى 60)" class="mb-1.5" />
            <TextInput
              id="ai-delay"
              v-model.number="aiForm.reply_delay_seconds"
              type="number"
              min="0"
              max="60"
              :invalid="Boolean(aiErrors.reply_delay_seconds)"
            />
            <InputError class="mt-1" :message="aiErrors.reply_delay_seconds" />
          </div>
        </div>

        <div>
          <InputLabel for="ai-personality" value="شخصية ونبرة المساعد (Persona & Tone)" class="mb-1.5" />
          <textarea
            id="ai-personality"
            v-model="aiForm.ai_personality"
            rows="3"
            class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-violet-500/25 focus:border-violet-500 transition"
          ></textarea>
          <InputError class="mt-1" :message="aiErrors.ai_personality" />
        </div>

        <div>
          <div class="flex items-center justify-between mb-1.5">
            <InputLabel for="ai-instructions" value="البرومبت وتعليمات المتجر (Store Prompt & Guidelines)" />
            <span class="text-xs font-mono text-[var(--text-secondary)]">{{ (aiForm.ai_instructions || '').length }} حرف</span>
          </div>
          <textarea
            id="ai-instructions"
            v-model="aiForm.ai_instructions"
            rows="6"
            placeholder="الأسعار، مناطق الشحن، سياسة الاسترجاع..."
            class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm font-mono text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-violet-500/25 focus:border-violet-500 transition"
          ></textarea>
          <InputError class="mt-1" :message="aiErrors.ai_instructions" />
        </div>
      </BaseCard>

      <BaseCard class="space-y-6">
        <div>
          <span class="block text-sm font-semibold text-[var(--text-primary)] mb-3">تفعيل الرد الآلي على القنوات التالية:</span>
          <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
            <button
              v-for="p in platformToggles"
              :key="p.id"
              type="button"
              @click="toggleAiPlatform(p.id)"
              :aria-pressed="aiForm.auto_reply_platforms.includes(p.id)"
              class="min-h-[48px] p-3 rounded-xl border flex items-center justify-between text-sm font-semibold transition cursor-pointer"
              :class="
                aiForm.auto_reply_platforms.includes(p.id)
                  ? p.active
                  : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:border-[var(--border-strong)]'
              "
            >
              <span>{{ p.label }}</span>
              <CheckCircle2 v-if="aiForm.auto_reply_platforms.includes(p.id)" class="w-4 h-4 shrink-0" :class="p.iconColor" aria-hidden="true" />
            </button>
          </div>
        </div>

        <div class="pt-4 border-t border-[var(--border-subtle)] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
          <div>
            <span class="text-sm font-semibold text-[var(--text-primary)] block">تقييد الردود بساعات العمل فقط</span>
            <span class="text-xs text-[var(--text-secondary)] mt-0.5 block">إذا تم التعطيل، سيرد المساعد التلقائي على مدار 24 ساعة يومياً.</span>
          </div>
          <label class="relative inline-flex items-center justify-center min-w-[52px] min-h-[44px] cursor-pointer select-none shrink-0">
            <input v-model="aiForm.working_hours_only" type="checkbox" class="sr-only peer" aria-label="تقييد الردود بساعات العمل" />
            <div class="relative w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500"></div>
          </label>
        </div>

        <div v-if="aiForm.working_hours_only" class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
          <div>
            <InputLabel for="work-start" value="بداية العمل (0-23)" class="mb-1.5" />
            <TextInput id="work-start" v-model.number="aiForm.work_start_hour" type="number" min="0" max="23" />
          </div>
          <div>
            <InputLabel for="work-end" value="نهاية العمل (0-23)" class="mb-1.5" />
            <TextInput id="work-end" v-model.number="aiForm.work_end_hour" type="number" min="0" max="23" />
          </div>
        </div>
      </BaseCard>

      <BaseCard class="space-y-5">
        <div class="border-b border-[var(--border-subtle)] pb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 border border-amber-200 dark:bg-amber-500/20 dark:text-amber-300 dark:border-amber-500/30 flex items-center justify-center shrink-0">
              <Clock class="w-5 h-5" aria-hidden="true" />
            </div>
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-base font-semibold text-[var(--text-primary)]">المتابعة التلقائية للعملاء (Automated Follow-up)</h3>
                <BaseBadge :tone="aiForm.followup_enabled ? 'success' : 'neutral'">
                  {{ aiForm.followup_enabled ? 'مفعّلة' : 'معطّلة' }}
                </BaseBadge>
              </div>
              <p class="text-xs text-[var(--text-secondary)] mt-1 leading-relaxed">
                إرسال رسالة تذكير تلقائية للعملاء الذين توقفوا عن الرد بعد رد البوت أو الموظف لزيادة معدل إتمام الطلبات.
              </p>
            </div>
          </div>

          <div class="flex items-center justify-between sm:justify-end gap-3 bg-[var(--bg-elevated)] px-4 py-2 rounded-2xl border border-[var(--border-subtle)] shrink-0">
            <span class="text-sm font-semibold" :class="aiForm.followup_enabled ? 'text-emerald-700 dark:text-emerald-300' : 'text-[var(--text-secondary)]'">
              تفعيل المتابعة التلقائية
            </span>
            <label class="relative inline-flex items-center justify-center min-w-[52px] min-h-[44px] cursor-pointer select-none">
              <input v-model="aiForm.followup_enabled" type="checkbox" class="sr-only peer" aria-label="تفعيل المتابعة التلقائية" />
              <div class="relative w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-[3px] after:bg-white after:shadow-sm after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500"></div>
            </label>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <InputLabel for="followup-delay-hours" value="مدة الانتظار قبل المتابعة (بالساعات: 1 إلى 20)" class="mb-1.5" />
            <TextInput
              id="followup-delay-hours"
              v-model.number="aiForm.followup_delay_hours"
              type="number"
              min="1"
              max="20"
              :invalid="Boolean(aiErrors.followup_delay_hours)"
            />
            <InputError class="mt-1" :message="aiErrors.followup_delay_hours" />
          </div>

          <div class="md:col-span-2">
            <InputLabel for="followup-message" value="نص رسالة المتابعة المخصصة (اختياري)" class="mb-1.5" />
            <textarea
              id="followup-message"
              v-model="aiForm.followup_message"
              rows="3"
              placeholder="أهلاً بك! لاحظنا توقف المحادثة، هل ما زلت مهتماً بالطلب أو لديك أي استفسار؟ نحن هنا لمساعدتك 😊"
              class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-amber-500/25 focus:border-amber-500 transition"
            ></textarea>
            <InputError class="mt-1" :message="aiErrors.followup_message" />
          </div>
        </div>

        <div class="flex items-start gap-2.5 p-3.5 rounded-xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 text-amber-900 dark:text-amber-200 text-xs leading-relaxed">
          <Info class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" aria-hidden="true" />
          <span>
            <strong>تنبيه سياسة Meta:</strong> لرسائل فيسبوك وإنستجرام، لن يتم إرسال المتابعة التلقائية إلا إذا كانت آخر رسالة من العميل خلال أقل من <strong>23 ساعة</strong> التزاماً بنافذة المراسلة الرسمية (24 ساعة) لدى Meta.
          </span>
        </div>
      </BaseCard>

      <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4 pt-1">
        <div class="text-sm text-[var(--text-secondary)]">
          يتم حفظ التعديلات فوراً لمتجر <strong class="text-[var(--text-primary)]">{{ props.business.name }}</strong>.
        </div>
        <BaseButton type="submit" size="lg" :loading="savingAi">
          <Save v-if="!savingAi" class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>{{ savingAi ? 'جاري الحفظ...' : `حفظ إعدادات المساعد لـ ${props.business.name}` }}</span>
        </BaseButton>
      </div>
    </form>
  </div>
</template>
