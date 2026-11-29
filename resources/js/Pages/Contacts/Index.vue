<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import axios from 'axios';
import {
    Users,
    UserPlus,
    Search,
    Download,
    MessageCircle,
    Phone,
    Mail,
    Tag,
    FileText,
    ExternalLink,
    X,
    Save,
    Calendar,
    ChevronLeft,
    ChevronRight,
    Edit2,
    ChevronDown,
    Layers,
    MessageSquare,
    Camera,
    Send,
    Upload,
    Video,
} from 'lucide-vue-next';

const props = defineProps({
    business: Object,
    contacts: Object,
    filters: Object,
    platformCounts: {
        type: Object,
        default: () => ({}),
    },
});

const searchQuery = ref(props.filters?.search || '');
const selectedPlatform = ref(props.filters?.platform || 'all');
const isExportMenuOpen = ref(false);
const contactsList = ref([...(props.contacts?.data || [])]);
const toastMessage = ref('');
const toastType = ref('error');
let toastTimer = null;
let searchTimeout = null;

watch(() => props.contacts, (nextContacts) => {
    contactsList.value = [...(nextContacts?.data || [])];
}, { deep: true });

const showToast = (msg, type = 'error') => {
    toastMessage.value = msg;
    toastType.value = type;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastMessage.value = '';
    }, 4500);
};

const onSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        router.get(
            route('contacts.index'),
            {
                search: searchQuery.value,
                platform: selectedPlatform.value === 'all' ? undefined : selectedPlatform.value,
            },
            { preserveState: true, replace: true }
        );
    }, 350);
};

const filterByPlatform = (plat) => {
    selectedPlatform.value = plat;
    router.get(
        route('contacts.index'),
        {
            search: searchQuery.value,
            platform: plat === 'all' ? undefined : plat,
        },
        { preserveState: true, replace: true }
    );
};

// Create Single Contact Modal
const isCreateModalOpen = ref(false);
const createForm = useForm({
    name: '',
    platform: 'whatsapp',
    phone: '',
    email: '',
    notes: '',
    tags: '',
});

const openCreateModal = () => {
    createForm.reset();
    createForm.clearErrors();
    isCreateModalOpen.value = true;
};

const submitCreateContact = () => {
    createForm.transform((data) => ({
        ...data,
        tags: data.tags ? data.tags.split(',').map(t => t.trim()).filter(Boolean) : [],
    })).post(route('contacts.store'), {
        onSuccess: () => {
            isCreateModalOpen.value = false;
            createForm.reset();
        },
    });
};

// Selected Contact Modal
const selectedContact = ref(null);
const isDetailModalOpen = ref(false);
const isSaving = ref(false);

const editForm = ref({
    name: '',
    phone: '',
    email: '',
    notes: '',
    tags: '',
});

const openContactDetail = async (contact) => {
    selectedContact.value = contact;
    editForm.value = {
        name: contact.name || '',
        phone: contact.phone || '',
        email: contact.email || '',
        notes: contact.notes || '',
        tags: Array.isArray(contact.tags) ? contact.tags.join(', ') : (contact.tags || ''),
    };
    isDetailModalOpen.value = true;

    // Fetch fresh details with conversations
    try {
        const res = await axios.get(route('contacts.show', contact.id));
        if (res.data?.contact) {
            selectedContact.value = res.data.contact;
        }
    } catch (e) {
        console.error('Error fetching contact details', e);
    }
};

const saveContact = async () => {
    if (!selectedContact.value || isSaving.value) return;

    isSaving.value = true;
    try {
        const tagsArray = editForm.value.tags
            ? editForm.value.tags.split(',').map(t => t.trim()).filter(Boolean)
            : [];

        const res = await axios.patch(route('contacts.update', selectedContact.value.id), {
            name: editForm.value.name,
            phone: editForm.value.phone,
            email: editForm.value.email,
            notes: editForm.value.notes,
            tags: tagsArray,
        });

        if (res.data?.contact) {
            // Update in local contacts list without mutating read-only Inertia props
            const idx = contactsList.value.findIndex(c => c.id === selectedContact.value.id);
            if (idx !== -1) {
                contactsList.value.splice(idx, 1, {
                    ...contactsList.value[idx],
                    ...res.data.contact,
                });
            }
            selectedContact.value = {
                ...selectedContact.value,
                ...res.data.contact,
            };
            showToast('تم حفظ بيانات جهة الاتصال بنجاح.', 'success');
        }
        isDetailModalOpen.value = false;
    } catch (e) {
        console.error('Failed to update contact', e);
        showToast(e.response?.data?.message || 'حدث خطأ أثناء حفظ جهة الاتصال.', 'error');
    } finally {
        isSaving.value = false;
    }
};

const getPlatformBadge = (platform) => {
    switch (platform) {
        case 'whatsapp':
            return { name: 'واتساب', color: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' };
        case 'facebook':
            return { name: 'فيسبوك', color: 'bg-blue-500/10 text-blue-400 border-blue-500/20' };
        case 'instagram':
            return { name: 'إنستجرام', color: 'bg-pink-500/10 text-pink-400 border-pink-500/20' };
        case 'telegram':
            return { name: 'تيليجرام', color: 'bg-sky-500/10 text-sky-400 border-sky-500/20' };
        case 'tiktok':
            return { name: 'تيك توك', color: 'bg-cyan-500/10 text-cyan-400 border-cyan-500/20' };
        default:
            return { name: platform, color: 'bg-slate-500/10 text-slate-400 border-slate-500/20' };
    }
};

const formatDate = (dateString) => {
    if (!dateString) return '—';
    const date = new Date(dateString);
    return date.toLocaleDateString('ar-EG', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <Head :title="`إدارة جهات الاتصال - ${business.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 bg-blue-600/10 border border-blue-500/20 rounded-xl text-blue-400">
                        <Users class="w-6 h-6" />
                    </div>
                    <div>
                        <h2 class="text-xl font-bold text-white tracking-wide">
                            جهات الاتصال والعملاء
                        </h2>
                        <p class="text-xs text-slate-400 mt-0.5">
                            إدارة العملاء، سجل المحادثات، الوسوم والملاحظات الخاصة بمتجر {{ business.name }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center flex-wrap gap-2 w-full sm:w-auto">
                    <!-- Add Single Contact Button -->
                    <button
                        type="button"
                        @click="openCreateModal"
                        class="cursor-pointer w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow-sm"
                    >
                        <UserPlus class="w-4 h-4" />
                        <span>إضافة جهة اتصال</span>
                    </button>

                    <div class="relative w-full sm:w-auto">
                        <!-- Export CSV Button with Channel Selector Dropdown -->
                        <button
                            type="button"
                            @click="isExportMenuOpen = !isExportMenuOpen"
                            class="cursor-pointer w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-200 border border-slate-700/80 text-xs font-bold transition shadow-sm"
                        >
                            <Download class="w-4 h-4 text-blue-400" />
                            <span>تصدير CSV</span>
                            <ChevronDown class="w-3.5 h-3.5 text-slate-400 transition" :class="{ 'rotate-180': isExportMenuOpen }" />
                        </button>

                    <!-- Backdrop -->
                    <div
                        v-if="isExportMenuOpen"
                        class="fixed inset-0 z-40"
                        @click="isExportMenuOpen = false"
                    ></div>

                    <!-- Dropdown Menu -->
                    <transition
                        enter-active-class="transition ease-out duration-100"
                        enter-from-class="opacity-0 scale-95"
                        enter-to-class="opacity-100 scale-100"
                        leave-active-class="transition ease-in duration-75"
                        leave-from-class="opacity-100 scale-100"
                        leave-to-class="opacity-0 scale-95"
                    >
                        <div
                            v-if="isExportMenuOpen"
                            class="absolute end-0 mt-2 w-64 rounded-xl bg-slate-900 border border-slate-700 shadow-2xl p-1.5 z-50 overflow-hidden divide-y divide-slate-800/80"
                        >
                            <div class="p-1 space-y-1">
                                <a
                                    :href="route('contacts.export')"
                                    @click="isExportMenuOpen = false"
                                    class="flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                >
                                    <div class="flex items-center gap-2">
                                        <Layers class="w-4 h-4 text-blue-400" />
                                        <span>جميع القنوات (الكل)</span>
                                    </div>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 font-bold">
                                        {{ contacts.total }}
                                    </span>
                                </a>
                            </div>

                            <div class="p-1 space-y-1">
                                <a
                                    :href="route('contacts.export', { channel: 'whatsapp' })"
                                    @click="isExportMenuOpen = false"
                                    class="flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                >
                                    <div class="flex items-center gap-2">
                                        <MessageSquare class="w-4 h-4 text-emerald-400" />
                                        <span>قناة واتساب (WhatsApp)</span>
                                    </div>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-400 font-bold">
                                        {{ platformCounts?.whatsapp || 0 }}
                                    </span>
                                </a>

                                <a
                                    :href="route('contacts.export', { channel: 'facebook' })"
                                    @click="isExportMenuOpen = false"
                                    class="flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                >
                                    <div class="flex items-center gap-2">
                                        <MessageCircle class="w-4 h-4 text-blue-400" />
                                        <span>قناة فيسبوك (Facebook)</span>
                                    </div>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-blue-500/10 text-blue-400 font-bold">
                                        {{ platformCounts?.facebook || 0 }}
                                    </span>
                                </a>

                                <a
                                    :href="route('contacts.export', { channel: 'instagram' })"
                                    @click="isExportMenuOpen = false"
                                    class="flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                >
                                    <div class="flex items-center gap-2">
                                        <Camera class="w-4 h-4 text-pink-400" />
                                        <span>قناة إنستجرام (Instagram)</span>
                                    </div>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-pink-500/10 text-pink-400 font-bold">
                                        {{ platformCounts?.instagram || 0 }}
                                    </span>
                                </a>

                                <a
                                    :href="route('contacts.export', { channel: 'telegram' })"
                                    @click="isExportMenuOpen = false"
                                    class="flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                >
                                    <div class="flex items-center gap-2">
                                        <Send class="w-4 h-4 text-sky-400" />
                                        <span>قناة تيليجرام (Telegram)</span>
                                    </div>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-sky-500/10 text-sky-400 font-bold">
                                        {{ platformCounts?.telegram || 0 }}
                                    </span>
                                </a>

                                <a
                                    :href="route('contacts.export', { channel: 'tiktok' })"
                                    @click="isExportMenuOpen = false"
                                    class="flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                >
                                    <div class="flex items-center gap-2">
                                        <Video class="w-4 h-4 text-cyan-400" />
                                        <span>قناة تيك توك (TikTok)</span>
                                    </div>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-cyan-500/10 text-cyan-400 font-bold">
                                        {{ platformCounts?.tiktok || 0 }}
                                    </span>
                                </a>
                            </div>
                        </div>
                    </transition>
                </div>
            </div>
        </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- Inline Toast Feedback -->
            <div
                v-if="toastMessage"
                class="p-3.5 rounded-2xl border text-xs font-semibold flex items-center justify-between gap-3"
                :class="toastType === 'success'
                    ? 'bg-emerald-950/70 border-emerald-700/70 text-emerald-200'
                    : 'bg-red-950/70 border-red-700/70 text-red-200'"
            >
                <span>{{ toastMessage }}</span>
                <button type="button" @click="toastMessage = ''" class="p-1 rounded-lg hover:bg-white/10 cursor-pointer">
                    <X class="w-4 h-4" />
                </button>
            </div>

            <!-- Search & Filter Bar -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-4 shadow-xl flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <div class="relative w-full xl:w-72 shrink-0">
                    <input
                        v-model="searchQuery"
                        @input="onSearchInput"
                        type="text"
                        placeholder="بحث بالاسم، رقم الهاتف، أو البريد..."
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl pe-4 ps-10 py-2.5 text-xs text-slate-200 placeholder-slate-500 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition"
                    />
                    <Search class="w-4 h-4 text-slate-500 absolute start-3.5 top-3 pointer-events-none" />
                    <button
                        v-if="searchQuery"
                        @click="searchQuery = ''; onSearchInput()"
                        class="cursor-pointer absolute end-3 top-2.5 text-slate-500 hover:text-slate-300 p-0.5"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Platform Filter Tabs -->
                <div class="flex flex-wrap items-center gap-1.5 flex-1">
                    <button
                        type="button"
                        @click="filterByPlatform('all')"
                        class="cursor-pointer shrink-0 px-3 py-1.5 rounded-xl text-xs font-semibold transition"
                        :class="selectedPlatform === 'all' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'"
                    >
                        الكل
                    </button>
                    <button
                        type="button"
                        @click="filterByPlatform('whatsapp')"
                        class="cursor-pointer shrink-0 px-3 py-1.5 rounded-xl text-xs font-semibold transition flex items-center gap-1.5"
                        :class="selectedPlatform === 'whatsapp' ? 'bg-emerald-600 text-white font-bold shadow-sm' : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'"
                    >
                        <MessageSquare class="w-3.5 h-3.5" :class="selectedPlatform === 'whatsapp' ? 'text-white' : 'text-emerald-400'" />
                        <span>واتساب</span>
                        <span class="text-[10px] font-mono opacity-80 font-bold">({{ platformCounts?.whatsapp || 0 }})</span>
                    </button>
                    <button
                        type="button"
                        @click="filterByPlatform('facebook')"
                        class="cursor-pointer shrink-0 px-3 py-1.5 rounded-xl text-xs font-semibold transition flex items-center gap-1.5"
                        :class="selectedPlatform === 'facebook' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'"
                    >
                        <MessageCircle class="w-3.5 h-3.5" :class="selectedPlatform === 'facebook' ? 'text-white' : 'text-blue-400'" />
                        <span>فيسبوك</span>
                        <span class="text-[10px] font-mono opacity-80 font-bold">({{ platformCounts?.facebook || 0 }})</span>
                    </button>
                    <button
                        type="button"
                        @click="filterByPlatform('instagram')"
                        class="cursor-pointer shrink-0 px-3 py-1.5 rounded-xl text-xs font-semibold transition flex items-center gap-1.5"
                        :class="selectedPlatform === 'instagram' ? 'bg-pink-600 text-white font-bold shadow-sm' : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'"
                    >
                        <Camera class="w-3.5 h-3.5" :class="selectedPlatform === 'instagram' ? 'text-white' : 'text-pink-400'" />
                        <span>إنستجرام</span>
                        <span class="text-[10px] font-mono opacity-80 font-bold">({{ platformCounts?.instagram || 0 }})</span>
                    </button>
                    <button
                        type="button"
                        @click="filterByPlatform('telegram')"
                        class="cursor-pointer shrink-0 px-3 py-1.5 rounded-xl text-xs font-semibold transition flex items-center gap-1.5"
                        :class="selectedPlatform === 'telegram' ? 'bg-sky-600 text-white font-bold shadow-sm' : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'"
                    >
                        <Send class="w-3.5 h-3.5" :class="selectedPlatform === 'telegram' ? 'text-white' : 'text-sky-400'" />
                        <span>تيليجرام</span>
                        <span class="text-[10px] font-mono opacity-80 font-bold">({{ platformCounts?.telegram || 0 }})</span>
                    </button>
                    <button
                        type="button"
                        @click="filterByPlatform('tiktok')"
                        class="cursor-pointer shrink-0 px-3 py-1.5 rounded-xl text-xs font-semibold transition flex items-center gap-1.5"
                        :class="selectedPlatform === 'tiktok' ? 'bg-cyan-600 text-white font-bold shadow-sm' : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'"
                    >
                        <Video class="w-3.5 h-3.5" :class="selectedPlatform === 'tiktok' ? 'text-white' : 'text-cyan-400'" />
                        <span>تيك توك</span>
                        <span class="text-[10px] font-mono opacity-80 font-bold">({{ platformCounts?.tiktok || 0 }})</span>
                    </button>
                </div>

                <div class="text-xs text-slate-400 font-mono shrink-0">
                    إجمالي النتائج: <span class="text-white font-bold">{{ contacts.total }}</span> عميل
                </div>
            </div>

            <!-- Contacts Table Card -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl shadow-xl overflow-hidden backdrop-blur-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-xs">
                        <thead class="bg-slate-950/80 border-b border-slate-800 text-slate-400 uppercase font-semibold">
                            <tr>
                                <th class="py-3.5 px-4 text-start">العميل</th>
                                <th class="py-3.5 px-4 text-start">رقم الهاتف</th>
                                <th class="py-3.5 px-4 text-start">المنصة</th>
                                <th class="py-3.5 px-4 text-start">الوسوم</th>
                                <th class="py-3.5 px-4 text-center">المحادثات</th>
                                <th class="py-3.5 px-4 text-start">آخر تفاعل</th>
                                <th class="py-3.5 px-4 text-center">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80 text-slate-300">
                            <tr
                                v-if="contactsList.length === 0"
                                class="hover:bg-transparent"
                            >
                                <td colspan="7" class="py-12 text-center text-slate-500">
                                    <Users class="w-10 h-10 mx-auto mb-2 opacity-40 text-slate-600" />
                                    <span>لا توجد جهات اتصال مطابقة لبحثك.</span>
                                </td>
                            </tr>

                            <tr
                                v-for="contact in contactsList"
                                :key="contact.id"
                                @click="openContactDetail(contact)"
                                class="hover:bg-slate-800/50 cursor-pointer transition"
                            >
                                <!-- Name & Avatar -->
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-slate-200 shrink-0">
                                            {{ contact.name ? contact.name.charAt(0).toUpperCase() : 'ع' }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="font-bold text-white truncate max-w-[150px] sm:max-w-xs">
                                                {{ contact.name || 'عميل بدون اسم' }}
                                            </p>
                                            <p v-if="contact.email" class="text-[11px] text-slate-500 truncate max-w-[150px]">
                                                {{ contact.email }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <!-- Phone -->
                                <td class="py-3.5 px-4 font-mono text-slate-400 whitespace-nowrap">
                                    <span dir="ltr" class="inline-block">{{ contact.phone || '—' }}</span>
                                </td>

                                <!-- Platform -->
                                <td class="py-3.5 px-4">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border"
                                        :class="getPlatformBadge(contact.platform).color"
                                    >
                                        {{ getPlatformBadge(contact.platform).name }}
                                    </span>
                                </td>

                                <!-- Tags -->
                                <td class="py-3.5 px-4">
                                    <div class="flex flex-wrap gap-1 max-w-[180px]">
                                        <template v-if="Array.isArray(contact.tags) && contact.tags.length > 0">
                                            <span
                                                v-for="(tag, i) in contact.tags.slice(0, 2)"
                                                :key="i"
                                                class="px-2 py-0.5 rounded-md bg-slate-800 text-slate-300 text-[10px] font-medium border border-slate-700"
                                            >
                                                {{ tag }}
                                            </span>
                                            <span
                                                v-if="contact.tags.length > 2"
                                                class="px-1.5 py-0.5 rounded-md bg-slate-800/60 text-slate-500 text-[10px]"
                                            >
                                                +{{ contact.tags.length - 2 }}
                                            </span>
                                        </template>
                                        <span v-else class="text-slate-600">—</span>
                                    </div>
                                </td>

                                <!-- Conversations Count -->
                                <td class="py-3.5 px-4 text-center">
                                    <span class="inline-flex items-center gap-1 font-mono font-bold px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">
                                        <MessageCircle class="w-3 h-3 text-slate-400" />
                                        {{ contact.conversations_count ?? 0 }}
                                    </span>
                                </td>

                                <!-- Last Interaction -->
                                <td class="py-3.5 px-4 text-slate-400 text-[11px]">
                                    {{ formatDate(contact.conversations?.[0]?.last_message_at || contact.updated_at) }}
                                </td>

                                <!-- Actions -->
                                <td class="py-3.5 px-4 text-center">
                                    <button
                                        @click.stop="openContactDetail(contact)"
                                        class="cursor-pointer p-1.5 text-slate-400 hover:text-white hover:bg-slate-800 rounded-lg transition"
                                        title="تعديل وعرض التفاصيل"
                                    >
                                        <Edit2 class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div
                    v-if="contacts.links && contacts.links.length > 3"
                    class="p-4 border-t border-slate-800 flex items-center justify-between"
                >
                    <div class="text-xs text-slate-500">
                        عرض {{ contacts.from ?? 0 }} إلى {{ contacts.to ?? 0 }} من أصل {{ contacts.total }}
                    </div>
                    <div class="flex items-center gap-1">
                        <Link
                            v-for="(link, i) in contacts.links"
                            :key="i"
                            :href="link.url || '#'"
                            :class="[
                                'px-3 py-1.5 rounded-xl text-xs font-semibold transition',
                                link.active ? 'bg-blue-600 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white',
                                !link.url ? 'opacity-40 pointer-events-none' : ''
                            ]"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Contact Detail & Edit Modal -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isDetailModalOpen && selectedContact"
                class="fixed inset-0 bg-black/80 backdrop-blur-sm z-50 flex items-center justify-center p-4 overflow-y-auto"
                @click.self="isDetailModalOpen = false"
            >
                <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-2xl p-6 shadow-2xl space-y-6 my-8">
                    <!-- Modal Header -->
                    <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-white text-base">
                                {{ selectedContact.name ? selectedContact.name.charAt(0).toUpperCase() : 'ع' }}
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-white">{{ selectedContact.name || 'عميل بدون اسم' }}</h3>
                                <div class="flex items-center gap-2 text-xs text-slate-400 mt-0.5">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                        :class="getPlatformBadge(selectedContact.platform).color"
                                    >
                                        {{ getPlatformBadge(selectedContact.platform).name }}
                                    </span>
                                    <span class="font-mono text-slate-500">{{ selectedContact.platform_sender_id }}</span>
                                </div>
                            </div>
                        </div>

                        <button
                            @click="isDetailModalOpen = false"
                            class="cursor-pointer p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition"
                        >
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Editable Fields Form -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">الاسم</label>
                            <input
                                v-model="editForm.name"
                                type="text"
                                placeholder="اسم العميل"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:border-blue-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">رقم الهاتف</label>
                            <input
                                v-model="editForm.phone"
                                type="text"
                                placeholder="+20..."
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white font-mono focus:outline-none focus:border-blue-500"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">البريد الإلكتروني</label>
                            <input
                                v-model="editForm.email"
                                type="email"
                                placeholder="client@example.com"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:border-blue-500"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">الوسوم (مفصولة بفواصل)</label>
                            <input
                                v-model="editForm.tags"
                                type="text"
                                placeholder="عميل مميز, طلب جديد, استفسار شحن"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:border-blue-500"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">الملاحظات الداخلية</label>
                            <textarea
                                v-model="editForm.notes"
                                rows="3"
                                placeholder="سجل ملاحظاتك الخاصة بهذا العميل لمشاركتها مع فريق الدعم..."
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white focus:outline-none focus:border-blue-500 leading-relaxed"
                            ></textarea>
                        </div>
                    </div>

                    <!-- Conversation History Section -->
                    <div class="pt-3 border-t border-slate-800">
                        <h4 class="text-xs font-bold text-slate-300 uppercase tracking-wider mb-2.5 flex items-center gap-1.5">
                            <MessageCircle class="w-3.5 h-3.5 text-blue-400" />
                            سجل المحادثات
                        </h4>

                        <div v-if="selectedContact.conversations && selectedContact.conversations.length > 0" class="space-y-2 max-h-48 overflow-y-auto">
                            <div
                                v-for="conv in selectedContact.conversations"
                                :key="conv.id"
                                class="p-3 bg-slate-950/70 border border-slate-800/80 rounded-xl flex items-center justify-between gap-3 text-xs"
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-white capitalize">{{ conv.platform }}</span>
                                        <span
                                            class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                                            :class="conv.status === 'open' ? 'bg-emerald-950 text-emerald-400' : 'bg-slate-800 text-slate-400'"
                                        >
                                            {{ conv.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
                                        </span>
                                    </div>
                                    <p class="text-slate-400 truncate text-[11px] mt-0.5">
                                        {{ conv.latest_message?.body || 'لا توجد رسائل سابقة' }}
                                    </p>
                                </div>

                                <Link
                                    :href="route('inbox.index', { conversation_id: conv.id })"
                                    class="cursor-pointer shrink-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition"
                                >
                                    <span>فتح في الوارد</span>
                                    <ExternalLink class="w-3 h-3" />
                                </Link>
                            </div>
                        </div>
                        <p v-else class="text-xs text-slate-500 py-2">لا توجد محادثات سابقة لهذا العميل.</p>
                    </div>

                    <!-- Modal Actions -->
                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-800">
                        <button
                            type="button"
                            @click="isDetailModalOpen = false"
                            class="cursor-pointer px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800 transition"
                        >
                            إلغاء
                        </button>
                        <button
                            type="button"
                            @click="saveContact"
                            :disabled="isSaving"
                            class="cursor-pointer px-5 py-2.5 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white transition flex items-center gap-2 shadow-lg shadow-blue-600/20 disabled:opacity-50"
                        >
                            <Save class="w-4 h-4" />
                            <span>{{ isSaving ? 'جاري الحفظ...' : 'حفظ التعديلات' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- CREATE SINGLE CONTACT MODAL -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="isCreateModalOpen"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/80 backdrop-blur-sm"
                @click.self="isCreateModalOpen = false"
            >
                <div class="bg-slate-900 border border-slate-800 w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
                    <!-- Header -->
                    <div class="p-4 sm:p-5 border-b border-slate-800 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center justify-center">
                                <UserPlus class="w-4 h-4" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-white">إضافة جهة اتصال جديدة</h3>
                                <p class="text-[11px] text-slate-400">إدخال بيانات عميل يدوياً وربطه بالمنصة</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="isCreateModalOpen = false"
                            class="cursor-pointer p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Body -->
                    <form @submit.prevent="submitCreateContact" class="p-4 sm:p-5 space-y-4 overflow-y-auto">
                        <!-- Name -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">اسم العميل *</label>
                            <input
                                v-model="createForm.name"
                                type="text"
                                required
                                placeholder="مثال: محمد أحمد"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 focus:outline-none focus:border-emerald-500 transition"
                            />
                            <p v-if="createForm.errors.name" class="text-xs text-rose-400 mt-1">{{ createForm.errors.name }}</p>
                        </div>

                        <!-- Platform -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">المنصة التابعة *</label>
                            <select
                                v-model="createForm.platform"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 focus:outline-none focus:border-emerald-500 transition"
                            >
                                <option value="whatsapp">واتساب (WhatsApp)</option>
                                <option value="facebook">فيسبوك ماسنجر (Facebook)</option>
                                <option value="instagram">إنستجرام دايركت (Instagram)</option>
                                <option value="telegram">تيليجرام (Telegram)</option>
                                <option value="tiktok">تيك توك (TikTok)</option>
                            </select>
                        </div>

                        <!-- Phone & Email -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-300 mb-1.5">رقم الهاتف (دولي)</label>
                                <input
                                    v-model="createForm.phone"
                                    type="text"
                                    placeholder="+201012345678"
                                    dir="ltr"
                                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 focus:outline-none focus:border-emerald-500 transition"
                                />
                                <p v-if="createForm.errors.phone" class="text-xs text-rose-400 mt-1">{{ createForm.errors.phone }}</p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-300 mb-1.5">البريد الإلكتروني</label>
                                <input
                                    v-model="createForm.email"
                                    type="email"
                                    placeholder="client@example.com"
                                    dir="ltr"
                                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 focus:outline-none focus:border-emerald-500 transition"
                                />
                                <p v-if="createForm.errors.email" class="text-xs text-rose-400 mt-1">{{ createForm.errors.email }}</p>
                            </div>
                        </div>

                        <!-- Tags -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">الوسوم (مفصولة بفواصل)</label>
                            <input
                                v-model="createForm.tags"
                                type="text"
                                placeholder="VIP, مهتم, القاهرة"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 focus:outline-none focus:border-emerald-500 transition"
                            />
                        </div>

                        <!-- Notes -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">ملاحظات داخلية</label>
                            <textarea
                                v-model="createForm.notes"
                                rows="2"
                                placeholder="ملاحظات خدمة العملاء..."
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 focus:outline-none focus:border-emerald-500 transition resize-none"
                            ></textarea>
                        </div>

                        <!-- Footer Actions -->
                        <div class="pt-3 border-t border-slate-800 flex items-center justify-end gap-3">
                            <button
                                type="button"
                                @click="isCreateModalOpen = false"
                                class="cursor-pointer px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800 transition"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                :disabled="createForm.processing"
                                class="cursor-pointer px-5 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white transition flex items-center gap-2 shadow-lg shadow-emerald-600/20 disabled:opacity-50"
                            >
                                <Save class="w-4 h-4" />
                                <span>{{ createForm.processing ? 'جاري الحفظ...' : 'حفظ جهة الاتصال' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>
    </AuthenticatedLayout>
</template>
