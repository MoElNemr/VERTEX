<script setup>
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { HelpCircle, Send } from 'lucide-vue-next';

const props = defineProps({
  businessId: {
    type: [Number, String],
    required: true,
  },
  telegram: {
    type: Object,
    default: null,
  },
});

const emit = defineEmits(['open-guide', 'connected', 'disconnect']);

const telegramBotToken = ref('');
const telegramProcessing = ref(false);
const telegramErrors = ref({});

watch(
  () => props.businessId,
  () => {
    telegramBotToken.value = '';
    telegramErrors.value = {};
  }
);

async function connectTelegram() {
  telegramProcessing.value = true;
  telegramErrors.value = {};
  try {
    const { data } = await api.post(`/businesses/${props.businessId}/channels/telegram`, {
      bot_token: telegramBotToken.value,
    });
    telegramBotToken.value = '';
    showToast(data?.message || 'تم ربط بوت تيليجرام بنجاح!');
    emit('connected');
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      telegramErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر ربط بوت تيليجرام.', 'error');
    }
  } finally {
    telegramProcessing.value = false;
  }
}
</script>

<template>
  <BaseCard class="flex flex-col justify-between">
    <div>
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-center gap-3.5 min-w-0">
          <div class="w-12 h-12 rounded-2xl bg-sky-50 text-sky-600 border border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/25 flex items-center justify-center shrink-0">
            <Send class="w-6 h-6" aria-hidden="true" />
          </div>
          <div class="min-w-0">
            <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)]">تيليجرام (Telegram)</h3>
            <p class="text-xs text-[var(--text-secondary)] mt-0.5">ربط فوري وتلقائي عبر Webhook</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <button
            type="button"
            @click="emit('open-guide', 'telegram')"
            class="cursor-pointer min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition"
          >
            <HelpCircle class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true" />
            <span>طريقة الربط</span>
          </button>
          <BaseBadge :tone="props.telegram?.status === 'connected' ? 'success' : 'neutral'" dot :pulse="props.telegram?.status === 'connected'">
            {{ props.telegram?.status === 'connected' ? 'متصل بنجاح' : 'غير متصل' }}
          </BaseBadge>
        </div>
      </div>

      <div class="mt-6">
        <div v-if="props.telegram?.status === 'connected'" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-3">
          <div>
            <span class="text-xs text-[var(--text-secondary)] block">البوت المتصل:</span>
            <span class="font-bold text-base text-sky-600 dark:text-sky-300 font-mono" dir="ltr">@{{ props.telegram.bot_username }}</span>
          </div>
          <BaseButton variant="danger" size="sm" @click="emit('disconnect', { channel: 'telegram', label: 'بوت تيليجرام' })">
            فصل البوت
          </BaseButton>
        </div>

        <form v-else @submit.prevent="connectTelegram" class="space-y-4">
          <div>
            <InputLabel for="bot_token" value="رمز البوت (Telegram Bot Token)" />
            <TextInput
              id="bot_token"
              v-model="telegramBotToken"
              type="text"
              dir="ltr"
              autocomplete="off"
              class="mt-1.5 font-mono"
              :invalid="Boolean(telegramErrors.bot_token)"
              placeholder="7123456789:AAH7Xxxxx..."
              required
            />
            <InputError class="mt-1.5" :message="telegramErrors.bot_token" />
            <p class="text-xs text-[var(--text-secondary)] mt-1.5">احصل على التوكن من خلال محادثة <span dir="ltr" class="font-mono text-[var(--text-primary)]">@BotFather</span> داخل تيليجرام.</p>
          </div>
          <BaseButton type="submit" block :loading="telegramProcessing">
            اختبار التوكن وتفعيل البوت
          </BaseButton>
        </form>
      </div>
    </div>
  </BaseCard>
</template>
