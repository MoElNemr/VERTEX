import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';
import api from '@/services/api';
import { connectEcho, getEcho } from '@/services/echo';
import { showToast } from '@/services/notifications';
import { isNativePlatform } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import {
  Camera as CameraIcon,
  Layers,
  MessageCircle,
  MessageSquare,
  Send,
  Video,
} from 'lucide-vue-next';

export const platformList = [
  { id: 'all', name: 'جميع المنصات', icon: Layers, color: 'text-indigo-600 dark:text-indigo-400' },
  { id: 'whatsapp', name: 'واتساب', icon: MessageSquare, color: 'text-emerald-600 dark:text-emerald-400' },
  { id: 'facebook', name: 'فيسبوك', icon: MessageCircle, color: 'text-blue-600 dark:text-blue-400' },
  { id: 'instagram', name: 'إنستجرام', icon: CameraIcon, color: 'text-pink-600 dark:text-pink-400' },
  { id: 'telegram', name: 'تيليجرام', icon: Send, color: 'text-sky-600 dark:text-sky-400' },
  { id: 'tiktok', name: 'تيك توك', icon: Video, color: 'text-cyan-600 dark:text-cyan-400' },
];

export const statusOptions = [
  { id: 'all', label: 'الكل' },
  { id: 'open', label: 'مفتوحة' },
  { id: 'closed', label: 'مغلقة' },
];

export function getPlatformName(platform) {
  switch (platform) {
    case 'whatsapp':
      return 'واتساب';
    case 'facebook':
      return 'فيسبوك';
    case 'instagram':
      return 'إنستجرام';
    case 'telegram':
      return 'تيليجرام';
    case 'tiktok':
      return 'تيك توك';
    default:
      return platform;
  }
}

export function getPlatformBadgeColor(platform) {
  switch (platform) {
    case 'whatsapp':
      return 'bg-emerald-600 text-white';
    case 'facebook':
      return 'bg-blue-600 text-white';
    case 'instagram':
      return 'bg-pink-600 text-white';
    case 'telegram':
      return 'bg-sky-500 text-white';
    case 'tiktok':
      return 'bg-cyan-500 text-slate-950 font-bold';
    default:
      return 'bg-slate-700 text-white';
  }
}

export function formatTime(dateStr) {
  if (!dateStr) {
    return '';
  }
  try {
    return new Date(dateStr).toLocaleTimeString('ar-EG', {
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return '';
  }
}

export function isConvAiPaused(conv, nowTs = Date.now()) {
  if (!conv?.ai_paused_until) {
    return false;
  }
  return new Date(conv.ai_paused_until).getTime() > nowTs;
}

export function isConvAiEnabled(conv) {
  return conv?.ai_enabled !== false;
}

export function getEscalationReasonLabel(reason) {
  switch (reason) {
    case 'angry':
      return 'عميل غاضب';
    case 'complaint':
      return 'شكوى عميل';
    case 'payment_receipt':
      return 'إيصال دفع';
    default:
      return 'يحتاج تدخل بشري';
  }
}

function playEscalationSound() {
  try {
    const AudioCtx = typeof window !== 'undefined' && (window.AudioContext || window.webkitAudioContext);
    if (!AudioCtx) {
      return;
    }
    const ctx = new AudioCtx();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.setValueAtTime(660, ctx.currentTime);
    gain.gain.setValueAtTime(0.08, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.25);
  } catch {
    // ignore audio autoplay restrictions
  }
}

function sortConversationsByUrgencyAndRecency(list) {
  return list.sort((a, b) => {
    const escDiff = Number(Boolean(b?.needs_human_attention)) - Number(Boolean(a?.needs_human_attention));
    if (escDiff !== 0) {
      return escDiff;
    }
    return new Date(b?.last_message_at || 0) - new Date(a?.last_message_at || 0);
  });
}

function isCanceledError(err) {
  return axios.isCancel(err) || err?.name === 'CanceledError' || err?.code === 'ERR_CANCELED';
}

function parsePagination(resData) {
  const meta = resData?.meta || {};
  const currentPage = Number(meta.current_page || resData?.current_page || 1);
  const lastPage = Number(meta.last_page || resData?.last_page || 1);
  return {
    current_page: currentPage,
    last_page: lastPage,
    has_more: currentPage < lastPage,
    total: Number(meta.total || resData?.total || (resData?.data || []).length),
  };
}

export function useInbox({
  stopAudio = () => {},
  clearSelectedFile = () => {},
  selectedFile = ref(null),
} = {}) {
  const route = useRoute();
  const authStore = useAuthStore();

  const businessData = ref(null);
  const business = computed(() => businessData.value || authStore.currentBusiness || { id: null, name: 'المتجر' });
  const isReadOnly = computed(() => authStore.isReadOnly);
  const hasAiAddon = computed(() => authStore.hasAi);

  const loadingInbox = ref(true);
  const otherBusinesses = ref([]);
  const teamMembers = ref([]);
  const quickReplies = ref([]);
  const platformCounts = ref({});
  const conversationsList = ref([]);
  const convPagination = ref({ current_page: 1, last_page: 1, has_more: false, total: 0 });
  const isLoadingMoreConvs = ref(false);

  const activeConv = ref(null);
  const isTransferModalOpen = ref(false);
  const selectedTargetBusinessId = ref('');
  const isTransferring = ref(false);
  const isTogglingAi = ref(false);
  const isResolvingEscalation = ref(false);

  const messages = ref([]);
  const hasOlderMessages = ref(false);
  const oldestMessageId = ref(null);
  const isLoadingOlderMessages = ref(false);
  const messageText = ref('');
  const searchQuery = ref('');
  const selectedPlatform = ref('all');
  const selectedStatus = ref('all');
  const isLoadingMessages = ref(false);
  const isSending = ref(false);
  const messagesContainer = ref(null);
  const isConvListHidden = ref(false);
  const nowTimestamp = ref(Date.now());

  const isSuggestingAi = ref(false);
  const isSummarizingAi = ref(false);
  const isSummaryModalOpen = ref(false);
  const summaryText = ref('');
  const isAssigning = ref(false);
  const typingActorName = ref(null);

  let loadInboxRequestId = 0;
  let inboxAbortController = null;
  let loadMessagesRequestId = 0;
  let messagesAbortController = null;
  let pollingInterval = null;
  let nowClockInterval = null;
  let activeEchoChannel = null;
  let searchTimer = null;
  let suppressFilterWatch = false;
  let typingTimeout = null;
  let lastTypingSentAt = 0;

  function getPlatformCount(platformId) {
    const counts = platformCounts.value;
    if (counts && Object.keys(counts).length > 0) {
      if (platformId === 'all') {
        return Object.values(counts).reduce((sum, n) => sum + Number(n || 0), 0);
      }
      return Number(counts[platformId] || 0);
    }
    if (platformId === 'all') {
      return conversationsList.value.length;
    }
    return conversationsList.value.filter((c) => c.platform === platformId).length;
  }

  function buildInboxFilterParams(extra = {}) {
    const params = { ...extra };
    if (selectedPlatform.value && selectedPlatform.value !== 'all') {
      params.platform = selectedPlatform.value;
    }
    if (selectedStatus.value && selectedStatus.value !== 'all') {
      params.status = selectedStatus.value;
    }
    const trimmedSearch = searchQuery.value.trim();
    if (trimmedSearch !== '') {
      params.search = trimmedSearch;
    }
    return params;
  }

  async function scrollToBottom() {
    await nextTick();
    if (messagesContainer.value) {
      messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
    }
  }

  async function loadInbox(resetSelection = false) {
    if (inboxAbortController) {
      inboxAbortController.abort();
    }
    inboxAbortController = new AbortController();
    const requestId = ++loadInboxRequestId;
    convPagination.value.current_page = 1;
    loadingInbox.value = true;

    try {
      const { data } = await api.get('/inbox', {
        params: buildInboxFilterParams({ page: 1 }),
        signal: inboxAbortController.signal,
      });
      if (requestId !== loadInboxRequestId) {
        return;
      }

      businessData.value = data.business || authStore.currentBusiness;
      otherBusinesses.value = data.otherBusinesses || [];
      teamMembers.value = data.teamMembers || [];
      quickReplies.value = data.quickReplies || [];
      platformCounts.value = data.platformCounts || {};
      conversationsList.value = data.data || [];
      convPagination.value = parsePagination(data);

      if (businessData.value?.name) {
        document.title = `صندوق الوارد الموحد - ${businessData.value.name}`;
      }

      if (resetSelection) {
        activeConv.value = null;
        messages.value = [];
        hasOlderMessages.value = false;
        oldestMessageId.value = null;
      }

      const targetConvId = route.query.conversation_id;
      if (targetConvId) {
        const targetConv = conversationsList.value.find((c) => String(c.id) === String(targetConvId));
        if (targetConv) {
          await selectConversation(targetConv);
        } else {
          await selectConversation({ id: Number(targetConvId), contact: {}, platform: 'whatsapp' });
        }
      } else if (activeConv.value) {
        const match = conversationsList.value.find((c) => c.id === activeConv.value.id);
        if (match) {
          activeConv.value = { ...activeConv.value, ...match };
        } else if (window.innerWidth >= 768 && conversationsList.value.length > 0) {
          await selectConversation(conversationsList.value[0]);
        } else {
          activeConv.value = null;
          messages.value = [];
        }
      } else if (window.innerWidth >= 768 && conversationsList.value.length > 0) {
        await selectConversation(conversationsList.value[0]);
      }
    } catch (err) {
      if (isCanceledError(err)) {
        return;
      }
      if (requestId === loadInboxRequestId) {
        showToast(err?.response?.data?.message || 'تعذر تحميل صندوق الوارد.', 'error');
      }
    } finally {
      if (requestId === loadInboxRequestId) {
        loadingInbox.value = false;
      }
    }
  }

  async function refreshConversationsSilently({ showLoader = false } = {}) {
    convPagination.value.current_page = 1;
    if (inboxAbortController) {
      inboxAbortController.abort();
    }
    inboxAbortController = new AbortController();
    const requestId = ++loadInboxRequestId;
    if (showLoader) {
      loadingInbox.value = true;
    }

    try {
      const { data } = await api.get('/inbox', {
        params: buildInboxFilterParams({ page: 1 }),
        signal: inboxAbortController.signal,
      });
      if (requestId !== loadInboxRequestId) {
        return;
      }
      platformCounts.value = data.platformCounts || {};
      conversationsList.value = data.data || [];
      convPagination.value = parsePagination(data);
    } catch (err) {
      if (isCanceledError(err)) {
        return;
      }
      if (showLoader && requestId === loadInboxRequestId) {
        showToast(err?.response?.data?.message || 'تعذر تحميل المحادثات.', 'error');
      }
    } finally {
      if (showLoader && requestId === loadInboxRequestId) {
        loadingInbox.value = false;
      }
    }
  }

  async function clearSearch() {
    if (searchTimer) {
      clearTimeout(searchTimer);
      searchTimer = null;
    }
    suppressFilterWatch = true;
    searchQuery.value = '';
    await nextTick();
    suppressFilterWatch = false;
    await refreshConversationsSilently({ showLoader: true });
  }

  watch([selectedPlatform, selectedStatus], () => {
    if (suppressFilterWatch) {
      return;
    }
    if (searchTimer) {
      clearTimeout(searchTimer);
      searchTimer = null;
    }
    refreshConversationsSilently({ showLoader: true });
  });

  watch(searchQuery, () => {
    if (suppressFilterWatch) {
      return;
    }
    if (searchTimer) {
      clearTimeout(searchTimer);
    }
    loadingInbox.value = true;
    searchTimer = setTimeout(() => {
      searchTimer = null;
      refreshConversationsSilently({ showLoader: true });
    }, 350);
  });

  async function loadMoreConversations() {
    if (isLoadingMoreConvs.value || !convPagination.value?.has_more) {
      return;
    }
    isLoadingMoreConvs.value = true;
    try {
      const nextPage = (convPagination.value.current_page || 1) + 1;
      const { data } = await api.get('/inbox', {
        params: buildInboxFilterParams({ page: nextPage }),
      });
      const existingIds = new Set(conversationsList.value.map((c) => c.id));
      const incoming = (data.data || []).filter((c) => !existingIds.has(c.id));
      conversationsList.value.push(...incoming);
      convPagination.value = parsePagination(data);
    } catch (err) {
      if (!isCanceledError(err)) {
        showToast('تعذر تحميل المزيد من المحادثات.', 'error');
      }
    } finally {
      isLoadingMoreConvs.value = false;
    }
  }

  function clearTypingIndicator() {
    typingActorName.value = null;
    if (typingTimeout) {
      clearTimeout(typingTimeout);
      typingTimeout = null;
    }
  }

  function updateConversationState(convId, updatedConv, sentMsg, fallbackBody = null) {
    const timestamp = updatedConv?.last_message_at || new Date().toISOString();
    if (activeConv.value?.id === convId) {
      if (updatedConv) {
        activeConv.value = { ...activeConv.value, ...updatedConv };
      } else {
        activeConv.value.last_message_at = timestamp;
      }
    }

    const listIdx = conversationsList.value.findIndex((c) => c.id === convId);
    if (listIdx !== -1) {
      const previewBody = sentMsg?.body ?? fallbackBody ?? conversationsList.value[listIdx]?.latest_message?.body;
      conversationsList.value.splice(listIdx, 1, {
        ...conversationsList.value[listIdx],
        ...(updatedConv || {}),
        last_message_at: timestamp,
        latest_message: previewBody !== undefined ? { body: previewBody } : conversationsList.value[listIdx].latest_message,
      });
    }
  }

  function reconcileOptimisticMessage(tempId, sentMsg, convId) {
    if (!sentMsg || activeConv.value?.id !== convId) {
      return;
    }

    const tempIdx = messages.value.findIndex((m) => m._temp_id === tempId);
    const existingByIdIdx = messages.value.findIndex((m) => m.id === sentMsg.id);

    if (tempIdx !== -1 && existingByIdIdx !== -1 && tempIdx !== existingByIdIdx) {
      messages.value.splice(existingByIdIdx, 1, {
        ...messages.value[existingByIdIdx],
        ...sentMsg,
      });
      const currentTempIdx = messages.value.findIndex((m) => m._temp_id === tempId);
      if (currentTempIdx !== -1) {
        messages.value.splice(currentTempIdx, 1);
      }
    } else if (tempIdx !== -1) {
      messages.value.splice(tempIdx, 1, sentMsg);
    } else if (existingByIdIdx !== -1) {
      messages.value.splice(existingByIdIdx, 1, {
        ...messages.value[existingByIdIdx],
        ...sentMsg,
      });
    } else {
      messages.value.push(sentMsg);
    }
  }

  function notifyTyping() {
    if (isReadOnly.value || !activeConv.value) {
      return;
    }

    const now = Date.now();
    if (now - lastTypingSentAt < 2500) {
      return;
    }
    lastTypingSentAt = now;

    const convId = activeConv.value.id;
    const bId = business.value?.id;
    const echo = getEcho();
    if (echo && (activeEchoChannel || bId)) {
      const channelName = activeEchoChannel || getEchoChannelName(bId);
      try {
        echo.private(channelName).whisper('typing', {
          conversation_id: convId,
          actor_id: authStore.user?.id,
          actor_name: authStore.user?.name,
        });
      } catch {
        // ignore whisper failures when socket is disconnected
      }
    }

    api.post(`/inbox/${convId}/typing`, { is_typing: true }).catch(() => {});
  }

  function handleIncomingTyping(data) {
    if (!data || data.is_typing === false) {
      if (
        data?.conversation_id &&
        String(data.conversation_id) === String(activeConv.value?.id) &&
        (!data.actor_name || data.actor_name === typingActorName.value)
      ) {
        clearTypingIndicator();
      }
      return;
    }

    if (data.actor_id === authStore.user?.id && data.actor_name === authStore.user?.name) {
      return;
    }

    if (!activeConv.value || String(data.conversation_id) !== String(activeConv.value.id)) {
      return;
    }

    typingActorName.value = data.actor_name || 'أحد أعضاء الفريق';
    if (typingTimeout) {
      clearTimeout(typingTimeout);
    }
    typingTimeout = setTimeout(() => {
      typingActorName.value = null;
      typingTimeout = null;
    }, 3500);
  }

  async function selectConversation(conv) {
    if (messagesAbortController) {
      messagesAbortController.abort();
    }
    messagesAbortController = new AbortController();
    const requestId = ++loadMessagesRequestId;

    clearTypingIndicator();
    lastTypingSentAt = 0;
    activeConv.value = conv;
    isLoadingMessages.value = true;
    messages.value = [];
    hasOlderMessages.value = false;
    oldestMessageId.value = null;
    stopAudio();

    try {
      const { data } = await api.get(`/inbox/${conv.id}/messages`, {
        signal: messagesAbortController.signal,
      });
      if (requestId !== loadMessagesRequestId) {
        return;
      }

      const payload = data?.data || {};
      messages.value = payload.messages || [];
      hasOlderMessages.value = Boolean(payload.has_more);
      oldestMessageId.value = payload.oldest_id || (messages.value[0]?.id ?? null);

      if (payload.conversation) {
        activeConv.value = payload.conversation;
        const idx = conversationsList.value.findIndex((c) => c.id === payload.conversation.id);
        if (idx !== -1) {
          conversationsList.value.splice(idx, 1, {
            ...conversationsList.value[idx],
            ...payload.conversation,
            unread_count: 0,
          });
        }
      } else {
        conv.unread_count = 0;
      }
      await scrollToBottom();
    } catch (err) {
      if (isCanceledError(err)) {
        return;
      }
      if (requestId === loadMessagesRequestId) {
        showToast(err?.response?.data?.message || 'تعذر تحميل رسائل المحادثة.', 'error');
      }
    } finally {
      if (requestId === loadMessagesRequestId) {
        isLoadingMessages.value = false;
      }
    }
  }

  async function loadOlderMessages() {
    if (!activeConv.value || !hasOlderMessages.value || !oldestMessageId.value || isLoadingOlderMessages.value) {
      return;
    }
    const targetConvId = activeConv.value.id;
    const container = messagesContainer.value;
    const prevScrollHeight = container ? container.scrollHeight : 0;
    isLoadingOlderMessages.value = true;

    try {
      const { data } = await api.get(`/inbox/${targetConvId}/messages`, {
        params: { before_id: oldestMessageId.value },
      });
      if (!activeConv.value || activeConv.value.id !== targetConvId) {
        return;
      }

      const payload = data?.data || {};
      const older = payload.messages || [];
      const existingIds = new Set(messages.value.map((m) => m.id));
      const uniqueOlder = older.filter((m) => !existingIds.has(m.id));
      messages.value = [...uniqueOlder, ...messages.value];
      hasOlderMessages.value = Boolean(payload.has_more);
      oldestMessageId.value = payload.oldest_id || (messages.value[0]?.id ?? oldestMessageId.value);
      await nextTick();
      if (container) {
        container.scrollTop = container.scrollHeight - prevScrollHeight;
      }
    } catch {
      showToast('تعذر تحميل الرسائل الأقدم.', 'error');
    } finally {
      isLoadingOlderMessages.value = false;
    }
  }

  function backToList() {
    if (messagesAbortController) {
      messagesAbortController.abort();
    }
    clearTypingIndicator();
    lastTypingSentAt = 0;
    stopAudio();
    activeConv.value = null;
  }

  async function sendMessage() {
    if (isReadOnly.value) {
      showToast('اشتراكك في وضع القراءة فقط. يرجى تجديد الباقة لإرسال الردود.', 'error');
      return;
    }

    const text = messageText.value.trim();
    const fileToUpload = selectedFile.value;

    if ((!text && !fileToUpload) || !activeConv.value) {
      return;
    }

    const convId = activeConv.value.id;

    // Optimistic text-only send without blocking further composition
    if (!fileToUpload && text) {
      const tempId = `temp_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
      const optimisticMsg = {
        id: tempId,
        _temp_id: tempId,
        _optimistic: true,
        conversation_id: convId,
        sender_type: 'agent',
        sender_agent: authStore.user ? { id: authStore.user.id, name: authStore.user.name } : null,
        body: text,
        type: 'text',
        status: 'pending',
        attachments: [],
        created_at: new Date().toISOString(),
      };

      messageText.value = '';
      messages.value.push(optimisticMsg);
      updateConversationState(convId, null, null, text);
      await scrollToBottom();

      try {
        const { data } = await api.post(`/inbox/${convId}/messages`, { body: text });
        const sentMsg = data?.data?.message;
        const updatedConv = data?.data?.conversation;

        if (sentMsg) {
          reconcileOptimisticMessage(tempId, sentMsg, convId);
        }
        updateConversationState(convId, updatedConv, sentMsg, text);

        if (activeConv.value?.id === convId) {
          await scrollToBottom();
        }
      } catch (err) {
        const errMsg = err?.response?.data?.message || err?.response?.data?.error || 'تعذر إرسال الرسالة.';
        const idx = messages.value.findIndex((m) => m._temp_id === tempId);
        if (idx !== -1) {
          messages.value.splice(idx, 1, {
            ...messages.value[idx],
            status: 'failed',
            _retryBody: text,
            metadata: {
              ...(messages.value[idx].metadata || {}),
              error: errMsg,
            },
          });
        }
        showToast(errMsg, 'error');
      }
      return;
    }

    if (isSending.value) {
      return;
    }

    messageText.value = '';
    isSending.value = true;

    try {
      const formData = new FormData();
      if (text) {
        formData.append('body', text);
      }
      if (fileToUpload) {
        formData.append('attachment', fileToUpload);
      }

      const { data } = await api.post(`/inbox/${convId}/messages`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      const sentMsg = data?.data?.message;
      const updatedConv = data?.data?.conversation;
      clearSelectedFile();

      if (sentMsg && activeConv.value?.id === convId) {
        const existingIdx = messages.value.findIndex((m) => m.id === sentMsg.id);
        if (existingIdx !== -1) {
          messages.value.splice(existingIdx, 1, sentMsg);
        } else {
          messages.value.push(sentMsg);
        }
      }

      updateConversationState(convId, updatedConv, sentMsg);

      if (activeConv.value?.id === convId) {
        await scrollToBottom();
      }
    } catch (err) {
      messageText.value = text;
      showToast(err?.response?.data?.message || err?.response?.data?.error || 'تعذر إرسال الرسالة.', 'error');
    } finally {
      isSending.value = false;
    }
  }

  async function retryMessage(msg) {
    if (isReadOnly.value || !msg || msg.status === 'pending' || msg._retrying) {
      return;
    }
    const convId = msg.conversation_id || activeConv.value?.id;
    if (!convId) {
      return;
    }

    const findMsgIdx = () =>
      msg._temp_id
        ? messages.value.findIndex((m) => m._temp_id === msg._temp_id)
        : messages.value.findIndex((m) => m.id === msg.id);

    const idx = findMsgIdx();
    if (idx === -1) {
      return;
    }

    messages.value.splice(idx, 1, {
      ...messages.value[idx],
      status: 'pending',
      _retrying: true,
    });

    try {
      if (msg._optimistic) {
        const retryBody = msg._retryBody || msg.body;
        const { data } = await api.post(`/inbox/${convId}/messages`, { body: retryBody });
        const sentMsg = data?.data?.message;
        const updatedConv = data?.data?.conversation;

        if (sentMsg) {
          reconcileOptimisticMessage(msg._temp_id, sentMsg, convId);
        }
        updateConversationState(convId, updatedConv, sentMsg, retryBody);

        if (activeConv.value?.id === convId) {
          await scrollToBottom();
        }
      } else {
        const { data } = await api.post(`/inbox/${convId}/messages/${msg.id}/retry`);
        const retriedMsg = data?.data?.message;
        const updatedConv = data?.data?.conversation;
        const currentIdx = findMsgIdx();
        if (currentIdx !== -1) {
          if (retriedMsg) {
            messages.value.splice(currentIdx, 1, retriedMsg);
          } else {
            messages.value.splice(currentIdx, 1, {
              ...messages.value[currentIdx],
              status: 'pending',
              _retrying: false,
            });
          }
        }
        updateConversationState(convId, updatedConv, retriedMsg);
      }
    } catch (err) {
      const errMsg = err?.response?.data?.message || err?.response?.data?.error || 'تعذر إعادة إرسال الرسالة.';
      const currentIdx = findMsgIdx();
      if (currentIdx !== -1) {
        messages.value.splice(currentIdx, 1, {
          ...messages.value[currentIdx],
          status: 'failed',
          _retrying: false,
          metadata: {
            ...(messages.value[currentIdx].metadata || {}),
            error: errMsg,
          },
        });
      }
      showToast(errMsg, 'error');
    }
  }

  async function toggleConversationAi() {
    if (!activeConv.value || isTogglingAi.value || isReadOnly.value) {
      return;
    }
    isTogglingAi.value = true;
    try {
      const paused = isConvAiPaused(activeConv.value, nowTimestamp.value);
      const currentlyEnabled = isConvAiEnabled(activeConv.value);
      const targetState = paused ? true : !currentlyEnabled;
      const { data } = await api.patch(`/inbox/${activeConv.value.id}/ai-toggle`, {
        ai_enabled: targetState,
      });
      const convPayload = data?.data?.conversation;
      if (convPayload) {
        activeConv.value = { ...activeConv.value, ...convPayload };
        const idx = conversationsList.value.findIndex((c) => c.id === activeConv.value.id);
        if (idx !== -1) {
          conversationsList.value.splice(idx, 1, {
            ...conversationsList.value[idx],
            ...convPayload,
          });
        }
      }
      showToast(targetState ? 'تم تفعيل الرد الآلي لهذه المحادثة.' : 'تم إيقاف الرد الآلي لهذه المحادثة.');
    } catch (err) {
      showToast(err?.response?.data?.message || 'تعذر تغيير حالة الذكاء الاصطناعي.', 'error');
    } finally {
      isTogglingAi.value = false;
    }
  }

  async function resolveEscalation() {
    if (!activeConv.value || isResolvingEscalation.value || isReadOnly.value) {
      return;
    }
    isResolvingEscalation.value = true;
    try {
      const { data } = await api.patch(`/inbox/${activeConv.value.id}/resolve-escalation`);
      const convPayload = data?.data?.conversation;
      if (convPayload) {
        activeConv.value = { ...activeConv.value, ...convPayload };
        const idx = conversationsList.value.findIndex((c) => c.id === activeConv.value.id);
        if (idx !== -1) {
          conversationsList.value.splice(idx, 1, {
            ...conversationsList.value[idx],
            ...convPayload,
          });
          sortConversationsByUrgencyAndRecency(conversationsList.value);
        }
      } else {
        activeConv.value = {
          ...activeConv.value,
          needs_human_attention: false,
          escalation_reason: null,
          ai_paused_until: null,
        };
      }
      showToast(data?.message || 'تم التعامل مع التصعيد واستئناف الذكاء الاصطناعي.', 'success');
    } catch (err) {
      showToast(err?.response?.data?.message || 'تعذر إنهاء حالة التصعيد.', 'error');
    } finally {
      isResolvingEscalation.value = false;
    }
  }

  function insertQuickReply(body) {
    messageText.value = body;
  }

  async function suggestAiReply() {
    if (!activeConv.value || isSuggestingAi.value || isReadOnly.value) {
      return;
    }
    isSuggestingAi.value = true;
    try {
      const { data } = await api.post(`/inbox/${activeConv.value.id}/ai-suggest`);
      if (data?.data?.suggestion) {
        messageText.value = data.data.suggestion;
      }
    } catch (err) {
      showToast(err?.response?.data?.message || 'تعذر الحصول على اقتراح ذكي.', 'error');
    } finally {
      isSuggestingAi.value = false;
    }
  }

  async function summarizeConversation() {
    if (!activeConv.value || isSummarizingAi.value) {
      return;
    }
    isSummarizingAi.value = true;
    try {
      const { data } = await api.post(`/inbox/${activeConv.value.id}/summarize`);
      if (data?.data?.summary) {
        summaryText.value = data.data.summary;
        isSummaryModalOpen.value = true;
      }
    } catch (err) {
      showToast(err?.response?.data?.message || 'تعذر تلخيص المحادثة.', 'error');
    } finally {
      isSummarizingAi.value = false;
    }
  }

  async function updateStatus(status) {
    if (!activeConv.value || isReadOnly.value) {
      return;
    }
    try {
      await api.patch(`/inbox/${activeConv.value.id}/status`, { status });
      activeConv.value.status = status;
      const idx = conversationsList.value.findIndex((c) => c.id === activeConv.value.id);
      if (idx !== -1) {
        conversationsList.value[idx].status = status;
      }
    } catch (err) {
      showToast(err?.response?.data?.message || 'تعذر تحديث حالة المحادثة.', 'error');
    }
  }

  async function assignAgent(agentId) {
    if (!activeConv.value || isReadOnly.value) {
      return;
    }
    isAssigning.value = true;
    try {
      const { data } = await api.patch(`/inbox/${activeConv.value.id}/assign`, {
        assigned_to: agentId ? parseInt(agentId, 10) : null,
      });
      const convPayload = data?.data?.conversation;
      if (convPayload) {
        activeConv.value.assigned_to = convPayload.assigned_to;
        activeConv.value.assigned_agent = convPayload.assigned_agent;
        const idx = conversationsList.value.findIndex((c) => c.id === activeConv.value.id);
        if (idx !== -1) {
          conversationsList.value[idx].assigned_to = convPayload.assigned_to;
          conversationsList.value[idx].assigned_agent = convPayload.assigned_agent;
        }
      }
    } catch (err) {
      showToast(err?.response?.data?.message || 'تعذر إسناد المحادثة.', 'error');
    } finally {
      isAssigning.value = false;
    }
  }

  function openTransferModal() {
    if (otherBusinesses.value.length > 0) {
      selectedTargetBusinessId.value = otherBusinesses.value[0].id;
      isTransferModalOpen.value = true;
    }
  }

  async function submitTransfer() {
    if (!activeConv.value || !selectedTargetBusinessId.value || isTransferring.value) {
      return;
    }
    isTransferring.value = true;
    try {
      const { data } = await api.post(`/inbox/${activeConv.value.id}/transfer`, {
        target_business_id: selectedTargetBusinessId.value,
      });
      const convId = activeConv.value.id;
      conversationsList.value = conversationsList.value.filter((c) => c.id !== convId);
      activeConv.value = null;
      messages.value = [];
      isTransferModalOpen.value = false;
      showToast(data?.message || 'تم تحويل المحادثة بنجاح.');
    } catch (err) {
      showToast(err?.response?.data?.message || 'حدث خطأ أثناء تحويل المحادثة.', 'error');
    } finally {
      isTransferring.value = false;
    }
  }

  function getEchoChannelName(bId) {
    const canViewAll = Boolean(authStore.canViewAllConversations);
    const userId = authStore.user?.id;
    if (canViewAll || !userId) {
      return `business.${bId}`;
    }
    return `business.${bId}.agent.${userId}`;
  }

  function subscribeEcho(bId) {
    if (!bId) {
      return;
    }
    let echo = getEcho();
    if (!echo && authStore.token) {
      echo = connectEcho(authStore.token);
    }
    if (!echo) {
      return;
    }

    const channelName = getEchoChannelName(bId);
    if (activeEchoChannel && activeEchoChannel !== channelName) {
      echo.leave(activeEchoChannel);
    }
    activeEchoChannel = channelName;

    echo
      .private(channelName)
      .listen('.message.sent', (data) => {
        if (activeConv.value && activeConv.value.id === data.conversation_id) {
          const existingIdx = messages.value.findIndex((m) => m.id === data.message.id);
          if (existingIdx !== -1) {
            messages.value.splice(existingIdx, 1, {
              ...messages.value[existingIdx],
              ...data.message,
            });
          } else {
            const optimisticIdx =
              data.message.sender_type === 'agent'
                ? messages.value.findIndex((m) => m._optimistic && m.body === data.message.body)
                : -1;
            if (optimisticIdx !== -1) {
              messages.value.splice(optimisticIdx, 1, data.message);
            } else {
              messages.value.push(data.message);
              scrollToBottom();
            }
          }

          const incomingSenderName =
            data.message.sender_type === 'agent'
              ? data.message.sender_agent?.name
              : activeConv.value.contact?.name;
          if (typingActorName.value && (!incomingSenderName || incomingSenderName === typingActorName.value)) {
            clearTypingIndicator();
          }

          if (data.conversation) {
            activeConv.value = { ...activeConv.value, ...data.conversation };
          }
        }

        const idx = conversationsList.value.findIndex((c) => c.id === data.conversation_id);
        if (idx !== -1) {
          const conv = { ...conversationsList.value[idx], ...(data.conversation || {}) };
          conv.last_message_at = data.conversation?.last_message_at || conv.last_message_at;
          conv.unread_count =
            activeConv.value?.id === data.conversation_id
              ? 0
              : (conv.unread_count || 0) + (data.message.sender_type === 'contact' ? 1 : 0);
          conv.latest_message = { body: data.message.body };
          conversationsList.value.splice(idx, 1, conv);
          sortConversationsByUrgencyAndRecency(conversationsList.value);
        } else if (data.message.sender_type === 'contact' || data.conversation) {
          conversationsList.value.unshift({
            ...(data.conversation || {}),
            id: data.conversation_id,
            latest_message: { body: data.message.body },
            unread_count: activeConv.value?.id === data.conversation_id ? 0 : 1,
          });
          sortConversationsByUrgencyAndRecency(conversationsList.value);
        }

        if (data.message.sender_type === 'contact' && typeof document !== 'undefined' && document.hidden && !isNativePlatform()) {
          if (typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted') {
            new Notification('رسالة جديدة', { body: data.message.body });
          }
        }
      })
      .listen('.conversation.updated', (data) => {
        if (!data?.conversation) {
          return;
        }
        const idx = conversationsList.value.findIndex((c) => c.id === data.conversation.id);
        const wasEscalated = idx !== -1
          ? Boolean(conversationsList.value[idx]?.needs_human_attention)
          : Boolean(activeConv.value?.id === data.conversation.id && activeConv.value?.needs_human_attention);
        const isNowEscalated = Boolean(data.conversation.needs_human_attention);

        if (idx !== -1) {
          conversationsList.value.splice(idx, 1, { ...conversationsList.value[idx], ...data.conversation });
        } else {
          conversationsList.value.unshift(data.conversation);
        }
        sortConversationsByUrgencyAndRecency(conversationsList.value);

        if (activeConv.value?.id === data.conversation.id) {
          activeConv.value = { ...activeConv.value, ...data.conversation };
        }

        if (isNowEscalated && !wasEscalated) {
          const reasonLabel = getEscalationReasonLabel(data.conversation.escalation_reason);
          const contactName = data.conversation.contact?.name || data.conversation.contact?.phone || 'عميل';
          showToast(`تنبيه تصعيد: ${contactName} (${reasonLabel}) يحتاج تدخل بشري`, 'warning', 6000);
          playEscalationSound();
        }
      })
      .listen('.conversation.typing', handleIncomingTyping)
      .listenForWhisper('typing', handleIncomingTyping);
  }

  function unsubscribeEcho() {
    const echo = getEcho();
    if (echo && activeEchoChannel) {
      echo.leave(activeEchoChannel);
      activeEchoChannel = null;
    }
  }

  async function handleBusinessSwitched(newBiz) {
    unsubscribeEcho();
    clearTypingIndicator();
    lastTypingSentAt = 0;
    clearSelectedFile();
    stopAudio();
    if (searchTimer) {
      clearTimeout(searchTimer);
      searchTimer = null;
    }
    suppressFilterWatch = true;
    searchQuery.value = '';
    selectedPlatform.value = 'all';
    selectedStatus.value = 'all';
    await nextTick();
    suppressFilterWatch = false;

    await loadInbox(true);
    const bId = newBiz?.id || business.value?.id;
    if (bId) {
      subscribeEcho(bId);
    }
  }

  onMounted(async () => {
    document.title = 'صندوق الوارد الموحد - Vertex';
    await loadInbox(false);
    if (business.value?.id) {
      subscribeEcho(business.value.id);
    }

    if (!isNativePlatform() && typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'default') {
      Notification.requestPermission().catch(() => {});
    }

    nowClockInterval = setInterval(() => {
      nowTimestamp.value = Date.now();
    }, 30000);

    pollingInterval = setInterval(() => {
      const echo = getEcho();
      if (echo?.connector?.socket?.readyState !== 1) {
        refreshConversationsSilently();
      }
    }, 30000);
  });

  onUnmounted(() => {
    unsubscribeEcho();
    clearTypingIndicator();
    stopAudio();
    clearSelectedFile();
    if (inboxAbortController) {
      inboxAbortController.abort();
    }
    if (messagesAbortController) {
      messagesAbortController.abort();
    }
    if (nowClockInterval) {
      clearInterval(nowClockInterval);
    }
    if (pollingInterval) {
      clearInterval(pollingInterval);
    }
    if (searchTimer) {
      clearTimeout(searchTimer);
    }
  });

  watch(
    () => route.query.conversation_id,
    async (newId) => {
      if (!newId) return;
      if (activeConv.value && String(activeConv.value.id) === String(newId)) return;
      const found = conversationsList.value.find((c) => String(c.id) === String(newId));
      await selectConversation(found || { id: Number(newId), contact: {}, platform: 'whatsapp' });
    }
  );

  return {
    business,
    isReadOnly,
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
    loadInbox,
    refreshConversationsSilently,
    refreshConversations: refreshConversationsSilently,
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
    subscribeEcho,
    unsubscribeEcho,
    handleBusinessSwitched,
  };
}
