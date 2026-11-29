<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Camera, CameraResultType, CameraSource } from '@capacitor/camera';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import axios from 'axios';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { connectEcho, getEcho } from '@/services/echo';
import { showToast } from '@/services/notifications';
import { isNativePlatform, openExternalUrl } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import {
  AlertCircle,
  ArrowLeftRight,
  Bot,
  Camera as CameraIcon,
  Check,
  CheckCheck,
  CheckCircle2,
  ChevronRight,
  Clock,
  Download,
  FileText,
  ImageIcon,
  Layers,
  Loader2,
  Maximize2,
  MessageCircle,
  MessageSquare,
  Minimize2,
  MoreVertical,
  Paperclip,
  Pause,
  Play,
  RotateCcw,
  Search,
  Send,
  Settings,
  Sparkles,
  Video,
  X,
  Zap,
} from 'lucide-vue-next';

const route = useRoute();
const authStore = useAuthStore();

const business = computed(() => businessData.value || authStore.currentBusiness || { id: null, name: 'المتجر' });
const isReadOnly = computed(() => authStore.isReadOnly);
const hasAiAddon = computed(() => authStore.hasAi);

const loadingInbox = ref(true);
const businessData = ref(null);
const otherBusinesses = ref([]);
const teamMembers = ref([]);
const quickReplies = ref([]);
const conversationsList = ref([]);
const convPagination = ref({ current_page: 1, last_page: 1, has_more: false, total: 0 });
const isLoadingMoreConvs = ref(false);

const activeConv = ref(null);
const isMobileActionsMenuOpen = ref(false);
const isTransferModalOpen = ref(false);
const selectedTargetBusinessId = ref('');
const isTransferring = ref(false);
const isTogglingAi = ref(false);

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

// File & Camera upload
const attachmentInput = ref(null);
const cameraFallbackInput = ref(null);
const selectedFile = ref(null);
const selectedFilePreviewUrl = ref(null);
const selectedFileType = ref(null);
const brokenImageIds = ref({});

// Audio player
const activeImageModalUrl = ref(null);
const currentPlayingAudioId = ref(null);
const audioProgress = ref(0);
const currentAudioTime = ref('0:00');
let activeAudioElement = null;

// AI Suggest & Summary
const isSuggestingAi = ref(false);
const isSummarizingAi = ref(false);
const isSummaryModalOpen = ref(false);
const summaryText = ref('');
const isAssigning = ref(false);

// Request / Real-time guards
let loadMessagesRequestId = 0;
let messagesAbortController = null;
let pollingInterval = null;
let nowClockInterval = null;
let activeEchoChannel = null;
let searchTimer = null;

const platformList = [
  { id: 'all', name: 'جميع المنصات', icon: Layers, color: 'text-indigo-600 dark:text-indigo-400' },
  { id: 'whatsapp', name: 'واتساب', icon: MessageSquare, color: 'text-emerald-600 dark:text-emerald-400' },
  { id: 'facebook', name: 'فيسبوك', icon: MessageCircle, color: 'text-blue-600 dark:text-blue-400' },
  { id: 'instagram', name: 'إنستجرام', icon: CameraIcon, color: 'text-pink-600 dark:text-pink-400' },
  { id: 'telegram', name: 'تيليجرام', icon: Send, color: 'text-sky-600 dark:text-sky-400' },
  { id: 'tiktok', name: 'تيك توك', icon: Video, color: 'text-cyan-600 dark:text-cyan-400' },
];

const statusOptions = [
  { id: 'all', label: 'الكل' },
  { id: 'open', label: 'مفتوحة' },
  { id: 'closed', label: 'مغلقة' },
];

function getPlatformName(platform) {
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

function getPlatformBadgeColor(platform) {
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

function getPlatformCount(platformId) {
  if (platformId === 'all') return conversationsList.value.length;
  return conversationsList.value.filter((c) => c.platform === platformId).length;
}

function formatTime(dateStr) {
  if (!dateStr) return '';
  try {
    return new Date(dateStr).toLocaleTimeString('ar-EG', {
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return '';
  }
}

function getPrimaryAttachment(msg) {
  if (msg?.attachments && msg.attachments.length > 0) {
    return msg.attachments[0];
  }
  return null;
}

function isAttachmentExpired(msg) {
  const att = getPrimaryAttachment(msg);
  return Boolean(att?.is_expired);
}

function getMediaUrl(msg, expectedType) {
  const att = getPrimaryAttachment(msg);
  if (att) {
    if (att.is_expired) return null;
    if (!expectedType || att.file_type === expectedType || msg.type === expectedType) {
      return att.signed_preview_url || att.url || null;
    }
  }
  if (msg?.metadata?.media_url) {
    if (!expectedType || msg.type === expectedType) {
      return msg.metadata.media_url;
    }
  }
  return null;
}

function isMediaOnlyPlaceholder(msg) {
  return (
    ['[صورة]', '[تسجيل صوتي]', '[مقطع فيديو]', '[رسالة وسائط]', '[مستند]'].includes(msg.body) &&
    (msg.type !== 'text' || Boolean(getPrimaryAttachment(msg)) || Boolean(getMediaUrl(msg)))
  );
}

function formatFileSize(bytes) {
  if (!bytes || Number.isNaN(Number(bytes))) return '';
  const kb = Number(bytes) / 1024;
  if (kb < 1024) return `${Math.round(kb)} KB`;
  return `${(kb / 1024).toFixed(1)} MB`;
}

function openImageModal(url) {
  activeImageModalUrl.value = url;
}

function closeImageModal() {
  activeImageModalUrl.value = null;
}

function stopAudio() {
  if (activeAudioElement) {
    activeAudioElement.pause();
    activeAudioElement = null;
  }
  currentPlayingAudioId.value = null;
  audioProgress.value = 0;
  currentAudioTime.value = '0:00';
}

function togglePlayAudio(msgId, audioUrl) {
  if (!audioUrl) return;
  if (currentPlayingAudioId.value === msgId && activeAudioElement && !activeAudioElement.paused) {
    activeAudioElement.pause();
    currentPlayingAudioId.value = null;
    return;
  }

  stopAudio();
  currentPlayingAudioId.value = msgId;
  activeAudioElement = new Audio(audioUrl);
  activeAudioElement.play().catch(() => {
    showToast('تعذر تشغيل المقطع الصوتي.', 'warning');
    stopAudio();
  });

  activeAudioElement.ontimeupdate = () => {
    if (activeAudioElement && activeAudioElement.duration) {
      const current = activeAudioElement.currentTime;
      const duration = activeAudioElement.duration;
      audioProgress.value = (current / duration) * 100;
      const mins = Math.floor(current / 60);
      const secs = Math.floor(current % 60);
      currentAudioTime.value = `${mins}:${secs < 10 ? '0' : ''}${secs}`;
    }
  };

  activeAudioElement.onended = () => {
    stopAudio();
  };
}

function isConvAiPaused(conv) {
  if (!conv?.ai_paused_until) return false;
  return new Date(conv.ai_paused_until).getTime() > nowTimestamp.value;
}

function isConvAiEnabled(conv) {
  return conv?.ai_enabled !== false;
}

const filteredConversations = computed(() => {
  return conversationsList.value.filter((c) => {
    const matchesPlatform = selectedPlatform.value === 'all' || c.platform === selectedPlatform.value;
    const matchesStatus = selectedStatus.value === 'all' || c.status === selectedStatus.value;
    const matchesSearch =
      !searchQuery.value ||
      c.contact?.name?.toLowerCase().includes(searchQuery.value.toLowerCase()) ||
      c.contact?.phone?.includes(searchQuery.value) ||
      c.latest_message?.body?.toLowerCase().includes(searchQuery.value.toLowerCase());
    return matchesPlatform && matchesStatus && matchesSearch;
  });
});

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

async function loadInbox(resetSelection = false) {
  loadingInbox.value = true;
  try {
    const { data } = await api.get('/inbox', {
      params: {
        platform: selectedPlatform.value !== 'all' ? selectedPlatform.value : undefined,
        status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
        search: searchQuery.value || undefined,
      },
    });

    businessData.value = data.business || authStore.currentBusiness;
    otherBusinesses.value = data.otherBusinesses || [];
    teamMembers.value = data.teamMembers || [];
    quickReplies.value = data.quickReplies || [];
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
        // Direct fetch fallback if conversation isn't in top 30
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
    showToast(err?.response?.data?.message || 'تعذر تحميل صندوق الوارد.', 'error');
  } finally {
    loadingInbox.value = false;
  }
}

async function refreshConversationsSilently() {
  try {
    const { data } = await api.get('/inbox', {
      params: {
        platform: selectedPlatform.value !== 'all' ? selectedPlatform.value : undefined,
        status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
        search: searchQuery.value || undefined,
      },
    });
    conversationsList.value = data.data || [];
    convPagination.value = parsePagination(data);
  } catch {
    // ignore background poll failures
  }
}

function onSearchInput() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    refreshConversationsSilently();
  }, 350);
}

async function loadMoreConversations() {
  if (isLoadingMoreConvs.value || !convPagination.value?.has_more) return;
  isLoadingMoreConvs.value = true;
  try {
    const nextPage = (convPagination.value.current_page || 1) + 1;
    const { data } = await api.get('/inbox', {
      params: {
        page: nextPage,
        platform: selectedPlatform.value !== 'all' ? selectedPlatform.value : undefined,
        status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
        search: searchQuery.value || undefined,
      },
    });
    const existingIds = new Set(conversationsList.value.map((c) => c.id));
    const incoming = (data.data || []).filter((c) => !existingIds.has(c.id));
    conversationsList.value.push(...incoming);
    convPagination.value = parsePagination(data);
  } catch {
    showToast('تعذر تحميل المزيد من المحادثات.', 'error');
  } finally {
    isLoadingMoreConvs.value = false;
  }
}

async function selectConversation(conv) {
  if (messagesAbortController) {
    messagesAbortController.abort();
  }
  messagesAbortController = new AbortController();
  const requestId = ++loadMessagesRequestId;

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
    if (requestId !== loadMessagesRequestId) return;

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
    if (axios.isCancel(err) || err?.name === 'CanceledError' || err?.code === 'ERR_CANCELED') {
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
  if (!activeConv.value || !hasOlderMessages.value || !oldestMessageId.value || isLoadingOlderMessages.value) return;
  const targetConvId = activeConv.value.id;
  const container = messagesContainer.value;
  const prevScrollHeight = container ? container.scrollHeight : 0;
  isLoadingOlderMessages.value = true;

  try {
    const { data } = await api.get(`/inbox/${targetConvId}/messages`, {
      params: { before_id: oldestMessageId.value },
    });
    if (!activeConv.value || activeConv.value.id !== targetConvId) return;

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
  stopAudio();
  activeConv.value = null;
}

function triggerFilePicker() {
  if (isReadOnly.value || !attachmentInput.value) return;
  attachmentInput.value.click();
}

async function triggerCameraCapture() {
  if (isReadOnly.value) return;
  if (!isNativePlatform()) {
    cameraFallbackInput.value?.click();
    return;
  }
  try {
    const photo = await Camera.getPhoto({
      quality: 85,
      allowEditing: false,
      resultType: CameraResultType.Uri,
      source: CameraSource.Prompt,
    });
    if (!photo?.webPath) return;
    const response = await fetch(photo.webPath);
    const blob = await response.blob();
    if (blob.size > 15 * 1024 * 1024) {
      showToast('حجم الصورة يجب ألا يتجاوز 15 ميجابايت.', 'error');
      return;
    }
    const ext = photo.format || 'jpg';
    const file = new File([blob], `camera-${Date.now()}.${ext}`, {
      type: blob.type || `image/${ext === 'jpg' ? 'jpeg' : ext}`,
    });
    assignSelectedFile(file);
  } catch (err) {
    if (err?.message && !String(err.message).toLowerCase().includes('cancel')) {
      showToast('تعذر التقاط الصورة بالكاميرا.', 'error');
    }
  }
}

function clearSelectedFile() {
  if (selectedFilePreviewUrl.value) {
    URL.revokeObjectURL(selectedFilePreviewUrl.value);
  }
  selectedFile.value = null;
  selectedFilePreviewUrl.value = null;
  selectedFileType.value = null;
  if (attachmentInput.value) attachmentInput.value.value = '';
  if (cameraFallbackInput.value) cameraFallbackInput.value.value = '';
}

function assignSelectedFile(file) {
  if (!file) return;
  if (file.size > 15 * 1024 * 1024) {
    showToast('حجم الملف يجب ألا يتجاوز 15 ميجابايت.', 'error');
    clearSelectedFile();
    return;
  }

  clearSelectedFile();
  selectedFile.value = file;
  if (file.type.startsWith('image/')) {
    selectedFileType.value = 'image';
    selectedFilePreviewUrl.value = URL.createObjectURL(file);
  } else if (file.type.startsWith('audio/')) {
    selectedFileType.value = 'audio';
  } else if (file.type.startsWith('video/')) {
    selectedFileType.value = 'video';
  } else {
    selectedFileType.value = 'document';
  }
}

function handleFileSelect(event) {
  const file = event.target?.files?.[0];
  if (file) {
    assignSelectedFile(file);
  }
}

async function sendMessage() {
  if (isReadOnly.value) {
    showToast('اشتراكك في وضع القراءة فقط. يرجى تجديد الباقة لإرسال الردود.', 'error');
    return;
  }
  if ((!messageText.value.trim() && !selectedFile.value) || !activeConv.value || isSending.value) return;

  const text = messageText.value.trim();
  const fileToUpload = selectedFile.value;
  messageText.value = '';
  isSending.value = true;

  try {
    const formData = new FormData();
    if (text) formData.append('body', text);
    if (fileToUpload) formData.append('attachment', fileToUpload);

    const { data } = await api.post(`/inbox/${activeConv.value.id}/messages`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    const sentMsg = data?.data?.message;
    const updatedConv = data?.data?.conversation;
    clearSelectedFile();

    if (sentMsg) {
      const existingIdx = messages.value.findIndex((m) => m.id === sentMsg.id);
      if (existingIdx !== -1) {
        messages.value.splice(existingIdx, 1, sentMsg);
      } else {
        messages.value.push(sentMsg);
      }
    }

    if (updatedConv) {
      activeConv.value = { ...activeConv.value, ...updatedConv };
    } else if (activeConv.value) {
      activeConv.value.last_message_at = new Date().toISOString();
    }

    const listIdx = conversationsList.value.findIndex((c) => c.id === activeConv.value.id);
    if (listIdx !== -1 && sentMsg) {
      conversationsList.value.splice(listIdx, 1, {
        ...conversationsList.value[listIdx],
        ...(updatedConv || {}),
        last_message_at: updatedConv?.last_message_at || new Date().toISOString(),
        latest_message: { body: sentMsg.body },
      });
    }

    await scrollToBottom();
  } catch (err) {
    messageText.value = text;
    showToast(err?.response?.data?.message || err?.response?.data?.error || 'تعذر إرسال الرسالة.', 'error');
  } finally {
    isSending.value = false;
  }
}

async function toggleConversationAi() {
  if (!activeConv.value || isTogglingAi.value || isReadOnly.value) return;
  isTogglingAi.value = true;
  try {
    const paused = isConvAiPaused(activeConv.value);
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

function insertQuickReply(body) {
  messageText.value = body;
}

async function suggestAiReply() {
  if (!activeConv.value || isSuggestingAi.value || isReadOnly.value) return;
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
  if (!activeConv.value || isSummarizingAi.value) return;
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
  if (!activeConv.value || isReadOnly.value) return;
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
  if (!activeConv.value || isReadOnly.value) return;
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
  if (!activeConv.value || !selectedTargetBusinessId.value || isTransferring.value) return;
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

async function scrollToBottom() {
  await nextTick();
  if (messagesContainer.value) {
    messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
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
  if (!bId) return;
  let echo = getEcho();
  if (!echo && authStore.token) {
    echo = connectEcho(authStore.token);
  }
  if (!echo) return;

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
          messages.value.push(data.message);
          scrollToBottom();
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
        conversationsList.value.sort((a, b) => new Date(b.last_message_at) - new Date(a.last_message_at));
      } else if (data.message.sender_type === 'contact' || data.conversation) {
        conversationsList.value.unshift({
          ...(data.conversation || {}),
          id: data.conversation_id,
          latest_message: { body: data.message.body },
          unread_count: activeConv.value?.id === data.conversation_id ? 0 : 1,
        });
      }

      if (data.message.sender_type === 'contact' && typeof document !== 'undefined' && document.hidden && !isNativePlatform()) {
        if (typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted') {
          new Notification('رسالة جديدة', { body: data.message.body });
        }
      }
    })
    .listen('.conversation.updated', (data) => {
      const idx = conversationsList.value.findIndex((c) => c.id === data.conversation.id);
      if (idx !== -1) {
        conversationsList.value.splice(idx, 1, { ...conversationsList.value[idx], ...data.conversation });
      }
      if (activeConv.value?.id === data.conversation.id) {
        activeConv.value = { ...activeConv.value, ...data.conversation };
      }
    });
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
  clearSelectedFile();
  stopAudio();
  searchQuery.value = '';
  selectedPlatform.value = 'all';
  selectedStatus.value = 'all';
  await loadInbox(true);
  const bId = newBiz?.id || business.value?.id;
  if (bId) subscribeEcho(bId);
}

onIonViewWillEnter(() => {
  document.title = 'صندوق الوارد الموحد - Vertex';
});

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
  stopAudio();
  clearSelectedFile();
  if (messagesAbortController) messagesAbortController.abort();
  if (nowClockInterval) clearInterval(nowClockInterval);
  if (pollingInterval) clearInterval(pollingInterval);
  if (searchTimer) clearTimeout(searchTimer);
});
</script>

<template>
  <ion-page>
    <AppShellLayout :full-height="true" @business-switched="handleBusinessSwitched">
      <div class="flex-1 min-h-0 h-full flex overflow-hidden bg-[var(--bg-canvas)] text-[var(--text-primary)] relative">
        <!-- CONVERSATIONS LIST COLUMN -->
        <aside
          class="flex-col border-e border-[var(--border-subtle)] bg-[var(--bg-surface)] shrink-0 transition-all duration-200 min-h-0"
          :class="[
            isConvListHidden ? 'hidden' : '',
            activeConv ? 'hidden md:flex md:w-80 xl:w-[22rem]' : 'flex w-full md:w-80 xl:w-[22rem]',
          ]"
          aria-label="قائمة المحادثات"
        >
          <!-- List Header & Filters -->
          <div class="p-3.5 sm:p-4 border-b border-[var(--border-subtle)] shrink-0 space-y-3 bg-[var(--bg-surface)]">
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-2.5 min-w-0">
                <h1 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">صندوق المحادثات</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-mono font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 shrink-0" dir="ltr">
                  {{ convPagination.total > conversationsList.length ? `${filteredConversations.length} / ${convPagination.total}` : filteredConversations.length }}
                </span>
              </div>

              <div v-if="business.id && authStore.canManageChannels" class="flex items-center gap-1 shrink-0">
                <router-link
                  :to="{ name: 'channels.index', params: { businessId: business.id }, query: { tab: 'ai' } }"
                  class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-purple-600 dark:text-purple-300 hover:bg-[var(--bg-elevated)] transition"
                  title="إعدادات المساعد الذكي"
                  aria-label="إعدادات المساعد الذكي"
                >
                  <Sparkles class="w-4 h-4" aria-hidden="true" />
                </router-link>
                <router-link
                  :to="{ name: 'channels.index', params: { businessId: business.id } }"
                  class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition"
                  title="إعدادات القنوات"
                  aria-label="إعدادات القنوات"
                >
                  <Settings class="w-4 h-4" aria-hidden="true" />
                </router-link>
              </div>
            </div>

            <!-- Search Input -->
            <div class="relative">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                v-model="searchQuery"
                type="search"
                @input="onSearchInput"
                placeholder="بحث بالاسم أو رقم الهاتف..."
                aria-label="بحث في المحادثات"
                class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl text-sm bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] transition"
              />
              <button
                v-if="searchQuery"
                type="button"
                @click="searchQuery = ''; refreshConversationsSilently()"
                aria-label="مسح البحث"
                class="cursor-pointer absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition"
              >
                <X class="w-4 h-4" aria-hidden="true" />
              </button>
            </div>

            <!-- Platform Filter Chips -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5" role="tablist" aria-label="تصفية حسب المنصة">
              <button
                v-for="p in platformList"
                :key="p.id"
                type="button"
                @click="selectedPlatform = p.id"
                :aria-pressed="selectedPlatform === p.id"
                class="cursor-pointer shrink-0 min-h-[44px] px-3 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 whitespace-nowrap border"
                :class="selectedPlatform === p.id
                  ? 'bg-[var(--accent-primary)] text-white border-transparent shadow-xs'
                  : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border-[var(--border-subtle)]'"
              >
                <component :is="p.icon" class="w-4 h-4 shrink-0" :class="selectedPlatform === p.id ? 'text-white' : p.color" aria-hidden="true" />
                <span>{{ p.name }}</span>
                <span
                  class="text-xs font-mono px-1.5 py-0.5 rounded-full leading-none"
                  :class="selectedPlatform === p.id ? 'bg-white/20 text-white font-bold' : 'bg-[var(--bg-surface)] text-[var(--text-secondary)]'"
                  dir="ltr"
                >
                  {{ getPlatformCount(p.id) }}
                </span>
              </button>
            </div>

            <!-- Status Filter -->
            <div class="grid grid-cols-3 gap-1 p-1 bg-[var(--bg-elevated)] rounded-xl border border-[var(--border-subtle)]" role="group" aria-label="تصفية حسب الحالة">
              <button
                v-for="s in statusOptions"
                :key="s.id"
                type="button"
                @click="selectedStatus = s.id"
                :aria-pressed="selectedStatus === s.id"
                class="cursor-pointer min-h-[44px] sm:min-h-[40px] px-2 text-center text-sm font-semibold rounded-lg transition"
                :class="selectedStatus === s.id ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] shadow-xs border border-[var(--border-subtle)]' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
              >
                {{ s.label }}
              </button>
            </div>
          </div>

          <!-- Conversations Scrollable List -->
          <div class="flex-1 min-h-0 overflow-y-auto p-2.5 space-y-1.5">
            <div v-if="loadingInbox" class="py-10 flex flex-col items-center justify-center text-[var(--text-secondary)] text-sm gap-2.5">
              <Loader2 class="w-6 h-6 animate-spin text-[var(--accent-primary)]" aria-hidden="true" />
              <span>جاري تحميل المحادثات...</span>
            </div>

            <div v-else-if="filteredConversations.length === 0" class="py-12 px-4 text-center space-y-2">
              <MessageSquare class="w-9 h-9 mx-auto text-[var(--text-muted)]" aria-hidden="true" />
              <p class="text-sm font-semibold text-[var(--text-primary)]">لا توجد محادثات مطابقة</p>
              <p class="text-xs text-[var(--text-secondary)]">جرب تغيير الفلاتر أو البحث بكلمة أخرى.</p>
            </div>

            <template v-else>
              <button
                v-for="conv in filteredConversations"
                :key="conv.id"
                type="button"
                @click="selectConversation(conv)"
                class="w-full text-start p-3.5 rounded-2xl transition cursor-pointer flex items-start gap-3 border active:scale-[0.99]"
                :class="activeConv?.id === conv.id
                  ? 'bg-indigo-50/90 border-indigo-200 dark:bg-indigo-500/15 dark:border-indigo-500/40 shadow-xs'
                  : 'bg-transparent hover:bg-[var(--bg-elevated)] border-transparent'"
              >
                <div class="relative shrink-0">
                  <div
                    class="w-12 h-12 rounded-2xl flex items-center justify-center font-bold text-base"
                    :class="activeConv?.id === conv.id ? 'bg-[var(--accent-primary)] text-white shadow-xs' : 'bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-subtle)]'"
                  >
                    {{ conv.contact?.name ? conv.contact.name.charAt(0).toUpperCase() : 'ع' }}
                  </div>
                  <div
                    class="absolute -bottom-1 -start-1 w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold shadow-xs ring-2 ring-[var(--bg-surface)]"
                    :class="getPlatformBadgeColor(conv.platform)"
                    :title="getPlatformName(conv.platform)"
                  >
                    {{ (conv.platform || 'w').charAt(0).toUpperCase() }}
                  </div>
                </div>

                <div class="flex-1 min-w-0">
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                      <span class="text-sm font-bold text-[var(--text-primary)] truncate">
                        {{ conv.contact?.name || conv.contact?.phone || 'عميل غير مسجل' }}
                      </span>
                      <span
                        v-if="conv.assigned_agent"
                        class="text-xs text-purple-700 bg-purple-50 border border-purple-200 dark:text-purple-200 dark:bg-purple-500/20 dark:border-purple-500/30 px-2 py-0.5 rounded-md shrink-0 truncate max-w-[90px]"
                      >
                        {{ conv.assigned_agent.name }}
                      </span>
                    </div>
                    <span class="text-xs text-[var(--text-muted)] font-mono shrink-0 whitespace-nowrap" dir="ltr">
                      {{ formatTime(conv.last_message_at) }}
                    </span>
                  </div>

                  <div class="flex items-center justify-between gap-2">
                    <p class="text-xs text-[var(--text-secondary)] truncate flex-1 min-w-0 leading-relaxed">
                      {{ conv.latest_message?.body || 'لا توجد رسائل سابقة' }}
                    </p>
                    <div class="flex items-center gap-1.5 shrink-0">
                      <span
                        v-if="hasAiAddon && (!isConvAiEnabled(conv) || isConvAiPaused(conv))"
                        class="w-2.5 h-2.5 rounded-full shrink-0"
                        :class="!isConvAiEnabled(conv) ? 'bg-slate-400 dark:bg-slate-500' : 'bg-amber-500'"
                        :title="!isConvAiEnabled(conv) ? 'AI معطّل' : 'AI متوقف مؤقتاً (تدخل بشري)'"
                      ></span>
                      <span
                        v-if="conv.unread_count > 0"
                        class="h-6 min-w-[24px] px-2 rounded-full bg-[var(--accent-primary)] text-white text-xs font-bold flex items-center justify-center shadow-xs"
                        dir="ltr"
                      >
                        {{ conv.unread_count }}
                      </span>
                    </div>
                  </div>
                </div>
              </button>

              <div v-if="convPagination.has_more" class="pt-2 pb-1">
                <BaseButton
                  variant="secondary"
                  size="sm"
                  block
                  :loading="isLoadingMoreConvs"
                  @click="loadMoreConversations"
                >
                  {{ isLoadingMoreConvs ? 'جاري التحميل...' : 'تحميل المزيد من المحادثات' }}
                </BaseButton>
              </div>
            </template>
          </div>
        </aside>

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
            <!-- Active Chat Header -->
            <header class="min-h-[68px] px-3 sm:px-5 py-2.5 border-b border-[var(--border-subtle)] flex items-center justify-between gap-2 bg-[var(--bg-surface-glass)] backdrop-blur-md shrink-0 relative z-20">
              <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                <button
                  type="button"
                  @click="backToList"
                  class="md:hidden min-w-[44px] min-h-[44px] -ms-1 flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
                  title="الرجوع لقائمة المحادثات"
                  aria-label="الرجوع لقائمة المحادثات"
                >
                  <ChevronRight class="w-5 h-5" aria-hidden="true" />
                </button>

                <button
                  v-if="isConvListHidden"
                  type="button"
                  @click="isConvListHidden = false"
                  class="hidden md:inline-flex min-w-[44px] min-h-[44px] -ms-1 items-center justify-center rounded-xl text-[var(--accent-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
                  title="إظهار قائمة المحادثات"
                  aria-label="إظهار قائمة المحادثات"
                >
                  <ChevronRight class="w-5 h-5" aria-hidden="true" />
                </button>

                <div class="relative shrink-0">
                  <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center font-bold text-[var(--text-primary)] text-sm">
                    {{ activeConv.contact?.name ? activeConv.contact.name.charAt(0).toUpperCase() : 'ع' }}
                  </div>
                  <div
                    class="absolute -bottom-1 -start-1 w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold ring-2 ring-[var(--bg-surface)]"
                    :class="getPlatformBadgeColor(activeConv.platform)"
                  >
                    {{ (activeConv.platform || 'w').charAt(0).toUpperCase() }}
                  </div>
                </div>

                <div class="min-w-0 flex-1">
                  <h2 class="text-sm sm:text-base font-bold text-[var(--text-primary)] truncate">
                    {{ activeConv.contact?.name || activeConv.contact?.phone || 'محادثة نشطة' }}
                  </h2>
                  <div class="flex items-center gap-2 text-xs text-[var(--text-secondary)] truncate mt-0.5">
                    <span class="shrink-0">عبر {{ getPlatformName(activeConv.platform) }}</span>
                    <span v-if="activeConv.contact?.platform_sender_id" class="hidden sm:inline" aria-hidden="true">•</span>
                    <span class="hidden sm:inline font-mono text-[var(--text-muted)] truncate max-w-[140px]" dir="ltr">{{ activeConv.contact?.platform_sender_id }}</span>
                    <span
                      class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold shrink-0 border"
                      :class="activeConv.status === 'open'
                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                        : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'"
                    >
                      {{ activeConv.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
                    </span>
                  </div>
                </div>
              </div>

              <!-- Desktop Actions -->
              <div class="hidden md:flex items-center gap-2 flex-wrap justify-end shrink-0">
                <button
                  type="button"
                  :disabled="isTogglingAi || isReadOnly"
                  @click="toggleConversationAi"
                  class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold border transition flex items-center gap-1.5 whitespace-nowrap disabled:opacity-50"
                  :class="!isConvAiEnabled(activeConv)
                    ? 'bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-secondary)] border-[var(--border-subtle)]'
                    : isConvAiPaused(activeConv)
                      ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:hover:bg-amber-500/25 dark:text-amber-200 dark:border-amber-500/30'
                      : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-300 dark:border-emerald-500/30'"
                >
                  <Bot class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>
                    {{ !isConvAiEnabled(activeConv) ? 'AI معطّل' : isConvAiPaused(activeConv) ? 'AI متوقف (بشري)' : 'AI مفعّل' }}
                  </span>
                </button>

                <div v-if="authStore.canViewAllConversations && teamMembers.length > 0" class="flex items-center">
                  <select
                    :value="activeConv.assigned_to || ''"
                    :disabled="isAssigning || isReadOnly"
                    @change="assignAgent($event.target.value)"
                    aria-label="إسناد المحادثة لوكيل"
                    class="min-h-[40px] bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] text-sm rounded-xl px-3 py-1.5 focus:border-[var(--accent-primary)] focus:outline-none cursor-pointer max-w-[165px] truncate disabled:opacity-50"
                  >
                    <option value="">غير مسندة</option>
                    <option v-for="tm in teamMembers" :key="tm.id" :value="tm.id">
                      {{ tm.name }} ({{ tm.role === 'admin' ? 'مسؤول' : tm.role === 'supervisor' ? 'مشرف' : 'وكيل' }})
                    </option>
                  </select>
                </div>

                <button
                  type="button"
                  :disabled="isSummarizingAi"
                  @click="summarizeConversation"
                  class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:hover:bg-purple-500/25 dark:text-purple-200 dark:border-purple-500/30 transition flex items-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
                >
                  <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>{{ isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص' }}</span>
                </button>

                <button
                  v-if="otherBusinesses.length > 0 && !isReadOnly"
                  type="button"
                  @click="openTransferModal"
                  class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-200 dark:border-indigo-500/30 transition flex items-center gap-1.5 whitespace-nowrap"
                >
                  <ArrowLeftRight class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>تحويل</span>
                </button>

                <button
                  v-if="activeConv.status === 'open'"
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('closed')"
                  class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] transition flex items-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
                >
                  <Check class="w-4 h-4 text-[var(--text-secondary)] shrink-0" aria-hidden="true" />
                  <span>إغلاق</span>
                </button>
                <button
                  v-else
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('open')"
                  class="cursor-pointer min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-300 dark:border-emerald-500/30 transition flex items-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
                >
                  <RotateCcw class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>إعادة فتح</span>
                </button>

                <button
                  type="button"
                  @click="isConvListHidden = !isConvListHidden"
                  class="hidden md:inline-flex min-w-[44px] min-h-[44px] items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer shrink-0"
                  :title="isConvListHidden ? 'عرض القائمة' : 'توسيع مساحة الدردشة'"
                  :aria-label="isConvListHidden ? 'عرض قائمة المحادثات' : 'إخفاء قائمة المحادثات'"
                >
                  <Maximize2 v-if="!isConvListHidden" class="w-4 h-4" aria-hidden="true" />
                  <Minimize2 v-else class="w-4 h-4" aria-hidden="true" />
                </button>
              </div>

              <!-- Mobile Compact Actions (strict 44px+ touch targets) -->
              <div class="flex md:hidden items-center gap-1.5 shrink-0">
                <button
                  type="button"
                  :disabled="isTogglingAi || isReadOnly"
                  @click="toggleConversationAi"
                  :aria-label="!isConvAiEnabled(activeConv) ? 'تفعيل الذكاء الاصطناعي' : 'إيقاف الذكاء الاصطناعي'"
                  class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border transition cursor-pointer disabled:opacity-50"
                  :class="!isConvAiEnabled(activeConv)
                    ? 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'
                    : isConvAiPaused(activeConv)
                      ? 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-200 dark:border-amber-500/35'
                      : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/35'"
                >
                  <Bot class="w-5 h-5" aria-hidden="true" />
                </button>

                <button
                  v-if="activeConv.status === 'open'"
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('closed')"
                  class="cursor-pointer min-h-[44px] px-3 rounded-xl text-xs font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] flex items-center gap-1.5 disabled:opacity-50"
                >
                  <Check class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                  <span>إغلاق</span>
                </button>
                <button
                  v-else
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('open')"
                  class="cursor-pointer min-h-[44px] px-3 rounded-xl text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-300 dark:border-emerald-500/35 flex items-center gap-1.5 disabled:opacity-50"
                >
                  <RotateCcw class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>فتح</span>
                </button>

                <div class="relative">
                  <button
                    type="button"
                    @click="isMobileActionsMenuOpen = !isMobileActionsMenuOpen"
                    aria-label="خيارات المحادثة"
                    :aria-expanded="isMobileActionsMenuOpen"
                    class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer"
                  >
                    <MoreVertical class="w-5 h-5" aria-hidden="true" />
                  </button>

                  <div v-if="isMobileActionsMenuOpen" class="fixed inset-0 z-30 bg-[var(--scrim-overlay)]" @click="isMobileActionsMenuOpen = false"></div>

                  <div
                    v-if="isMobileActionsMenuOpen"
                    class="absolute end-0 top-full mt-2 w-72 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-strong)] shadow-[var(--shadow-modal)] p-2.5 z-40 space-y-2 text-sm"
                  >
                    <button
                      type="button"
                      :disabled="isTogglingAi || isReadOnly"
                      @click="toggleConversationAi(); isMobileActionsMenuOpen = false"
                      class="w-full min-h-[44px] flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl text-start transition font-semibold border disabled:opacity-50 cursor-pointer"
                      :class="!isConvAiEnabled(activeConv)
                        ? 'bg-[var(--bg-elevated)] text-[var(--text-primary)] border-[var(--border-subtle)]'
                        : isConvAiPaused(activeConv)
                          ? 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-200 dark:border-amber-500/30'
                          : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'"
                    >
                      <span class="flex items-center gap-2.5">
                        <Bot class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>{{ !isConvAiEnabled(activeConv) ? 'تفعيل الرد الآلي' : isConvAiPaused(activeConv) ? 'استئناف AI فوراً' : 'إيقاف الرد الآلي' }}</span>
                      </span>
                    </button>

                    <div v-if="authStore.canViewAllConversations && teamMembers.length > 0" class="space-y-1.5 pt-1">
                      <label class="text-xs font-semibold text-[var(--text-secondary)] block px-1">إسناد لوكيل:</label>
                      <select
                        :value="activeConv.assigned_to || ''"
                        :disabled="isAssigning || isReadOnly"
                        @change="assignAgent($event.target.value); isMobileActionsMenuOpen = false"
                        class="w-full min-h-[44px] bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] text-sm rounded-xl px-3 py-2"
                      >
                        <option value="">غير مسندة</option>
                        <option v-for="tm in teamMembers" :key="tm.id" :value="tm.id">
                          {{ tm.name }}
                        </option>
                      </select>
                    </div>

                    <button
                      type="button"
                      :disabled="isSummarizingAi"
                      @click="summarizeConversation(); isMobileActionsMenuOpen = false"
                      class="w-full min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-start text-purple-700 dark:text-purple-200 hover:bg-purple-50 dark:hover:bg-purple-500/15 transition font-semibold cursor-pointer"
                    >
                      <Sparkles class="w-4 h-4 shrink-0" aria-hidden="true" />
                      <span>{{ isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص بالذكاء الاصطناعي' }}</span>
                    </button>

                    <button
                      v-if="otherBusinesses.length > 0 && !isReadOnly"
                      type="button"
                      @click="openTransferModal(); isMobileActionsMenuOpen = false"
                      class="w-full min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-start text-indigo-700 dark:text-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 transition font-semibold cursor-pointer"
                    >
                      <ArrowLeftRight class="w-4 h-4 shrink-0" aria-hidden="true" />
                      <span>تحويل لمتجر آخر</span>
                    </button>
                  </div>
                </div>
              </div>
            </header>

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

              <div
                v-for="msg in messages"
                :key="msg.id"
                class="flex flex-col"
                :class="['agent', 'bot'].includes(msg.sender_type) ? 'items-end' : 'items-start'"
              >
                <span class="text-xs text-[var(--text-muted)] mb-1.5 px-1 font-medium">
                  {{
                    msg.sender_type === 'bot'
                      ? 'المساعد الآلي (Bot)'
                      : msg.sender_type === 'agent'
                        ? msg.sender_agent?.name || 'فريق الدعم'
                        : activeConv.contact?.name || 'العميل'
                  }}
                </span>

                <div
                  class="max-w-[85%] sm:max-w-lg rounded-2xl px-4 py-3 text-sm leading-relaxed shadow-xs"
                  :class="['agent', 'bot'].includes(msg.sender_type)
                    ? msg.sender_type === 'bot'
                      ? 'bg-gradient-to-br from-indigo-600 to-purple-600 text-white rounded-se-sm shadow-indigo-500/15'
                      : 'bg-[var(--accent-primary)] text-white rounded-se-sm shadow-indigo-500/15'
                    : 'bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] rounded-ss-sm'"
                >
                  <div
                    v-if="isAttachmentExpired(msg)"
                    class="mb-2 px-3 py-2 rounded-xl border border-dashed text-xs"
                    :class="['agent', 'bot'].includes(msg.sender_type)
                      ? 'border-white/30 bg-white/10 text-white/95'
                      : 'border-[var(--border-strong)] bg-[var(--bg-elevated)] text-[var(--text-secondary)]'"
                  >
                    تم حذف الوسائط تلقائياً بعد مرور 3 أيام
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'image')" class="mb-2">
                    <div
                      v-if="brokenImageIds[msg.id]"
                      class="px-3 py-2.5 rounded-xl border text-xs flex items-center gap-2"
                      :class="['agent', 'bot'].includes(msg.sender_type)
                        ? 'bg-white/15 border-white/25 text-white'
                        : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-secondary)]'"
                    >
                      <ImageIcon class="w-4 h-4 opacity-80 shrink-0" aria-hidden="true" />
                      <span>تعذر تحميل الصورة</span>
                    </div>
                    <img
                      v-else
                      :src="getMediaUrl(msg, 'image')"
                      alt="صورة مرسلة"
                      class="max-w-[230px] sm:max-w-[290px] max-h-[280px] rounded-xl object-cover cursor-pointer hover:opacity-95 transition shadow-sm border border-[var(--border-subtle)]"
                      loading="lazy"
                      @error="brokenImageIds[msg.id] = true"
                      @click="openImageModal(getMediaUrl(msg, 'image'))"
                    />
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'audio')" class="mb-2 w-[235px] sm:w-[270px] max-w-full">
                    <div
                      class="flex items-center gap-3 p-2.5 rounded-xl border"
                      :class="['agent', 'bot'].includes(msg.sender_type)
                        ? 'bg-black/20 border-white/20 text-white'
                        : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-primary)]'"
                    >
                      <button
                        type="button"
                        @click="togglePlayAudio(msg.id, getMediaUrl(msg, 'audio'))"
                        :aria-label="currentPlayingAudioId === msg.id ? 'إيقاف المقطع الصوتي' : 'تشغيل المقطع الصوتي'"
                        class="cursor-pointer min-w-[44px] min-h-[44px] w-11 h-11 rounded-full flex items-center justify-center shrink-0 shadow-xs transition"
                        :class="['agent', 'bot'].includes(msg.sender_type)
                          ? 'bg-white hover:bg-indigo-50 text-indigo-700'
                          : 'bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white'"
                      >
                        <Pause v-if="currentPlayingAudioId === msg.id" class="w-4 h-4" aria-hidden="true" />
                        <Play v-else class="w-4 h-4 ms-0.5" aria-hidden="true" />
                      </button>
                      <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between text-xs opacity-90 mb-1.5 font-mono">
                          <span>تسجيل صوتي</span>
                          <span dir="ltr">{{ currentPlayingAudioId === msg.id ? currentAudioTime : '0:00' }}</span>
                        </div>
                        <div
                          class="w-full h-2 rounded-full overflow-hidden"
                          :class="['agent', 'bot'].includes(msg.sender_type) ? 'bg-white/25' : 'bg-[var(--border-strong)]'"
                        >
                          <div
                            class="h-full rounded-full transition-all duration-150"
                            :class="['agent', 'bot'].includes(msg.sender_type) ? 'bg-white' : 'bg-[var(--accent-primary)]'"
                            :style="{ width: (currentPlayingAudioId === msg.id ? audioProgress : 0) + '%' }"
                          ></div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'video')" class="mb-2">
                    <video
                      controls
                      :src="getMediaUrl(msg, 'video')"
                      class="max-w-[230px] sm:max-w-[290px] rounded-xl shadow-sm border border-[var(--border-subtle)]"
                    ></video>
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'document')" class="mb-2">
                    <button
                      type="button"
                      @click="openExternalUrl(getMediaUrl(msg, 'document'))"
                      class="w-full min-h-[44px] flex items-center gap-3 p-3 rounded-xl border transition text-start cursor-pointer"
                      :class="['agent', 'bot'].includes(msg.sender_type)
                        ? 'bg-white/15 hover:bg-white/25 border-white/20 text-white'
                        : 'bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] border-[var(--border-subtle)] text-[var(--text-primary)]'"
                    >
                      <FileText
                        class="w-5 h-5 shrink-0"
                        :class="['agent', 'bot'].includes(msg.sender_type) ? 'text-white' : 'text-[var(--accent-primary)]'"
                        aria-hidden="true"
                      />
                      <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold truncate">{{ getPrimaryAttachment(msg)?.file_name || 'مستند مرفق' }}</p>
                        <p v-if="getPrimaryAttachment(msg)?.file_size" class="text-xs opacity-80 font-mono" dir="ltr">
                          {{ formatFileSize(getPrimaryAttachment(msg).file_size) }}
                        </p>
                      </div>
                      <Download class="w-4 h-4 shrink-0 opacity-85" aria-hidden="true" />
                    </button>
                  </div>

                  <div
                    v-if="msg.metadata?.transcript"
                    class="mb-2 p-2.5 rounded-xl border text-xs leading-relaxed"
                    :class="['agent', 'bot'].includes(msg.sender_type)
                      ? 'bg-black/15 border-white/15 text-white/95'
                      : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] text-[var(--text-primary)]'"
                  >
                    <span class="font-bold opacity-90">النص المفرغ: </span>
                    <span>{{ msg.metadata.transcript }}</span>
                  </div>

                  <p v-if="msg.body && !isMediaOnlyPlaceholder(msg)" class="whitespace-pre-wrap break-words">{{ msg.body }}</p>
                </div>

                <div class="flex items-center gap-1.5 text-xs text-[var(--text-muted)] mt-1.5 px-1">
                  <span dir="ltr" class="font-mono">{{ formatTime(msg.created_at) }}</span>
                  <template v-if="['agent', 'bot'].includes(msg.sender_type)">
                    <Clock v-if="msg.status === 'pending'" class="w-3.5 h-3.5 text-[var(--text-muted)] animate-pulse" title="جاري الإرسال..." />
                    <span
                      v-else-if="msg.status === 'failed'"
                      class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold"
                      :title="msg.metadata?.error || 'فشل الإرسال'"
                    >
                      <AlertCircle class="w-3.5 h-3.5" aria-hidden="true" />
                      <span>فشل الإرسال</span>
                    </span>
                    <Check v-else-if="msg.status === 'sent'" class="w-3.5 h-3.5 text-[var(--text-muted)]" title="تم الإرسال" />
                    <CheckCheck v-else class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" title="تم التسليم" />
                  </template>
                </div>
              </div>
            </div>

            <!-- Message Composer -->
            <div class="shrink-0 p-3 sm:p-4 border-t border-[var(--border-subtle)] bg-[var(--bg-surface)] space-y-2.5">
              <div
                v-if="isReadOnly"
                class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-900 dark:text-amber-100 text-xs sm:text-sm"
              >
                <span>وضع القراءة فقط — اشتراكك غير نشط حالياً ولا يمكن إرسال ردود جديدة.</span>
                <router-link
                  v-if="authStore.isOwner"
                  :to="{ name: 'subscription.index' }"
                  class="min-h-[44px] inline-flex items-center px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 dark:bg-amber-500 dark:hover:bg-amber-400 text-white dark:text-slate-950 font-semibold text-sm transition shrink-0"
                >
                  تجديد الباقة
                </router-link>
              </div>

              <div v-if="selectedFile" class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--accent-primary)]/40 text-xs">
                <div class="flex items-center gap-3 min-w-0">
                  <img
                    v-if="selectedFilePreviewUrl"
                    :src="selectedFilePreviewUrl"
                    alt="معاينة المرفق"
                    class="w-11 h-11 rounded-xl object-cover border border-[var(--border-subtle)] shrink-0"
                  />
                  <FileText v-else class="w-5 h-5 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
                  <div class="min-w-0">
                    <p class="text-sm text-[var(--text-primary)] font-semibold truncate">{{ selectedFile.name }}</p>
                    <p class="text-xs text-[var(--text-secondary)] font-mono" dir="ltr">{{ formatFileSize(selectedFile.size) }}</p>
                  </div>
                </div>
                <button
                  type="button"
                  @click="clearSelectedFile"
                  aria-label="إزالة الملف المرفق"
                  class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-surface)] transition cursor-pointer shrink-0"
                >
                  <X class="w-4 h-4" aria-hidden="true" />
                </button>
              </div>

              <!-- Quick Replies & AI Suggest Strip -->
              <div class="flex items-center justify-between gap-2 overflow-x-auto pb-0.5">
                <div v-if="quickReplies.length > 0" class="flex items-center gap-2 overflow-x-auto">
                  <span class="text-xs font-semibold text-[var(--text-secondary)] shrink-0 flex items-center gap-1">
                    <Zap class="w-3.5 h-3.5 text-amber-500" aria-hidden="true" />
                    <span class="hidden sm:inline">ردود سريعة:</span>
                  </span>
                  <button
                    v-for="qr in quickReplies"
                    :key="qr.id"
                    type="button"
                    :disabled="isReadOnly"
                    @click="insertQuickReply(qr.body)"
                    class="cursor-pointer min-h-[44px] sm:min-h-[38px] text-xs font-medium px-3.5 py-2 rounded-full bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-subtle)] whitespace-nowrap transition disabled:opacity-50"
                  >
                    {{ qr.title }}
                  </button>
                </div>
                <div v-else></div>

                <button
                  type="button"
                  :disabled="isSuggestingAi || isReadOnly"
                  @click="suggestAiReply"
                  class="cursor-pointer shrink-0 min-h-[44px] sm:min-h-[38px] text-xs px-3.5 py-2 rounded-full bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:hover:bg-purple-500/25 dark:text-purple-200 dark:border-purple-500/35 flex items-center gap-1.5 transition disabled:opacity-50 font-semibold"
                >
                  <Sparkles class="w-3.5 h-3.5" aria-hidden="true" />
                  <span>{{ isSuggestingAi ? 'جاري التفكير...' : 'اقتراح رد ذكي' }}</span>
                </button>
              </div>

              <form @submit.prevent="sendMessage" class="flex items-end gap-2 sm:gap-3">
                <input
                  ref="attachmentInput"
                  type="file"
                  class="hidden"
                  accept="image/jpeg,image/png,image/webp,image/gif,audio/mpeg,audio/ogg,audio/mp4,audio/wav,audio/webm,video/mp4,application/pdf"
                  @change="handleFileSelect"
                />
                <input
                  ref="cameraFallbackInput"
                  type="file"
                  class="hidden"
                  accept="image/*"
                  capture="environment"
                  @change="handleFileSelect"
                />

                <button
                  type="button"
                  :disabled="isSending || isReadOnly"
                  @click="triggerFilePicker"
                  class="cursor-pointer min-w-[44px] min-h-[44px] w-11 h-11 sm:w-12 sm:h-12 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-[var(--border-strong)] flex items-center justify-center transition disabled:opacity-50 shrink-0"
                  title="إرفاق ملف (حتى 15MB)"
                  aria-label="إرفاق ملف"
                >
                  <Paperclip class="w-4 h-4 sm:w-5 sm:h-5" aria-hidden="true" />
                </button>

                <button
                  type="button"
                  :disabled="isSending || isReadOnly"
                  @click="triggerCameraCapture"
                  class="cursor-pointer min-w-[44px] min-h-[44px] w-11 h-11 sm:w-12 sm:h-12 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-[var(--border-strong)] flex items-center justify-center transition disabled:opacity-50 shrink-0"
                  title="التقاط أو اختيار صورة"
                  aria-label="التقاط أو اختيار صورة"
                >
                  <CameraIcon class="w-4 h-4 sm:w-5 sm:h-5" aria-hidden="true" />
                </button>

                <textarea
                  v-model="messageText"
                  :disabled="isReadOnly"
                  @keydown.enter.exact.prevent="sendMessage"
                  rows="1"
                  placeholder="اكتب ردك هنا... (Enter للإرسال)"
                  class="flex-1 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] px-3.5 py-2.5 leading-relaxed min-h-[44px] max-h-32 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] resize-none transition disabled:opacity-50"
                ></textarea>

                <button
                  type="submit"
                  :disabled="(!messageText.trim() && !selectedFile) || isSending || isReadOnly"
                  aria-label="إرسال الرسالة"
                  class="cursor-pointer min-w-[44px] min-h-[44px] h-11 sm:h-12 px-4 sm:px-6 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm flex items-center justify-center gap-2 transition disabled:opacity-50 shadow-sm shadow-indigo-500/25 shrink-0"
                >
                  <Loader2 v-if="isSending" class="w-4 h-4 animate-spin" aria-hidden="true" />
                  <template v-else>
                    <span class="hidden sm:inline">إرسال</span>
                    <Send class="w-4 h-4" aria-hidden="true" />
                  </template>
                </button>
              </form>
            </div>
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
