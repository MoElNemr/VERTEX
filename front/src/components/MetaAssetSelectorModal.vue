<script setup>
import { computed, ref, watch } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { AlertCircle, Check, CheckCircle2, Sparkles } from 'lucide-vue-next';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  accounts: {
    type: Array,
    default: () => [],
  },
  businessId: {
    type: [String, Number],
    required: true,
  },
});

const emit = defineEmits(['close', 'saved']);

const selectedPageId = ref('');
const connectInstagram = ref(true);
const isSubmitting = ref(false);

watch(
  () => props.accounts,
  (newAccounts) => {
    if (newAccounts && newAccounts.length > 0) {
      if (!selectedPageId.value || !newAccounts.some((a) => String(a.id) === String(selectedPageId.value))) {
        selectedPageId.value = newAccounts[0].id;
      }
    }
  },
  { immediate: true }
);

const selectedAccount = computed(() => {
  return props.accounts.find((acc) => String(acc.id) === String(selectedPageId.value)) || null;
});

const hasInstagram = computed(() => {
  return Boolean(selectedAccount.value && selectedAccount.value.instagram_business_account);
});

const instagramAccount = computed(() => {
  return selectedAccount.value?.instagram_business_account || null;
});

function closeModal() {
  if (!isSubmitting.value) {
    emit('close');
  }
}

async function confirmSelection() {
  if (!selectedPageId.value || isSubmitting.value) return;
  isSubmitting.value = true;
  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/meta/persist`, {
      page_id: String(selectedPageId.value),
      connect_instagram: Boolean(connectInstagram.value && hasInstagram.value),
    });

    showToast(data?.message || 'تم ربط الصفحة بنجاح!');
    if (data?.data?.warning) {
      showToast(data.data.warning, 'warning');
    }
    emit('saved');
    emit('close');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر حفظ الصفحة المحددة. يرجى المحاولة مرة أخرى.', 'error');
  } finally {
    isSubmitting.value = false;
  }
}
</script>

<template>
  <BaseModal :show="show" max-width="2xl" :closeable="!isSubmitting" @close="closeModal">
    <template #header>
      <div class="flex items-center gap-3 min-w-0">
        <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-[#1877F2]/15 text-[#1877F2] flex items-center justify-center font-bold border border-blue-200 dark:border-[#1877F2]/25 shrink-0">
          <svg class="w-5 h-5 fill-current" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
          </svg>
        </div>
        <div class="min-w-0">
          <h2 class="font-semibold text-base sm:text-lg text-[var(--text-primary)] truncate">اختيار الصفحة وحساب إنستجرام للربط</h2>
          <p class="text-xs text-[var(--text-secondary)] truncate mt-0.5">حدد الصفحة الرسمية التي ترغب في ربطها بهذا المتجر</p>
        </div>
      </div>
    </template>

    <div class="space-y-5">
      <div>
        <span class="block text-sm font-semibold text-[var(--text-primary)] mb-2.5">
          الصفحات المتاحة في حساب ميتا الخاص بك ({{ accounts.length }})
        </span>

        <div class="max-h-64 overflow-y-auto space-y-2.5 pe-1">
          <button
            v-for="account in accounts"
            :key="account.id"
            type="button"
            @click="selectedPageId = account.id"
            :aria-pressed="String(selectedPageId) === String(account.id)"
            class="w-full text-start min-h-[64px] p-3.5 rounded-2xl border transition cursor-pointer flex items-center justify-between gap-3"
            :class="String(selectedPageId) === String(account.id)
              ? 'bg-blue-50 dark:bg-blue-500/15 border-[#1877F2] ring-1 ring-[#1877F2]'
              : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
          >
            <div class="flex items-center gap-3 min-w-0">
              <img
                v-if="account.picture?.data?.url"
                :src="account.picture.data.url"
                :alt="account.name"
                class="w-11 h-11 rounded-full object-cover border border-[var(--border-strong)] bg-[var(--bg-surface)] shrink-0"
              />
              <div
                v-else
                class="w-11 h-11 rounded-full bg-blue-50 dark:bg-blue-600/20 text-[#1877F2] flex items-center justify-center font-bold text-sm border border-blue-200 dark:border-blue-500/30 shrink-0"
              >
                {{ account.name?.charAt(0) || 'F' }}
              </div>

              <div class="min-w-0">
                <span class="block text-sm font-bold text-[var(--text-primary)] truncate">{{ account.name }}</span>
                <div class="flex flex-wrap items-center gap-2 text-xs text-[var(--text-secondary)] mt-0.5">
                  <span v-if="account.category">{{ account.category }}</span>
                  <span v-if="account.category" class="text-[var(--text-muted)]" aria-hidden="true">•</span>
                  <span class="font-mono text-[var(--text-muted)]" dir="ltr">ID: {{ account.id }}</span>
                </div>
              </div>
            </div>

            <div
              class="w-6 h-6 rounded-full border flex items-center justify-center transition shrink-0"
              :class="String(selectedPageId) === String(account.id)
                ? 'border-[#1877F2] bg-[#1877F2]'
                : 'border-[var(--border-strong)] bg-[var(--bg-surface)]'"
            >
              <Check v-if="String(selectedPageId) === String(account.id)" class="w-3.5 h-3.5 text-white stroke-[3]" aria-hidden="true" />
            </div>
          </button>
        </div>
      </div>

      <div class="pt-4 border-t border-[var(--border-subtle)]">
        <div v-if="hasInstagram" class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
          <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
              <img
                v-if="instagramAccount?.profile_picture_url"
                :src="instagramAccount.profile_picture_url"
                :alt="instagramAccount.username"
                class="w-10 h-10 rounded-full object-cover border border-pink-400 shrink-0"
              />
              <div
                v-else
                class="w-10 h-10 rounded-full bg-gradient-to-tr from-yellow-500 via-pink-500 to-purple-600 text-white flex items-center justify-center font-bold text-xs shrink-0"
              >
                IG
              </div>
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-sm font-semibold text-[var(--text-primary)]">حساب إنستجرام للأعمال:</span>
                  <span class="text-xs font-bold text-pink-600 dark:text-pink-300 font-mono" dir="ltr">@{{ instagramAccount?.username }}</span>
                </div>
                <span class="text-xs text-[var(--text-muted)] block font-mono mt-0.5" dir="ltr">ID: {{ instagramAccount?.id }}</span>
              </div>
            </div>

            <label class="relative inline-flex items-center justify-center min-w-[48px] min-h-[44px] cursor-pointer shrink-0">
              <input v-model="connectInstagram" type="checkbox" class="sr-only peer" aria-label="ربط حساب إنستجرام" />
              <div class="relative w-11 h-6 bg-slate-300 dark:bg-slate-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-pink-600"></div>
            </label>
          </div>

          <div class="flex items-center gap-2 text-xs text-[var(--text-secondary)]">
            <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            <span>سيتم ربط إنستجرام تلقائياً واستقبال رسائل الـ Direct وتفعيل الرد التلقائي.</span>
          </div>
        </div>

        <div v-else class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center gap-3 text-sm text-[var(--text-secondary)]">
          <AlertCircle class="w-5 h-5 text-amber-500 dark:text-amber-400 shrink-0" aria-hidden="true" />
          <span>هذه الصفحة لا تحتوي على حساب إنستجرام للأعمال مرتبط بها حالياً في ميتا.</span>
        </div>
      </div>
    </div>

    <template #footer>
      <div class="flex items-center justify-end gap-3">
        <BaseButton variant="secondary" :disabled="isSubmitting" @click="closeModal">
          إلغاء
        </BaseButton>
        <BaseButton :loading="isSubmitting" :disabled="!selectedPageId" @click="confirmSelection">
          <Sparkles v-if="!isSubmitting" class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>تأكيد وربط القنوات</span>
        </BaseButton>
      </div>
    </template>
  </BaseModal>
</template>
