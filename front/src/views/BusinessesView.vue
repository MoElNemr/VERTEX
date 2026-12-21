<script setup>
import { onMounted, ref } from 'vue';
import { IonPage, IonRefresher, IonRefresherContent, onIonViewWillEnter } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import { useBusinessStore } from '@/stores/business';
import {
  AlertCircle,
  ArrowUpRight,
  Building2,
  CheckCircle2,
  Loader2,
  MessageSquare,
  Plus,
  Radio,
  Sparkles,
  Users,
  X,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const businessStore = useBusinessStore();

const loading = ref(true);
const businesses = ref([]);
const canCreateBusiness = ref(false);
const currentSubscription = ref(null);

const isCreating = ref(false);
const newBusinessName = ref('');
const processing = ref(false);
const errors = ref({});

async function loadBusinesses() {
  loading.value = true;
  try {
    const { data } = await api.get('/businesses');
    const payload = data?.data || {};
    businesses.value = payload.businesses || [];
    canCreateBusiness.value = Boolean(payload.canCreateBusiness);
    currentSubscription.value = payload.currentSubscription || null;
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل قائمة المتاجر.', 'error');
  } finally {
    loading.value = false;
  }
}

async function handleRefresh(event) {
  try {
    await loadBusinesses();
  } finally {
    event?.target?.complete?.();
  }
}

async function createBusiness() {
  processing.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/businesses', { name: newBusinessName.value });
    if (data?.data?.bootstrap) {
      await authStore.applyBootstrap(data.data.bootstrap);
    }
    newBusinessName.value = '';
    isCreating.value = false;
    showToast(data?.message || 'تم إنشاء المتجر بنجاح.');
    await loadBusinesses();
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر إنشاء المتجر.', 'error');
    }
  } finally {
    processing.value = false;
  }
}

async function switchBusiness(id) {
  try {
    const res = await businessStore.switchBusiness(id);
    showToast(res?.business?.name ? `تم التحويل إلى متجر ${res.business.name}` : 'تم تفعيل المتجر بنجاح.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تفعيل المتجر.', 'error');
  }
}

onIonViewWillEnter(() => {
  document.title = 'المتاجر وبيئات العمل - VERTEX';
});

onMounted(() => {
  document.title = 'المتاجر وبيئات العمل - VERTEX';
  loadBusinesses();
});
</script>

<template>
  <ion-page>
    <AppShellLayout scrollable-ion-content @business-switched="loadBusinesses">
      <template #refresher>
        <ion-refresher slot="fixed" @ionRefresh="handleRefresh">
          <ion-refresher-content pulling-text="اسحب للتحديث..." refreshing-spinner="crescent" />
        </ion-refresher>
      </template>
      <div class="border-b border-[var(--border-subtle)] bg-[var(--bg-surface)]/80 backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 sm:gap-6">
            <div>
              <BaseBadge tone="primary" class="mb-2.5">
                <Sparkles class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>مساحات العمل الموحدة</span>
              </BaseBadge>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">
                المتاجر وبيئات العمل
              </h1>
              <p class="mt-1.5 text-sm text-[var(--text-secondary)] max-w-2xl leading-relaxed">
                كل متجر يمثل بيئة عمل مستقلة بقنواته ورسائله وفريقه. اختر المتجر للبدء في الرد الفوري أو أضف متجراً جديداً.
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto">
              <div class="flex items-center gap-4 bg-[var(--bg-elevated)] px-4 py-2.5 rounded-2xl border border-[var(--border-subtle)]">
                <div class="text-start">
                  <span class="block text-xs font-semibold text-[var(--text-muted)]">إجمالي المتاجر</span>
                  <span class="text-base font-black text-[var(--text-primary)] font-mono">{{ businesses.length }}</span>
                </div>
                <div class="w-px h-7 bg-[var(--border-subtle)]"></div>
                <div class="text-start">
                  <span class="block text-xs font-semibold text-[var(--text-muted)]">الباقة</span>
                  <span class="text-xs font-bold text-[var(--accent-primary)]">{{ currentSubscription?.plan?.name || 'الأساسية' }}</span>
                </div>
              </div>

              <BaseButton
                v-if="canCreateBusiness"
                size="md"
                class="flex-1 sm:flex-initial"
                @click="isCreating = true"
              >
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>متجر جديد</span>
              </BaseButton>
            </div>
          </div>
        </div>
      </div>

      <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 w-full">
        <div
          v-if="!loading && !canCreateBusiness"
          class="rounded-2xl bg-amber-50 dark:bg-amber-500/10 p-4 sm:p-5 border border-amber-200 dark:border-amber-500/30 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
        >
          <div class="flex items-start sm:items-center gap-3.5">
            <div class="p-2.5 bg-amber-100 dark:bg-amber-500/20 rounded-xl text-amber-700 dark:text-amber-300 shrink-0">
              <AlertCircle class="w-5 h-5" aria-hidden="true" />
            </div>
            <div>
              <h2 class="text-sm font-bold text-amber-900 dark:text-amber-100">الحد الأقصى للمتاجر في باقتك الحالية</h2>
              <p class="text-sm text-amber-800 dark:text-amber-200/85 mt-0.5 leading-relaxed">
                لقد استهلكت جميع المتاجر المتاحة في خطتك. قم بالترقية لإضافة متاجر جديدة.
              </p>
            </div>
          </div>
          <router-link
            :to="{ name: 'subscription.index' }"
            class="min-h-[44px] inline-flex items-center justify-center whitespace-nowrap px-4 py-2.5 rounded-xl text-sm font-semibold text-white dark:text-slate-950 bg-amber-600 hover:bg-amber-700 dark:bg-amber-400 dark:hover:bg-amber-300 transition w-full sm:w-auto"
          >
            ترقية الخطة
          </router-link>
        </div>

        <SkeletonLoader v-if="loading" :rows="3" />

        <EmptyState
          v-else-if="businesses.length === 0"
          title="لا توجد متاجر مسجلة"
          description="أنشئ متجرك الأول للبدء في ربط قنوات التواصل واستقبال الرسائل."
        >
          <template #icon>
            <Building2 class="w-6 h-6" aria-hidden="true" />
          </template>
          <template v-if="canCreateBusiness" #action>
            <BaseButton @click="isCreating = true">
              <Plus class="w-4 h-4" aria-hidden="true" />
              <span>إنشاء متجر جديد</span>
            </BaseButton>
          </template>
        </EmptyState>

        <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
          <BaseCard
            v-for="b in businesses"
            :key="b.id"
            interactive
            class="group flex flex-col justify-between"
            :class="
              authStore.currentBusiness?.id === b.id
                ? 'border-[var(--accent-primary)] ring-2 ring-[var(--accent-soft)]'
                : ''
            "
          >
            <div>
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0 flex-1">
                  <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo-600 to-indigo-500 text-white flex items-center justify-center font-black text-lg shadow-sm shrink-0">
                    {{ b.name.charAt(0).toUpperCase() }}
                  </div>
                  <div class="min-w-0 flex-1">
                    <h3 class="font-semibold text-base sm:text-lg text-[var(--text-primary)] group-hover:text-[var(--accent-primary)] transition leading-snug line-clamp-2">
                      {{ b.name }}
                    </h3>
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 mt-1.5">
                      <span class="inline-flex items-center gap-1 text-xs text-[var(--text-secondary)] whitespace-nowrap">
                        <Users class="w-3.5 h-3.5 text-[var(--text-muted)] shrink-0" aria-hidden="true" />
                        <span>{{ b.team_members_count ?? 0 }} أعضاء</span>
                      </span>
                      <span class="text-[var(--text-muted)]" aria-hidden="true">•</span>
                      <span class="inline-flex items-center gap-1 text-xs text-[var(--text-secondary)] whitespace-nowrap">
                        <MessageSquare class="w-3.5 h-3.5 text-[var(--text-muted)] shrink-0" aria-hidden="true" />
                        <span>{{ b.conversations_count ?? 0 }} محادثة</span>
                      </span>
                    </div>
                  </div>
                </div>

                <BaseBadge v-if="authStore.currentBusiness?.id === b.id" tone="success" dot pulse class="shrink-0">
                  النشط
                </BaseBadge>
              </div>

              <div class="mt-5 pt-4 border-t border-[var(--border-subtle)] space-y-2.5">
                <div class="flex items-center justify-between text-xs font-semibold text-[var(--text-secondary)]">
                  <span>القنوات الرقمية</span>
                  <span class="text-[var(--text-muted)]">حساب واحد لكل منصة</span>
                </div>

                <div class="grid grid-cols-2 gap-2.5 pt-0.5">
                  <div
                    class="p-3 rounded-xl border transition flex flex-col justify-between gap-1.5"
                    :class="b.whatsapp_account?.status === 'connected' ? 'bg-emerald-50 border-emerald-200 dark:bg-emerald-500/10 dark:border-emerald-500/30' : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)]'"
                  >
                    <div class="flex items-center justify-between">
                      <span class="text-xs font-bold text-[var(--text-primary)]">واتساب</span>
                      <Radio class="w-3.5 h-3.5" :class="b.whatsapp_account?.status === 'connected' ? 'text-emerald-600 dark:text-emerald-400 animate-pulse' : 'text-[var(--text-muted)]'" aria-hidden="true" />
                    </div>
                    <span class="text-xs font-bold" :class="b.whatsapp_account?.status === 'connected' ? 'text-emerald-700 dark:text-emerald-300' : 'text-[var(--text-secondary)]'">
                      {{ b.whatsapp_account?.status === 'connected' ? 'متصل' : 'غير متصل' }}
                    </span>
                  </div>

                  <div
                    class="p-3 rounded-xl border transition flex flex-col justify-between gap-1.5"
                    :class="b.facebook_account?.status === 'connected' ? 'bg-blue-50 border-blue-200 dark:bg-blue-500/10 dark:border-blue-500/30' : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)]'"
                  >
                    <div class="flex items-center justify-between">
                      <span class="text-xs font-bold text-[var(--text-primary)]">فيسبوك</span>
                      <Radio class="w-3.5 h-3.5" :class="b.facebook_account?.status === 'connected' ? 'text-blue-600 dark:text-blue-400' : 'text-[var(--text-muted)]'" aria-hidden="true" />
                    </div>
                    <span class="text-xs font-bold" :class="b.facebook_account?.status === 'connected' ? 'text-blue-700 dark:text-blue-300' : 'text-[var(--text-secondary)]'">
                      {{ b.facebook_account?.status === 'connected' ? 'متصل' : 'غير متصل' }}
                    </span>
                  </div>

                  <div
                    class="p-3 rounded-xl border transition flex flex-col justify-between gap-1.5"
                    :class="b.instagram_account?.status === 'connected' ? 'bg-pink-50 border-pink-200 dark:bg-pink-500/10 dark:border-pink-500/30' : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)]'"
                  >
                    <div class="flex items-center justify-between">
                      <span class="text-xs font-bold text-[var(--text-primary)]">إنستجرام</span>
                      <Radio class="w-3.5 h-3.5" :class="b.instagram_account?.status === 'connected' ? 'text-pink-600 dark:text-pink-400' : 'text-[var(--text-muted)]'" aria-hidden="true" />
                    </div>
                    <span class="text-xs font-bold" :class="b.instagram_account?.status === 'connected' ? 'text-pink-700 dark:text-pink-300' : 'text-[var(--text-secondary)]'">
                      {{ b.instagram_account?.status === 'connected' ? 'متصل' : 'غير متصل' }}
                    </span>
                  </div>

                  <div
                    class="p-3 rounded-xl border transition flex flex-col justify-between gap-1.5"
                    :class="b.telegram_account?.status === 'connected' ? 'bg-sky-50 border-sky-200 dark:bg-sky-500/10 dark:border-sky-500/30' : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)]'"
                  >
                    <div class="flex items-center justify-between">
                      <span class="text-xs font-bold text-[var(--text-primary)]">تيليجرام</span>
                      <Radio class="w-3.5 h-3.5" :class="b.telegram_account?.status === 'connected' ? 'text-sky-600 dark:text-sky-400' : 'text-[var(--text-muted)]'" aria-hidden="true" />
                    </div>
                    <span class="text-xs font-bold" :class="b.telegram_account?.status === 'connected' ? 'text-sky-700 dark:text-sky-300' : 'text-[var(--text-secondary)]'">
                      {{ b.telegram_account?.status === 'connected' ? 'متصل' : 'غير متصل' }}
                    </span>
                  </div>

                  <div
                    class="p-3 rounded-xl border transition flex items-center justify-between gap-2 col-span-2"
                    :class="b.tiktok_account?.status === 'connected' ? 'bg-cyan-50 border-cyan-200 dark:bg-cyan-500/10 dark:border-cyan-500/30' : 'bg-[var(--bg-elevated)] border-[var(--border-subtle)]'"
                  >
                    <div class="flex items-center gap-2">
                      <Radio class="w-3.5 h-3.5" :class="b.tiktok_account?.status === 'connected' ? 'text-cyan-600 dark:text-cyan-400' : 'text-[var(--text-muted)]'" aria-hidden="true" />
                      <span class="text-xs font-bold text-[var(--text-primary)]">تيك توك</span>
                    </div>
                    <span class="text-xs font-bold" :class="b.tiktok_account?.status === 'connected' ? 'text-cyan-700 dark:text-cyan-300' : 'text-[var(--text-secondary)]'">
                      {{ b.tiktok_account?.status === 'connected' ? 'متصل' : 'غير متصل' }}
                    </span>
                  </div>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[var(--border-subtle)] flex items-center justify-between gap-2.5">
              <router-link
                :to="{ name: 'channels.index', params: { businessId: b.id } }"
                class="min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] transition flex items-center justify-center gap-1.5 shrink-0"
              >
                <span>القنوات</span>
              </router-link>

              <BaseButton
                v-if="authStore.currentBusiness?.id !== b.id"
                class="flex-1"
                :loading="businessStore.switchingId === b.id"
                @click="switchBusiness(b.id)"
              >
                <span>تفعيل المتجر</span>
                <ArrowUpRight class="w-4 h-4 shrink-0" aria-hidden="true" />
              </BaseButton>
              <div
                v-else
                class="flex-1 min-h-[44px] py-2.5 px-4 rounded-xl text-sm font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30 flex items-center justify-center gap-1.5"
              >
                <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                <span>المتجر النشط</span>
              </div>
            </div>
          </BaseCard>
        </div>
      </div>

      <!-- Create Business Modal / Bottom Sheet -->
      <BaseModal
        :show="isCreating"
        title="إنشاء متجر جديد"
        subtitle="سيتم تفعيل المتجر فوراً لتوصيل القنوات وبدء استقبال الرسائل"
        max-width="md"
        @close="isCreating = false"
      >
        <form id="create-business-form" @submit.prevent="createBusiness" class="space-y-4">
          <div>
            <InputLabel for="business-name" value="اسم المتجر أو العلامة التجارية" />
            <TextInput
              id="business-name"
              v-model="newBusinessName"
              type="text"
              class="mt-1.5"
              placeholder="مثال: متجر النخبة، Vertex Shoes..."
              :invalid="Boolean(errors.name)"
              required
              autofocus
            />
            <InputError class="mt-1.5" :message="errors.name" />
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="ghost" @click="isCreating = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="create-business-form" :loading="processing">
              حفظ وتفعيل المتجر
            </BaseButton>
          </div>
        </template>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>
