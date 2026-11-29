<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import axios from 'axios';
import {
    Search,
    Send,
    CheckCircle2,
    Clock,
    User,
    Sparkles,
    MessageCircle,
    Paperclip,
    Filter,
    ChevronDown,
    Zap,
    CornerDownLeft,
    CheckCheck,
    Check,
    RotateCcw,
    Settings,
    X,
    Layers,
    MessageSquare,
    Camera,
    ChevronRight,
    SlidersHorizontal,
    ArrowLeftRight,
    Maximize2,
    Minimize2,
    Video,
    MoreVertical,
    Play,
    Pause,
    Volume2,
    ImageIcon,
    Bot,
    AlertCircle,
    FileText,
    Download,
    Loader2,
} from 'lucide-vue-next';

const props = defineProps({
    business: Object,
    otherBusinesses: {
        type: Array,
        default: () => [],
    },
    conversations: Array,
    conversationsPagination: {
        type: Object,
        default: () => ({ current_page: 1, last_page: 1, has_more: false, total: 0 }),
    },
    quickReplies: Array,
    activeConversationId: [String, Number],
    teamMembers: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const isReadOnly = computed(() => Boolean(page.props.subscription_state?.is_read_only));
const hasAiAddon = computed(() => Boolean(page.props.has_ai));

// Toast Notification State (replaces blocking native alert dialogs)
const toastMessage = ref('');
const toastType = ref('error'); // error | success | info
let toastTimer = null;
const showToast = (msg, type = 'error') => {
    toastMessage.value = msg;
    toastType.value = type;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastMessage.value = '';
    }, 4500);
};

// State
const conversationsList = ref([...(props.conversations || [])]);
const convPagination = ref({ ...(props.conversationsPagination || { current_page: 1, last_page: 1, has_more: false, total: (props.conversations || []).length }) });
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
const selectedPlatform = ref('all'); // all, whatsapp, facebook, instagram, telegram, tiktok
const selectedStatus = ref('all'); // all, open, closed
const isLoadingMessages = ref(false);
const isSending = ref(false);
const messagesContainer = ref(null);
const isFilterDrawerOpen = ref(false);
const isConvListHidden = ref(false);
const nowTimestamp = ref(Date.now());

// Attachment upload & broken media tracking
const attachmentInput = ref(null);
const selectedFile = ref(null);
const selectedFilePreviewUrl = ref(null);
const selectedFileType = ref(null);
const brokenImageIds = ref({});

// Synchronize state when switching active business or when conversations update
watch(() => props.business?.id, (newBusinessId, oldBusinessId) => {
    if (newBusinessId !== oldBusinessId) {
        unsubscribeEcho();
        subscribeEcho(newBusinessId);
        conversationsList.value = [...(props.conversations || [])];
        convPagination.value = { ...(props.conversationsPagination || { current_page: 1, last_page: 1, has_more: false, total: conversationsList.value.length }) };
        searchQuery.value = '';
        selectedPlatform.value = 'all';
        selectedStatus.value = 'all';
        clearSelectedFile();

        if (window.innerWidth >= 768 && conversationsList.value.length > 0) {
            selectConversation(conversationsList.value[0]);
        } else {
            activeConv.value = null;
            messages.value = [];
            hasOlderMessages.value = false;
            oldestMessageId.value = null;
        }
    }
});

watch(() => props.conversationsPagination, (nextPagination) => {
    if (nextPagination) {
        convPagination.value = { ...nextPagination };
    }
}, { deep: true });

watch(() => props.conversations, (newConversations) => {
    conversationsList.value = [...(newConversations || [])];
    if (activeConv.value) {
        const matching = conversationsList.value.find(c => c.id === activeConv.value.id);
        if (matching) {
            activeConv.value = matching;
        } else {
            if (window.innerWidth >= 768 && conversationsList.value.length > 0) {
                selectConversation(conversationsList.value[0]);
            } else {
                activeConv.value = null;
                messages.value = [];
            }
        }
    } else if (window.innerWidth >= 768 && conversationsList.value.length > 0) {
        selectConversation(conversationsList.value[0]);
    }
}, { deep: true });

// Platform Configuration
const platformList = [
    { id: 'all', name: 'جميع المنصات', icon: Layers, color: 'text-blue-400' },
    { id: 'whatsapp', name: 'واتساب', icon: MessageSquare, color: 'text-emerald-400' },
    { id: 'facebook', name: 'فيسبوك', icon: MessageCircle, color: 'text-blue-500' },
    { id: 'instagram', name: 'إنستجرام', icon: Camera, color: 'text-pink-400' },
    { id: 'telegram', name: 'تيليجرام', icon: Send, color: 'text-sky-400' },
    { id: 'tiktok', name: 'تيك توك', icon: Video, color: 'text-cyan-400' },
];

const statusOptions = [
    { id: 'all', label: 'الكل' },
    { id: 'open', label: 'مفتوحة' },
    { id: 'closed', label: 'مغلقة' },
];

const getPlatformName = (platform) => {
    switch (platform) {
        case 'whatsapp': return 'واتساب';
        case 'facebook': return 'فيسبوك';
        case 'instagram': return 'إنستجرام';
        case 'telegram': return 'تيليجرام';
        case 'tiktok': return 'تيك توك';
        default: return platform;
    }
};

const getPlatformBadgeColor = (platform) => {
    switch (platform) {
        case 'whatsapp': return 'bg-emerald-600 text-white';
        case 'facebook': return 'bg-blue-600 text-white';
        case 'instagram': return 'bg-pink-600 text-white';
        case 'telegram': return 'bg-sky-500 text-white';
        case 'tiktok': return 'bg-cyan-500 text-slate-950 font-bold';
        default: return 'bg-slate-700 text-white';
    }
};

const getPlatformCount = (platformId) => {
    if (platformId === 'all') return conversationsList.value.length;
    return conversationsList.value.filter(c => c.platform === platformId).length;
};

const formatTime = (dateStr) => {
    if (!dateStr) return '';
    try {
        return new Date(dateStr).toLocaleTimeString('ar-EG', {
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch {
        return '';
    }
};

// Media Attachment Helpers (Served securely via MediaController & 3-day TTL)
const activeImageModalUrl = ref(null);
const currentPlayingAudioId = ref(null);
const audioProgress = ref(0);
const currentAudioTime = ref('0:00');
let activeAudioElement = null;

const getPrimaryAttachment = (msg) => {
    if (msg?.attachments && msg.attachments.length > 0) {
        return msg.attachments[0];
    }
    return null;
};

const isAttachmentExpired = (msg) => {
    const att = getPrimaryAttachment(msg);
    return Boolean(att?.is_expired);
};

const getMediaUrl = (msg, expectedType) => {
    const att = getPrimaryAttachment(msg);
    if (att) {
        if (att.is_expired) {
            return null;
        }
        if (!expectedType || att.file_type === expectedType || msg.type === expectedType) {
            return att.url || att.file_path || null;
        }
    }
    if (msg?.metadata?.media_url) {
        if (!expectedType || msg.type === expectedType) {
            return msg.metadata.media_url;
        }
    }
    return null;
};

const isMediaOnlyPlaceholder = (msg) => {
    return ['[صورة]', '[تسجيل صوتي]', '[مقطع فيديو]', '[رسالة وسائط]', '[مستند]'].includes(msg.body)
        && (msg.type !== 'text' || Boolean(getPrimaryAttachment(msg)) || Boolean(getMediaUrl(msg)));
};

const formatFileSize = (bytes) => {
    if (!bytes || Number.isNaN(Number(bytes))) return '';
    const kb = Number(bytes) / 1024;
    if (kb < 1024) return `${Math.round(kb)} KB`;
    return `${(kb / 1024).toFixed(1)} MB`;
};

const openImageModal = (url) => {
    activeImageModalUrl.value = url;
};

const closeImageModal = () => {
    activeImageModalUrl.value = null;
};

const stopAudio = () => {
    if (activeAudioElement) {
        activeAudioElement.pause();
        activeAudioElement = null;
    }
    currentPlayingAudioId.value = null;
    audioProgress.value = 0;
    currentAudioTime.value = '0:00';
};

const togglePlayAudio = (msgId, audioUrl) => {
    if (!audioUrl) return;

    if (currentPlayingAudioId.value === msgId && activeAudioElement) {
        if (!activeAudioElement.paused) {
            activeAudioElement.pause();
            currentPlayingAudioId.value = null;
            return;
        }
    }

    stopAudio();

    currentPlayingAudioId.value = msgId;
    activeAudioElement = new Audio(audioUrl);
    activeAudioElement.play().catch(e => {
        console.warn('Audio play failed:', e);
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
};

// Per-Chat AI Status Helpers
const isConvAiPaused = (conv) => {
    if (!conv?.ai_paused_until) return false;
    return new Date(conv.ai_paused_until).getTime() > nowTimestamp.value;
};

const isConvAiEnabled = (conv) => {
    return conv?.ai_enabled !== false;
};

// Filtered Conversations
const filteredConversations = computed(() => {
    return conversationsList.value.filter(c => {
        const matchesPlatform = selectedPlatform.value === 'all' || c.platform === selectedPlatform.value;
        const matchesStatus = selectedStatus.value === 'all' || c.status === selectedStatus.value;
        const matchesSearch = !searchQuery.value ||
            c.contact?.name?.toLowerCase().includes(searchQuery.value.toLowerCase()) ||
            c.contact?.phone?.includes(searchQuery.value) ||
            c.latest_message?.body?.toLowerCase().includes(searchQuery.value.toLowerCase());

        return matchesPlatform && matchesStatus && matchesSearch;
    });
});

// Load more conversations (30 per page pagination)
const loadMoreConversations = async () => {
    if (isLoadingMoreConvs.value || !convPagination.value?.has_more) return;
    isLoadingMoreConvs.value = true;
    try {
        const nextPage = (convPagination.value.current_page || 1) + 1;
        const res = await axios.get(route('inbox.index'), {
            params: {
                page: nextPage,
                load_more: 1,
                platform: selectedPlatform.value !== 'all' ? selectedPlatform.value : undefined,
                status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
                search: searchQuery.value || undefined,
            },
        });
        const existingIds = new Set(conversationsList.value.map(c => c.id));
        const incoming = (res.data?.conversations || []).filter(c => !existingIds.has(c.id));
        conversationsList.value.push(...incoming);
        if (res.data?.pagination) {
            convPagination.value = res.data.pagination;
        }
    } catch (e) {
        console.error('Failed to load more conversations', e);
        showToast('تعذر تحميل المزيد من المحادثات.');
    } finally {
        isLoadingMoreConvs.value = false;
    }
};

let loadMessagesRequestId = 0;

// Select a conversation and load messages
const selectConversation = async (conv) => {
    const requestId = ++loadMessagesRequestId;
    activeConv.value = conv;
    isLoadingMessages.value = true;
    messages.value = [];
    hasOlderMessages.value = false;
    oldestMessageId.value = null;
    stopAudio();

    try {
        const res = await axios.get(route('inbox.messages', conv.id));
        if (requestId !== loadMessagesRequestId) return;
        messages.value = res.data.messages || [];
        hasOlderMessages.value = Boolean(res.data.has_more);
        oldestMessageId.value = res.data.oldest_id || (messages.value[0]?.id ?? null);
        if (res.data.conversation) {
            activeConv.value = res.data.conversation;
            const idx = conversationsList.value.findIndex(c => c.id === conv.id);
            if (idx !== -1) {
                conversationsList.value.splice(idx, 1, {
                    ...conversationsList.value[idx],
                    ...res.data.conversation,
                    unread_count: 0,
                });
            }
        } else {
            conv.unread_count = 0;
        }
        await scrollToBottom();
    } catch (e) {
        if (requestId === loadMessagesRequestId) {
            console.error('Failed to load messages', e);
            showToast('تعذر تحميل رسائل المحادثة.');
        }
    } finally {
        if (requestId === loadMessagesRequestId) {
            isLoadingMessages.value = false;
        }
    }
};

// Load older messages cursor pagination
const loadOlderMessages = async () => {
    if (!activeConv.value || !hasOlderMessages.value || !oldestMessageId.value || isLoadingOlderMessages.value) {
        return;
    }
    const targetConvId = activeConv.value.id;
    const container = messagesContainer.value;
    const prevScrollHeight = container ? container.scrollHeight : 0;
    isLoadingOlderMessages.value = true;

    try {
        const res = await axios.get(route('inbox.messages', targetConvId), {
            params: { before_id: oldestMessageId.value },
        });
        if (!activeConv.value || activeConv.value.id !== targetConvId) return;
        const older = res.data.messages || [];
        const existingIds = new Set(messages.value.map(m => m.id));
        const uniqueOlder = older.filter(m => !existingIds.has(m.id));
        messages.value = [...uniqueOlder, ...messages.value];
        hasOlderMessages.value = Boolean(res.data.has_more);
        oldestMessageId.value = res.data.oldest_id || (messages.value[0]?.id ?? oldestMessageId.value);
        await nextTick();
        if (container) {
            container.scrollTop = container.scrollHeight - prevScrollHeight;
        }
    } catch (e) {
        console.error('Failed to load older messages', e);
        showToast('تعذر تحميل الرسائل الأقدم.');
    } finally {
        isLoadingOlderMessages.value = false;
    }
};

// Return to conversations list on mobile
const backToList = () => {
    stopAudio();
    activeConv.value = null;
};

// File Upload Handlers
const triggerFilePicker = () => {
    if (isReadOnly.value || !attachmentInput.value) return;
    attachmentInput.value.click();
};

const clearSelectedFile = () => {
    if (selectedFilePreviewUrl.value) {
        URL.revokeObjectURL(selectedFilePreviewUrl.value);
    }
    selectedFile.value = null;
    selectedFilePreviewUrl.value = null;
    selectedFileType.value = null;
    if (attachmentInput.value) {
        attachmentInput.value.value = '';
    }
};

const handleFileSelect = (event) => {
    const file = event.target?.files?.[0];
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
};

// Send message (text and/or attachment)
const sendMessage = async () => {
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
        if (text) {
            formData.append('body', text);
        }
        if (fileToUpload) {
            formData.append('attachment', fileToUpload);
        }

        const res = await axios.post(route('inbox.send', activeConv.value.id), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (res.data.status === 'success') {
            clearSelectedFile();
            const existingIdx = messages.value.findIndex(m => m.id === res.data.message.id);
            if (existingIdx !== -1) {
                messages.value.splice(existingIdx, 1, res.data.message);
            } else {
                messages.value.push(res.data.message);
            }
            if (res.data.conversation) {
                activeConv.value = { ...activeConv.value, ...res.data.conversation };
            } else {
                activeConv.value.last_message_at = new Date().toISOString();
            }
            const listIdx = conversationsList.value.findIndex(c => c.id === activeConv.value.id);
            if (listIdx !== -1) {
                conversationsList.value.splice(listIdx, 1, {
                    ...conversationsList.value[listIdx],
                    ...(res.data.conversation || {}),
                    last_message_at: res.data.conversation?.last_message_at || new Date().toISOString(),
                    latest_message: { body: res.data.message.body },
                });
            }
            await scrollToBottom();
        }
    } catch (e) {
        console.error('Failed to send message', e);
        messageText.value = text;
        showToast(e.response?.data?.error || e.response?.data?.message || 'تعذر إرسال الرسالة. يرجى المحاولة مرة أخرى.', 'error');
    } finally {
        isSending.value = false;
    }
};

// Toggle Per-Chat AI Auto-Reply
const toggleConversationAi = async () => {
    if (!activeConv.value || isTogglingAi.value || isReadOnly.value) return;
    isTogglingAi.value = true;
    try {
        const paused = isConvAiPaused(activeConv.value);
        const currentlyEnabled = isConvAiEnabled(activeConv.value);
        const targetState = paused ? true : !currentlyEnabled;
        const res = await axios.patch(route('inbox.ai-toggle', activeConv.value.id), {
            ai_enabled: targetState,
        });
        if (res.data?.conversation) {
            activeConv.value = { ...activeConv.value, ...res.data.conversation };
            const idx = conversationsList.value.findIndex(c => c.id === activeConv.value.id);
            if (idx !== -1) {
                conversationsList.value.splice(idx, 1, {
                    ...conversationsList.value[idx],
                    ...res.data.conversation,
                });
            }
        }
        showToast(
            targetState ? 'تم تفعيل الرد الآلي لهذه المحادثة.' : 'تم إيقاف الرد الآلي لهذه المحادثة.',
            'success'
        );
    } catch (e) {
        console.error('Failed to toggle AI', e);
        showToast(e.response?.data?.error || 'تعذر تغيير حالة الذكاء الاصطناعي.', 'error');
    } finally {
        isTogglingAi.value = false;
    }
};

// Insert quick reply
const insertQuickReply = (body) => {
    messageText.value = body;
};

// AI Suggestion & Summary State
const isSuggestingAi = ref(false);
const isSummarizingAi = ref(false);
const isSummaryModalOpen = ref(false);
const summaryText = ref('');

const suggestAiReply = async () => {
    if (!activeConv.value || isSuggestingAi.value || isReadOnly.value) return;
    try {
        isSuggestingAi.value = true;
        const res = await axios.post(route('inbox.ai-suggest', activeConv.value.id));
        if (res.data?.suggestion) {
            messageText.value = res.data.suggestion;
        }
    } catch (e) {
        console.error('Failed to get AI suggestion', e);
        showToast(e.response?.data?.error || 'تعذر الحصول على اقتراح ذكي.', 'error');
    } finally {
        isSuggestingAi.value = false;
    }
};

const summarizeConversation = async () => {
    if (!activeConv.value || isSummarizingAi.value) return;
    try {
        isSummarizingAi.value = true;
        const res = await axios.post(route('inbox.summarize', activeConv.value.id));
        if (res.data?.summary) {
            summaryText.value = res.data.summary;
            isSummaryModalOpen.value = true;
        }
    } catch (e) {
        console.error('Failed to summarize conversation', e);
        showToast(e.response?.data?.error || 'تعذر تلخيص المحادثة.', 'error');
    } finally {
        isSummarizingAi.value = false;
    }
};

// Toggle status (open / closed)
const updateStatus = async (status) => {
    if (!activeConv.value) return;
    try {
        await axios.patch(route('inbox.status', activeConv.value.id), { status });
        activeConv.value.status = status;
    } catch (e) {
        console.error('Failed to update status', e);
    }
};

// Assign conversation to agent
const isAssigning = ref(false);
const assignAgent = async (agentId) => {
    if (!activeConv.value) return;
    try {
        isAssigning.value = true;
        const res = await axios.patch(route('inbox.assign', activeConv.value.id), {
            assigned_to: agentId ? parseInt(agentId) : null,
        });
        if (res.data?.conversation) {
            activeConv.value.assigned_to = res.data.conversation.assigned_to;
            activeConv.value.assigned_agent = res.data.conversation.assigned_agent;
            const idx = conversationsList.value.findIndex(c => c.id === activeConv.value.id);
            if (idx !== -1) {
                conversationsList.value[idx].assigned_to = res.data.conversation.assigned_to;
                conversationsList.value[idx].assigned_agent = res.data.conversation.assigned_agent;
            }
        }
    } catch (e) {
        console.error('Failed to assign agent', e);
    } finally {
        isAssigning.value = false;
    }
};

const openTransferModal = () => {
    if (props.otherBusinesses && props.otherBusinesses.length > 0) {
        selectedTargetBusinessId.value = props.otherBusinesses[0].id;
        isTransferModalOpen.value = true;
    }
};

const submitTransfer = async () => {
    if (!activeConv.value || !selectedTargetBusinessId.value) return;

    isTransferring.value = true;
    try {
        const res = await axios.post(route('inbox.transfer', activeConv.value.id), {
            target_business_id: selectedTargetBusinessId.value,
        });

        if (res.data?.status === 'success') {
            const convId = activeConv.value.id;
            conversationsList.value = conversationsList.value.filter(c => c.id !== convId);
            activeConv.value = null;
            messages.value = [];
            isTransferModalOpen.value = false;
        }
    } catch (e) {
        console.error('Failed to transfer conversation', e);
        showToast(e.response?.data?.message || 'حدث خطأ أثناء تحويل المحادثة.', 'error');
    } finally {
        isTransferring.value = false;
    }
};

const scrollToBottom = async () => {
    await nextTick();
    if (messagesContainer.value) {
        messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
    }
};

let pollingInterval = null;
let nowClockInterval = null;
let activeEchoChannel = null;

const getEchoChannelName = (businessId) => {
    const canViewAll = Boolean(page.props.auth?.can_view_all_conversations);
    const userId = page.props.auth?.user?.id;
    if (canViewAll || !userId) {
        return `business.${businessId}`;
    }
    return `business.${businessId}.agent.${userId}`;
};

const subscribeEcho = (businessId) => {
    if (!window.Echo || !businessId) return;

    const channelName = getEchoChannelName(businessId);
    if (activeEchoChannel && activeEchoChannel !== channelName) {
        window.Echo.leave(activeEchoChannel);
    }
    activeEchoChannel = channelName;

    window.Echo.private(channelName)
        .listen('.message.sent', (data) => {
            // Upsert message in active conversation (handles status & Whisper transcript updates)
            if (activeConv.value && activeConv.value.id === data.conversation_id) {
                const existingIdx = messages.value.findIndex(m => m.id === data.message.id);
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

            // Update conversation list card
            const idx = conversationsList.value.findIndex(c => c.id === data.conversation_id);
            if (idx !== -1) {
                const conv = { ...conversationsList.value[idx], ...(data.conversation || {}) };
                conv.last_message_at = data.conversation?.last_message_at || conv.last_message_at;
                conv.unread_count = activeConv.value?.id === data.conversation_id
                    ? 0
                    : (conv.unread_count || 0) + (data.message.sender_type === 'contact' ? 1 : 0);
                conv.latest_message = { body: data.message.body };
                conversationsList.value.splice(idx, 1, conv);
                conversationsList.value.sort((a, b) => new Date(b.last_message_at) - new Date(a.last_message_at));
            } else if (data.message.sender_type === 'contact' || data.conversation) {
                const newConv = {
                    ...(data.conversation || {}),
                    id: data.conversation_id,
                    latest_message: { body: data.message.body },
                    unread_count: activeConv.value?.id === data.conversation_id ? 0 : 1,
                };
                conversationsList.value.unshift(newConv);
            }

            // Browser notification for inbound customer messages when tab is hidden
            if (data.message.sender_type === 'contact' && document.hidden) {
                if (window.Notification && Notification.permission === 'granted') {
                    new Notification('رسالة جديدة', { body: data.message.body });
                }
            }
        })
        .listen('.conversation.updated', (data) => {
            const idx = conversationsList.value.findIndex(c => c.id === data.conversation.id);
            if (idx !== -1) {
                conversationsList.value.splice(idx, 1, { ...conversationsList.value[idx], ...data.conversation });
            }
            if (activeConv.value?.id === data.conversation.id) {
                activeConv.value = { ...activeConv.value, ...data.conversation };
            }
        });
};

const unsubscribeEcho = () => {
    if (window.Echo && activeEchoChannel) {
        window.Echo.leave(activeEchoChannel);
        activeEchoChannel = null;
    }
};

// On Mounted
onMounted(() => {
    if (props.activeConversationId) {
        const found = conversationsList.value.find(c => c.id == props.activeConversationId);
        if (found) selectConversation(found);
    } else if (window.innerWidth >= 768 && conversationsList.value.length > 0) {
        // On desktop/tablet auto-select first conversation, but on mobile stay on list
        selectConversation(conversationsList.value[0]);
    }

    if (props.business?.id) {
        subscribeEcho(props.business.id);
    }

    // Request notification permission
    if (typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'default') {
        Notification.requestPermission();
    }

    nowClockInterval = setInterval(() => {
        nowTimestamp.value = Date.now();
    }, 30000);

    // Polling fallback every 30 seconds when Echo disconnects
    pollingInterval = setInterval(() => {
        if (window.Echo?.connector?.socket?.readyState !== 1) {
            router.reload({
                only: ['conversations', 'conversationsPagination'],
                preserveState: true,
                preserveScroll: true,
            });
        }
    }, 30000);
});

onUnmounted(() => {
    unsubscribeEcho();
    stopAudio();
    clearSelectedFile();
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    if (nowClockInterval) {
        clearInterval(nowClockInterval);
    }
    if (pollingInterval) {
        clearInterval(pollingInterval);
    }
});
</script>

<template>
    <Head :title="`صندوق الوارد الموحد - ${business.name}`" />

    <AuthenticatedLayout :fullHeight="true">
        <!-- Main Inbox Container (strictly fills remaining viewport height) -->
        <div class="h-full flex flex-1 overflow-hidden bg-slate-950 text-slate-100 relative">

            <!-- Floating Toast Notification -->
            <transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0 -translate-y-2"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-2"
            >
                <div
                    v-if="toastMessage"
                    class="fixed top-16 left-1/2 -translate-x-1/2 z-50 max-w-md w-[calc(100%-2rem)] px-4 py-3 rounded-2xl border shadow-2xl flex items-center justify-between gap-3 text-xs font-semibold backdrop-blur-md"
                    :class="toastType === 'success'
                        ? 'bg-emerald-950/95 border-emerald-700 text-emerald-200'
                        : 'bg-red-950/95 border-red-700 text-red-200'"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <AlertCircle v-if="toastType === 'error'" class="w-4 h-4 shrink-0 text-red-400" />
                        <CheckCircle2 v-else class="w-4 h-4 shrink-0 text-emerald-400" />
                        <span class="truncate">{{ toastMessage }}</span>
                    </div>
                    <button @click="toastMessage = ''" class="p-1 rounded-lg hover:bg-white/10 transition cursor-pointer shrink-0">
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
            </transition>

            <!-- ============================================================== -->
            <!-- CONVERSATIONS LIST & FILTERS COLUMN (Unified Single Column) -->
            <!-- Desktop: w-80/w-88 | Mobile: Full width if no activeConv, hidden if activeConv -->
            <!-- ============================================================== -->
            <div
                class="flex-col border-l border-slate-800 bg-slate-900/60 shrink-0 transition-all duration-200 select-none"
                :class="[
                    isConvListHidden ? 'hidden' : '',
                    activeConv ? 'hidden md:flex md:w-72 xl:w-80' : 'flex w-full md:w-72 xl:w-80'
                ]"
            >
                <!-- Unified Header: Title, Shortcuts, Search, Platform Tabs & Status -->
                <div class="p-3 sm:p-3.5 border-b border-slate-800 shrink-0 space-y-2.5 bg-slate-900/90">
                    <!-- Top Title & Quick Settings -->
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-white tracking-wide">صندوق المحادثات</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold bg-blue-500/15 text-blue-400 border border-blue-500/20">
                                {{ convPagination?.total > conversationsList.length ? `${filteredConversations.length} / ${convPagination.total}` : filteredConversations.length }}
                            </span>
                        </div>

                        <!-- Settings & Links -->
                        <div class="flex items-center gap-1" v-if="$page.props.auth.can_manage_channels">
                            <Link
                                :href="route('ai-settings.show', business.id)"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-violet-300 hover:bg-slate-800 transition cursor-pointer"
                                title="إعدادات المساعد الذكي"
                            >
                                <Sparkles class="w-3.5 h-3.5 text-violet-400" />
                            </Link>
                            <Link
                                :href="route('channels.index', business.id)"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-200 hover:bg-slate-800 transition cursor-pointer"
                                title="إعدادات القنوات"
                            >
                                <Settings class="w-3.5 h-3.5" />
                            </Link>
                        </div>
                    </div>

                    <!-- Search Input Box -->
                    <div class="relative">
                        <input
                            id="inbox-search-input"
                            v-model="searchQuery"
                            type="text"
                            placeholder="بحث بالاسم أو رقم الهاتف..."
                            class="w-full pe-8 ps-8 py-2 rounded-xl text-xs bg-slate-950 border border-slate-800 text-slate-200 placeholder-slate-500 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 transition"
                        />
                        <Search class="w-3.5 h-3.5 text-slate-500 absolute start-2.5 top-2.5 pointer-events-none" />
                        <button
                            v-if="searchQuery"
                            @click="searchQuery = ''"
                            class="cursor-pointer absolute end-2.5 top-2 text-slate-500 hover:text-slate-300 p-0.5"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <!-- Platform Filter Tabs (Unified wrap layout with icons & badges) -->
                    <div class="flex flex-wrap items-center gap-1 pb-0.5 pt-0.5">
                        <button
                            v-for="p in platformList"
                            :key="p.id"
                            @click="selectedPlatform = p.id"
                            class="cursor-pointer shrink-0 px-2 py-1 rounded-lg text-[11px] font-semibold transition flex items-center gap-1 whitespace-nowrap"
                            :class="selectedPlatform === p.id
                                ? 'bg-blue-600 text-white font-bold shadow-sm'
                                : 'bg-slate-950/80 text-slate-400 hover:bg-slate-800 hover:text-slate-200 border border-slate-800/80'"
                        >
                            <component
                                :is="p.icon"
                                class="w-3.5 h-3.5"
                                :class="selectedPlatform === p.id ? 'text-white' : p.color"
                            />
                            <span>{{ p.name }}</span>
                            <span
                                class="text-[10px] font-mono px-1 rounded-full"
                                :class="selectedPlatform === p.id ? 'bg-white/20 text-white font-bold' : 'opacity-70'"
                            >
                                {{ getPlatformCount(p.id) }}
                            </span>
                        </button>
                    </div>

                    <!-- Status Filter Segmented Buttons (All / Open / Closed) -->
                    <div class="grid grid-cols-3 gap-1 p-0.5 bg-slate-950 rounded-lg border border-slate-800/80">
                        <button
                            v-for="s in statusOptions"
                            :key="s.id"
                            @click="selectedStatus = s.id"
                            class="cursor-pointer py-1 text-center text-[11px] font-semibold rounded-md transition"
                            :class="selectedStatus === s.id ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-slate-400 hover:text-slate-200'"
                        >
                            {{ s.label }}
                        </button>
                    </div>
                </div>

                <!-- Scrollable Conversations List -->
                <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-800/40 p-2 space-y-1">
                    <div
                        v-if="filteredConversations.length === 0"
                        class="p-8 text-center text-slate-500 text-xs"
                    >
                        لا توجد محادثات مطابقة للشروط المحددة.
                    </div>

                    <div
                        v-for="conv in filteredConversations"
                        :key="conv.id"
                        @click="selectConversation(conv)"
                        class="p-3.5 rounded-xl transition cursor-pointer flex items-start gap-3 select-none active:scale-[0.99]"
                        :class="[
                            activeConv?.id === conv.id
                                ? 'bg-slate-800/95 border border-blue-500/50 shadow-sm'
                                : 'hover:bg-slate-800/40 border border-transparent'
                        ]"
                    >
                        <!-- Avatar with Platform Badge -->
                        <div class="relative shrink-0">
                            <div
                                class="w-11 h-11 rounded-full flex items-center justify-center font-bold text-sm"
                                :class="activeConv?.id === conv.id ? 'bg-blue-600/20 text-blue-400 border border-blue-500/40' : 'bg-slate-800 text-slate-300 border border-slate-700'"
                            >
                                {{ conv.contact?.name ? conv.contact.name.charAt(0).toUpperCase() : 'ع' }}
                            </div>
                            <!-- Small platform badge -->
                            <div
                                class="absolute -bottom-0.5 -start-0.5 w-4 h-4 rounded-full flex items-center justify-center text-[9px] font-bold shadow-sm"
                                :class="getPlatformBadgeColor(conv.platform)"
                            >
                                {{ conv.platform.charAt(0).toUpperCase() }}
                            </div>
                        </div>

                        <!-- Content Layout: 2 distinct rows without collisions -->
                        <div class="flex-1 min-w-0">
                            <!-- Row 1: Name + Time -->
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

                            <!-- Row 2: Message preview + Unread Badge -->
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

                    <!-- Pagination Load More Conversations -->
                    <div v-if="convPagination?.has_more" class="pt-2 pb-1 text-center">
                        <button
                            type="button"
                            @click="loadMoreConversations"
                            :disabled="isLoadingMoreConvs"
                            class="cursor-pointer w-full py-2 px-3 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700/80 transition flex items-center justify-center gap-2 disabled:opacity-50"
                        >
                            <Loader2 v-if="isLoadingMoreConvs" class="w-3.5 h-3.5 animate-spin text-blue-400" />
                            <span>{{ isLoadingMoreConvs ? 'جاري التحميل...' : 'تحميل المزيد من المحادثات' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- 4. ACTIVE CHAT & MESSAGES COLUMN -->
            <!-- Desktop: flex-1 | Mobile: Full width if activeConv, hidden if !activeConv -->
            <!-- ============================================================== -->
            <div
                class="flex-col min-w-0 bg-slate-950"
                :class="[
                    activeConv ? 'flex flex-1 w-full' : 'hidden md:flex md:flex-1 md:items-center md:justify-center'
                ]"
            >
                <!-- Desktop Empty State when no conversation selected -->
                <div v-if="!activeConv" class="text-center p-8 text-slate-500 text-xs">
                    <MessageSquare class="w-12 h-12 mx-auto mb-3 text-slate-700 opacity-60" />
                    <p class="font-medium text-slate-400 mb-1">لم يتم اختيار محادثة</p>
                    <p>اختر محادثة من القائمة لعرض الرسائل والتواصل مع العميل</p>
                </div>

                <!-- Active Chat Flow -->
                <template v-else>
                    <!-- Chat Header -->
                    <div class="min-h-16 px-3 sm:px-4 py-2 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 bg-slate-900/80 backdrop-blur shrink-0 relative">
                        <!-- Contact Info (Left / Start) -->
                        <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                            <!-- Mobile Back Button to return to list -->
                            <button
                                @click="backToList"
                                class="md:hidden p-1.5 -ms-1 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                                title="الرجوع لقائمة المحادثات"
                            >
                                <ChevronRight class="w-5 h-5" />
                            </button>

                            <!-- Desktop Restore List Button when list is hidden -->
                            <button
                                v-if="isConvListHidden"
                                @click="isConvListHidden = false"
                                class="hidden md:flex p-2 -ms-1.5 rounded-xl text-blue-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                                title="إظهار قائمة المحادثات"
                            >
                                <ChevronRight class="w-5 h-5" />
                            </button>

                            <!-- Avatar -->
                            <div class="relative shrink-0">
                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-slate-200 text-xs sm:text-sm">
                                    {{ activeConv.contact?.name ? activeConv.contact.name.charAt(0).toUpperCase() : 'ع' }}
                                </div>
                                <div
                                    class="absolute -bottom-0.5 -start-0.5 w-3.5 h-3.5 rounded-full flex items-center justify-center text-[8px] font-bold ring-2 ring-slate-900"
                                    :class="getPlatformBadgeColor(activeConv.platform)"
                                >
                                    {{ activeConv.platform.charAt(0).toUpperCase() }}
                                </div>
                            </div>

                            <!-- Name & Meta -->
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

                        <!-- Desktop Actions (md and up) -->
                        <div class="hidden md:flex items-center gap-1.5 flex-wrap justify-end min-w-0 max-w-full">
                            <!-- Per-Chat AI Auto-Reply Toggle -->
                            <button
                                type="button"
                                @click="toggleConversationAi"
                                :disabled="isTogglingAi || isReadOnly"
                                class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold border transition flex items-center gap-1.5 whitespace-nowrap disabled:opacity-50"
                                :class="!isConvAiEnabled(activeConv)
                                    ? 'bg-slate-800/90 hover:bg-slate-800 text-slate-400 border-slate-700'
                                    : (isConvAiPaused(activeConv)
                                        ? 'bg-amber-950/70 hover:bg-amber-900/70 text-amber-300 border-amber-700/70'
                                        : 'bg-emerald-950/70 hover:bg-emerald-900/70 text-emerald-300 border-emerald-700/70')"
                                :title="!isConvAiEnabled(activeConv) ? 'تفعيل الرد الآلي لهذه المحادثة' : (isConvAiPaused(activeConv) ? 'الرد الآلي متوقف مؤقتاً (تدخل بشري) — اضغط للاستئناف' : 'إيقاف الرد الآلي لهذه المحادثة')"
                            >
                                <Bot class="w-3.5 h-3.5 shrink-0" />
                                <span>
                                    {{ !isConvAiEnabled(activeConv) ? 'AI معطّل' : (isConvAiPaused(activeConv) ? 'AI متوقف (بشري)' : 'AI مفعّل') }}
                                </span>
                            </button>

                            <!-- Assign Agent Selector -->
                            <div v-if="$page.props.auth.can_view_all_conversations && teamMembers.length > 0" class="flex items-center gap-1">
                                <span class="hidden 2xl:inline text-[11px] text-slate-400 font-semibold">إسناد:</span>
                                <select
                                    :value="activeConv.assigned_to || ''"
                                    @change="assignAgent($event.target.value)"
                                    :disabled="isAssigning || isReadOnly"
                                    class="bg-slate-950/90 border border-slate-700 text-slate-200 text-[11px] rounded-xl px-2 py-1.5 focus:border-blue-500 focus:outline-none cursor-pointer max-w-[125px] truncate disabled:opacity-50"
                                >
                                    <option value="">غير مسندة</option>
                                    <option v-for="tm in teamMembers" :key="tm.id" :value="tm.id">
                                        {{ tm.name }} ({{ tm.role === 'admin' ? 'مسؤول' : tm.role === 'supervisor' ? 'مشرف' : 'وكيل' }})
                                    </option>
                                </select>
                            </div>
                            <div v-else-if="activeConv.assigned_agent" class="text-[11px] px-2.5 py-1 rounded-xl bg-purple-950/60 text-purple-300 border border-purple-800/60 whitespace-nowrap">
                                <span>المسند: {{ activeConv.assigned_agent.name }}</span>
                            </div>

                            <!-- Summarize Button -->
                            <button
                                @click="summarizeConversation"
                                :disabled="isSummarizingAi"
                                class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold bg-violet-950/80 hover:bg-violet-900 text-violet-300 border border-violet-800 transition flex items-center gap-1 disabled:opacity-50 whitespace-nowrap"
                                title="تلخيص المحادثة بالذكاء الاصطناعي"
                            >
                                <Sparkles class="w-3.5 h-3.5 text-violet-400 shrink-0" />
                                <span>{{ isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص' }}</span>
                            </button>

                            <!-- Transfer button -->
                            <button
                                v-if="otherBusinesses && otherBusinesses.length > 0 && !isReadOnly"
                                @click="openTransferModal"
                                class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold bg-indigo-950/80 hover:bg-indigo-900 text-indigo-300 border border-indigo-800 transition flex items-center gap-1 whitespace-nowrap"
                                title="تحويل المحادثة لمتجر آخر"
                            >
                                <ArrowLeftRight class="w-3.5 h-3.5 text-indigo-400 shrink-0" />
                                <span class="hidden 2xl:inline">تحويل المتجر</span>
                                <span class="2xl:hidden">تحويل</span>
                            </button>

                            <button
                                v-if="activeConv.status === 'open'"
                                @click="updateStatus('closed')"
                                :disabled="isReadOnly"
                                class="cursor-pointer px-2 py-1.5 rounded-xl text-[11px] font-semibold bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700/80 transition flex items-center gap-1 whitespace-nowrap disabled:opacity-50"
                            >
                                <Check class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                <span class="hidden 2xl:inline">إغلاق المحادثة</span>
                                <span class="2xl:hidden">إغلاق</span>
                            </button>
                            <button
                                v-else
                                @click="updateStatus('open')"
                                :disabled="isReadOnly"
                                class="cursor-pointer px-2.5 py-1.5 rounded-xl text-[11px] font-semibold bg-emerald-950/80 hover:bg-emerald-900 text-emerald-300 border border-emerald-800 transition flex items-center gap-1 disabled:opacity-50 whitespace-nowrap"
                            >
                                <RotateCcw class="w-3.5 h-3.5 shrink-0" />
                                <span>إعادة فتح</span>
                            </button>

                            <!-- Expand / Fullscreen Chat Box Toggle -->
                            <button
                                type="button"
                                @click="isConvListHidden = !isConvListHidden"
                                class="hidden md:flex p-1.5 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0"
                                :title="isConvListHidden ? 'إظهار قائمة المحادثات' : 'تكبير مساحة المحادثة'"
                            >
                                <Maximize2 v-if="!isConvListHidden" class="w-4 h-4" />
                                <Minimize2 v-else class="w-4 h-4" />
                            </button>
                        </div>

                        <!-- Mobile Compact Actions (< md) -->
                        <div class="flex md:hidden items-center gap-1.5 shrink-0">
                            <!-- Compact Mobile Per-Chat AI Toggle -->
                            <button
                                type="button"
                                @click="toggleConversationAi"
                                :disabled="isTogglingAi || isReadOnly"
                                class="p-1.5 rounded-lg border transition cursor-pointer disabled:opacity-50"
                                :class="!isConvAiEnabled(activeConv)
                                    ? 'bg-slate-800 text-slate-400 border-slate-700'
                                    : (isConvAiPaused(activeConv)
                                        ? 'bg-amber-950/80 text-amber-300 border-amber-700'
                                        : 'bg-emerald-950/80 text-emerald-300 border-emerald-700')"
                                :title="!isConvAiEnabled(activeConv) ? 'AI معطّل' : (isConvAiPaused(activeConv) ? 'AI متوقف مؤقتاً' : 'AI مفعّل')"
                            >
                                <Bot class="w-4 h-4" />
                            </button>

                            <!-- Mobile Close / Open Status Toggle Button -->
                            <button
                                v-if="activeConv.status === 'open'"
                                @click="updateStatus('closed')"
                                :disabled="isReadOnly"
                                class="cursor-pointer px-2 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 text-slate-300 border border-slate-700 flex items-center gap-1 disabled:opacity-50"
                                title="إغلاق المحادثة"
                            >
                                <Check class="w-3.5 h-3.5 text-emerald-400" />
                                <span class="text-[11px]">إغلاق</span>
                            </button>
                            <button
                                v-else
                                @click="updateStatus('open')"
                                :disabled="isReadOnly"
                                class="cursor-pointer px-2 py-1.5 rounded-lg text-xs font-semibold bg-emerald-950 text-emerald-300 border border-emerald-800 flex items-center gap-1 disabled:opacity-50"
                                title="إعادة فتح المحادثة"
                            >
                                <RotateCcw class="w-3.5 h-3.5" />
                                <span class="text-[11px]">فتح</span>
                            </button>

                            <!-- Mobile Kebab Menu Button -->
                            <div class="relative">
                                <button
                                    type="button"
                                    @click="isMobileActionsMenuOpen = !isMobileActionsMenuOpen"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer"
                                    title="المزيد من الإجراءات"
                                >
                                    <MoreVertical class="w-5 h-5" />
                                </button>

                                <!-- Mobile Kebab Backdrop -->
                                <div
                                    v-if="isMobileActionsMenuOpen"
                                    class="fixed inset-0 z-30"
                                    @click="isMobileActionsMenuOpen = false"
                                ></div>

                                <!-- Mobile Kebab Popover Menu -->
                                <div
                                    v-if="isMobileActionsMenuOpen"
                                    class="absolute end-0 top-full mt-2 w-60 rounded-2xl bg-slate-900 border border-slate-800 shadow-2xl p-2 z-40 space-y-2 text-xs"
                                >
                                    <!-- Per-Chat AI Toggle inside Kebab -->
                                    <button
                                        type="button"
                                        @click="toggleConversationAi(); isMobileActionsMenuOpen = false;"
                                        :disabled="isTogglingAi || isReadOnly"
                                        class="w-full flex items-center justify-between gap-2 p-2 rounded-xl text-start transition font-bold border disabled:opacity-50"
                                        :class="!isConvAiEnabled(activeConv)
                                            ? 'bg-slate-950 text-slate-300 border-slate-800'
                                            : (isConvAiPaused(activeConv)
                                                ? 'bg-amber-950/60 text-amber-300 border-amber-800/60'
                                                : 'bg-emerald-950/60 text-emerald-300 border-emerald-800/60')"
                                    >
                                        <span class="flex items-center gap-2">
                                            <Bot class="w-4 h-4 shrink-0" />
                                            <span>{{ !isConvAiEnabled(activeConv) ? 'تفعيل الرد الآلي (AI)' : (isConvAiPaused(activeConv) ? 'استئناف AI فوراً' : 'إيقاف الرد الآلي') }}</span>
                                        </span>
                                        <span class="text-[10px] opacity-80">
                                            {{ !isConvAiEnabled(activeConv) ? 'معطّل' : (isConvAiPaused(activeConv) ? 'مؤقت' : 'نشط') }}
                                        </span>
                                    </button>

                                    <!-- Agent Assignment -->
                                    <div v-if="$page.props.auth.can_view_all_conversations && teamMembers.length > 0" class="space-y-1">
                                        <label class="text-[10px] font-bold text-slate-400 block px-1">إسناد المحادثة لوكيل:</label>
                                        <select
                                            :value="activeConv.assigned_to || ''"
                                            @change="assignAgent($event.target.value); isMobileActionsMenuOpen = false;"
                                            :disabled="isAssigning || isReadOnly"
                                            class="w-full bg-slate-950 border border-slate-700 text-slate-200 text-xs rounded-xl px-2.5 py-1.5 focus:border-blue-500 focus:outline-none disabled:opacity-50"
                                        >
                                            <option value="">غير مسندة</option>
                                            <option v-for="tm in teamMembers" :key="tm.id" :value="tm.id">
                                                {{ tm.name }} ({{ tm.role === 'admin' ? 'مسؤول' : tm.role === 'supervisor' ? 'مشرف' : 'وكيل' }})
                                            </option>
                                        </select>
                                    </div>

                                    <!-- Summarize AI -->
                                    <button
                                        type="button"
                                        @click="summarizeConversation(); isMobileActionsMenuOpen = false;"
                                        :disabled="isSummarizingAi"
                                        class="w-full flex items-center gap-2 p-2 rounded-xl text-start text-violet-300 hover:bg-violet-950/50 transition font-bold"
                                    >
                                        <Sparkles class="w-4 h-4 text-violet-400 shrink-0" />
                                        <span>{{ isSummarizingAi ? 'جاري التلخيص...' : 'تلخيص بالذكاء الاصطناعي' }}</span>
                                    </button>

                                    <!-- Transfer Store -->
                                    <button
                                        v-if="otherBusinesses && otherBusinesses.length > 0 && !isReadOnly"
                                        type="button"
                                        @click="openTransferModal(); isMobileActionsMenuOpen = false;"
                                        class="w-full flex items-center gap-2 p-2 rounded-xl text-start text-indigo-300 hover:bg-indigo-950/50 transition font-bold"
                                    >
                                        <ArrowLeftRight class="w-4 h-4 text-indigo-400 shrink-0" />
                                        <span>تحويل المحادثة لمتجر آخر</span>
                                    </button>

                                    <!-- Platform & Sender Details -->
                                    <div class="pt-2 border-t border-slate-800 text-[10px] text-slate-400 px-1 space-y-0.5">
                                        <div>المعرف: <span class="font-mono text-slate-300">{{ activeConv.contact?.platform_sender_id }}</span></div>
                                        <div>الحالة: <span class="font-bold text-white">{{ activeConv.status === 'open' ? 'مفتوحة' : 'مغلقة' }}</span></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Messages Scrollable Area -->
                    <div
                        ref="messagesContainer"
                        class="flex-1 min-h-0 overflow-y-auto p-4 sm:p-6 space-y-4"
                    >
                        <div v-if="isLoadingMessages" class="h-full flex items-center justify-center text-slate-500 text-xs gap-2">
                            <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
                            <span>جاري تحميل الرسائل...</span>
                        </div>

                        <div v-else-if="messages.length === 0" class="h-full flex items-center justify-center text-slate-500 text-xs">
                            لا توجد رسائل سابقة. أرسل رسالتك للعميل بالأسفل.
                        </div>

                        <!-- Load Older Messages Button -->
                        <div v-if="hasOlderMessages && !isLoadingMessages" class="text-center pb-2">
                            <button
                                type="button"
                                @click="loadOlderMessages"
                                :disabled="isLoadingOlderMessages"
                                class="cursor-pointer inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-[11px] font-semibold bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-800 transition disabled:opacity-50"
                            >
                                <Loader2 v-if="isLoadingOlderMessages" class="w-3 h-3 animate-spin text-blue-400" />
                                <span>{{ isLoadingOlderMessages ? 'جاري التحميل...' : 'تحميل رسائل أقدم' }}</span>
                            </button>
                        </div>

                        <!-- Message Bubbles -->
                        <div
                            v-for="msg in messages"
                            :key="msg.id"
                            class="flex flex-col"
                            :class="['agent', 'bot'].includes(msg.sender_type) ? 'items-end' : 'items-start'"
                        >
                            <span class="text-[10px] text-slate-500 mb-1 px-1">
                                {{ msg.sender_type === 'bot' ? 'المساعد الآلي (Bot)' : (msg.sender_type === 'agent' ? (msg.sender_agent?.name || 'فريق الدعم') : (activeConv.contact?.name || 'العميل')) }}
                            </span>

                            <div
                                class="max-w-[85%] sm:max-w-lg rounded-2xl px-4 py-2.5 sm:py-3 text-xs leading-relaxed shadow-sm"
                                :class="[
                                    ['agent', 'bot'].includes(msg.sender_type)
                                        ? (msg.sender_type === 'bot' ? 'bg-indigo-600 text-white rounded-tl-sm' : 'bg-blue-600 text-white rounded-tl-sm')
                                        : 'bg-slate-800/95 text-slate-100 border border-slate-700/80 rounded-tr-sm'
                                ]"
                            >
                                <!-- Expired Media Notice (After 3-day automatic cleanup) -->
                                <div
                                    v-if="isAttachmentExpired(msg)"
                                    class="mb-2 px-3 py-2 rounded-xl border border-dashed border-white/20 bg-black/20 text-[11px] text-slate-300/80 italic"
                                >
                                    تم حذف الوسائط تلقائياً بعد مرور 3 أيام
                                </div>

                                <!-- Image Media Rendering -->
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

                                <!-- Voice Note / Audio Player Rendering -->
                                <div v-else-if="getMediaUrl(msg, 'audio')" class="mb-2 w-[220px] sm:w-[260px]">
                                    <div class="flex items-center gap-2.5 p-2 rounded-xl bg-black/30 border border-white/10">
                                        <button
                                            type="button"
                                            @click="togglePlayAudio(msg.id, getMediaUrl(msg, 'audio'))"
                                            class="cursor-pointer w-8 h-8 rounded-full bg-blue-500 hover:bg-blue-400 text-white flex items-center justify-center shrink-0 shadow transition"
                                        >
                                            <Pause v-if="currentPlayingAudioId === msg.id" class="w-4 h-4" />
                                            <Play v-else class="w-4 h-4 ml-0.5" />
                                        </button>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between text-[10px] opacity-80 mb-1 font-mono">
                                                <span>تسجيل صوتي 🎤</span>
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

                                <!-- Video Rendering -->
                                <div v-else-if="getMediaUrl(msg, 'video')" class="mb-2">
                                    <video
                                        controls
                                        :src="getMediaUrl(msg, 'video')"
                                        class="max-w-[220px] sm:max-w-[280px] rounded-xl shadow-md border border-white/10"
                                    ></video>
                                </div>

                                <!-- Document Attachment Card -->
                                <div v-else-if="getMediaUrl(msg, 'document')" class="mb-2">
                                    <a
                                        :href="getMediaUrl(msg, 'document')"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="flex items-center gap-2.5 p-2.5 rounded-xl bg-black/25 hover:bg-black/35 border border-white/15 transition"
                                    >
                                        <FileText class="w-5 h-5 shrink-0 text-blue-300" />
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-semibold truncate">
                                                {{ getPrimaryAttachment(msg)?.file_name || 'مستند مرفق' }}
                                            </p>
                                            <p v-if="getPrimaryAttachment(msg)?.file_size" class="text-[10px] opacity-75 font-mono">
                                                {{ formatFileSize(getPrimaryAttachment(msg).file_size) }}
                                            </p>
                                        </div>
                                        <Download class="w-4 h-4 shrink-0 opacity-80" />
                                    </a>
                                </div>

                                <!-- Whisper Voice Note Transcript (preserved even after audio expiry) -->
                                <div
                                    v-if="msg.metadata?.transcript"
                                    class="mb-1.5 p-2 rounded-lg bg-black/20 border border-white/10 text-[11px] leading-relaxed"
                                >
                                    <span class="font-bold opacity-80">النص المفرغ: </span>
                                    <span>{{ msg.metadata.transcript }}</span>
                                </div>

                                <!-- Text Message Body -->
                                <p v-if="msg.body && !isMediaOnlyPlaceholder(msg)" class="whitespace-pre-wrap">{{ msg.body }}</p>
                            </div>

                            <div class="flex items-center gap-1.5 text-[10px] text-slate-500 mt-1 px-1">
                                <span>{{ formatTime(msg.created_at) }}</span>
                                <template v-if="['agent', 'bot'].includes(msg.sender_type)">
                                    <Clock
                                        v-if="msg.status === 'pending'"
                                        class="w-3 h-3 text-slate-400 animate-pulse"
                                        title="جاري الإرسال..."
                                    />
                                    <span
                                        v-else-if="msg.status === 'failed'"
                                        class="inline-flex items-center gap-1 text-red-400 font-semibold"
                                        :title="msg.metadata?.error || 'فشل الإرسال'"
                                    >
                                        <AlertCircle class="w-3 h-3" />
                                        <span>فشل الإرسال</span>
                                    </span>
                                    <Check
                                        v-else-if="msg.status === 'sent'"
                                        class="w-3 h-3 text-slate-400"
                                        title="تم الإرسال"
                                    />
                                    <CheckCheck
                                        v-else
                                        class="w-3 h-3 text-blue-400"
                                        title="تم التسليم"
                                    />
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Message Composer Area (Anchored to bottom, always visible) -->
                    <div class="shrink-0 p-3 sm:p-4 border-t border-slate-800 bg-slate-900/95 backdrop-blur space-y-2.5">
                        <!-- Read-Only Subscription Banner -->
                        <div
                            v-if="isReadOnly"
                            class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-amber-950/60 border border-amber-700/60 text-amber-200 text-xs"
                        >
                            <span>وضع القراءة فقط — اشتراكك غير نشط حالياً ولا يمكن إرسال ردود جديدة.</span>
                            <Link
                                :href="route('subscription.index')"
                                class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[11px] transition shrink-0"
                            >
                                تجديد الباقة
                            </Link>
                        </div>

                        <!-- Selected Attachment Preview Bar -->
                        <div
                            v-if="selectedFile"
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-slate-950 border border-blue-500/40 text-xs"
                        >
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
                                title="إزالة المرفق"
                            >
                                <X class="w-4 h-4" />
                            </button>
                        </div>

                        <!-- Quick Replies & AI Suggest Bar -->
                        <div class="flex items-center justify-between gap-2 overflow-x-auto pb-1 scrollbar-none">
                            <div
                                v-if="quickReplies && quickReplies.length > 0"
                                class="flex items-center gap-1.5 overflow-x-auto scrollbar-none"
                            >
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

                            <!-- AI Suggest Reply Button -->
                            <button
                                type="button"
                                @click="suggestAiReply"
                                :disabled="isSuggestingAi || isReadOnly"
                                class="cursor-pointer shrink-0 text-[11px] px-3 py-1 rounded-full bg-violet-600/20 hover:bg-violet-600/30 text-violet-300 border border-violet-500/30 flex items-center gap-1.5 transition disabled:opacity-50 font-semibold"
                                title="اقتراح رد ذكي من المساعد الاصطناعي"
                            >
                                <Sparkles class="w-3.5 h-3.5 text-violet-400" />
                                <span>{{ isSuggestingAi ? 'جاري التفكير...' : 'اقتراح رد ذكي' }}</span>
                            </button>
                        </div>

                        <!-- Hidden File Picker + Textarea + Send Button -->
                        <form @submit.prevent="sendMessage" class="flex items-end gap-2 sm:gap-3">
                            <input
                                ref="attachmentInput"
                                type="file"
                                class="hidden"
                                accept="image/jpeg,image/png,image/webp,image/gif,audio/mpeg,audio/ogg,audio/mp4,audio/wav,audio/webm,video/mp4,application/pdf"
                                @change="handleFileSelect"
                            />
                            <button
                                type="button"
                                @click="triggerFilePicker"
                                :disabled="isSending || isReadOnly"
                                class="cursor-pointer h-10 sm:h-12 w-10 sm:w-12 rounded-xl bg-slate-950 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-800 flex items-center justify-center transition disabled:opacity-50 disabled:cursor-not-allowed shrink-0"
                                title="إرفاق صورة أو ملف أو صوت (حتى 15MB)"
                            >
                                <Paperclip class="w-4 h-4" />
                            </button>
                            <textarea
                                id="chat-message-input"
                                v-model="messageText"
                                :disabled="isReadOnly"
                                @keydown.enter.exact.prevent="sendMessage"
                                rows="2"
                                placeholder="اكتب ردك هنا... (اضغط Enter للإرسال)"
                                class="flex-1 rounded-xl bg-slate-950 border border-slate-800 px-3.5 py-2 leading-relaxed min-h-[44px] text-xs text-white placeholder-slate-500 focus:ring-1 focus:ring-blue-500 focus:border-blue-500 resize-none transition disabled:opacity-50"
                            ></textarea>
                            <button
                                id="chat-send-button"
                                type="submit"
                                :disabled="(!messageText.trim() && !selectedFile) || isSending || isReadOnly"
                                class="cursor-pointer h-10 sm:h-12 px-4 sm:px-6 rounded-xl bg-blue-600 hover:bg-blue-500 active:bg-blue-700 text-white font-bold text-xs flex items-center justify-center gap-1.5 sm:gap-2 transition disabled:opacity-50 disabled:cursor-not-allowed shadow-sm shrink-0"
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
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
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
                        <button
                            @click="isTransferModalOpen = false"
                            class="p-1 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <p class="text-xs text-slate-400 leading-relaxed">
                        اختر المتجر الذي ترغب في تحويل هذه المحادثة إليه. ستنتقل المحادثة بجميع رسائلها وسجلاتها إلى المتجر المحدد فوراً:
                    </p>

                    <div class="space-y-2">
                        <label class="text-xs font-semibold text-slate-300 block">المتجر الوجهة:</label>
                        <select
                            v-model="selectedTargetBusinessId"
                            class="w-full bg-slate-950 border border-slate-700 text-slate-100 text-xs rounded-xl p-3 focus:border-indigo-500 focus:outline-none cursor-pointer"
                        >
                            <option v-for="ob in otherBusinesses" :key="ob.id" :value="ob.id">
                                {{ ob.name }}
                            </option>
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-800">
                        <button
                            type="button"
                            @click="isTransferModalOpen = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800 transition"
                        >
                            إلغاء
                        </button>
                        <button
                            type="button"
                            @click="submitTransfer"
                            :disabled="isTransferring"
                            class="px-4 py-2 rounded-xl text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white transition flex items-center gap-2 disabled:opacity-50"
                        >
                            <span>{{ isTransferring ? 'جاري التحويل...' : 'تأكيد التحويل' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- AI Summary Modal -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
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
                        <button
                            @click="isSummaryModalOpen = false"
                            class="p-1 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="bg-slate-950 border border-slate-800 rounded-xl p-4 text-xs text-slate-200 leading-relaxed whitespace-pre-wrap">
                        {{ summaryText || 'لا يوجد ملخص متاح.' }}
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-800">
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
        </transition>

        <!-- Fullscreen Image Modal / Lightbox (Touch friendly & mobile responsive) -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="activeImageModalUrl"
                class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-black/90 backdrop-blur-md"
                @click.self="closeImageModal"
            >
                <div class="relative max-w-4xl max-h-[92vh] overflow-hidden rounded-2xl bg-slate-900 border border-slate-800 shadow-2xl p-2.5 flex flex-col">
                    <button
                        type="button"
                        @click="closeImageModal"
                        class="absolute top-4 right-4 p-2 rounded-full bg-black/70 hover:bg-black text-white transition z-10"
                    >
                        <X class="w-5 h-5" />
                    </button>
                    <div class="flex-1 overflow-auto flex items-center justify-center">
                        <img
                            :src="activeImageModalUrl"
                            alt="عرض الصورة بالحجم الكامل"
                            class="max-w-full max-h-[80vh] object-contain rounded-xl select-none"
                        />
                    </div>
                    <div class="pt-2 text-center">
                        <a
                            :href="activeImageModalUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-xs text-blue-400 hover:text-blue-300 font-semibold"
                        >
                            <span>فتح الصورة الأصلية في نافذة جديدة</span>
                            <span>&nearr;</span>
                        </a>
                    </div>
                </div>
            </div>
        </transition>
    </AuthenticatedLayout>
</template>
