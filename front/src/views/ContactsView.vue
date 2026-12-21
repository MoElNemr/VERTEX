<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage, IonRefresher, IonRefresherContent, onIonViewWillEnter } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import {
  Camera,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  Download,
  Edit2,
  ExternalLink,
  Layers,
  Loader2,
  Mail,
  MessageCircle,
  MessageSquare,
  Phone,
  Save,
  Search,
  Send,
  UserPlus,
  Users,
  Video,
  X,
} from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const loading = ref(true);
const business = ref({ name: 'المتجر' });
const contactsList = ref([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const platformCounts = ref({});

const searchQuery = ref('');
const selectedPlatform = ref('all');
const isExportMenuOpen = ref(false);
const exportingCsv = ref(false);
let searchTimeout = null;

// Create contact modal
const isCreateModalOpen = ref(false);
const createProcessing = ref(false);
const createErrors = ref({});
const createForm = ref({
  name: '',
  platform: 'whatsapp',
  phone: '',
  email: '',
  notes: '',
  tags: '',
});

// Detail & edit modal
const selectedContact = ref(null);
const isDetailModalOpen = ref(false);
const isSaving = ref(false);
const editErrors = ref({});
const editForm = ref({
  name: '',
  phone: '',
  email: '',
  notes: '',
  tags: '',
});

const totalAllContacts = computed(() => {
  return Object.values(platformCounts.value).reduce((acc, v) => acc + Number(v || 0), 0) || meta.value.total || 0;
});

async function loadContacts(pageNum = 1) {
  loading.value = true;
  try {
    const { data } = await api.get('/contacts', {
      params: {
        page: pageNum,
        search: searchQuery.value || undefined,
        platform: selectedPlatform.value === 'all' ? undefined : selectedPlatform.value,
      },
    });

    contactsList.value = data.data || [];
    business.value = data.business || authStore.currentBusiness || { name: 'المتجر' };
    platformCounts.value = data.platformCounts || {};
    const m = data.meta || {};
    meta.value = {
      current_page: Number(m.current_page || 1),
      last_page: Number(m.last_page || 1),
      total: Number(m.total || contactsList.value.length),
    };
    document.title = `إدارة جهات الاتصال - ${business.value.name}`;
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل جهات الاتصال.', 'error');
  } finally {
    loading.value = false;
  }
}

async function handleRefresh(event) {
  try {
    await loadContacts(1);
  } finally {
    event?.target?.complete?.();
  }
}

function onSearchInput() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    loadContacts(1);
  }, 350);
}

function filterByPlatform(plat) {
  selectedPlatform.value = plat;
  loadContacts(1);
}

function openCreateModal() {
  createErrors.value = {};
  createForm.value = {
    name: '',
    platform: 'whatsapp',
    phone: '',
    email: '',
    notes: '',
    tags: '',
  };
  isCreateModalOpen.value = true;
}

async function submitCreateContact() {
  createProcessing.value = true;
  createErrors.value = {};
  try {
    const tagsArray = createForm.value.tags
      ? createForm.value.tags.split(',').map((t) => t.trim()).filter(Boolean)
      : [];

    const { data } = await api.post('/contacts', {
      ...createForm.value,
      tags: tagsArray,
    });

    isCreateModalOpen.value = false;
    showToast(data?.message || 'تمت إضافة جهة الاتصال بنجاح.');
    await loadContacts(1);
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      createErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر إضافة جهة الاتصال.', 'error');
    }
  } finally {
    createProcessing.value = false;
  }
}

async function openContactDetail(contact) {
  selectedContact.value = contact;
  editErrors.value = {};
  editForm.value = {
    name: contact.name || '',
    phone: contact.phone || '',
    email: contact.email || '',
    notes: contact.notes || '',
    tags: Array.isArray(contact.tags) ? contact.tags.join(', ') : contact.tags || '',
  };
  isDetailModalOpen.value = true;

  try {
    const { data } = await api.get(`/contacts/${contact.id}`);
    if (data?.data?.contact) {
      selectedContact.value = data.data.contact;
    }
  } catch {
    // keep lightweight row payload if fetch fails
  }
}

async function saveContact() {
  if (!selectedContact.value || isSaving.value) return;
  isSaving.value = true;
  editErrors.value = {};
  try {
    const tagsArray = editForm.value.tags
      ? editForm.value.tags.split(',').map((t) => t.trim()).filter(Boolean)
      : [];

    const { data } = await api.patch(`/contacts/${selectedContact.value.id}`, {
      name: editForm.value.name,
      phone: editForm.value.phone,
      email: editForm.value.email,
      notes: editForm.value.notes,
      tags: tagsArray,
    });

    const updated = data?.data?.contact;
    if (updated) {
      const idx = contactsList.value.findIndex((c) => c.id === selectedContact.value.id);
      if (idx !== -1) {
        contactsList.value.splice(idx, 1, {
          ...contactsList.value[idx],
          ...updated,
        });
      }
      selectedContact.value = { ...selectedContact.value, ...updated };
    }
    showToast(data?.message || 'تم حفظ بيانات جهة الاتصال بنجاح.');
    isDetailModalOpen.value = false;
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      editErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'حدث خطأ أثناء حفظ جهة الاتصال.', 'error');
    }
  } finally {
    isSaving.value = false;
  }
}

async function exportCsv(channel = null) {
  isExportMenuOpen.value = false;
  if (exportingCsv.value) return;
  exportingCsv.value = true;
  try {
    const response = await api.get('/contacts/export', {
      params: channel ? { channel } : {},
      responseType: 'blob',
    });

    const blob = new Blob([response.data], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `contacts-${channel || 'all'}-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    showToast('تم تصدير جهات الاتصال بصيغة CSV بنجاح.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تصدير ملف CSV.', 'error');
  } finally {
    exportingCsv.value = false;
  }
}

function getPlatformBadge(platform) {
  switch (platform) {
    case 'whatsapp':
      return { name: 'واتساب', color: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30' };
    case 'facebook':
      return { name: 'فيسبوك', color: 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30' };
    case 'instagram':
      return { name: 'إنستجرام', color: 'bg-pink-50 text-pink-700 border-pink-200 dark:bg-pink-500/15 dark:text-pink-300 dark:border-pink-500/30' };
    case 'telegram':
      return { name: 'تيليجرام', color: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30' };
    case 'tiktok':
      return { name: 'تيك توك', color: 'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-500/15 dark:text-cyan-300 dark:border-cyan-500/30' };
    default:
      return { name: platform, color: 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]' };
  }
}

function formatDate(dateString) {
  if (!dateString) return '—';
  return new Date(dateString).toLocaleDateString('ar-EG', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function openConversationInInbox(convId) {
  isDetailModalOpen.value = false;
  router.push({ name: 'inbox.index', query: { conversation_id: convId } });
}

onIonViewWillEnter(() => {
  document.title = `إدارة جهات الاتصال - ${business.value?.name || 'المتجر'}`;
});

onMounted(() => {
  loadContacts(1);
});

onUnmounted(() => {
  if (searchTimeout) clearTimeout(searchTimeout);
});
</script>

<template>
  <ion-page>
    <AppShellLayout scrollable-ion-content @business-switched="loadContacts(1)">
      <template #refresher>
        <ion-refresher slot="fixed" @ionRefresh="handleRefresh">
          <ion-refresher-content pulling-text="اسحب للتحديث..." refreshing-spinner="crescent" />
        </ion-refresher>
      </template>
      <template #header>
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
          <div class="flex items-center gap-3.5 min-w-0">
            <div class="p-3 bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 rounded-2xl text-[var(--accent-primary)] shrink-0">
              <Users class="w-6 h-6" aria-hidden="true" />
            </div>
            <div class="min-w-0">
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">جهات الاتصال والعملاء</h1>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5 leading-relaxed">
                إدارة العملاء، سجل المحادثات، الوسوم والملاحظات الخاصة بـ {{ business.name }}
              </p>
            </div>
          </div>

          <div class="flex items-center flex-wrap gap-2.5 w-full sm:w-auto">
            <BaseButton
              v-if="!authStore.isReadOnly"
              class="flex-1 sm:flex-initial"
              @click="openCreateModal"
            >
              <UserPlus class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>إضافة جهة اتصال</span>
            </BaseButton>

            <div class="relative flex-1 sm:flex-initial">
              <BaseButton
                variant="secondary"
                block
                :loading="exportingCsv"
                @click="isExportMenuOpen = !isExportMenuOpen"
              >
                <Download v-if="!exportingCsv" class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
                <span>تصدير CSV</span>
                <ChevronDown class="w-4 h-4 text-[var(--text-secondary)] transition shrink-0" :class="{ 'rotate-180': isExportMenuOpen }" aria-hidden="true" />
              </BaseButton>

              <div v-if="isExportMenuOpen" class="fixed inset-0 z-40" @click="isExportMenuOpen = false"></div>

              <div
                v-if="isExportMenuOpen"
                class="absolute end-0 mt-2 w-64 rounded-2xl bg-[var(--bg-surface)] border border-[var(--border-strong)] shadow-[var(--shadow-modal)] p-2 z-50 overflow-hidden divide-y divide-[var(--border-subtle)]"
              >
                <div class="pb-1.5">
                  <button
                    type="button"
                    @click="exportCsv(null)"
                    class="w-full min-h-[44px] flex items-center justify-between px-3 py-2 rounded-xl text-sm font-semibold text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer"
                  >
                    <span class="flex items-center gap-2">
                      <Layers class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
                      <span>جميع القنوات (الكل)</span>
                    </span>
                    <span class="text-xs font-mono px-2 py-0.5 rounded-md bg-[var(--bg-elevated)] text-[var(--text-primary)] font-bold" dir="ltr">
                      {{ totalAllContacts }}
                    </span>
                  </button>
                </div>

                <div class="pt-1.5 space-y-1">
                  <button
                    v-for="ch in [
                      { id: 'whatsapp', label: 'واتساب (WhatsApp)', icon: MessageSquare, color: 'text-emerald-600 dark:text-emerald-400' },
                      { id: 'facebook', label: 'فيسبوك (Facebook)', icon: MessageCircle, color: 'text-blue-600 dark:text-blue-400' },
                      { id: 'instagram', label: 'إنستجرام (Instagram)', icon: Camera, color: 'text-pink-600 dark:text-pink-400' },
                      { id: 'telegram', label: 'تيليجرام (Telegram)', icon: Send, color: 'text-sky-600 dark:text-sky-400' },
                      { id: 'tiktok', label: 'تيك توك (TikTok)', icon: Video, color: 'text-cyan-600 dark:text-cyan-400' },
                    ]"
                    :key="ch.id"
                    type="button"
                    @click="exportCsv(ch.id)"
                    class="w-full min-h-[44px] flex items-center justify-between px-3 py-2 rounded-xl text-sm font-medium text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition cursor-pointer"
                  >
                    <span class="flex items-center gap-2">
                      <component :is="ch.icon" class="w-4 h-4 shrink-0" :class="ch.color" aria-hidden="true" />
                      <span>{{ ch.label }}</span>
                    </span>
                    <span class="text-xs font-mono px-2 py-0.5 rounded-md bg-[var(--bg-elevated)] text-[var(--text-secondary)] font-bold" dir="ltr">
                      {{ platformCounts[ch.id] || 0 }}
                    </span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>

      <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 w-full">
        <!-- Filters & Search -->
        <BaseCard class="space-y-4 lg:space-y-0 lg:flex lg:items-center lg:justify-between lg:gap-4">
          <div class="relative flex-1 max-w-md">
            <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
            <input
              v-model="searchQuery"
              type="search"
              @input="onSearchInput"
              placeholder="بحث بالاسم، الهاتف، أو البريد الإلكتروني..."
              aria-label="بحث في جهات الاتصال"
              class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] transition"
            />
            <button
              v-if="searchQuery"
              type="button"
              @click="searchQuery = ''; loadContacts(1)"
              aria-label="مسح البحث"
              class="absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] cursor-pointer"
            >
              <X class="w-4 h-4" aria-hidden="true" />
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button
              v-for="tab in [
                { id: 'all', name: 'الكل', count: totalAllContacts },
                { id: 'whatsapp', name: 'واتساب', count: platformCounts.whatsapp || 0 },
                { id: 'facebook', name: 'فيسبوك', count: platformCounts.facebook || 0 },
                { id: 'instagram', name: 'إنستجرام', count: platformCounts.instagram || 0 },
                { id: 'telegram', name: 'تيليجرام', count: platformCounts.telegram || 0 },
                { id: 'tiktok', name: 'تيك توك', count: platformCounts.tiktok || 0 },
              ]"
              :key="tab.id"
              type="button"
              @click="filterByPlatform(tab.id)"
              :aria-pressed="selectedPlatform === tab.id"
              class="cursor-pointer min-h-[44px] px-3.5 py-2 rounded-xl text-sm font-semibold border transition flex items-center gap-1.5"
              :class="selectedPlatform === tab.id
                ? 'bg-[var(--accent-primary)] text-white border-transparent shadow-xs'
                : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
            >
              <span>{{ tab.name }}</span>
              <span class="text-xs font-mono opacity-85" dir="ltr">{{ tab.count }}</span>
            </button>
          </div>
        </BaseCard>

        <!-- Contacts List -->
        <SkeletonLoader v-if="loading" :rows="4" />

        <EmptyState
          v-else-if="contactsList.length === 0"
          title="لا توجد جهات اتصال مطابقة"
          description="جرب البحث بكلمة مختلفة أو أضف جهة اتصال جديدة يدوياً."
        >
          <template #icon>
            <Users class="w-6 h-6" aria-hidden="true" />
          </template>
          <template v-if="!authStore.isReadOnly" #action>
            <BaseButton @click="openCreateModal">
              <UserPlus class="w-4 h-4" aria-hidden="true" />
              <span>إضافة جهة اتصال</span>
            </BaseButton>
          </template>
        </EmptyState>

        <template v-else>
          <!-- Mobile Stacked Cards (< md) -->
          <div class="md:hidden space-y-3">
            <BaseCard
              v-for="contact in contactsList"
              :key="'m-' + contact.id"
              interactive
              class="space-y-3 cursor-pointer"
              @click="openContactDetail(contact)"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                  <div class="w-11 h-11 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center font-bold text-[var(--text-primary)] text-sm shrink-0">
                    {{ contact.name ? contact.name.charAt(0).toUpperCase() : 'ع' }}
                  </div>
                  <div class="min-w-0">
                    <h3 class="font-bold text-[var(--text-primary)] text-sm truncate">{{ contact.name }}</h3>
                    <p class="text-xs font-mono text-[var(--text-muted)] truncate mt-0.5" dir="ltr">{{ contact.platform_sender_id }}</p>
                  </div>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold border shrink-0" :class="getPlatformBadge(contact.platform).color">
                  {{ getPlatformBadge(contact.platform).name }}
                </span>
              </div>

              <div v-if="contact.phone || contact.email" class="flex flex-wrap gap-3 text-xs text-[var(--text-secondary)] pt-1">
                <span v-if="contact.phone" class="inline-flex items-center gap-1.5 font-mono" dir="ltr">
                  <Phone class="w-3.5 h-3.5 text-[var(--text-muted)]" aria-hidden="true" />
                  <span>{{ contact.phone }}</span>
                </span>
                <span v-if="contact.email" class="inline-flex items-center gap-1.5 font-mono text-[var(--text-secondary)]" dir="ltr">
                  <Mail class="w-3.5 h-3.5 text-[var(--text-muted)]" aria-hidden="true" />
                  <span>{{ contact.email }}</span>
                </span>
              </div>

              <div v-if="contact.tags && contact.tags.length > 0" class="flex flex-wrap gap-1.5">
                <span
                  v-for="(t, i) in contact.tags"
                  :key="i"
                  class="px-2.5 py-0.5 rounded-lg bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]"
                >
                  {{ t }}
                </span>
              </div>

              <div class="pt-3 border-t border-[var(--border-subtle)] flex items-center justify-between gap-3">
                <span class="text-xs text-[var(--text-muted)]">{{ formatDate(contact.updated_at) }}</span>
                <button
                  type="button"
                  @click.stop="openContactDetail(contact)"
                  class="min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] text-sm font-semibold border border-[var(--border-strong)] transition cursor-pointer"
                >
                  <Edit2 class="w-3.5 h-3.5 text-[var(--accent-primary)]" aria-hidden="true" />
                  <span>عرض وتعديل</span>
                </button>
              </div>
            </BaseCard>
          </div>

          <!-- Desktop Compact Table (md+) -->
          <BaseCard :padded="false" class="hidden md:block overflow-hidden">
            <div class="overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-b border-[var(--border-subtle)] font-semibold text-xs">
                  <tr>
                    <th class="py-3.5 px-4 text-start">العميل</th>
                    <th class="py-3.5 px-4 text-start">المنصة</th>
                    <th class="py-3.5 px-4 text-start">الهاتف / البريد</th>
                    <th class="py-3.5 px-4 text-start">الوسوم</th>
                    <th class="py-3.5 px-4 text-start">آخر تحديث</th>
                    <th class="py-3.5 px-4 text-end">إجراءات</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr
                    v-for="contact in contactsList"
                    :key="contact.id"
                    @click="openContactDetail(contact)"
                    class="hover:bg-[var(--bg-elevated)]/60 transition cursor-pointer"
                  >
                    <td class="py-3.5 px-4">
                      <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center font-bold text-[var(--text-primary)] shrink-0">
                          {{ contact.name ? contact.name.charAt(0).toUpperCase() : 'ع' }}
                        </div>
                        <div class="min-w-0">
                          <div class="font-bold text-[var(--text-primary)] truncate max-w-[200px]">{{ contact.name }}</div>
                          <div class="text-xs font-mono text-[var(--text-muted)] truncate max-w-[200px]" dir="ltr">{{ contact.platform_sender_id }}</div>
                        </div>
                      </div>
                    </td>
                    <td class="py-3.5 px-4">
                      <span class="px-2.5 py-1 rounded-full text-xs font-semibold border whitespace-nowrap" :class="getPlatformBadge(contact.platform).color">
                        {{ getPlatformBadge(contact.platform).name }}
                      </span>
                    </td>
                    <td class="py-3.5 px-4 text-[var(--text-primary)] space-y-1 text-xs">
                      <div v-if="contact.phone" class="flex items-center gap-1.5 font-mono" dir="ltr">
                        <Phone class="w-3.5 h-3.5 text-[var(--text-muted)]" aria-hidden="true" />
                        <span>{{ contact.phone }}</span>
                      </div>
                      <div v-if="contact.email" class="flex items-center gap-1.5 font-mono text-[var(--text-secondary)]" dir="ltr">
                        <Mail class="w-3.5 h-3.5 text-[var(--text-muted)]" aria-hidden="true" />
                        <span>{{ contact.email }}</span>
                      </div>
                      <span v-if="!contact.phone && !contact.email" class="text-[var(--text-muted)]">—</span>
                    </td>
                    <td class="py-3.5 px-4">
                      <div v-if="contact.tags && contact.tags.length > 0" class="flex flex-wrap gap-1.5">
                        <span
                          v-for="(t, i) in contact.tags"
                          :key="i"
                          class="px-2 py-0.5 rounded-md bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]"
                        >
                          {{ t }}
                        </span>
                      </div>
                      <span v-else class="text-[var(--text-muted)]">—</span>
                    </td>
                    <td class="py-3.5 px-4 text-[var(--text-secondary)] text-xs whitespace-nowrap">
                      {{ formatDate(contact.updated_at) }}
                    </td>
                    <td class="py-3.5 px-4 text-end">
                      <button
                        type="button"
                        @click.stop="openContactDetail(contact)"
                        class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] transition cursor-pointer"
                        title="عرض وتعديل"
                        aria-label="عرض وتعديل جهة الاتصال"
                      >
                        <Edit2 class="w-4 h-4" aria-hidden="true" />
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BaseCard>

          <!-- Pagination Footer -->
          <BaseCard v-if="meta.last_page > 1" :padded="false">
            <div class="px-4 py-3 flex items-center justify-between text-xs sm:text-sm text-[var(--text-secondary)]">
              <span>صفحة {{ meta.current_page }} من {{ meta.last_page }} (إجمالي {{ meta.total }})</span>
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  :disabled="meta.current_page <= 1"
                  @click="loadContacts(meta.current_page - 1)"
                  aria-label="الصفحة السابقة"
                  class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] disabled:opacity-40 cursor-pointer transition"
                >
                  <ChevronRight class="w-4 h-4" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  :disabled="meta.current_page >= meta.last_page"
                  @click="loadContacts(meta.current_page + 1)"
                  aria-label="الصفحة التالية"
                  class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] disabled:opacity-40 cursor-pointer transition"
                >
                  <ChevronLeft class="w-4 h-4" aria-hidden="true" />
                </button>
              </div>
            </div>
          </BaseCard>
        </template>
      </div>

      <!-- Contact Detail & Edit Modal -->
      <BaseModal
        :show="isDetailModalOpen && Boolean(selectedContact)"
        max-width="2xl"
        @close="isDetailModalOpen = false"
      >
        <template #header>
          <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/20 text-[var(--accent-primary)] border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center font-bold shrink-0">
              {{ selectedContact?.name?.charAt(0)?.toUpperCase() || 'ع' }}
            </div>
            <div class="min-w-0">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">{{ selectedContact?.name }}</h2>
              <p class="text-xs font-mono text-[var(--text-muted)] truncate mt-0.5" dir="ltr">{{ selectedContact?.platform_sender_id }}</p>
            </div>
          </div>
        </template>

        <div v-if="selectedContact" class="space-y-5">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="edit-contact-name" value="الاسم" />
              <TextInput id="edit-contact-name" v-model="editForm.name" type="text" class="mt-1.5" :invalid="Boolean(editErrors.name)" />
              <InputError :message="editErrors.name" class="mt-1" />
            </div>
            <div>
              <InputLabel for="edit-contact-phone" value="الهاتف" />
              <TextInput id="edit-contact-phone" v-model="editForm.phone" type="text" dir="ltr" class="mt-1.5" :invalid="Boolean(editErrors.phone)" />
              <InputError :message="editErrors.phone" class="mt-1" />
            </div>
            <div>
              <InputLabel for="edit-contact-email" value="البريد الإلكتروني" />
              <TextInput id="edit-contact-email" v-model="editForm.email" type="email" dir="ltr" class="mt-1.5" :invalid="Boolean(editErrors.email)" />
              <InputError :message="editErrors.email" class="mt-1" />
            </div>
            <div>
              <InputLabel for="edit-contact-tags" value="الوسوم (مفصولة بفاصلة)" />
              <TextInput id="edit-contact-tags" v-model="editForm.tags" type="text" class="mt-1.5" />
            </div>
            <div class="sm:col-span-2">
              <InputLabel for="edit-contact-notes" value="الملاحظات الداخلية" />
              <textarea
                id="edit-contact-notes"
                v-model="editForm.notes"
                rows="3"
                class="mt-1.5 w-full bg-[var(--bg-input)] border border-[var(--border-strong)] rounded-xl p-3 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] transition"
              ></textarea>
            </div>
          </div>

          <div class="pt-4 border-t border-[var(--border-subtle)]">
            <h3 class="text-sm font-semibold text-[var(--text-primary)] mb-3 flex items-center gap-2">
              <MessageCircle class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
              <span>سجل المحادثات</span>
            </h3>
            <div v-if="selectedContact.conversations?.length" class="space-y-2.5 max-h-52 overflow-y-auto">
              <div
                v-for="conv in selectedContact.conversations"
                :key="conv.id"
                class="p-3 bg-[var(--bg-elevated)] border border-[var(--border-subtle)] rounded-xl flex items-center justify-between gap-3"
              >
                <div class="min-w-0">
                  <div class="flex items-center gap-2">
                    <span class="text-sm font-bold text-[var(--text-primary)] capitalize">{{ conv.platform }}</span>
                    <BaseBadge :tone="conv.status === 'open' ? 'success' : 'neutral'">
                      {{ conv.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
                    </BaseBadge>
                  </div>
                  <p class="text-[var(--text-secondary)] truncate text-xs mt-1">{{ conv.latest_message?.body || 'لا توجد رسائل سابقة' }}</p>
                </div>
                <BaseButton size="sm" @click="openConversationInInbox(conv.id)">
                  <span>فتح في الوارد</span>
                  <ExternalLink class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </BaseButton>
              </div>
            </div>
            <p v-else class="text-sm text-[var(--text-secondary)] py-2">لا توجد محادثات سابقة لهذا العميل.</p>
          </div>
        </div>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="ghost" @click="isDetailModalOpen = false">إغلاق</BaseButton>
            <BaseButton v-if="!authStore.isReadOnly" :loading="isSaving" @click="saveContact">
              <Save v-if="!isSaving" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ isSaving ? 'جاري الحفظ...' : 'حفظ التعديلات' }}</span>
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Create Single Contact Modal -->
      <BaseModal
        :show="isCreateModalOpen"
        title="إضافة جهة اتصال جديدة"
        subtitle="إدخال بيانات عميل يدوياً وربطه بالمنصة"
        max-width="lg"
        @close="isCreateModalOpen = false"
      >
        <form id="create-contact-form" @submit.prevent="submitCreateContact" class="space-y-4">
          <div>
            <InputLabel for="create-contact-name" value="اسم العميل *" />
            <TextInput id="create-contact-name" v-model="createForm.name" type="text" class="mt-1.5" :invalid="Boolean(createErrors.name)" required />
            <InputError :message="createErrors.name" class="mt-1" />
          </div>

          <div>
            <InputLabel for="create-contact-platform" value="المنصة التابعة *" />
            <BaseSelect id="create-contact-platform" v-model="createForm.platform" class="mt-1.5">
              <option value="whatsapp">واتساب (WhatsApp)</option>
              <option value="facebook">فيسبوك ماسنجر (Facebook)</option>
              <option value="instagram">إنستجرام دايركت (Instagram)</option>
              <option value="telegram">تيليجرام (Telegram)</option>
              <option value="tiktok">تيك توك (TikTok)</option>
            </BaseSelect>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="create-contact-phone" value="رقم الهاتف (دولي)" />
              <TextInput id="create-contact-phone" v-model="createForm.phone" type="text" dir="ltr" class="mt-1.5" :invalid="Boolean(createErrors.phone)" />
              <InputError :message="createErrors.phone" class="mt-1" />
            </div>
            <div>
              <InputLabel for="create-contact-email" value="البريد الإلكتروني" />
              <TextInput id="create-contact-email" v-model="createForm.email" type="email" dir="ltr" class="mt-1.5" :invalid="Boolean(createErrors.email)" />
              <InputError :message="createErrors.email" class="mt-1" />
            </div>
          </div>

          <div>
            <InputLabel for="create-contact-tags" value="الوسوم (مفصولة بفواصل)" />
            <TextInput id="create-contact-tags" v-model="createForm.tags" type="text" class="mt-1.5" />
          </div>

          <div>
            <InputLabel for="create-contact-notes" value="ملاحظات داخلية" />
            <textarea
              id="create-contact-notes"
              v-model="createForm.notes"
              rows="2"
              class="mt-1.5 w-full bg-[var(--bg-input)] border border-[var(--border-strong)] rounded-xl px-3.5 py-2.5 text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] resize-none transition"
            ></textarea>
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="ghost" @click="isCreateModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="create-contact-form" :loading="createProcessing">
              <Save v-if="!createProcessing" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ createProcessing ? 'جاري الحفظ...' : 'حفظ جهة الاتصال' }}</span>
            </BaseButton>
          </div>
        </template>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>
