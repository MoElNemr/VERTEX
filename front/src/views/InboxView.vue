<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Camera, CameraResultType, CameraSource } from '@capacitor/camera';
import { IonPage } from '@ionic/vue';
import axios from 'axios';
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
  { id: 'all', name: 'جميع المنصات', icon: Layers, color: 'text-blue-400' },
  { id: 'whatsapp', name: 'واتساب', icon: MessageSquare, color: 'text-emerald-400' },
  { id: 'facebook', name: 'فيسبوك', icon: MessageCircle, color: 'text-blue-500' },
  { id: 'instagram', name: 'إنستجرام', icon: CameraIcon, color: 'text-pink-400' },
  { id: 'telegram', name: 'تيليجرام', icon: Send, color: 'text-sky-400' },
  { id: 'tiktok', name: 'تيك توك', icon: Video, color: 'text-cyan-400' },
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
      <div class="h-full flex flex-1 overflow-hidden bg-slate-950 text-slate-100 relative">
        <!-- CONVERSATIONS LIST COLUMN -->
        <div
          class="flex-col border-l border-slate-800 bg-slate-900/60 shrink-0 transition-all duration-200 select-none"
          :class="[
            isConvListHidden ? 'hidden' : '',
            activeConv ? 'hidden md:flex md:w-72 xl:w-80' : 'flex w-full md:w-72 xl:w-80',
          ]"
        >
          <div class="p-3 sm:p-3.5 border-b border-slate-800 shrink-0 space-y-2.5 bg-slate-900/90">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-white tracking-wide">صندوق المحادثات</span>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold bg-blue-500/15 text-blue-400 border border-blue-500/20">
                  {{ convPagination.total > conversationsList.length ? `${filteredConversations.length} / ${convPagination.total}` : filteredConversations.length }}
                </span>
              </div>

              <div v-if="business.id && authStore.canManageChannels" class="flex items-center gap-1">
                <router-link
                  :to="{ name: 'channels.index', params: { businessId: business.id }, query: { tab: 'ai' } }"
                  class="p-1.5 rounded-lg text-slate-400 hover:text-violet-300 hover:bg-slate-800 transition cursor-pointer"
                  title="إعدادات المساعد الذكي"
                >
                  <Sparkles class="w-3.5 h-3.5 text-violet-400" />
                </router-link>
                <router-link
                  :to="{ name: 'channels.index', params: { businessId: business.id } }"
                  class="p-1.5 rounded-lg text-slate-400 hover:text-slate-200 hover:bg-slate-800 transition cursor-pointer"
                  title="إعدادات القنوات"
                >
                  <Settings class="w-3.5 h-3.5" />
                </router-link>
              </div>
            </div>

            <!-- Search Input -->
            <div class="relative">
              <input
                v-model="searchQuery"
                type="text"
                @input="onSearchInput"
                placeholder="بحث بالاسم أو رقم الهاتف..."
                class="w-full pe-8 ps-8 py-2 rounded-xl text-xs bg-slate-950 border border-slate-800 text-slate-200 placeholder-slate-500 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 transition"
              />
              <Search class="w-3.5 h-3.5 text-slate-500 absolute start-2.5 top-2.5 pointer-events-none" />
              <button
                v-if="searchQuery"
                type="button"
                @click="searchQuery = ''; refreshConversationsSilently()"
                class="cursor-pointer absolute end-2.5 top-2 text-slate-500 hover:text-slate-300 p-0.5"
              >
                <X class="w-3.5 h-3.5" />
              </button>
            </div>

            <!-- Platform Tabs -->
            <div class="flex flex-wrap items-center gap-1 pb-0.5 pt-0.5">
              <button
                v-for="p in platformList"
                :key="p.id"
                type="button"
                @click="selectedPlatform = p.id"
                class="cursor-pointer shrink-0 px-2 py-1 rounded-lg text-[11px] font-semibold transition flex items-center gap-1 whitespace-nowrap"
                :class="selectedPlatform === p.id
                  ? 'bg-blue-600 text-white font-bold shadow-sm'
                  : 'bg-slate-950/80 text-slate-400 hover:bg-slate-800 hover:text-slate-200 border border-slate-800/80'"
              >
                <component :is="p.icon" class="w-3.5 h-3.5" :class="selectedPlatform === p.id ? 'text-white' : p.color" />
                <span>{{ p.name }}</span>
                <span
                  class="text-[10px] font-mono px-1 rounded-full"
                  :class="selectedPlatform === p.id ? 'bg-white/20 text-white font-bold' : 'opacity-70'"
                >
                  {{ getPlatformCount(p.id) }}
                </span>
              </button>
            </div>

            <!-- Status Filter -->
            <div class="grid grid-cols-3 gap-1 p-0.5 bg-slate-950 rounded-lg border border-slate-800/80">
              <button
                v-for="s in statusOptions"
                :key="s.id"
                type="button"
                @click="selectedStatus = s.id"
                class="cursor-pointer py-1 text-center text-[11px] font-semibold rounded-md transition"
                :class="selectedStatus === s.id ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200'"
              >
                {{ s.label }}
              </button>
            </div>
          </div>

          <!-- Conversations List -->
          <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-800/40 p-2 space-y-1">
            <div v-if="loadingInbox" class="p-8 flex items-center justify-center text-slate-400 text-xs gap-2">
              <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
              <span>جاري التحميل...</span>
            </div>

            <div v-else-if="filteredConversations.length === 0" class="p-8 text-center text-slate-500 text-xs">
              لا توجد محادثات مطابقة للشروط المحددة.
            </div>

            <template v-else>
              <div
                v-for="conv in filteredConversations"
                :key="conv.id"
                @click="selectConversation(conv)"
                class="p-3.5 rounded-xl transition cursor-pointer flex items-start gap-3 select-none active:scale-[0.99]"
                :class="activeConv?.id === conv.id ? 'bg-slate-800/95 border border-blue-500/50 shadow-sm' : 'hover:bg-slate-800/40 border border-transparent'"
              >
                <div class="relative shrink-0">
                  <div
                    class="w-11 h-11 rounded-full flex items-center justify-center font-bold text-sm"
                    :class="activeConv?.id === conv.id ? 'bg-blue-600/20 text-blue-400 border border-blue-500/40' : 'bg-slate-800 text-slate-300 border border-slate-700'"
                  >
                    {{ conv.contact?.name ? conv.contact.name.charAt(0).toUpperCase() : 'ع' }}
                  </div>
                  <div
                    class="absolute -bottom-0.5 -start-0.5 w-4 h-4 rounded-full flex items-center justify-center text-[9px] font-bold shadow-sm"
                    :class="getPlatformBadgeColor(conv.platform)"
                  >
                    {{ (conv.platform || 'w').charAt(0).toUpperCase() }}
                  </div>
                </div>

                <div class="flex-1 min-w-0">
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                      <h4 class="text-xs font-bold text-white truncate">
                        {{ conv.contact?.name || conv.contact?.phone || 'عميل غير مسجل' }}
                      </h4>
                      <span v-if="conv.assigned_agent" class="text-[9px] text-purple-300 bg-purple-950/80 border border-purple-800/60 px-1.5 py-0.5 rounded shrink-0">
                        {{ conv.assigned_agent.name }}
                      </span>
                    </div>
                    <span class="text-[10px] text-slate-400 font-mono shrink-0 whitespace-nowrap">
                      {{ formatTime(conv.last_message_at) }}
                    </span>
                  </div>

                  <div class="flex items-center justify-between gap-2">
                    <p class="text-xs text-slate-400 truncate flex-1 min-w-0">
                      {{ conv.latest_message?.body || 'لا توجد رسائل سابقة' }}
                    </p>
                    <div class="flex items-center gap-1 shrink-0">
                      <span
                        v-if="hasAiAddon && (!isConvAiEnabled(conv) || isConvAiPaused(conv))"
                        class="w-2 h-2 rounded-full"
                        :class="!isConvAiEnabled(conv) ? 'bg-slate-500' : 'bg-amber-400'"
                        :title="!isConvAiEnabled(conv) ? 'AI معطّل' : 'AI متوقف مؤقتاً (تدخل بشري)'"
                      ></span>
                      <span
                        v-if="conv.unread_count > 0"
                        class="h-4 min-w-[1rem] px-1.5 rounded-full bg-blue-600 text-white text-[10px] font-bold flex items-center justify-center shadow-sm"
                      >
                        {{ conv.unread_count }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              <div v-if="convPagination.has_more" class="pt-2 pb-1 text-center">
                <button
                  type="button"
                  :disabled="isLoadingMoreConvs"
                  @click="loadMoreConversations"
                  class="cursor-pointer w-full py-2 px-3 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700/80 transition flex items-center justify-center gap-2 disabled:opacity-50"
                >
                  <Loader2 v-if="isLoadingMoreConvs" class="w-3.5 h-3.5 animate-spin text-blue-400" />
                  <span>{{ isLoadingMoreConvs ? 'جاري التحميل...' : 'تحميل المزيد من المحادثات' }}</span>
                </button>
              </div>
            </template>
          </div>
        </div>

        <!-- ACTIVE CHAT COLUMN -->
        <div
          class="flex-col min-w-0 bg-slate-950"
          :class="activeConv ? 'flex flex-1 w-full' : 'hidden md:flex md:flex-1 md:items-center md:justify-center'"
        >
          <div v-if="!activeConv" class="text-center p-8 text-slate-500 text-xs">
            <MessageSquare class="w-12 h-12 mx-auto mb-3 text-slate-700 opacity-60" />
            <p class="font-medium text-slate-400 mb-1">لم يتم اختيار محادثة</p>
            <p>اختر محادثة من القائمة لعرض الرسائل والتواصل مع العميل</p>
          </div>

          <template v-else>
            <!-- Chat Header -->
            <div class="min-h-16 px-3 sm:px-4 py-2 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 bg-slate-900/80 backdrop-blur shrink-0 relative">
              <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                <button
                  type="button"
                  @click="backToList"
                  class="md:hidden p-1.5 -ms-1 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                  title="الرجوع لقائمة المحادثات"
                >
                  <ChevronRight class="w-5 h-5" />
                </button>

                <button
                  v-if="isConvListHidden"
                  type="button"
                  @click="isConvListHidden = false"
                  class="hidden md:flex p-2 -ms-1.5 rounded-xl text-blue-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                >
                  <ChevronRight class="w-5 h-5" />
                </button>

                <div class="relative shrink-0">
                  <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-slate-200 text-xs sm:text-sm">
                    {{ activeConv.contact?.name ? activeConv.contact.name.charAt(0).toUpperCase() : 'ع' }}
                  </div>
                  <div
                    class="absolute -bottom-0.5 -start-0.5 w-3.5 h-3.5 rounded-full flex items-center justify-center text-[8px] font-bold ring-2 ring-slate-900"
                    :class="getPlatformBadgeColor(activeConv.platform)"
                  >
                    {{ (activeConv.platform || 'w').charAt(0).toUpperCase() }}
                  </div>
                </div>

                <div class="min-w-0 flex-1">
                  <h3 class="text-xs sm:text-sm font-bold text-white truncate">
                    {{ activeConv.contact?.name || activeConv.contact?.phone || 'محادثة نشطة' }}
                  </h3>
                  <div class="flex items-center gap-1.5 text-[10px] sm:text-[11px] text-slate-400 truncate">
                    <span>عبر {{ getPlatformName(activeConv.platform) }}</span>
                    <span>•</span>
                    <span class="font-mono text-slate-500 truncate max-w-[80px] sm:max-w-[140px]">{{ activeConv.contact?.platform_sender_id }}</span>
                    <span
                      class="hidden sm:inline-block px-1.5 py-0.5 rounded text-[10px] font-semibold shrink-0"
                      :class="activeConv.status === 'open' ? 'bg-emerald-950/80 text-emerald-400 border border-emerald-800/80' : 'bg-slate-800 text-slate-400'"
                    >
                      {{ activeConv.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
                    </span>
                  </div>
                </div>
              </div>

              <!-- Desktop Actions -->
              <div class="hidden md:flex items-center gap-1.5 flex-wrap justify-end min-w-0 max-w-full">
                <button
                  type="button"
                  :disabled="isTogglingAi || isReadOnly"
                  @click="toggleConversationAi"
                  class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold border transition flex items-center gap-1.5 whitespace-nowrap disabled:opacity-50"
                  :class="!isConvAiEnabled(activeConv)
                    ? 'bg-slate-800/90 hover:bg-slate-800 text-slate-400 border-slate-700'
                    : isConvAiPaused(activeConv)
                      ? 'bg-amber-950/70 hover:bg-amber-900/70 text-amber-300 border-amber-700/70'
                      : 'bg-emerald-950/70 hover:bg-emerald-900/70 text-emerald-300 border-emerald-700/70'"
                >
                  <Bot class="w-3.5 h-3.5 shrink-0" />
                  <span>
                    {{ !isConvAiEnabled(activeConv) ? 'AI معطّل' : isConvAiPaused(activeConv) ? 'AI متوقف (بشري)' : 'AI مفعّل' }}
                  </span>
                </button>

                <div v-if="authStore.canViewAllConversations && teamMembers.length > 0" class="flex items-center gap-1">
                  <select
                    :value="activeConv.assigned_to || ''"
                    :disabled="isAssigning || isReadOnly"
                    @change="assignAgent($event.target.value)"
                    class="bg-slate-950/90 border border-slate-700 text-slate-200 text-[11px] rounded-xl px-2 py-1.5 focus:border-blue-500 focus:outline-none cursor-pointer max-w-[125px] truncate disabled:opacity-50"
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
                  class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold bg-violet-950/80 hover:bg-violet-900 text-violet-300 border border-violet-800 transition flex items-center gap-1 disabled:opacity-50 whitespace-nowrap"
                >
                  <Sparkles class="w-3.5 h-3.5 text-violet-400 shrink-0" />
                  <span>{{ isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص' }}</span>
                </button>

                <button
                  v-if="otherBusinesses.length > 0 && !isReadOnly"
                  type="button"
                  @click="openTransferModal"
                  class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold bg-indigo-950/80 hover:bg-indigo-900 text-indigo-300 border border-indigo-800 transition flex items-center gap-1 whitespace-nowrap"
                >
                  <ArrowLeftRight class="w-3.5 h-3.5 text-indigo-400 shrink-0" />
                  <span>تحويل</span>
                </button>

                <button
                  v-if="activeConv.status === 'open'"
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('closed')"
                  class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700/80 transition flex items-center gap-1 disabled:opacity-50"
                >
                  <Check class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                  <span>إغلاق</span>
                </button>
                <button
                  v-else
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('open')"
                  class="cursor-pointer px-2.5 py-1.5 rounded-xl text-[11px] font-semibold bg-emerald-950/80 hover:bg-emerald-900 text-emerald-300 border border-emerald-800 transition flex items-center gap-1 disabled:opacity-50"
                >
                  <RotateCcw class="w-3.5 h-3.5 shrink-0" />
                  <span>إعادة فتح</span>
                </button>

                <button
                  type="button"
                  @click="isConvListHidden = !isConvListHidden"
                  class="hidden md:flex p-1.5 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                >
                  <Maximize2 v-if="!isConvListHidden" class="w-4 h-4" />
                  <Minimize2 v-else class="w-4 h-4" />
                </button>
              </div>

              <!-- Mobile Compact Actions -->
              <div class="flex md:hidden items-center gap-1.5 shrink-0">
                <button
                  type="button"
                  :disabled="isTogglingAi || isReadOnly"
                  @click="toggleConversationAi"
                  class="p-1.5 rounded-lg border transition cursor-pointer disabled:opacity-50"
                  :class="!isConvAiEnabled(activeConv)
                    ? 'bg-slate-800 text-slate-400 border-slate-700'
                    : isConvAiPaused(activeConv)
                      ? 'bg-amber-950/80 text-amber-300 border-amber-700'
                      : 'bg-emerald-950/80 text-emerald-300 border-emerald-700'"
                >
                  <Bot class="w-4 h-4" />
                </button>

                <button
                  v-if="activeConv.status === 'open'"
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('closed')"
                  class="cursor-pointer px-2 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 text-slate-300 border border-slate-700 flex items-center gap-1 disabled:opacity-50"
                >
                  <Check class="w-3.5 h-3.5 text-emerald-400" />
                  <span class="text-[11px]">إغلاق</span>
                </button>
                <button
                  v-else
                  type="button"
                  :disabled="isReadOnly"
                  @click="updateStatus('open')"
                  class="cursor-pointer px-2 py-1.5 rounded-lg text-xs font-semibold bg-emerald-950 text-emerald-300 border border-emerald-800 flex items-center gap-1 disabled:opacity-50"
                >
                  <RotateCcw class="w-3.5 h-3.5" />
                  <span class="text-[11px]">فتح</span>
                </button>

                <div class="relative">
                  <button
                    type="button"
                    @click="isMobileActionsMenuOpen = !isMobileActionsMenuOpen"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer"
                  >
                    <MoreVertical class="w-5 h-5" />
                  </button>

                  <div v-if="isMobileActionsMenuOpen" class="fixed inset-0 z-30" @click="isMobileActionsMenuOpen = false"></div>

                  <div
                    v-if="isMobileActionsMenuOpen"
                    class="absolute end-0 top-full mt-2 w-60 rounded-2xl bg-slate-900 border border-slate-800 shadow-2xl p-2 z-40 space-y-2 text-xs"
                  >
                    <button
                      type="button"
                      :disabled="isTogglingAi || isReadOnly"
                      @click="toggleConversationAi(); isMobileActionsMenuOpen = false"
                      class="w-full flex items-center justify-between gap-2 p-2 rounded-xl text-start transition font-bold border disabled:opacity-50"
                      :class="!isConvAiEnabled(activeConv)
                        ? 'bg-slate-950 text-slate-300 border-slate-800'
                        : isConvAiPaused(activeConv)
                          ? 'bg-amber-950/60 text-amber-300 border-amber-800/60'
                          : 'bg-emerald-950/60 text-emerald-300 border-emerald-800/60'"
                    >
                      <span class="flex items-center gap-2">
                        <Bot class="w-4 h-4 shrink-0" />
                        <span>{{ !isConvAiEnabled(activeConv) ? 'تفعيل الرد الآلي' : isConvAiPaused(activeConv) ? 'استئناف AI فوراً' : 'إيقاف الرد الآلي' }}</span>
                      </span>
                    </button>

                    <div v-if="authStore.canViewAllConversations && teamMembers.length > 0" class="space-y-1">
                      <label class="text-[10px] font-bold text-slate-400 block px-1">إسناد لوكيل:</label>
                      <select
                        :value="activeConv.assigned_to || ''"
                        :disabled="isAssigning || isReadOnly"
                        @change="assignAgent($event.target.value); isMobileActionsMenuOpen = false"
                        class="w-full bg-slate-950 border border-slate-700 text-slate-200 text-xs rounded-xl px-2.5 py-1.5"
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
                      class="w-full flex items-center gap-2 p-2 rounded-xl text-start text-violet-300 hover:bg-violet-950/50 transition font-bold"
                    >
                      <Sparkles class="w-4 h-4 text-violet-400 shrink-0" />
                      <span>{{ isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص بالذكاء الاصطناعي' }}</span>
                    </button>

                    <button
                      v-if="otherBusinesses.length > 0 && !isReadOnly"
                      type="button"
                      @click="openTransferModal(); isMobileActionsMenuOpen = false"
                      class="w-full flex items-center gap-2 p-2 rounded-xl text-start text-indigo-300 hover:bg-indigo-950/50 transition font-bold"
                    >
                      <ArrowLeftRight class="w-4 h-4 text-indigo-400 shrink-0" />
                      <span>تحويل لمتجر آخر</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- Messages List -->
            <div ref="messagesContainer" class="flex-1 min-h-0 overflow-y-auto p-4 sm:p-6 space-y-4">
              <div v-if="isLoadingMessages" class="h-full flex items-center justify-center text-slate-500 text-xs gap-2">
                <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
                <span>جاري تحميل الرسائل...</span>
              </div>

              <div v-else-if="messages.length === 0" class="h-full flex items-center justify-center text-slate-500 text-xs">
                لا توجد رسائل سابقة. أرسل رسالتك للعميل بالأسفل.
              </div>

              <div v-if="hasOlderMessages && !isLoadingMessages" class="text-center pb-2">
                <button
                  type="button"
                  :disabled="isLoadingOlderMessages"
                  @click="loadOlderMessages"
                  class="cursor-pointer inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-[11px] font-semibold bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-800 transition disabled:opacity-50"
                >
                  <Loader2 v-if="isLoadingOlderMessages" class="w-3 h-3 animate-spin text-blue-400" />
                  <span>{{ isLoadingOlderMessages ? 'جاري التحميل...' : 'تحميل رسائل أقدم' }}</span>
                </button>
              </div>

              <div
                v-for="msg in messages"
                :key="msg.id"
                class="flex flex-col"
                :class="['agent', 'bot'].includes(msg.sender_type) ? 'items-end' : 'items-start'"
              >
                <span class="text-[10px] text-slate-500 mb-1 px-1">
                  {{
                    msg.sender_type === 'bot'
                      ? 'المساعد الآلي (Bot)'
                      : msg.sender_type === 'agent'
                        ? msg.sender_agent?.name || 'فريق الدعم'
                        : activeConv.contact?.name || 'العميل'
                  }}
                </span>

                <div
                  class="max-w-[85%] sm:max-w-lg rounded-2xl px-4 py-2.5 sm:py-3 text-xs leading-relaxed shadow-sm"
                  :class="['agent', 'bot'].includes(msg.sender_type)
                    ? msg.sender_type === 'bot'
                      ? 'bg-indigo-600 text-white rounded-tl-sm'
                      : 'bg-blue-600 text-white rounded-tl-sm'
                    : 'bg-slate-800/95 text-slate-100 border border-slate-700/80 rounded-tr-sm'"
                >
                  <div
                    v-if="isAttachmentExpired(msg)"
                    class="mb-2 px-3 py-2 rounded-xl border border-dashed border-white/20 bg-black/20 text-[11px] text-slate-300/80 italic"
                  >
                    تم حذف الوسائط تلقائياً بعد مرور 3 أيام
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'image')" class="mb-2">
                    <div
                      v-if="brokenImageIds[msg.id]"
                      class="px-3 py-2 rounded-xl bg-black/25 border border-white/15 text-[11px] text-slate-300 flex items-center gap-1.5"
                    >
                      <ImageIcon class="w-4 h-4 opacity-70" />
                      <span>تعذر تحميل الصورة</span>
                    </div>
                    <img
                      v-else
                      :src="getMediaUrl(msg, 'image')"
                      alt="صورة مرسلة"
                      class="max-w-[220px] sm:max-w-[280px] max-h-[260px] rounded-xl object-cover cursor-pointer hover:opacity-90 transition shadow-md border border-white/10"
                      loading="lazy"
                      @error="brokenImageIds[msg.id] = true"
                      @click="openImageModal(getMediaUrl(msg, 'image'))"
                    />
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'audio')" class="mb-2 w-[220px] sm:w-[260px]">
                    <div class="flex items-center gap-2.5 p-2 rounded-xl bg-black/30 border border-white/10">
                      <button
                        type="button"
                        @click="togglePlayAudio(msg.id, getMediaUrl(msg, 'audio'))"
                        class="cursor-pointer w-8 h-8 rounded-full bg-blue-500 hover:bg-blue-400 text-white flex items-center justify-center shrink-0 shadow transition"
                      >
                        <Pause v-if="currentPlayingAudioId === msg.id" class="w-4 h-4" />
                        <Play v-else class="w-4 h-4 ms-0.5" />
                      </button>
                      <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between text-[10px] opacity-80 mb-1 font-mono">
                          <span>تسجيل صوتي</span>
                          <span>{{ currentPlayingAudioId === msg.id ? currentAudioTime : '0:00' }}</span>
                        </div>
                        <div class="w-full bg-white/20 h-1.5 rounded-full overflow-hidden">
                          <div
                            class="bg-blue-400 h-full rounded-full transition-all duration-150"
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
                      class="max-w-[220px] sm:max-w-[280px] rounded-xl shadow-md border border-white/10"
                    ></video>
                  </div>

                  <div v-else-if="getMediaUrl(msg, 'document')" class="mb-2">
                    <button
                      type="button"
                      @click="openExternalUrl(getMediaUrl(msg, 'document'))"
                      class="w-full flex items-center gap-2.5 p-2.5 rounded-xl bg-black/25 hover:bg-black/35 border border-white/15 transition text-start cursor-pointer"
                    >
                      <FileText class="w-5 h-5 shrink-0 text-blue-300" />
                      <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold truncate">{{ getPrimaryAttachment(msg)?.file_name || 'مستند مرفق' }}</p>
                        <p v-if="getPrimaryAttachment(msg)?.file_size" class="text-[10px] opacity-75 font-mono">
                          {{ formatFileSize(getPrimaryAttachment(msg).file_size) }}
                        </p>
                      </div>
                      <Download class="w-4 h-4 shrink-0 opacity-80" />
                    </button>
                  </div>

                  <div v-if="msg.metadata?.transcript" class="mb-1.5 p-2 rounded-lg bg-black/20 border border-white/10 text-[11px] leading-relaxed">
                    <span class="font-bold opacity-80">النص المفرغ: </span>
                    <span>{{ msg.metadata.transcript }}</span>
                  </div>

                  <p v-if="msg.body && !isMediaOnlyPlaceholder(msg)" class="whitespace-pre-wrap">{{ msg.body }}</p>
                </div>

                <div class="flex items-center gap-1.5 text-[10px] text-slate-500 mt-1 px-1">
                  <span>{{ formatTime(msg.created_at) }}</span>
                  <template v-if="['agent', 'bot'].includes(msg.sender_type)">
                    <Clock v-if="msg.status === 'pending'" class="w-3 h-3 text-slate-400 animate-pulse" title="جاري الإرسال..." />
                    <span
                      v-else-if="msg.status === 'failed'"
                      class="inline-flex items-center gap-1 text-red-400 font-semibold"
                      :title="msg.metadata?.error || 'فشل الإرسال'"
                    >
                      <AlertCircle class="w-3 h-3" />
                      <span>فشل الإرسال</span>
                    </span>
                    <Check v-else-if="msg.status === 'sent'" class="w-3 h-3 text-slate-400" title="تم الإرسال" />
                    <CheckCheck v-else class="w-3 h-3 text-blue-400" title="تم التسليم" />
                  </template>
                </div>
              </div>
            </div>

            <!-- Message Composer -->
            <div class="shrink-0 p-3 sm:p-4 border-t border-slate-800 bg-slate-900/95 backdrop-blur space-y-2.5">
              <div
                v-if="isReadOnly"
                class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-amber-950/60 border border-amber-700/60 text-amber-200 text-xs"
              >
                <span>وضع القراءة فقط — اشتراكك غير نشط حالياً ولا يمكن إرسال ردود جديدة.</span>
                <router-link
                  v-if="authStore.isOwner"
                  :to="{ name: 'subscription.index' }"
                  class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[11px] transition shrink-0"
                >
                  تجديد الباقة
                </router-link>
              </div>

              <div v-if="selectedFile" class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-slate-950 border border-blue-500/40 text-xs">
                <div class="flex items-center gap-2.5 min-w-0">
                  <img
                    v-if="selectedFilePreviewUrl"
                    :src="selectedFilePreviewUrl"
                    alt="معاينة"
                    class="w-9 h-9 rounded-lg object-cover border border-slate-700 shrink-0"
                  />
                  <FileText v-else class="w-5 h-5 text-blue-400 shrink-0" />
                  <div class="min-w-0">
                    <p class="text-slate-200 font-semibold truncate">{{ selectedFile.name }}</p>
                    <p class="text-[10px] text-slate-400 font-mono">{{ formatFileSize(selectedFile.size) }}</p>
                  </div>
                </div>
                <button
                  type="button"
                  @click="clearSelectedFile"
                  class="p-1 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                >
                  <X class="w-4 h-4" />
                </button>
              </div>

              <div class="flex items-center justify-between gap-2 overflow-x-auto pb-1">
                <div v-if="quickReplies.length > 0" class="flex items-center gap-1.5 overflow-x-auto">
                  <span class="text-[11px] font-bold text-slate-400 shrink-0 flex items-center gap-1">
                    <Zap class="w-3 h-3 text-amber-400" />
                    <span class="hidden sm:inline">ردود سريعة:</span>
                  </span>
                  <button
                    v-for="qr in quickReplies"
                    :key="qr.id"
                    type="button"
                    :disabled="isReadOnly"
                    @click="insertQuickReply(qr.body)"
                    class="cursor-pointer text-[11px] px-2.5 py-1 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 whitespace-nowrap transition disabled:opacity-50"
                  >
                    {{ qr.title }}
                  </button>
                </div>
                <div v-else></div>

                <button
                  type="button"
                  :disabled="isSuggestingAi || isReadOnly"
                  @click="suggestAiReply"
                  class="cursor-pointer shrink-0 text-[11px] px-3 py-1 rounded-full bg-violet-600/20 hover:bg-violet-600/30 text-violet-300 border border-violet-500/30 flex items-center gap-1.5 transition disabled:opacity-50 font-semibold"
                >
                  <Sparkles class="w-3.5 h-3.5 text-violet-400" />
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
                  class="cursor-pointer h-10 sm:h-12 w-10 sm:w-12 rounded-xl bg-slate-950 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-800 flex items-center justify-center transition disabled:opacity-50 shrink-0"
                  title="إرفاق ملف (حتى 15MB)"
                >
                  <Paperclip class="w-4 h-4" />
                </button>

                <button
                  type="button"
                  :disabled="isSending || isReadOnly"
                  @click="triggerCameraCapture"
                  class="cursor-pointer h-10 sm:h-12 w-10 sm:w-12 rounded-xl bg-slate-950 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-800 flex items-center justify-center transition disabled:opacity-50 shrink-0"
                  title="التقاط أو اختيار صورة"
                >
                  <CameraIcon class="w-4 h-4" />
                </button>

                <textarea
                  v-model="messageText"
                  :disabled="isReadOnly"
                  @keydown.enter.exact.prevent="sendMessage"
                  rows="2"
                  placeholder="اكتب ردك هنا... (Enter للإرسال)"
                  class="flex-1 rounded-xl bg-slate-950 border border-slate-800 px-3.5 py-2 leading-relaxed min-h-[44px] text-xs text-white placeholder-slate-500 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 resize-none transition disabled:opacity-50"
                ></textarea>

                <button
                  type="submit"
                  :disabled="(!messageText.trim() && !selectedFile) || isSending || isReadOnly"
                  class="cursor-pointer h-10 sm:h-12 px-4 sm:px-6 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs flex items-center justify-center gap-1.5 sm:gap-2 transition disabled:opacity-50 shadow-sm shrink-0"
                >
                  <Loader2 v-if="isSending" class="w-3.5 h-3.5 animate-spin" />
                  <template v-else>
                    <span class="hidden sm:inline">إرسال</span>
                    <Send class="w-3.5 h-3.5" />
                  </template>
                </button>
              </form>
            </div>
          </template>
        </div>
      </div>

      <!-- Transfer Conversation Modal -->
      <div
        v-if="isTransferModalOpen"
        class="fixed inset-0 bg-black/75 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        @click.self="isTransferModalOpen = false"
      >
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-md p-6 shadow-2xl space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <div class="flex items-center gap-2">
              <ArrowLeftRight class="w-5 h-5 text-indigo-400" />
              <h3 class="text-sm font-bold text-white">تحويل المحادثة إلى متجر آخر</h3>
            </div>
            <button type="button" @click="isTransferModalOpen = false" class="p-1 rounded-lg text-slate-400 hover:text-white cursor-pointer">
              <X class="w-4 h-4" />
            </button>
          </div>
          <p class="text-xs text-slate-400 leading-relaxed">
            اختر المتجر الذي ترغب في تحويل هذه المحادثة إليه. ستنتقل المحادثة بجميع رسائلها فوراً:
          </p>
          <select
            v-model="selectedTargetBusinessId"
            class="w-full bg-slate-950 border border-slate-700 text-slate-100 text-xs rounded-xl p-3 focus:border-indigo-500 cursor-pointer"
          >
            <option v-for="ob in otherBusinesses" :key="ob.id" :value="ob.id">{{ ob.name }}</option>
          </select>
          <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-800">
            <button
              type="button"
              @click="isTransferModalOpen = false"
              class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer"
            >
              إلغاء
            </button>
            <button
              type="button"
              :disabled="isTransferring"
              @click="submitTransfer"
              class="px-4 py-2 rounded-xl text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white transition flex items-center gap-2 disabled:opacity-50 cursor-pointer"
            >
              <Loader2 v-if="isTransferring" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ isTransferring ? 'جاري التحويل...' : 'تأكيد التحويل' }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- AI Summary Modal -->
      <div
        v-if="isSummaryModalOpen"
        class="fixed inset-0 bg-black/75 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        @click.self="isSummaryModalOpen = false"
      >
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-lg p-6 shadow-2xl space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <div class="flex items-center gap-2">
              <Sparkles class="w-5 h-5 text-violet-400" />
              <h3 class="text-sm font-bold text-white">ملخص المحادثة بالذكاء الاصطناعي</h3>
            </div>
            <button type="button" @click="isSummaryModalOpen = false" class="p-1 rounded-lg text-slate-400 hover:text-white cursor-pointer">
              <X class="w-4 h-4" />
            </button>
          </div>
          <div class="bg-slate-950 border border-slate-800 rounded-xl p-4 text-xs text-slate-200 leading-relaxed whitespace-pre-wrap">
            {{ summaryText || 'لا يوجد ملخص متاح.' }}
          </div>
          <div class="flex items-center justify-end pt-2 border-t border-slate-800">
            <button
              type="button"
              @click="isSummaryModalOpen = false"
              class="px-4 py-2 rounded-xl text-xs font-semibold bg-violet-600 hover:bg-violet-500 text-white transition cursor-pointer"
            >
              إغلاق
            </button>
          </div>
        </div>
      </div>

      <!-- Image Lightbox Modal -->
      <div
        v-if="activeImageModalUrl"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-black/90 backdrop-blur-md"
        @click.self="closeImageModal"
      >
        <div class="relative max-w-4xl max-h-[92vh] overflow-hidden rounded-2xl bg-slate-900 border border-slate-800 shadow-2xl p-2.5 flex flex-col">
          <button
            type="button"
            @click="closeImageModal"
            class="absolute top-4 end-4 p-2 rounded-full bg-black/70 hover:bg-black text-white transition z-10 cursor-pointer"
          >
            <X class="w-5 h-5" />
          </button>
          <div class="flex-1 overflow-auto flex items-center justify-center">
            <img :src="activeImageModalUrl" alt="عرض الصورة بالحجم الكامل" class="max-w-full max-h-[80vh] object-contain rounded-xl select-none" />
          </div>
          <div class="pt-2 text-center">
            <button
              type="button"
              @click="openExternalUrl(activeImageModalUrl)"
              class="inline-flex items-center gap-1 text-xs text-blue-400 hover:text-blue-300 font-semibold cursor-pointer"
            >
              <span>فتح الصورة الأصلية</span>
            </button>
          </div>
        </div>
      </div>
    </AppShellLayout>
  </ion-page>
</template>
