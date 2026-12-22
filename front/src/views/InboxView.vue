<script setup>
import { computed, ref } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import ChatHeader from '@/components/inbox/ChatHeader.vue';
import ConversationList from '@/components/inbox/ConversationList.vue';
import MessageBubble from '@/components/inbox/MessageBubble.vue';
import MessageComposer from '@/components/inbox/MessageComposer.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import { useAudioPlayer } from '@/composables/useAudioPlayer';
import { getEscalationReasonLabel, useInbox } from '@/composables/useInbox';
import { useMediaUpload } from '@/composables/useMediaUpload';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import { openExternalUrl } from '@/services/platform';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import { AlertTriangle, CheckCircle2, Loader2, MessageSquare, ShoppingBag, X, XCircle } from 'lucide-vue-next';

const authStore = useAuthStore();
const isReadOnly = computed(() => authStore.isReadOnly);

const {
  currentPlayingAudioId,
  audioProgress,
  currentAudioTime,
  togglePlayAudio,
  stopAudio,
} = useAudioPlayer();

const {
  selectedFile,
  selectedFilePreviewUrl,
  setAttachmentInput,
  setCameraFallbackInput,
  handleFileSelect,
  triggerFilePicker,
  triggerCameraCapture,
  clearSelectedFile,
} = useMediaUpload({ isReadOnly });

const {
  business,
  hasAiAddon,
  loadingInbox,
  otherBusinesses,
  teamMembers,
  quickReplies,
  conversationsList,
  convPagination,
  isLoadingMoreConvs,
  activeConv,
  isTransferModalOpen,
  selectedTargetBusinessId,
  isTransferring,
  isTogglingAi,
  isResolvingEscalation,
  messages,
  hasOlderMessages,
  isLoadingOlderMessages,
  messageText,
  searchQuery,
  selectedPlatform,
  selectedStatus,
  isLoadingMessages,
  isSending,
  messagesContainer,
  isConvListHidden,
  nowTimestamp,
  isSuggestingAi,
  isSummarizingAi,
  isSummaryModalOpen,
  summaryText,
  isAssigning,
  typingActorName,
  getPlatformCount,
  refreshConversations,
  clearSearch,
  loadMoreConversations,
  selectConversation,
  loadOlderMessages,
  backToList,
  sendMessage,
  retryMessage,
  notifyTyping,
  toggleConversationAi,
  resolveEscalation,
  insertQuickReply,
  suggestAiReply,
  summarizeConversation,
  updateStatus,
  assignAgent,
  openTransferModal,
  submitTransfer,
  handleBusinessSwitched,
} = useInbox({
  stopAudio,
  clearSelectedFile,
  selectedFile,
});

const activeImageModalUrl = ref(null);
const busyPendingOrder = ref(false);

const pendingOrder = computed(() => activeConv.value?.latest_pending_order || null);

function summarizeOrderItems(items) {
  if (!Array.isArray(items) || items.length === 0) return '—';
  return items.map((item) => `${item?.name || 'منتج'} × ${item?.quantity || 1}`).join('، ');
}

async function handlePendingOrderStatus(status) {
  if (!pendingOrder.value || busyPendingOrder.value || isReadOnly.value) return;
  busyPendingOrder.value = true;
  try {
    await api.patch(`/orders/${pendingOrder.value.id}/status`, { status });
    if (activeConv.value) {
      activeConv.value = { ...activeConv.value, latest_pending_order: null };
    }
    showToast(status === 'confirmed' ? 'تم تأكيد الطلب بنجاح.' : 'تم إلغاء الطلب.', 'success');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحديث حالة الطلب.', 'error');
  } finally {
    busyPendingOrder.value = false;
  }
}

function openImageModal(url) {
  activeImageModalUrl.value = url;
}

function closeImageModal() {
  activeImageModalUrl.value = null;
}

async function handleRefresh(event) {
  try {
    await refreshConversations();
  } finally {
    event?.target?.complete?.();
  }
}

onIonViewWillEnter(() => {
  document.title = 'صندوق الوارد الموحد - Vertex';
});
</script>

<template>
  <ion-page>
    <AppShellLayout :full-height="true" @business-switched="handleBusinessSwitched">
      <div class="flex-1 min-h-0 h-full flex overflow-hidden bg-[var(--bg-canvas)] text-[var(--text-primary)] relative">
        <ConversationList
          v-model:search-query="searchQuery"
          v-model:selected-platform="selectedPlatform"
          v-model:selected-status="selectedStatus"
          :conversations="conversationsList"
          :conv-pagination="convPagination"
          :active-conv="activeConv"
          :loading-inbox="loadingInbox"
          :is-loading-more-convs="isLoadingMoreConvs"
          :is-conv-list-hidden="isConvListHidden"
          :business-id="business.id"
          :can-manage-channels="authStore.canManageChannels"
          :has-ai-addon="hasAiAddon"
          :now-timestamp="nowTimestamp"
          :get-platform-count="getPlatformCount"
          @clear-search="clearSearch"
          @select-conversation="selectConversation"
          @load-more="loadMoreConversations"
          @refresh="handleRefresh"
        />

        <!-- ACTIVE CHAT COLUMN -->
        <section
          class="flex-col min-w-0 min-h-0 bg-[var(--bg-canvas)]"
          :class="activeConv ? 'flex flex-1 w-full' : 'hidden md:flex md:flex-1 md:items-center md:justify-center'"
          aria-label="نافذة المحادثة النشطة"
        >
          <div v-if="!activeConv" class="text-center p-8 max-w-sm space-y-3">
            <div class="w-16 h-16 mx-auto rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] shadow-[var(--shadow-card)] flex items-center justify-center text-[var(--text-muted)]">
              <MessageSquare class="w-8 h-8" aria-hidden="true" />
            </div>
            <p class="text-base font-semibold text-[var(--text-primary)]">لم يتم اختيار محادثة</p>
            <p class="text-sm text-[var(--text-secondary)] leading-relaxed">اختر محادثة من القائمة الجانبية لعرض سجل الرسائل والرد على العميل.</p>
          </div>

          <template v-else>
            <ChatHeader
              :active-conv="activeConv"
              :is-conv-list-hidden="isConvListHidden"
              :is-toggling-ai="isTogglingAi"
              :is-read-only="isReadOnly"
              :is-assigning="isAssigning"
              :is-summarizing-ai="isSummarizingAi"
              :can-view-all-conversations="authStore.canViewAllConversations"
              :team-members="teamMembers"
              :other-businesses="otherBusinesses"
              :now-timestamp="nowTimestamp"
              :typing-actor-name="typingActorName"
              @back-to-list="backToList"
              @show-conv-list="isConvListHidden = false"
              @toggle-conv-list="isConvListHidden = !isConvListHidden"
              @toggle-ai="toggleConversationAi"
              @assign-agent="assignAgent"
              @summarize="summarizeConversation"
              @open-transfer="openTransferModal"
              @update-status="updateStatus"
            />

            <!-- Human Escalation Alert Banner -->
            <div
              v-if="activeConv.needs_human_attention"
              class="shrink-0 mx-3 sm:mx-4 mt-2.5 p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-500/40 flex flex-wrap items-center justify-between gap-2.5"
              role="alert"
            >
              <div class="min-w-0 flex items-start gap-2.5">
                <AlertTriangle class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" aria-hidden="true" />
                <div class="min-w-0 text-xs">
                  <p class="font-bold text-rose-900 dark:text-rose-100">
                    هذه المحادثة تحتاج تدخل بشري — {{ getEscalationReasonLabel(activeConv.escalation_reason) }}
                  </p>
                  <p class="text-rose-800/80 dark:text-rose-200/80">
                    تم إيقاف الرد التلقائي للذكاء الاصطناعي مؤقتاً حتى يتدخل أحد أعضاء الفريق.
                  </p>
                </div>
              </div>

              <button
                v-if="!isReadOnly"
                type="button"
                :disabled="isResolvingEscalation"
                @click="resolveEscalation"
                class="min-h-[34px] px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-600 hover:bg-rose-700 text-white inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50 shrink-0"
              >
                <Loader2 v-if="isResolvingEscalation" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                <CheckCircle2 v-else class="w-3.5 h-3.5" aria-hidden="true" />
                <span>تم التعامل / استئناف الـ AI</span>
              </button>
            </div>

            <!-- Captured Pending Order Card -->
            <div
              v-if="pendingOrder"
              class="shrink-0 mx-3 sm:mx-4 mt-2.5 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-500/30 flex flex-wrap items-center justify-between gap-2.5"
            >
              <div class="min-w-0 flex items-start gap-2.5">
                <ShoppingBag class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" aria-hidden="true" />
                <div class="min-w-0 text-xs">
                  <p class="font-bold text-amber-900 dark:text-amber-100">
                    طلب معلق #{{ pendingOrder.id }} — {{ pendingOrder.customer_name }}
                    <span class="font-mono ms-1" dir="ltr">({{ Number(pendingOrder.total_amount || 0).toFixed(2) }} {{ pendingOrder.currency || 'EGP' }})</span>
                  </p>
                  <p class="text-amber-800/80 dark:text-amber-200/80 truncate">
                    {{ summarizeOrderItems(pendingOrder.items) }}
                    <span v-if="pendingOrder.customer_phone"> · {{ pendingOrder.customer_phone }}</span>
                  </p>
                </div>
              </div>

              <div class="flex items-center gap-1.5 shrink-0">
                <button
                  v-if="!isReadOnly"
                  type="button"
                  :disabled="busyPendingOrder"
                  @click="handlePendingOrderStatus('confirmed')"
                  class="min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                >
                  <CheckCircle2 class="w-3.5 h-3.5" aria-hidden="true" />
                  <span>تأكيد الطلب</span>
                </button>
                <button
                  v-if="!isReadOnly"
                  type="button"
                  :disabled="busyPendingOrder"
                  @click="handlePendingOrderStatus('cancelled')"
                  class="min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold bg-rose-600 hover:bg-rose-700 text-white inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                >
                  <XCircle class="w-3.5 h-3.5" aria-hidden="true" />
                  <span>إلغاء</span>
                </button>
                <router-link
                  :to="{ name: 'orders.index' }"
                  class="min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-[var(--text-primary)] inline-flex items-center"
                >
                  عرض
                </router-link>
              </div>
            </div>

            <!-- Messages List -->
            <div ref="messagesContainer" class="flex-1 min-h-0 overflow-y-auto p-4 sm:p-6 space-y-4">
              <div v-if="isLoadingMessages" class="h-full flex flex-col items-center justify-center text-[var(--text-secondary)] text-sm gap-2.5">
                <Loader2 class="w-6 h-6 animate-spin text-[var(--accent-primary)]" aria-hidden="true" />
                <span>جاري تحميل الرسائل...</span>
              </div>

              <div v-else-if="messages.length === 0" class="h-full flex items-center justify-center text-[var(--text-secondary)] text-sm text-center px-4">
                لا توجد رسائل سابقة. اكتب رسالتك للعميل بالأسفل لبدء التواصل.
              </div>

              <div v-if="hasOlderMessages && !isLoadingMessages" class="text-center pb-2">
                <button
                  type="button"
                  :disabled="isLoadingOlderMessages"
                  @click="loadOlderMessages"
                  class="cursor-pointer inline-flex items-center gap-2 min-h-[44px] px-4 py-2 rounded-full text-xs font-semibold bg-[var(--bg-surface)] hover:bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-strong)] shadow-xs transition disabled:opacity-50"
                >
                  <Loader2 v-if="isLoadingOlderMessages" class="w-3.5 h-3.5 animate-spin text-[var(--accent-primary)]" aria-hidden="true" />
                  <span>{{ isLoadingOlderMessages ? 'جاري التحميل...' : 'تحميل رسائل أقدم' }}</span>
                </button>
              </div>

              <MessageBubble
                v-for="msg in messages"
                :key="msg.id"
                :msg="msg"
                :contact-name="activeConv.contact?.name || 'العميل'"
                :current-playing-audio-id="currentPlayingAudioId"
                :audio-progress="audioProgress"
                :current-audio-time="currentAudioTime"
                :is-read-only="isReadOnly"
                @open-image="openImageModal"
                @toggle-audio="({ id, url }) => togglePlayAudio(id, url)"
                @open-document="openExternalUrl"
                @retry-message="retryMessage"
              />
            </div>

            <div
              v-if="typingActorName"
              class="shrink-0 px-4 py-1.5 bg-[var(--bg-surface)] border-t border-[var(--border-subtle)] flex items-center gap-2 text-xs font-semibold text-[var(--accent-primary)]"
              aria-live="polite"
            >
              <span class="inline-flex items-center gap-1" aria-hidden="true">
                <span class="w-1.5 h-1.5 rounded-full bg-[var(--accent-primary)] animate-bounce [animation-delay:0ms]"></span>
                <span class="w-1.5 h-1.5 rounded-full bg-[var(--accent-primary)] animate-bounce [animation-delay:150ms]"></span>
                <span class="w-1.5 h-1.5 rounded-full bg-[var(--accent-primary)] animate-bounce [animation-delay:300ms]"></span>
              </span>
              <span>{{ typingActorName }} يكتب الآن...</span>
            </div>

            <MessageComposer
              v-model="messageText"
              :is-read-only="isReadOnly"
              :is-owner="authStore.isOwner"
              :selected-file="selectedFile"
              :selected-file-preview-url="selectedFilePreviewUrl"
              :quick-replies="quickReplies"
              :is-suggesting-ai="isSuggestingAi"
              :is-sending="isSending"
              :set-attachment-input="setAttachmentInput"
              :set-camera-fallback-input="setCameraFallbackInput"
              @send="sendMessage"
              @typing="notifyTyping"
              @clear-file="clearSelectedFile"
              @insert-quick-reply="insertQuickReply"
              @suggest-ai="suggestAiReply"
              @trigger-file-picker="triggerFilePicker"
              @trigger-camera-capture="triggerCameraCapture"
              @file-select="handleFileSelect"
            />
          </template>
        </section>
      </div>

      <!-- Transfer Conversation Modal -->
      <BaseModal
        :show="isTransferModalOpen"
        title="تحويل المحادثة إلى متجر آخر"
        max-width="md"
        @close="isTransferModalOpen = false"
      >
        <div class="space-y-4">
          <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
            اختر المتجر الذي ترغب في تحويل هذه المحادثة إليه. ستنتقل المحادثة بجميع رسائلها فوراً:
          </p>
          <BaseSelect v-model="selectedTargetBusinessId" aria-label="اختر المتجر المستهدف">
            <option v-for="ob in otherBusinesses" :key="ob.id" :value="ob.id">{{ ob.name }}</option>
          </BaseSelect>
        </div>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="ghost" @click="isTransferModalOpen = false">إلغاء</BaseButton>
            <BaseButton :loading="isTransferring" @click="submitTransfer">
              {{ isTransferring ? 'جاري التحويل...' : 'تأكيد التحويل' }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- AI Summary Modal -->
      <BaseModal
        :show="isSummaryModalOpen"
        title="ملخص المحادثة بالذكاء الاصطناعي"
        max-width="lg"
        @close="isSummaryModalOpen = false"
      >
        <div class="bg-[var(--bg-elevated)] border border-[var(--border-subtle)] rounded-xl p-4 text-sm text-[var(--text-primary)] leading-relaxed whitespace-pre-wrap">
          {{ summaryText || 'لا يوجد ملخص متاح.' }}
        </div>

        <template #footer>
          <div class="flex items-center justify-end">
            <BaseButton @click="isSummaryModalOpen = false">إغلاق</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Image Lightbox Modal -->
      <div
        v-if="activeImageModalUrl"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 pt-safe pb-safe bg-[var(--scrim-overlay)] backdrop-blur-md"
        @click.self="closeImageModal"
      >
        <div class="relative max-w-4xl w-full max-h-[90dvh] overflow-hidden rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-strong)] shadow-[var(--shadow-modal)] p-3 flex flex-col gap-3">
          <button
            type="button"
            @click="closeImageModal"
            aria-label="إغلاق عرض الصورة"
            class="absolute top-4 end-4 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full bg-black/75 hover:bg-black text-white border border-white/15 transition z-10 cursor-pointer"
          >
            <X class="w-5 h-5" aria-hidden="true" />
          </button>
          <div class="flex-1 min-h-0 overflow-auto flex items-center justify-center">
            <img :src="activeImageModalUrl" alt="عرض الصورة بالحجم الكامل" class="max-w-full max-h-[75dvh] object-contain rounded-xl select-none" />
          </div>
          <div class="flex justify-center">
            <BaseButton variant="secondary" size="sm" @click="openExternalUrl(activeImageModalUrl)">
              فتح الصورة الأصلية
            </BaseButton>
          </div>
        </div>
      </div>
    </AppShellLayout>
  </ion-page>
</template>
