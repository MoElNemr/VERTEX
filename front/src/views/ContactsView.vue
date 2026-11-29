<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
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

onMounted(() => {
  loadContacts(1);
});

onUnmounted(() => {
  if (searchTimeout) clearTimeout(searchTimeout);
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="loadContacts(1)">
      <template #header>
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
          <div class="flex items-center gap-3">
            <div class="p-2.5 bg-blue-600/10 border border-blue-500/20 rounded-xl text-blue-400">
              <Users class="w-6 h-6" />
            </div>
            <div>
              <h2 class="text-xl font-bold text-white tracking-wide">جهات الاتصال والعملاء</h2>
              <p class="text-xs text-slate-400 mt-0.5">
                إدارة العملاء، سجل المحادثات، الوسوم والملاحظات الخاصة بمتجر {{ business.name }}
              </p>
            </div>
          </div>

          <div class="flex items-center flex-wrap gap-2 w-full sm:w-auto">
            <button
              v-if="!authStore.isReadOnly"
              type="button"
              @click="openCreateModal"
              class="cursor-pointer w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow-sm"
            >
              <UserPlus class="w-4 h-4" />
              <span>إضافة جهة اتصال</span>
            </button>

            <div class="relative w-full sm:w-auto">
              <button
                type="button"
                :disabled="exportingCsv"
                @click="isExportMenuOpen = !isExportMenuOpen"
                class="cursor-pointer w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-200 border border-slate-700/80 text-xs font-bold transition shadow-sm disabled:opacity-60"
              >
                <Loader2 v-if="exportingCsv" class="w-4 h-4 animate-spin text-blue-400" />
                <Download v-else class="w-4 h-4 text-blue-400" />
                <span>تصدير CSV</span>
                <ChevronDown class="w-3.5 h-3.5 text-slate-400 transition" :class="{ 'rotate-180': isExportMenuOpen }" />
              </button>

              <div v-if="isExportMenuOpen" class="fixed inset-0 z-40" @click="isExportMenuOpen = false"></div>

              <div
                v-if="isExportMenuOpen"
                class="absolute end-0 mt-2 w-64 rounded-xl bg-slate-900 border border-slate-700 shadow-2xl p-1.5 z-50 overflow-hidden divide-y divide-slate-800/80"
              >
                <div class="p-1 space-y-1">
                  <button
                    type="button"
                    @click="exportCsv(null)"
                    class="w-full flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                  >
                    <div class="flex items-center gap-2">
                      <Layers class="w-4 h-4 text-blue-400" />
                      <span>جميع القنوات (الكل)</span>
                    </div>
                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 font-bold">
                      {{ totalAllContacts }}
                    </span>
                  </button>
                </div>

                <div class="p-1 space-y-1">
                  <button
                    v-for="ch in [
                      { id: 'whatsapp', label: 'واتساب (WhatsApp)', icon: MessageSquare, color: 'text-emerald-400' },
                      { id: 'facebook', label: 'فيسبوك (Facebook)', icon: MessageCircle, color: 'text-blue-400' },
                      { id: 'instagram', label: 'إنستجرام (Instagram)', icon: Camera, color: 'text-pink-400' },
                      { id: 'telegram', label: 'تيليجرام (Telegram)', icon: Send, color: 'text-sky-400' },
                      { id: 'tiktok', label: 'تيك توك (TikTok)', icon: Video, color: 'text-cyan-400' },
                    ]"
                    :key="ch.id"
                    type="button"
                    @click="exportCsv(ch.id)"
                    class="w-full flex items-center justify-between p-2 rounded-lg text-xs font-semibold text-slate-200 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                  >
                    <div class="flex items-center gap-2">
                      <component :is="ch.icon" class="w-4 h-4" :class="ch.color" />
                      <span>{{ ch.label }}</span>
                    </div>
                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 font-bold">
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
        <div class="p-4 rounded-2xl bg-slate-900 border border-slate-800 flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">
          <div class="relative flex-1 max-w-md">
            <input
              v-model="searchQuery"
              type="text"
              @input="onSearchInput"
              placeholder="بحث بالاسم، الهاتف، أو البريد الإلكتروني..."
              class="w-full ps-9 pe-8 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-slate-100 placeholder-slate-500 focus:border-blue-500 focus:ring-0"
            />
            <Search class="w-4 h-4 text-slate-500 absolute start-3 top-3 pointer-events-none" />
            <button
              v-if="searchQuery"
              type="button"
              @click="searchQuery = ''; loadContacts(1)"
              class="absolute end-3 top-2.5 text-slate-400 hover:text-white cursor-pointer"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-1.5">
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
              class="cursor-pointer px-3 py-1.5 rounded-xl text-xs font-semibold border transition flex items-center gap-1.5"
              :class="selectedPlatform === tab.id
                ? 'bg-blue-600 text-white border-blue-500 shadow-sm'
                : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-white'"
            >
              <span>{{ tab.name }}</span>
              <span class="text-[10px] font-mono opacity-80">{{ tab.count }}</span>
            </button>
          </div>
        </div>

        <!-- Contacts Table -->
        <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
          <div v-if="loading" class="py-12 flex items-center justify-center text-xs text-slate-400 gap-2">
            <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
            <span>جاري تحميل جهات الاتصال...</span>
          </div>

          <div v-else-if="contactsList.length === 0" class="py-16 text-center text-slate-500 text-xs space-y-2">
            <Users class="w-10 h-10 mx-auto text-slate-700 opacity-70" />
            <p class="font-semibold text-slate-400">لا توجد جهات اتصال مطابقة</p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-xs text-start">
              <thead class="bg-slate-950/60 text-slate-400 border-b border-slate-800 font-semibold">
                <tr>
                  <th class="py-3.5 px-4 text-start">العميل</th>
                  <th class="py-3.5 px-4 text-start">المنصة</th>
                  <th class="py-3.5 px-4 text-start">الهاتف / البريد</th>
                  <th class="py-3.5 px-4 text-start">الوسوم</th>
                  <th class="py-3.5 px-4 text-start">آخر تحديث</th>
                  <th class="py-3.5 px-4 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr
                  v-for="contact in contactsList"
                  :key="contact.id"
                  @click="openContactDetail(contact)"
                  class="hover:bg-slate-800/40 transition cursor-pointer"
                >
                  <td class="py-3.5 px-4">
                    <div class="flex items-center gap-3">
                      <div class="w-9 h-9 rounded-xl bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-slate-200 shrink-0">
                        {{ contact.name ? contact.name.charAt(0).toUpperCase() : 'ع' }}
                      </div>
                      <div class="min-w-0">
                        <div class="font-bold text-white truncate max-w-[180px]">{{ contact.name }}</div>
                        <div class="text-[10px] font-mono text-slate-500 truncate max-w-[180px]">{{ contact.platform_sender_id }}</div>
                      </div>
                    </div>
                  </td>
                  <td class="py-3.5 px-4">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border" :class="getPlatformBadge(contact.platform).color">
                      {{ getPlatformBadge(contact.platform).name }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-slate-300 space-y-0.5">
                    <div v-if="contact.phone" class="flex items-center gap-1 font-mono" dir="ltr">
                      <Phone class="w-3 h-3 text-slate-500" />
                      <span>{{ contact.phone }}</span>
                    </div>
                    <div v-if="contact.email" class="flex items-center gap-1 font-mono text-slate-400" dir="ltr">
                      <Mail class="w-3 h-3 text-slate-500" />
                      <span>{{ contact.email }}</span>
                    </div>
                    <span v-if="!contact.phone && !contact.email" class="text-slate-600">—</span>
                  </td>
                  <td class="py-3.5 px-4">
                    <div v-if="contact.tags && contact.tags.length > 0" class="flex flex-wrap gap-1">
                      <span
                        v-for="(t, i) in contact.tags"
                        :key="i"
                        class="px-2 py-0.5 rounded bg-slate-950 border border-slate-800 text-[10px] text-slate-300"
                      >
                        {{ t }}
                      </span>
                    </div>
                    <span v-else class="text-slate-600">—</span>
                  </td>
                  <td class="py-3.5 px-4 text-slate-400 text-[11px]">
                    {{ formatDate(contact.updated_at) }}
                  </td>
                  <td class="py-3.5 px-4 text-end">
                    <button
                      type="button"
                      @click.stop="openContactDetail(contact)"
                      class="p-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition cursor-pointer"
                      title="عرض وتعديل"
                    >
                      <Edit2 class="w-3.5 h-3.5" />
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination Footer -->
          <div v-if="meta.last_page > 1" class="px-4 py-3 border-t border-slate-800 flex items-center justify-between text-xs text-slate-400">
            <span>صفحة {{ meta.current_page }} من {{ meta.last_page }} (إجمالي {{ meta.total }})</span>
            <div class="flex items-center gap-1.5">
              <button
                type="button"
                :disabled="meta.current_page <= 1"
                @click="loadContacts(meta.current_page - 1)"
                class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 disabled:opacity-40 cursor-pointer"
              >
                <ChevronRight class="w-4 h-4" />
              </button>
              <button
                type="button"
                :disabled="meta.current_page >= meta.last_page"
                @click="loadContacts(meta.current_page + 1)"
                class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 disabled:opacity-40 cursor-pointer"
              >
                <ChevronLeft class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Contact Detail & Edit Modal -->
      <div
        v-if="isDetailModalOpen && selectedContact"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm overflow-y-auto"
        @click.self="isDetailModalOpen = false"
      >
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-2xl p-6 shadow-2xl space-y-5 my-8">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-blue-600/20 text-blue-400 border border-blue-500/30 flex items-center justify-center font-bold">
                {{ selectedContact.name?.charAt(0)?.toUpperCase() || 'ع' }}
              </div>
              <div>
                <h3 class="text-sm font-bold text-white">{{ selectedContact.name }}</h3>
                <p class="text-[11px] font-mono text-slate-400">{{ selectedContact.platform_sender_id }}</p>
              </div>
            </div>
            <button type="button" @click="isDetailModalOpen = false" class="p-1.5 rounded-lg text-slate-400 hover:text-white cursor-pointer">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">الاسم</label>
              <input v-model="editForm.name" type="text" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white" />
              <InputError :message="editErrors.name" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">الهاتف</label>
              <input v-model="editForm.phone" type="text" dir="ltr" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white" />
              <InputError :message="editErrors.phone" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">البريد الإلكتروني</label>
              <input v-model="editForm.email" type="email" dir="ltr" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white" />
              <InputError :message="editErrors.email" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">الوسوم (مفصولة بفاصلة)</label>
              <input v-model="editForm.tags" type="text" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white" />
            </div>
            <div class="sm:col-span-2">
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">الملاحظات الداخلية</label>
              <textarea v-model="editForm.notes" rows="3" class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white"></textarea>
            </div>
          </div>

          <div class="pt-3 border-t border-slate-800">
            <h4 class="text-xs font-bold text-slate-300 mb-2.5 flex items-center gap-1.5">
              <MessageCircle class="w-3.5 h-3.5 text-blue-400" />
              <span>سجل المحادثات</span>
            </h4>
            <div v-if="selectedContact.conversations?.length" class="space-y-2 max-h-48 overflow-y-auto">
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
                  <p class="text-slate-400 truncate text-[11px] mt-0.5">{{ conv.latest_message?.body || 'لا توجد رسائل سابقة' }}</p>
                </div>
                <button
                  type="button"
                  @click="openConversationInInbox(conv.id)"
                  class="cursor-pointer shrink-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition"
                >
                  <span>فتح في الوارد</span>
                  <ExternalLink class="w-3 h-3" />
                </button>
              </div>
            </div>
            <p v-else class="text-xs text-slate-500 py-2">لا توجد محادثات سابقة لهذا العميل.</p>
          </div>

          <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-800">
            <button
              type="button"
              @click="isDetailModalOpen = false"
              class="cursor-pointer px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800 transition"
            >
              إغلاق
            </button>
            <button
              v-if="!authStore.isReadOnly"
              type="button"
              :disabled="isSaving"
              @click="saveContact"
              class="cursor-pointer px-5 py-2.5 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white transition flex items-center gap-2 disabled:opacity-50"
            >
              <Loader2 v-if="isSaving" class="w-4 h-4 animate-spin" />
              <Save v-else class="w-4 h-4" />
              <span>{{ isSaving ? 'جاري الحفظ...' : 'حفظ التعديلات' }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Create Single Contact Modal -->
      <div
        v-if="isCreateModalOpen"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/80 backdrop-blur-sm"
        @click.self="isCreateModalOpen = false"
      >
        <div class="bg-slate-900 border border-slate-800 w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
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
            <button type="button" @click="isCreateModalOpen = false" class="cursor-pointer p-1.5 rounded-lg text-slate-400 hover:text-white">
              <X class="w-4 h-4" />
            </button>
          </div>

          <form @submit.prevent="submitCreateContact" class="p-4 sm:p-5 space-y-4 overflow-y-auto">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">اسم العميل *</label>
              <input v-model="createForm.name" type="text" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100" />
              <InputError :message="createErrors.name" />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">المنصة التابعة *</label>
              <select v-model="createForm.platform" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100">
                <option value="whatsapp">واتساب (WhatsApp)</option>
                <option value="facebook">فيسبوك ماسنجر (Facebook)</option>
                <option value="instagram">إنستجرام دايركت (Instagram)</option>
                <option value="telegram">تيليجرام (Telegram)</option>
                <option value="tiktok">تيك توك (TikTok)</option>
              </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">رقم الهاتف (دولي)</label>
                <input v-model="createForm.phone" type="text" dir="ltr" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100" />
                <InputError :message="createErrors.phone" />
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">البريد الإلكتروني</label>
                <input v-model="createForm.email" type="email" dir="ltr" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100" />
                <InputError :message="createErrors.email" />
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">الوسوم (مفصولة بفواصل)</label>
              <input v-model="createForm.tags" type="text" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100" />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1.5">ملاحظات داخلية</label>
              <textarea v-model="createForm.notes" rows="2" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-100 resize-none"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-800 flex items-center justify-end gap-3">
              <button type="button" @click="isCreateModalOpen = false" class="cursor-pointer px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-400 hover:text-white">
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="createProcessing"
                class="cursor-pointer px-5 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white transition flex items-center gap-2 disabled:opacity-50"
              >
                <Loader2 v-if="createProcessing" class="w-4 h-4 animate-spin" />
                <Save v-else class="w-4 h-4" />
                <span>{{ createProcessing ? 'جاري الحفظ...' : 'حفظ جهة الاتصال' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </AppShellLayout>
  </ion-page>
</template>
