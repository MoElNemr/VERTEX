<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import ChannelGuideModal from '@/components/ChannelGuideModal.vue';
import MetaAssetSelectorModal from '@/components/MetaAssetSelectorModal.vue';
import AiSettingsTab from '@/components/channels/AiSettingsTab.vue';
import AutoReplyRulesTab from '@/components/channels/AutoReplyRulesTab.vue';
import MetaChannelCard from '@/components/channels/MetaChannelCard.vue';
import TelegramChannelCard from '@/components/channels/TelegramChannelCard.vue';
import TikTokChannelCard from '@/components/channels/TikTokChannelCard.vue';
import WhatsAppChannelCard from '@/components/channels/WhatsAppChannelCard.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showConfirm, showToast } from '@/services/notifications';
import { setBusinessId } from '@/services/storage';
import { useAuthStore } from '@/stores/auth';
import { ArrowRight, HelpCircle, Layers, Sparkles, Zap } from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const businessId = computed(() => route.params.businessId || authStore.currentBusiness?.id);

const loading = ref(true);
const activeTab = ref(String(route.query.tab || 'channels'));
const business = ref({ id: businessId.value, name: 'المتجر' });
const whatsapp = ref(null);
const facebook = ref(null);
const instagram = ref(null);
const telegram = ref(null);
const tiktok = ref(null);
const aiSetting = ref({});
const autoReplyRules = ref([]);
const metaAccounts = ref([]);

const showGuideModal = ref(false);
const activeGuideChannel = ref('facebook');
const showMetaAssetModal = ref(false);

const isAiEnabled = computed(() => Boolean(aiSetting.value?.ai_enabled ?? aiSetting.value?.is_enabled));

watch(
  () => route.query.tab,
  (newTab) => {
    if (newTab) {
      activeTab.value = String(newTab);
    }
  }
);

watch(
  () => route.params.businessId,
  (newId) => {
    if (newId) {
      loadChannels();
    }
  }
);

function hydrateFromPayload(payload) {
  business.value = payload.business || { id: businessId.value, name: 'المتجر' };
  whatsapp.value = payload.whatsapp || null;
  facebook.value = payload.facebook || null;
  instagram.value = payload.instagram || null;
  telegram.value = payload.telegram || null;
  tiktok.value = payload.tiktok || null;
  aiSetting.value = payload.aiSetting || {};
  autoReplyRules.value = payload.autoReplyRules || [];
  metaAccounts.value = payload.metaAccounts || [];

  if (
    (route.query.select_meta_asset === '1' || payload.hasPendingMetaSelection) &&
    metaAccounts.value.length > 0
  ) {
    showMetaAssetModal.value = true;
  }
}

async function loadChannels() {
  if (!businessId.value) {
    return;
  }
  loading.value = true;
  try {
    await setBusinessId(businessId.value);
    const { data } = await api.get(`/businesses/${businessId.value}/channels`);
    if (data?.data) {
      hydrateFromPayload(data.data);
      document.title = `إعدادات القنوات - ${business.value.name}`;
    }
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل إعدادات القنوات.', 'error');
  } finally {
    loading.value = false;
  }
}

async function handleBusinessSwitch(switched) {
  if (switched?.id && String(switched.id) !== String(businessId.value)) {
    await router.replace({
      name: 'channels.index',
      params: { businessId: switched.id },
      query: route.query,
    });
  } else {
    await loadChannels();
  }
}

function openGuideModal(channel) {
  activeGuideChannel.value = channel;
  showGuideModal.value = true;
}

async function handleWhatsAppConnected() {
  await Promise.all([authStore.fetchBootstrap(), loadChannels()]);
}

async function disconnectChannel({ channel, label }) {
  const confirmed = await showConfirm({
    header: 'فصل القناة',
    message: `هل أنت متأكد من رغبتك في فصل ${label}؟`,
    confirmText: 'فصل القناة',
    destructive: true,
  });
  if (!confirmed) {
    return;
  }

  try {
    const { data } = await api.delete(`/businesses/${businessId.value}/channels/${channel}`);
    showToast(data?.message || 'تم فصل القناة بنجاح.');
    await loadChannels();
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر فصل القناة.', 'error');
  }
}

function handleAiSettingsSaved(updatedSettings) {
  aiSetting.value = { ...aiSetting.value, ...updatedSettings };
}

onIonViewWillEnter(() => {
  document.title = business.value?.name
    ? `إعدادات القنوات - ${business.value.name}`
    : 'إعدادات القنوات والأتمتة - Vertex';
});

onMounted(() => {
  document.title = 'إعدادات القنوات والأتمتة - Vertex';
  loadChannels();
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="handleBusinessSwitch">
      <!-- Top Header & Navigation Tabs -->
      <div class="border-b border-[var(--border-subtle)] bg-[var(--bg-surface-glass)] backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
          <nav class="flex flex-wrap items-center gap-2 text-xs font-semibold text-[var(--text-secondary)] mb-3" aria-label="مسار التنقل">
            <router-link :to="{ name: 'businesses.index' }" class="hover:text-[var(--accent-primary)] transition">المتاجر</router-link>
            <span class="text-[var(--text-muted)]" aria-hidden="true">/</span>
            <span class="text-[var(--text-primary)]">{{ business.name }}</span>
            <span class="text-[var(--text-muted)]" aria-hidden="true">/</span>
            <span class="text-[var(--accent-primary)]">إعدادات القنوات</span>
          </nav>

          <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-1.5">
              <BaseBadge tone="primary">متجر: {{ business.name }}</BaseBadge>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">
                {{
                  activeTab === 'channels'
                    ? 'ربط القنوات والمنصات'
                    : activeTab === 'ai'
                      ? 'إعدادات المساعد الذكي والبرومبت'
                      : 'قواعد الرد الآلي المخصصة'
                }}
              </h1>
              <p class="text-sm text-[var(--text-secondary)] leading-relaxed max-w-2xl">
                {{
                  activeTab === 'channels'
                    ? `قم بربط وتفعيل حسابات واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك لمتجر ${business.name}.`
                    : activeTab === 'ai'
                      ? `تخصيص البرومبت، النبرة، وقواعد الرد الآلي بالذكاء الاصطناعي عبر Groq لمتجر ${business.name}.`
                      : `إدارة قواعد الرد بالكلمات الدلالية، الردود التلقائية، ورسائل التعليقات لمتجر ${business.name}.`
                }}
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
              <BaseButton size="md" @click="openGuideModal('facebook')">
                <HelpCircle class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>دليل وخطوات ربط القنوات</span>
              </BaseButton>

              <router-link
                v-if="authStore.isOwner"
                :to="{ name: 'businesses.index' }"
                class="min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition whitespace-nowrap"
              >
                <span>العودة للمتاجر</span>
                <ArrowRight class="w-4 h-4 shrink-0" aria-hidden="true" />
              </router-link>
            </div>
          </div>

          <!-- Section Tabs (Scrollable 44px+ strip on mobile) -->
          <div class="mt-6 flex items-center gap-2 sm:gap-3 pt-1 overflow-x-auto" role="tablist" aria-label="تبويبات إعدادات القنوات">
            <button
              type="button"
              @click="activeTab = 'channels'"
              :aria-pressed="activeTab === 'channels'"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 rounded-t-xl"
              :class="activeTab === 'channels'
                ? 'border-indigo-600 dark:border-indigo-400 text-indigo-700 dark:text-indigo-300 bg-indigo-50/90 dark:bg-indigo-500/15'
                : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <Layers class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>قنوات التواصل</span>
            </button>

            <button
              type="button"
              @click="activeTab = 'ai'"
              :aria-pressed="activeTab === 'ai'"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 rounded-t-xl"
              :class="activeTab === 'ai'
                ? 'border-violet-600 dark:border-violet-400 text-violet-700 dark:text-violet-300 bg-violet-50/90 dark:bg-violet-500/15'
                : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <Sparkles class="w-4 h-4 text-violet-600 dark:text-violet-300 shrink-0" aria-hidden="true" />
              <span>المساعد الذكي (Groq AI)</span>
              <span
                class="px-2 py-0.5 text-xs rounded-full font-semibold border"
                :class="isAiEnabled
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                  : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'"
              >
                {{ isAiEnabled ? 'مفعل' : 'معطل' }}
              </span>
            </button>

            <button
              type="button"
              @click="activeTab = 'auto_reply'"
              :aria-pressed="activeTab === 'auto_reply'"
              class="cursor-pointer min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 rounded-t-xl"
              :class="activeTab === 'auto_reply'
                ? 'border-emerald-600 dark:border-emerald-400 text-emerald-700 dark:text-emerald-300 bg-emerald-50/90 dark:bg-emerald-500/15'
                : 'border-transparent text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]'"
            >
              <Zap class="w-4 h-4 text-emerald-600 dark:text-emerald-300 shrink-0" aria-hidden="true" />
              <span>الردود الآلية (Auto-Reply)</span>
              <span class="px-2 py-0.5 text-xs rounded-full font-semibold bg-[var(--bg-elevated)] text-[var(--text-secondary)] border border-[var(--border-subtle)]" dir="ltr">
                {{ autoReplyRules.length }}
              </span>
            </button>
          </div>
        </div>
      </div>

      <div v-if="loading" class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <SkeletonLoader :rows="4" />
      </div>

      <div v-else class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <template v-if="activeTab === 'channels'">
          <BaseCard class="mb-6 bg-gradient-to-br from-indigo-50/90 via-[var(--bg-surface)] to-sky-50/70 dark:from-indigo-950/45 dark:via-[var(--bg-surface)] dark:to-sky-950/35 border-indigo-200 dark:border-indigo-500/30 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5">
              <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
                <HelpCircle class="w-6 h-6" aria-hidden="true" />
              </div>
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">دليل وخطوات ربط القنوات والمنصات</h2>
                  <BaseBadge tone="primary">دليل تفصيلي</BaseBadge>
                </div>
                <p class="text-sm text-[var(--text-secondary)] mt-1 leading-relaxed">
                  تعرف على خطوات ربط واتساب، تيليجرام، فيسبوك، إنستجرام، وتيك توك عبر OAuth 2.0 وتفعيل الرد التلقائي.
                </p>
              </div>
            </div>
            <BaseButton class="w-full sm:w-auto shrink-0" @click="openGuideModal('facebook')">
              <HelpCircle class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>فتح دليل الربط</span>
            </BaseButton>
          </BaseCard>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <WhatsAppChannelCard
              :business-id="businessId"
              :whatsapp="whatsapp"
              @open-guide="openGuideModal"
              @connected="handleWhatsAppConnected"
              @disconnect="disconnectChannel"
            />

            <TelegramChannelCard
              :business-id="businessId"
              :telegram="telegram"
              @open-guide="openGuideModal"
              @connected="loadChannels"
              @disconnect="disconnectChannel"
            />

            <MetaChannelCard
              :business-id="businessId"
              :facebook="facebook"
              :instagram="instagram"
              @open-guide="openGuideModal"
              @disconnect="disconnectChannel"
            />

            <TikTokChannelCard
              :business-id="businessId"
              :tiktok="tiktok"
              @open-guide="openGuideModal"
              @disconnect="disconnectChannel"
            />
          </div>
        </template>

        <AiSettingsTab
          v-else-if="activeTab === 'ai'"
          :business="business"
          :ai-setting="aiSetting"
          @saved="handleAiSettingsSaved"
        />

        <AutoReplyRulesTab
          v-else-if="activeTab === 'auto_reply'"
          :business="business"
          :rules="autoReplyRules"
          @refresh="loadChannels"
        />
      </div>

      <ChannelGuideModal
        :show="showGuideModal"
        :initial-channel="activeGuideChannel"
        :business="business"
        @close="showGuideModal = false"
      />

      <MetaAssetSelectorModal
        :show="showMetaAssetModal"
        :accounts="metaAccounts"
        :business-id="business.id"
        @saved="loadChannels"
        @close="showMetaAssetModal = false"
      />
    </AppShellLayout>
  </ion-page>
</template>
