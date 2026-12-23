<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import api from '@/services/api';
import { showToast, showConfirm } from '@/services/notifications';
import { ShieldCheck, Megaphone, Wrench, RefreshCw, Sparkles, Search, Eye, Save, Send } from 'lucide-vue-next';

const activeTab = ref('maintenance');
const loadingSettings = ref(true);
const loadingLogs = ref(true);
const savingAnnouncement = ref(false);
const savingMaintenance = ref(false);
const optimizingSystem = ref(false);
const sendingBroadcast = ref(false);

const announcementForm = reactive({ enabled: false, text: '', type: 'info' });
const savedAnnouncement = ref('');
const maintenanceForm = reactive({ enabled: false, message: '' });
const savedMaintenance = ref('');
const allUsersSimple = ref([]);

const broadcastForm = reactive({
  title: '',
  body: '',
  target: 'all',
  target_user_id: '',
  deep_link_route: '/dashboard',
});

const auditLogs = ref({ data: [], current_page: 1, last_page: 1, total: 0 });
const auditActions = ref([]);
const auditAdmins = ref([]);
const logFilters = reactive({ action: '', admin_id: '', search: '', page: 1 });
let logTimer = null;

const metaModalOpen = ref(false);
const activeLog = ref(null);

const isMaintenanceDirty = computed(() => Boolean(savedMaintenance.value) && JSON.stringify(maintenanceForm) !== savedMaintenance.value);
const isAnnouncementDirty = computed(() => Boolean(savedAnnouncement.value) && JSON.stringify(announcementForm) !== savedAnnouncement.value);
const isBroadcastDirty = computed(() => Boolean(broadcastForm.title.trim() || broadcastForm.body.trim()));

const tabs = computed(() => [
  { id: 'maintenance', label: 'وضع الصيانة', icon: Wrench, dirty: isMaintenanceDirty.value },
  { id: 'announcement', label: 'الإعلان العام', icon: Megaphone, dirty: isAnnouncementDirty.value },
  { id: 'broadcast', label: 'البث والإشعارات', icon: Sparkles, dirty: isBroadcastDirty.value },
  { id: 'logs', label: 'سجل التدقيق', icon: ShieldCheck, badge: auditLogs.value.total || 0 },
]);

const fetchSystemSettings = async () => {
  loadingSettings.value = true;
  try {
    const { data } = await api.get('/admin/system/settings');
    const payload = data?.data || {};
    if (payload.announcement) {
      Object.assign(announcementForm, payload.announcement);
      savedAnnouncement.value = JSON.stringify(announcementForm);
    }
    if (payload.maintenance) {
      Object.assign(maintenanceForm, payload.maintenance);
      savedMaintenance.value = JSON.stringify(maintenanceForm);
    }
    allUsersSimple.value = payload.allUsersSimple || [];
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل إعدادات النظام.', 'error');
  } finally {
    loadingSettings.value = false;
  }
};

const fetchAuditLogs = async (pageOverride = null) => {
  if (pageOverride !== null) logFilters.page = pageOverride;
  loadingLogs.value = true;
  try {
    const { data } = await api.get('/admin/audit-logs', {
      params: {
        page: logFilters.page,
        action: logFilters.action || undefined,
        admin_id: logFilters.admin_id || undefined,
        search: logFilters.search.trim() || undefined,
      },
    });
    const payload = data?.data || {};
    auditLogs.value = payload.auditLogs || { data: [], current_page: 1, last_page: 1, total: 0 };
    auditActions.value = payload.actions || [];
    auditAdmins.value = payload.admins || [];
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل سجل التدقيق.', 'error');
  } finally {
    loadingLogs.value = false;
  }
};

const onLogSearch = () => {
  clearTimeout(logTimer);
  logTimer = setTimeout(() => fetchAuditLogs(1), 350);
};

const saveAnnouncement = async () => {
  savingAnnouncement.value = true;
  try {
    const { data } = await api.post('/admin/system/announcement', { ...announcementForm });
    savedAnnouncement.value = JSON.stringify(announcementForm);
    showToast(data.message || 'تم حفظ الإعلان العام.', 'success');
    await fetchAuditLogs(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حفظ الإعلان.', 'error');
  } finally {
    savingAnnouncement.value = false;
  }
};

const saveMaintenance = async () => {
  if (maintenanceForm.enabled) {
    const ok = await showConfirm({
      header: 'تفعيل وضع الصيانة',
      message: 'سيتم حجب الوصول (503) عن جميع المستخدمين باستثناء السوبر أدمن.',
      confirmText: 'تفعيل الصيانة',
      cancelText: 'إلغاء',
      destructive: true,
    });
    if (!ok) return;
  }
  savingMaintenance.value = true;
  try {
    const { data } = await api.post('/admin/system/maintenance', { ...maintenanceForm });
    savedMaintenance.value = JSON.stringify(maintenanceForm);
    showToast(data.message || 'تم تحديث وضع الصيانة.', 'success');
    await fetchAuditLogs(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث وضع الصيانة.', 'error');
  } finally {
    savingMaintenance.value = false;
  }
};

const optimizeSystem = async () => {
  optimizingSystem.value = true;
  try {
    const { data } = await api.post('/admin/system/optimize');
    showToast(data.message || 'تم تنظيف الكاش بنجاح.', 'success');
    await fetchAuditLogs(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تنظيف الكاش.', 'error');
  } finally {
    optimizingSystem.value = false;
  }
};

const sendBroadcast = async () => {
  sendingBroadcast.value = true;
  try {
    const payload = {
      title: broadcastForm.title.trim(),
      body: broadcastForm.body.trim(),
      target: broadcastForm.target,
      deep_link_route: broadcastForm.deep_link_route.trim() || null,
    };
    if (broadcastForm.target === 'user') payload.target_user_id = Number(broadcastForm.target_user_id);
    const { data } = await api.post('/admin/notifications/broadcast', payload);
    showToast(data.message || 'تم إرسال الإشعار العام.', 'success');
    broadcastForm.title = '';
    broadcastForm.body = '';
    await fetchAuditLogs(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إرسال الإشعار.', 'error');
  } finally {
    sendingBroadcast.value = false;
  }
};

const openLogMeta = (log) => {
  activeLog.value = log;
  metaModalOpen.value = true;
};

const previewClass = computed(() => {
  if (announcementForm.type === 'danger') return 'bg-rose-500/15 border-rose-500/40 text-rose-800 dark:text-rose-200';
  if (announcementForm.type === 'warning') return 'bg-amber-500/15 border-amber-500/40 text-amber-800 dark:text-amber-200';
  return 'bg-sky-500/15 border-sky-500/40 text-sky-800 dark:text-sky-200';
});

onIonViewWillEnter(() => {
  document.title = 'الأمان والنظام — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'الأمان والنظام — الإدارة العليا - Vertex';
  fetchSystemSettings();
  fetchAuditLogs();
});

onUnmounted(() => {
  clearTimeout(logTimer);
});
</script>

<template>
  <ion-page>
    <AdminLayout>
      <div class="space-y-5">
        <BaseCard class="space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">الأمان والنظام</h1>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">وضع الصيانة، الإعلان العام، البث الجماعي، وسجل التدقيق</p>
            </div>
            <BaseButton variant="soft" :loading="optimizingSystem" @click="optimizeSystem">
              <RefreshCw v-if="!optimizingSystem" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>تنظيف الكاش (optimize:clear)</span>
            </BaseButton>
          </div>
          <AdminTabsBar v-model="activeTab" :tabs="tabs" />
        </BaseCard>

        <SkeletonLoader v-if="loadingSettings && activeTab !== 'logs'" :rows="3" />

        <!-- MAINTENANCE -->
        <BaseCard v-else-if="activeTab === 'maintenance'" class="space-y-5 max-w-3xl">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold flex items-center gap-2"><Wrench class="w-4 h-4 text-rose-500" /><span>وضع الصيانة الشامل (503)</span></h2>
            <BaseBadge :tone="maintenanceForm.enabled ? 'danger' : 'success'">{{ maintenanceForm.enabled ? 'مفعل' : 'متوقف' }}</BaseBadge>
          </div>
          <form @submit.prevent="saveMaintenance" class="space-y-4">
            <label class="flex items-center gap-2.5 text-sm font-semibold cursor-pointer">
              <input v-model="maintenanceForm.enabled" type="checkbox" class="rounded w-4 h-4" />
              <span>تفعيل وضع الصيانة الشامل (المشرف العام غير متأثر)</span>
            </label>
            <div>
              <InputLabel for="sm-msg" value="رسالة الصيانة المعروضة للمستخدمين" class="mb-1.5" />
              <textarea id="sm-msg" v-model="maintenanceForm.message" rows="3" class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm"></textarea>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="isMaintenanceDirty" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :variant="maintenanceForm.enabled ? 'danger' : 'primary'" :loading="savingMaintenance">
                <Save class="w-4 h-4 shrink-0" /><span>حفظ وضع الصيانة</span>
              </BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- ANNOUNCEMENT -->
        <BaseCard v-else-if="activeTab === 'announcement'" class="space-y-5 max-w-3xl">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold flex items-center gap-2"><Megaphone class="w-4 h-4 text-amber-500" /><span>شريط الإعلان العام</span></h2>
            <BaseBadge :tone="announcementForm.enabled ? 'warning' : 'neutral'">{{ announcementForm.enabled ? 'ظاهر' : 'مخفي' }}</BaseBadge>
          </div>
          <form @submit.prevent="saveAnnouncement" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <label class="flex items-center gap-2.5 text-sm font-semibold cursor-pointer">
                <input v-model="announcementForm.enabled" type="checkbox" class="rounded w-4 h-4" />
                <span>عرض الشريط لجميع المستخدمين</span>
              </label>
              <div class="w-40 shrink-0">
                <BaseSelect v-model="announcementForm.type">
                  <option value="info">معلومة (info)</option>
                  <option value="warning">تحذير (warning)</option>
                  <option value="danger">عاجل (danger)</option>
                </BaseSelect>
              </div>
            </div>
            <div>
              <InputLabel for="sa-txt" value="نص الإعلان" class="mb-1.5" />
              <textarea id="sa-txt" v-model="announcementForm.text" rows="3" placeholder="تنبيه هام للمستخدمين..." class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm"></textarea>
            </div>
            <div v-if="announcementForm.text.trim()" class="space-y-1.5">
              <div class="text-xs text-[var(--text-muted)]">معاينة مباشرة:</div>
              <div class="px-4 py-2.5 rounded-xl border text-sm font-medium" :class="previewClass">{{ announcementForm.text }}</div>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="isAnnouncementDirty" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingAnnouncement">
                <Save class="w-4 h-4 shrink-0" /><span>حفظ الإعلان</span>
              </BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- BROADCAST -->
        <BaseCard v-else-if="activeTab === 'broadcast'" class="space-y-5 max-w-3xl">
          <h2 class="text-base font-bold flex items-center gap-2 border-b border-[var(--border-subtle)] pb-3"><Sparkles class="w-4 h-4 text-purple-500" /><span>إرسال إشعار عام (Push &amp; In-App Broadcast)</span></h2>
          <form @submit.prevent="sendBroadcast" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><InputLabel for="sb-title" value="العنوان" class="mb-1.5" /><TextInput id="sb-title" v-model="broadcastForm.title" required /></div>
              <div>
                <InputLabel for="sb-target" value="الجمهور" class="mb-1.5" />
                <BaseSelect id="sb-target" v-model="broadcastForm.target">
                  <option value="all">الجميع (الملاك + الفريق)</option>
                  <option value="owners">الملاك فقط</option>
                  <option value="team">الفريق فقط</option>
                  <option value="user">مستخدم محدد</option>
                </BaseSelect>
              </div>
            </div>
            <div v-if="broadcastForm.target === 'user'">
              <InputLabel for="sb-user" value="اختر المستخدم" class="mb-1.5" />
              <BaseSelect id="sb-user" v-model="broadcastForm.target_user_id" required>
                <option value="">— اختر مستخدماً —</option>
                <option v-for="u in allUsersSimple" :key="u.id" :value="u.id">{{ u.name }} ({{ u.email }})</option>
              </BaseSelect>
            </div>
            <div><InputLabel for="sb-body" value="نص الرسالة" class="mb-1.5" /><textarea id="sb-body" v-model="broadcastForm.body" rows="3" required class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm"></textarea></div>
            <div><InputLabel for="sb-route" value="المسار عند الضغط (اختياري)" class="mb-1.5" /><TextInput id="sb-route" v-model="broadcastForm.deep_link_route" dir="ltr" class="font-mono" /></div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="isBroadcastDirty" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> مسودة غير مرسلة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">املأ الحقول للإرسال</span>
              <BaseButton type="submit" :loading="sendingBroadcast">
                <Send class="w-4 h-4 shrink-0" /><span>إرسال الإشعار الآن</span>
              </BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- AUDIT LOGS -->
        <BaseCard v-else class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="relative md:col-span-6">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input v-model="logFilters.search" @input="onLogSearch" type="search" placeholder="بحث في سجل التدقيق..." class="w-full min-h-[44px] ps-9 pe-3 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm" />
            </div>
            <div class="md:col-span-3">
              <BaseSelect v-model="logFilters.action" @change="fetchAuditLogs(1)">
                <option value="">كل العمليات</option>
                <option v-for="act in auditActions" :key="act" :value="act">{{ act }}</option>
              </BaseSelect>
            </div>
            <div class="md:col-span-3">
              <BaseSelect v-model="logFilters.admin_id" @change="fetchAuditLogs(1)">
                <option value="">كل المشرفين</option>
                <option v-for="a in auditAdmins" :key="a.id" :value="a.id">{{ a.name }}</option>
              </BaseSelect>
            </div>
          </div>

          <SkeletonLoader v-if="loadingLogs && auditLogs.data.length === 0" :rows="4" />
          <EmptyState v-else-if="auditLogs.data.length === 0" title="لا توجد سجلات تدقيق مطابقة" description="ستظهر هنا كل العمليات الإدارية الحساسة فور تنفيذها.">
            <template #icon><ShieldCheck class="w-6 h-6" aria-hidden="true" /></template>
          </EmptyState>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm text-start">
              <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                <tr>
                  <th class="py-3 px-2 text-start">العملية</th>
                  <th class="py-3 px-2 text-start">الملخص</th>
                  <th class="py-3 px-2 text-start">المشرف</th>
                  <th class="py-3 px-2 text-center">IP</th>
                  <th class="py-3 px-2 text-center">الوقت</th>
                  <th class="py-3 px-2 text-end">بيانات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="log in auditLogs.data" :key="log.id">
                  <td class="py-3 px-2 font-mono text-xs text-indigo-700 dark:text-indigo-300 font-semibold" dir="ltr">{{ log.action }}</td>
                  <td class="py-3 px-2 text-xs">{{ log.summary }}</td>
                  <td class="py-3 px-2 text-xs">{{ log.admin?.name || 'Admin' }}</td>
                  <td class="py-3 px-2 text-center font-mono text-[11px]" dir="ltr">{{ log.ip_address || '—' }}</td>
                  <td class="py-3 px-2 text-center font-mono text-[11px]">{{ log.created_at ? new Date(log.created_at).toLocaleString('ar-EG') : '' }}</td>
                  <td class="py-3 px-2 text-end">
                    <BaseButton v-if="log.metadata" size="sm" variant="ghost" @click="openLogMeta(log)"><Eye class="w-3.5 h-3.5" /></BaseButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="(auditLogs.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)] text-xs">
            <span>صفحة {{ auditLogs.current_page }} من {{ auditLogs.last_page }}</span>
            <div class="flex gap-2">
              <BaseButton size="sm" variant="secondary" :disabled="auditLogs.current_page <= 1" @click="fetchAuditLogs(auditLogs.current_page - 1)">السابق</BaseButton>
              <BaseButton size="sm" variant="secondary" :disabled="auditLogs.current_page >= auditLogs.last_page" @click="fetchAuditLogs(auditLogs.current_page + 1)">التالي</BaseButton>
            </div>
          </div>
        </BaseCard>
      </div>

      <BaseModal :show="metaModalOpen" max-width="lg" :title="activeLog ? `تفاصيل العملية: ${activeLog.action}` : 'Metadata'" @close="metaModalOpen = false">
        <pre v-if="activeLog" dir="ltr" class="p-4 rounded-xl bg-slate-950 text-emerald-200 text-xs overflow-auto max-h-[60vh] font-mono">{{ JSON.stringify(activeLog.metadata, null, 2) }}</pre>
      </BaseModal>
    </AdminLayout>
  </ion-page>
</template>
