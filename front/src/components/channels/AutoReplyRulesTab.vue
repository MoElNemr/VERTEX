<script setup>
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import api from '@/services/api';
import { showConfirm, showToast } from '@/services/notifications';
import { Edit, Plus, Sparkles, Trash2, Zap } from 'lucide-vue-next';

const props = defineProps({
  business: {
    type: Object,
    required: true,
  },
  rules: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['refresh']);

const isRuleModalOpen = ref(false);
const editingRuleId = ref(null);
const savingRule = ref(false);
const ruleErrors = ref({});
const ruleForm = ref({
  name: '',
  platform: 'all',
  trigger_type: 'keyword',
  match_type: 'contains',
  keywords: '',
  reply_text: '',
  private_dm_text: '',
  priority: 10,
});

function openNewRuleModal() {
  editingRuleId.value = null;
  ruleErrors.value = {};
  ruleForm.value = {
    name: '',
    platform: 'all',
    trigger_type: 'keyword',
    match_type: 'contains',
    keywords: '',
    reply_text: '',
    private_dm_text: '',
    priority: 10,
  };
  isRuleModalOpen.value = true;
}

function openEditRuleModal(rule) {
  editingRuleId.value = rule.id;
  ruleErrors.value = {};
  ruleForm.value = {
    name: rule.name,
    platform: rule.platform,
    trigger_type: rule.trigger_type,
    match_type: rule.match_type,
    keywords: Array.isArray(rule.keywords) ? rule.keywords.join(', ') : rule.keywords || '',
    reply_text: rule.reply_text,
    private_dm_text: rule.private_dm_text || '',
    priority: rule.priority ?? 10,
  };
  isRuleModalOpen.value = true;
}

async function saveRule() {
  savingRule.value = true;
  ruleErrors.value = {};
  try {
    if (editingRuleId.value) {
      const { data } = await api.put(
        `/businesses/${props.business.id}/auto-reply-rules/${editingRuleId.value}`,
        ruleForm.value
      );
      showToast(data?.message || 'تم تعديل قاعدة الرد التلقائي بنجاح.');
    } else {
      const { data } = await api.post(`/businesses/${props.business.id}/auto-reply-rules`, ruleForm.value);
      showToast(data?.message || 'تم إضافة قاعدة الرد التلقائي بنجاح.');
    }
    isRuleModalOpen.value = false;
    emit('refresh');
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      ruleErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر حفظ القاعدة.', 'error');
    }
  } finally {
    savingRule.value = false;
  }
}

async function toggleRule(rule) {
  try {
    const { data } = await api.patch(`/businesses/${props.business.id}/auto-reply-rules/${rule.id}/toggle`);
    rule.is_active = Boolean(data?.data?.is_active);
    showToast(rule.is_active ? 'تم تفعيل القاعدة بنجاح.' : 'تم إيقاف القاعدة مؤقتاً.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تغيير حالة القاعدة.', 'error');
  }
}

async function deleteRule(rule) {
  const confirmed = await showConfirm({
    header: 'حذف قاعدة الرد',
    message: `هل أنت متأكد من حذف قاعدة الرد "${rule.name}"؟`,
    confirmText: 'حذف القاعدة',
    destructive: true,
  });
  if (!confirmed) {
    return;
  }

  try {
    const { data } = await api.delete(`/businesses/${props.business.id}/auto-reply-rules/${rule.id}`);
    showToast(data?.message || 'تم حذف القاعدة بنجاح.');
    emit('refresh');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر حذف القاعدة.', 'error');
  }
}
</script>

<template>
  <div class="max-w-5xl mx-auto space-y-6">
    <BaseCard class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
          <Zap class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
          <span>قواعد الرد الآلي الذكية والكلمات الدلالية</span>
          <BaseBadge tone="warning">{{ props.rules.length }} قواعد</BaseBadge>
        </h2>
        <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-2xl leading-relaxed">
          تُنفذ هذه القواعد ذات الأولوية أولاً قبل استهلاك رصيد الذكاء الاصطناعي.
        </p>
      </div>

      <BaseButton class="w-full sm:w-auto shrink-0" @click="openNewRuleModal">
        <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>إضافة قاعدة رد جديدة</span>
      </BaseButton>
    </BaseCard>

    <EmptyState
      v-if="props.rules.length === 0"
      :title="`لا توجد أي قواعد رد مضافة لـ ${props.business.name}`"
      description="أضف قاعدتك الأولى للرد الفوري على استفسارات الأسعار والعروض والترحيب."
    >
      <template #icon>
        <Sparkles class="w-6 h-6 text-amber-600 dark:text-amber-400" aria-hidden="true" />
      </template>
      <template #action>
        <BaseButton @click="openNewRuleModal">
          <Plus class="w-4 h-4" aria-hidden="true" />
          <span>إنشاء أول قاعدة الآن</span>
        </BaseButton>
      </template>
    </EmptyState>

    <div v-else class="space-y-4">
      <BaseCard
        v-for="rule in props.rules"
        :key="rule.id"
        :class="rule.is_active ? '' : 'opacity-65'"
      >
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 border-b border-[var(--border-subtle)] pb-3.5">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="font-semibold text-base text-[var(--text-primary)]">{{ rule.name }}</span>
            <span
              class="text-xs px-2.5 py-0.5 rounded-full font-semibold border"
              :class="{
                'bg-[var(--bg-elevated)] text-[var(--text-primary)] border-[var(--border-subtle)]': rule.platform === 'all',
                'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30': rule.platform === 'whatsapp',
                'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30': rule.platform === 'telegram',
                'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30': rule.platform === 'facebook',
                'bg-pink-50 text-pink-700 border-pink-200 dark:bg-pink-500/15 dark:text-pink-300 dark:border-pink-500/30': rule.platform === 'instagram',
                'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-500/15 dark:text-cyan-300 dark:border-cyan-500/30': rule.platform === 'tiktok',
              }"
            >
              {{ rule.platform === 'all' ? 'جميع المنصات' : rule.platform }}
            </span>
            <BaseBadge tone="neutral">
              {{
                rule.trigger_type === 'keyword'
                  ? 'كلمة دلالية'
                  : rule.trigger_type === 'welcome'
                    ? 'ترحيب عميل جديد'
                    : rule.trigger_type === 'fallback'
                      ? 'رد بديل (خارج التغطية)'
                      : 'رد على تعليق'
              }}
            </BaseBadge>
            <span v-if="rule.match_type && rule.trigger_type !== 'welcome' && rule.trigger_type !== 'fallback'" class="text-xs font-mono text-[var(--text-secondary)]" dir="ltr">
              [{{ rule.match_type }}]
            </span>
            <BaseBadge tone="warning">أولوية: {{ rule.priority }}</BaseBadge>
          </div>

          <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
            <button
              type="button"
              @click="toggleRule(rule)"
              class="cursor-pointer min-h-[44px] text-xs font-semibold px-3.5 py-2 rounded-xl transition border"
              :class="
                rule.is_active
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                  : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'
              "
            >
              {{ rule.is_active ? 'مفعلة' : 'معطلة' }}
            </button>
            <button
              type="button"
              @click="openEditRuleModal(rule)"
              class="cursor-pointer min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
              title="تعديل القاعدة"
              aria-label="تعديل القاعدة"
            >
              <Edit class="w-4 h-4" aria-hidden="true" />
            </button>
            <button
              type="button"
              @click="deleteRule(rule)"
              class="cursor-pointer min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 transition"
              title="حذف القاعدة"
              aria-label="حذف القاعدة"
            >
              <Trash2 class="w-4 h-4" aria-hidden="true" />
            </button>
          </div>
        </div>

        <div v-if="rule.keywords && rule.keywords.length > 0" class="mt-3.5 flex items-center gap-2 flex-wrap">
          <span class="text-xs text-[var(--text-secondary)]">الكلمات:</span>
          <span
            v-for="(kw, idx) in rule.keywords"
            :key="idx"
            class="text-xs font-mono bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-[var(--text-primary)] px-2.5 py-1 rounded-lg"
          >
            {{ kw }}
          </span>
        </div>

        <div class="mt-3.5 grid grid-cols-1 gap-3 text-sm">
          <div class="p-3.5 bg-[var(--bg-elevated)] border border-[var(--border-subtle)] rounded-xl text-[var(--text-primary)] whitespace-pre-line leading-relaxed">
            <span class="text-xs block text-[var(--text-secondary)] font-semibold mb-1">
              {{ rule.trigger_type === 'comment' ? 'نص الرد العام على التعليق:' : 'نص الرد التلقائي:' }}
            </span>
            {{ rule.reply_text }}
          </div>
          <div v-if="rule.private_dm_text" class="p-3.5 bg-cyan-50/70 dark:bg-cyan-500/10 border border-cyan-200 dark:border-cyan-500/30 rounded-xl text-cyan-950 dark:text-cyan-100 whitespace-pre-line leading-relaxed">
            <span class="text-xs block text-cyan-700 dark:text-cyan-300 font-semibold mb-1">نص الرسالة الخاصة (DM):</span>
            {{ rule.private_dm_text }}
          </div>
        </div>
      </BaseCard>
    </div>

    <!-- Add / Edit Auto-Reply Rule Modal (Bottom Sheet on Mobile) -->
    <BaseModal :show="isRuleModalOpen" max-width="xl" @close="isRuleModalOpen = false">
      <template #header>
        <div class="flex items-center gap-2.5 min-w-0">
          <div class="p-2 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30 shrink-0">
            <Zap class="w-4 h-4" aria-hidden="true" />
          </div>
          <h2 class="text-base font-semibold text-[var(--text-primary)] truncate">
            {{ editingRuleId ? 'تعديل قاعدة الرد الآلي' : 'إضافة قاعدة رد آلي جديدة' }}
          </h2>
        </div>
      </template>

      <form id="auto-reply-rule-form" @submit.prevent="saveRule" class="space-y-4">
        <div>
          <InputLabel for="rule-name" value="اسم القاعدة *" class="mb-1.5" />
          <TextInput
            id="rule-name"
            v-model="ruleForm.name"
            type="text"
            required
            placeholder="مثال: استفسار الأسعار / تفاصيل الشحن"
            :invalid="Boolean(ruleErrors.name)"
          />
          <InputError class="mt-1" :message="ruleErrors.name" />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <InputLabel for="rule-platform" value="القناة المستهدفة" class="mb-1.5" />
            <BaseSelect id="rule-platform" v-model="ruleForm.platform">
              <option value="all">جميع المنصات (All)</option>
              <option value="whatsapp">واتساب (WhatsApp)</option>
              <option value="telegram">تيليجرام (Telegram)</option>
              <option value="facebook">فيسبوك (Facebook)</option>
              <option value="instagram">إنستجرام (Instagram)</option>
              <option value="tiktok">تيك توك (TikTok)</option>
            </BaseSelect>
          </div>

          <div>
            <InputLabel for="rule-trigger" value="نوع المشغل" class="mb-1.5" />
            <BaseSelect id="rule-trigger" v-model="ruleForm.trigger_type">
              <option value="keyword">كلمات دلالية (Keyword)</option>
              <option value="welcome">رسالة ترحيب (First Contact)</option>
              <option value="fallback">رد بديل خارج التغطية (Fallback)</option>
              <option value="comment">رد على تعليق منشور (Comment)</option>
            </BaseSelect>
          </div>
        </div>

        <div v-if="ruleForm.trigger_type === 'keyword' || ruleForm.trigger_type === 'comment'" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <InputLabel for="rule-match" value="نوع التطابق" class="mb-1.5" />
            <BaseSelect id="rule-match" v-model="ruleForm.match_type">
              <option value="contains">يتضمن الكلمة (Contains)</option>
              <option value="exact">تطابق تام للرسالة (Exact)</option>
              <option value="starts_with">تبدأ بالكلمة (Starts With)</option>
            </BaseSelect>
          </div>

          <div>
            <InputLabel for="rule-priority" value="الأولوية (1 إلى 100)" class="mb-1.5" />
            <TextInput
              id="rule-priority"
              v-model.number="ruleForm.priority"
              type="number"
              min="1"
              max="100"
              :invalid="Boolean(ruleErrors.priority)"
            />
            <InputError class="mt-1" :message="ruleErrors.priority" />
          </div>
        </div>

        <div v-if="ruleForm.trigger_type === 'keyword' || ruleForm.trigger_type === 'comment'">
          <InputLabel for="rule-keywords" value="الكلمات الدلالية (مفصولة بفواصل)" class="mb-1.5" />
          <TextInput
            id="rule-keywords"
            v-model="ruleForm.keywords"
            type="text"
            placeholder="مثال: سعر, اسعار, كام, بكام"
            :invalid="Boolean(ruleErrors.keywords)"
          />
          <InputError class="mt-1" :message="ruleErrors.keywords" />
        </div>

        <div>
          <InputLabel
            for="rule-reply-text"
            :value="ruleForm.trigger_type === 'comment' ? 'نص الرد العام على التعليق *' : 'نص الرد التلقائي *'"
            class="mb-1.5"
          />
          <textarea
            id="rule-reply-text"
            v-model="ruleForm.reply_text"
            rows="4"
            required
            class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-[var(--accent-primary)] transition"
          ></textarea>
          <InputError class="mt-1" :message="ruleErrors.reply_text" />
        </div>

        <div v-if="ruleForm.trigger_type === 'comment'">
          <InputLabel for="rule-dm-text" value="نص الرسالة الخاصة (Private DM)" class="mb-1.5" />
          <textarea
            id="rule-dm-text"
            v-model="ruleForm.private_dm_text"
            rows="3"
            placeholder="مرحباً {name}! تفضل تفاصيل المنتج على الخاص..."
            class="w-full bg-[var(--bg-input)] border border-[var(--border-subtle)] rounded-xl p-3.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-[var(--accent-primary)] transition"
          ></textarea>
          <InputError class="mt-1" :message="ruleErrors.private_dm_text" />
        </div>
      </form>

      <template #footer>
        <div class="flex items-center justify-end gap-3">
          <BaseButton variant="secondary" @click="isRuleModalOpen = false">إلغاء</BaseButton>
          <BaseButton type="submit" form="auto-reply-rule-form" :loading="savingRule">
            {{ savingRule ? 'جاري الحفظ...' : editingRuleId ? 'تحديث القاعدة' : 'إنشاء القاعدة' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
