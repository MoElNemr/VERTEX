<script setup>
import { IonContent, IonRefresher, IonRefresherContent } from '@ionic/vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import {
  formatTime,
  getPlatformBadgeColor,
  getPlatformName,
  isConvAiEnabled,
  isConvAiPaused,
  platformList,
  statusOptions,
} from '@/composables/useInbox';
import { Loader2, MessageSquare, Search, Settings, Sparkles, AlertTriangle, X } from 'lucide-vue-next';

const props = defineProps({
  conversations: {
    type: Array,
    required: true,
  },
  convPagination: {
    type: Object,
    required: true,
  },
  activeConv: {
    type: Object,
    default: null,
  },
  loadingInbox: {
    type: Boolean,
    default: false,
  },
  isLoadingMoreConvs: {
    type: Boolean,
    default: false,
  },
  isConvListHidden: {
    type: Boolean,
    default: false,
  },
  searchQuery: {
    type: String,
    default: '',
  },
  selectedPlatform: {
    type: String,
    default: 'all',
  },
  selectedStatus: {
    type: String,
    default: 'all',
  },
  businessId: {
    type: [Number, String],
    default: null,
  },
  canManageChannels: {
    type: Boolean,
    default: false,
  },
  hasAiAddon: {
    type: Boolean,
    default: false,
  },
  nowTimestamp: {
    type: Number,
    default: () => Date.now(),
  },
  getPlatformCount: {
    type: Function,
    required: true,
  },
});

const emit = defineEmits([
  'update:searchQuery',
  'update:selectedPlatform',
  'update:selectedStatus',
  'clear-search',
  'select-conversation',
  'load-more',
  'refresh',
]);
</script>

<template>
  <aside
    class="flex-col border-e border-[var(--border-subtle)] bg-[var(--bg-surface)] shrink-0 transition-all duration-200 min-h-0"
    :class="[
      props.isConvListHidden ? 'hidden' : '',
      props.activeConv ? 'hidden md:flex md:w-80 xl:w-[22rem]' : 'flex w-full md:w-80 xl:w-[22rem]',
    ]"
    aria-label="قائمة المحادثات"
  >
    <!-- List Header & Filters -->
    <div class="p-3.5 sm:p-4 border-b border-[var(--border-subtle)] shrink-0 space-y-3 bg-[var(--bg-surface)]">
      <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2.5 min-w-0">
          <h1 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">صندوق المحادثات</h1>
          <span
            class="px-2.5 py-0.5 rounded-full text-xs font-mono font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 shrink-0"
            dir="ltr"
          >
            {{
              props.convPagination.total > props.conversations.length
                ? `${props.conversations.length} / ${props.convPagination.total}`
                : props.conversations.length
            }}
          </span>
        </div>

        <div v-if="props.businessId && props.canManageChannels" class="flex items-center gap-1 shrink-0">
          <router-link
            :to="{ name: 'channels.index', params: { businessId: props.businessId }, query: { tab: 'ai' } }"
            class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-purple-600 dark:text-purple-300 hover:bg-[var(--bg-elevated)] transition"
            title="إعدادات المساعد الذكي"
            aria-label="إعدادات المساعد الذكي"
          >
            <Sparkles class="w-4 h-4" aria-hidden="true" />
          </router-link>
          <router-link
            :to="{ name: 'channels.index', params: { businessId: props.businessId } }"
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
        <Loader2
          v-if="props.loadingInbox && props.searchQuery"
          class="w-4 h-4 text-[var(--accent-primary)] animate-spin absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
          aria-hidden="true"
        />
        <Search v-else class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
        <input
          :value="props.searchQuery"
          type="search"
          @input="emit('update:searchQuery', $event.target.value)"
          placeholder="بحث بالاسم أو رقم الهاتف..."
          aria-label="بحث في المحادثات"
          class="w-full min-h-[44px] ps-10 pe-12 py-2.5 rounded-xl text-sm bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-soft)] focus:border-[var(--accent-primary)] transition"
        />
        <button
          v-if="props.searchQuery"
          type="button"
          @click="emit('clear-search')"
          aria-label="مسح البحث"
          class="cursor-pointer absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] hover:bg-[var(--bg-elevated)] transition"
        >
          <X class="w-4 h-4" aria-hidden="true" />
        </button>
      </div>

      <!-- Platform Filter Chips -->
      <div class="no-scrollbar flex items-center gap-1.5 overflow-x-auto pb-0.5" role="tablist" aria-label="تصفية حسب المنصة">
        <button
          v-for="p in platformList"
          :key="p.id"
          type="button"
          @click="emit('update:selectedPlatform', p.id)"
          :aria-pressed="props.selectedPlatform === p.id"
          class="cursor-pointer shrink-0 min-h-[44px] px-3 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 whitespace-nowrap border"
          :class="
            props.selectedPlatform === p.id
              ? 'bg-[var(--accent-primary)] text-white border-transparent shadow-xs'
              : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] hover:text-[var(--text-primary)] border-[var(--border-subtle)]'
          "
        >
          <component :is="p.icon" class="w-4 h-4 shrink-0" :class="props.selectedPlatform === p.id ? 'text-white' : p.color" aria-hidden="true" />
          <span>{{ p.name }}</span>
          <span
            class="text-xs font-mono px-1.5 py-0.5 rounded-full leading-none"
            :class="props.selectedPlatform === p.id ? 'bg-white/20 text-white font-bold' : 'bg-[var(--bg-surface)] text-[var(--text-secondary)]'"
            dir="ltr"
          >
            {{ props.getPlatformCount(p.id) }}
          </span>
        </button>
      </div>

      <!-- Status Filter -->
      <div class="grid grid-cols-3 gap-1 p-1 bg-[var(--bg-elevated)] rounded-xl border border-[var(--border-subtle)]" role="group" aria-label="تصفية حسب الحالة">
        <button
          v-for="s in statusOptions"
          :key="s.id"
          type="button"
          @click="emit('update:selectedStatus', s.id)"
          :aria-pressed="props.selectedStatus === s.id"
          class="cursor-pointer min-h-[44px] sm:min-h-[40px] px-2 text-center text-sm font-semibold rounded-lg transition"
          :class="
            props.selectedStatus === s.id
              ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] shadow-xs border border-[var(--border-subtle)]'
              : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'
          "
        >
          {{ s.label }}
        </button>
      </div>
    </div>

    <!-- Conversations Scrollable List -->
    <ion-content class="vertex-ion-content flex-1 min-h-0" style="--padding-bottom: 0px;">
      <ion-refresher slot="fixed" @ionRefresh="emit('refresh', $event)">
        <ion-refresher-content pulling-text="اسحب للتحديث..." refreshing-spinner="crescent" />
      </ion-refresher>

      <div class="p-2.5 space-y-1.5">
        <div v-if="props.loadingInbox" class="py-10 flex flex-col items-center justify-center text-[var(--text-secondary)] text-sm gap-2.5">
          <Loader2 class="w-6 h-6 animate-spin text-[var(--accent-primary)]" aria-hidden="true" />
          <span>جاري تحميل المحادثات...</span>
        </div>

        <div v-else-if="props.conversations.length === 0" class="py-12 px-4 text-center space-y-2">
          <MessageSquare class="w-9 h-9 mx-auto text-[var(--text-muted)]" aria-hidden="true" />
          <p class="text-sm font-semibold text-[var(--text-primary)]">لا توجد محادثات مطابقة</p>
          <p class="text-xs text-[var(--text-secondary)]">جرب تغيير الفلاتر أو البحث بكلمة أخرى.</p>
        </div>

        <template v-else>
          <button
            v-for="conv in props.conversations"
            :key="conv.id"
            type="button"
            @click="emit('select-conversation', conv)"
            class="w-full text-start p-3.5 rounded-2xl transition cursor-pointer flex items-start gap-3 border active:scale-[0.99]"
            :class="
              props.activeConv?.id === conv.id
                ? 'bg-indigo-50/90 border-indigo-200 dark:bg-indigo-500/15 dark:border-indigo-500/40 shadow-xs'
                : conv.needs_human_attention
                  ? 'bg-rose-50/80 border-rose-200 dark:bg-rose-950/30 dark:border-rose-500/40 hover:bg-rose-50 dark:hover:bg-rose-950/40'
                  : 'bg-transparent hover:bg-[var(--bg-elevated)] border-transparent'
            "
          >
            <div class="relative shrink-0">
              <div
                class="w-12 h-12 rounded-2xl flex items-center justify-center font-bold text-base"
                :class="
                  props.activeConv?.id === conv.id
                    ? 'bg-[var(--accent-primary)] text-white shadow-xs'
                    : 'bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-subtle)]'
                "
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

              <div v-if="conv.needs_human_attention" class="mb-1">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/20 dark:text-rose-200 dark:border-rose-500/40">
                  <AlertTriangle class="w-3 h-3 shrink-0" aria-hidden="true" />
                  <span>يحتاج تدخل بشري</span>
                </span>
              </div>

              <div class="flex items-center justify-between gap-2">
                <p class="text-xs text-[var(--text-secondary)] truncate flex-1 min-w-0 leading-relaxed">
                  {{ conv.latest_message?.body || 'لا توجد رسائل سابقة' }}
                </p>
                <div class="flex items-center gap-1.5 shrink-0">
                  <span
                    v-if="props.hasAiAddon && (!isConvAiEnabled(conv) || isConvAiPaused(conv, props.nowTimestamp))"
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

          <div v-if="props.convPagination.has_more" class="pt-2 pb-1">
            <BaseButton
              variant="secondary"
              size="sm"
              block
              :loading="props.isLoadingMoreConvs"
              @click="emit('load-more')"
            >
              {{ props.isLoadingMoreConvs ? 'جاري التحميل...' : 'تحميل المزيد من المحادثات' }}
            </BaseButton>
          </div>
        </template>
      </div>
    </ion-content>
  </aside>
</template>
