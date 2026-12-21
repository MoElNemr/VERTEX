<template>
  <ion-page>
    <AppShellLayout scrollable-ion-content>
      <template #refresher>
        <ion-refresher slot="fixed" @ionRefresh="handleRefresh">
          <ion-refresher-content pulling-text="اسحب للتحديث..." refreshing-spinner="crescent" />
        </ion-refresher>
      </template>
      <!-- Top Hero Section -->
      <div class="border-b border-[var(--border-subtle)] bg-[var(--bg-surface)]/80 backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1.5">
              <BaseBadge tone="primary">
                <Sparkles class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>فريق العمل والصلاحيات</span>
              </BaseBadge>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight flex flex-wrap items-center gap-3">
                <span>فريق العمل والوكلاء</span>
                <BaseBadge tone="neutral">{{ stats.total }} أعضاء</BaseBadge>
              </h1>
              <p class="text-sm text-[var(--text-secondary)] max-w-2xl leading-relaxed">
                أضف أعضاء الفريق ووكلاء الدعم وحدد أدوارهم والمتاجر المخصصة لهم مع عزل تام للبيانات.
              </p>
            </div>

            <div class="w-full md:w-auto">
              <BaseButton
                class="w-full md:w-auto"
                :disabled="authStore.isReadOnly"
                @click="openCreateModal"
              >
                <UserPlus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة عضو جديد</span>
              </BaseButton>
            </div>
          </div>

          <!-- KPI Stats Grid (Semantic interactive buttons) -->
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <button
              type="button"
              @click="setRoleFilter('')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="roleFilter === '' ? 'ring-2 ring-[var(--accent-soft)] border-[var(--accent-primary)]' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-[var(--text-secondary)]">إجمالي الفريق</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.total }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-[var(--accent-primary)] border border-indigo-200 dark:border-indigo-500/30 shrink-0">
                <Users class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>

            <button
              type="button"
              @click="setRoleFilter('admin')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="roleFilter === 'admin' ? 'ring-2 ring-purple-500/30 border-purple-500' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-purple-700 dark:text-purple-300">المسؤولين</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.admins }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-purple-50 dark:bg-purple-500/15 text-purple-600 dark:text-purple-300 border border-purple-200 dark:border-purple-500/30 shrink-0">
                <ShieldCheck class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>

            <button
              type="button"
              @click="setRoleFilter('supervisor')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="roleFilter === 'supervisor' ? 'ring-2 ring-amber-500/30 border-amber-500' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-amber-800 dark:text-amber-300">المشرفين</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.supervisors }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 shrink-0">
                <Shield class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>

            <button
              type="button"
              @click="setRoleFilter('agent')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="roleFilter === 'agent' ? 'ring-2 ring-emerald-500/30 border-emerald-500' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-emerald-700 dark:text-emerald-300">وكلاء الدعم</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.agents }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30 shrink-0">
                <Headphones class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>
          </div>
        </div>
      </div>

      <!-- Main Content Area -->
      <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 w-full">
        <!-- Read-only notice -->
        <div
          v-if="authStore.isReadOnly"
          class="bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-2xl p-4 text-sm text-amber-900 dark:text-amber-200 flex items-center gap-2.5"
        >
          <Shield class="w-5 h-5 text-amber-600 dark:text-amber-300 shrink-0" aria-hidden="true" />
          <span>الحساب في وضع القراءة فقط — لا يمكن تعديل أعضاء الفريق حالياً.</span>
        </div>

        <!-- Search & Filters Bar (Logical CSS Only) -->
        <BaseCard class="space-y-3">
          <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="relative flex-1">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                type="search"
                v-model="searchQuery"
                @input="onSearchInput"
                placeholder="ابحث بالاسم أو البريد الإلكتروني..."
                aria-label="بحث في أعضاء الفريق"
                class="w-full min-h-[44px] ps-10 pe-12 py-2.5 bg-[var(--bg-input)] border border-[var(--border-strong)] rounded-xl text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] transition"
              />
              <button
                v-if="searchQuery"
                type="button"
                @click="clearSearch"
                aria-label="مسح البحث"
                class="absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] cursor-pointer"
              >
                <X class="w-4 h-4" aria-hidden="true" />
              </button>
            </div>

            <div class="sm:w-56">
              <BaseSelect v-model="businessFilter" @change="fetchTeam" aria-label="تصفية حسب المتجر">
                <option value="">جميع المتاجر</option>
                <option v-for="b in businesses" :key="b.id" :value="b.id">
                  {{ b.name }}
                </option>
              </BaseSelect>
            </div>
          </div>

          <div class="flex items-center gap-2 overflow-x-auto pb-0.5 pt-0.5 text-sm">
            <button
              type="button"
              @click="setRoleFilter('')"
              class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === ''
                ? 'bg-[var(--accent-primary)] text-white border-transparent shadow-xs'
                : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
            >
              الكل ({{ stats.total }})
            </button>
            <button
              type="button"
              @click="setRoleFilter('admin')"
              class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === 'admin'
                ? 'bg-purple-600 text-white border-transparent shadow-xs'
                : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
            >
              مسؤول ({{ stats.admins }})
            </button>
            <button
              type="button"
              @click="setRoleFilter('supervisor')"
              class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === 'supervisor'
                ? 'bg-amber-600 text-white border-transparent shadow-xs'
                : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
            >
              مشرف ({{ stats.supervisors }})
            </button>
            <button
              type="button"
              @click="setRoleFilter('agent')"
              class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === 'agent'
                ? 'bg-emerald-600 text-white border-transparent shadow-xs'
                : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
            >
              وكيل دعم ({{ stats.agents }})
            </button>
          </div>
        </BaseCard>

        <!-- Loading State -->
        <SkeletonLoader v-if="loading && members.length === 0" :rows="3" />

        <!-- Empty State -->
        <EmptyState
          v-else-if="members.length === 0"
          title="لا يوجد أعضاء مطابقين"
          description="لم نجد أعضاء فريق يطابقون خيارات البحث أو التصفية الحالية."
        >
          <template #icon>
            <Users class="w-6 h-6" aria-hidden="true" />
          </template>
          <template #action>
            <BaseButton :disabled="authStore.isReadOnly" @click="openCreateModal">
              <UserPlus class="w-4 h-4" aria-hidden="true" />
              <span>إضافة عضو جديد</span>
            </BaseButton>
          </template>
        </EmptyState>

        <!-- Responsive Members Grid Cards -->
        <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
          <BaseCard
            v-for="member in members"
            :key="member.id"
            interactive
            class="flex flex-col justify-between"
            :class="member.is_active ? '' : 'border-rose-300 dark:border-rose-500/35 opacity-85'"
          >
            <div class="space-y-4">
              <div class="flex items-center justify-between gap-2">
                <span
                  class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl text-xs font-semibold border"
                  :class="getRoleBadge(member.role).class"
                >
                  <component :is="getRoleBadge(member.role).icon" class="w-3.5 h-3.5" aria-hidden="true" />
                  <span>{{ getRoleBadge(member.role).label }}</span>
                </span>

                <button
                  type="button"
                  @click="toggleMemberStatus(member)"
                  :disabled="authStore.isReadOnly || busyMemberId === member.id"
                  class="min-h-[44px] inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-semibold border transition cursor-pointer disabled:opacity-50"
                  :class="member.is_active
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30 dark:hover:bg-rose-500/15 dark:hover:text-rose-200 dark:hover:border-rose-500/30'
                    : 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30 dark:hover:bg-emerald-500/15 dark:hover:text-emerald-200 dark:hover:border-emerald-500/30'"
                  :title="member.is_active ? 'انقر لتعطيل الحساب' : 'انقر لتفعيل الحساب'"
                >
                  <span class="w-2 h-2 rounded-full" :class="member.is_active ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                  <span>{{ member.is_active ? 'نشط' : 'معطل' }}</span>
                </button>
              </div>

              <div class="flex items-center gap-3.5">
                <div class="w-12 h-12 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--text-primary)] font-black text-base shrink-0 uppercase">
                  {{ member.name?.charAt(0) || '؟' }}
                </div>
                <div class="min-w-0 flex-1">
                  <h2 class="text-base font-bold text-[var(--text-primary)] truncate">{{ member.name }}</h2>
                  <p class="text-xs text-[var(--text-secondary)] truncate text-end font-mono mt-0.5" dir="ltr">{{ member.email }}</p>
                </div>
              </div>

              <div class="pt-3.5 border-t border-[var(--border-subtle)]">
                <div class="flex items-center justify-between text-xs font-semibold text-[var(--text-secondary)] mb-2.5">
                  <span class="flex items-center gap-1.5">
                    <Store class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
                    <span>المتاجر المخصصة:</span>
                  </span>
                  <span class="font-mono text-[var(--text-primary)]">
                    {{ member.businesses ? member.businesses.length : 0 }} متجر
                  </span>
                </div>

                <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                  <span
                    v-for="b in member.businesses"
                    :key="b.id"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[var(--bg-elevated)] text-xs font-medium text-[var(--text-primary)] border border-[var(--border-subtle)]"
                  >
                    <Building2 class="w-3.5 h-3.5 text-[var(--text-muted)] shrink-0" aria-hidden="true" />
                    <span class="truncate max-w-[120px]">{{ b.name }}</span>
                    <span
                      v-if="b.pivot?.role"
                      class="text-xs px-1.5 py-0.5 rounded bg-[var(--bg-surface)] text-[var(--text-secondary)] border border-[var(--border-subtle)] font-semibold shrink-0"
                    >
                      {{ roleShortLabel(b.pivot.role) }}
                    </span>
                  </span>
                  <span
                    v-if="!member.businesses || member.businesses.length === 0"
                    class="text-xs text-rose-600 dark:text-rose-300 py-0.5"
                  >
                    غير مخصص لأي متجر
                  </span>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[var(--border-subtle)] flex items-center justify-between gap-2.5">
              <BaseButton
                variant="secondary"
                class="flex-1"
                :disabled="authStore.isReadOnly"
                @click="openEditModal(member)"
              >
                <Edit2 class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
                <span>تعديل الصلاحيات</span>
              </BaseButton>

              <BaseButton
                variant="danger"
                :disabled="authStore.isReadOnly || busyMemberId === member.id"
                @click="deleteMember(member)"
                title="حذف العضو"
              >
                <Trash2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>حذف</span>
              </BaseButton>
            </div>
          </BaseCard>
        </div>
      </div>

      <!-- Add / Edit Member Modal (Bottom Sheet on mobile) -->
      <BaseModal :show="showModal" max-width="lg" @close="closeModal">
        <template #header>
          <div class="flex items-center gap-3 min-w-0">
            <div class="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-[var(--accent-primary)] border border-indigo-200 dark:border-indigo-500/30 shrink-0">
              <UserPlus v-if="modalMode === 'create'" class="w-5 h-5" aria-hidden="true" />
              <Edit2 v-else class="w-5 h-5" aria-hidden="true" />
            </div>
            <div class="min-w-0">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">
                {{ modalMode === 'create' ? 'إضافة عضو جديد للفريق' : 'تعديل صلاحيات العضو' }}
              </h2>
              <p class="text-xs text-[var(--text-secondary)] truncate mt-0.5">
                {{ modalMode === 'create' ? 'قم بإنشاء حساب موظف جديد وتحديد صلاحياته ومتاجره' : 'قم بتحديث بيانات الصلاحيات أو تفعيل / تعطيل الوصول للمتاجر' }}
              </p>
            </div>
          </div>
        </template>

        <form id="team-member-form" @submit.prevent="submitForm" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="member-name" value="الاسم الكامل" class="mb-1.5" />
              <TextInput
                id="member-name"
                v-model="form.name"
                type="text"
                placeholder="مثال: أحمد محمد"
                :invalid="Boolean(formErrors.name)"
                required
              />
              <InputError :message="formErrors.name" class="mt-1.5" />
            </div>

            <div>
              <InputLabel for="member-email" value="البريد الإلكتروني للدخول" class="mb-1.5" />
              <TextInput
                id="member-email"
                v-model="form.email"
                type="email"
                class="text-start"
                dir="ltr"
                placeholder="agent@store.com"
                :invalid="Boolean(formErrors.email)"
                required
              />
              <InputError :message="formErrors.email" class="mt-1.5" />
            </div>
          </div>

          <div>
            <InputLabel
              for="member-password"
              :value="modalMode === 'create' ? 'كلمة المرور' : 'كلمة المرور (اتركه فارغاً للإبقاء على الحالية)'"
              class="mb-1.5"
            />
            <TextInput
              id="member-password"
              v-model="form.password"
              type="password"
              class="text-start"
              dir="ltr"
              :required="modalMode === 'create'"
              :invalid="Boolean(formErrors.password)"
              placeholder="••••••••"
            />
            <InputError :message="formErrors.password" class="mt-1.5" />
          </div>

          <!-- Business Assignments with Per-Store Role -->
          <div class="pt-1">
            <div class="flex items-center justify-between mb-2">
              <InputLabel value="المتاجر والصلاحيات المخصصة لكل متجر" />
              <span class="text-xs font-mono text-[var(--text-secondary)]">
                تم اختيار: <strong class="text-[var(--accent-primary)]">{{ form.business_ids.length }}</strong> من {{ businesses.length }}
              </span>
            </div>

            <div class="bg-[var(--bg-canvas)] border border-[var(--border-subtle)] rounded-xl p-3 max-h-60 overflow-y-auto space-y-2">
              <div
                v-for="b in businesses"
                :key="b.id"
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 rounded-xl border transition"
                :class="form.business_ids.includes(b.id) ? 'bg-indigo-50/70 dark:bg-indigo-500/10 border-[var(--accent-primary)]/40' : 'bg-[var(--bg-surface)] border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
              >
                <label class="flex items-center gap-3 cursor-pointer min-w-0 flex-1 min-h-[44px]">
                  <input
                    type="checkbox"
                    :value="b.id"
                    v-model="form.business_ids"
                    @change="onStoreToggle(b.id)"
                    class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-indigo-600 focus:ring-[var(--accent-soft)] w-5 h-5 shrink-0 cursor-pointer"
                  />
                  <span class="text-sm font-semibold text-[var(--text-primary)] truncate flex-1">{{ b.name }}</span>
                </label>

                <select
                  v-if="form.business_ids.includes(b.id)"
                  v-model="storeRoles[b.id]"
                  @click.stop
                  aria-label="دور العضو في المتجر"
                  class="min-h-[44px] text-sm bg-[var(--bg-input)] border border-[var(--border-strong)] text-[var(--text-primary)] rounded-xl px-3 py-2 focus:border-[var(--accent-primary)] focus:outline-none shrink-0 cursor-pointer"
                >
                  <option value="agent">وكيل دعم</option>
                  <option value="supervisor">مشرف</option>
                  <option value="admin">مسؤول</option>
                </select>
              </div>

              <p v-if="businesses.length === 0" class="text-sm text-[var(--text-secondary)] text-center py-3">
                لا توجد متاجر مسجلة لإضافتها.
              </p>
            </div>

            <!-- Quick Reference Role Legend -->
            <div class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-2">
              <div class="p-2.5 rounded-xl bg-purple-50 dark:bg-purple-500/10 border border-purple-200 dark:border-purple-500/25 text-xs space-y-0.5">
                <span class="font-bold text-purple-800 dark:text-purple-200 flex items-center gap-1.5">
                  <ShieldCheck class="w-3.5 h-3.5" aria-hidden="true" /> مسؤول:
                </span>
                <span class="text-purple-700 dark:text-purple-300/90 block">كل الصلاحيات والإعدادات</span>
              </div>
              <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 text-xs space-y-0.5">
                <span class="font-bold text-amber-800 dark:text-amber-200 flex items-center gap-1.5">
                  <Shield class="w-3.5 h-3.5" aria-hidden="true" /> مشرف:
                </span>
                <span class="text-amber-700 dark:text-amber-300/90 block">متابعة المحادثات والتوزيع</span>
              </div>
              <div class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/25 text-xs space-y-0.5">
                <span class="font-bold text-emerald-800 dark:text-emerald-200 flex items-center gap-1.5">
                  <Headphones class="w-3.5 h-3.5" aria-hidden="true" /> وكيل دعم:
                </span>
                <span class="text-emerald-700 dark:text-emerald-300/90 block">المحادثات المسندة إليه فقط</span>
              </div>
            </div>

            <InputError :message="formErrors.assignments" class="mt-1.5" />
          </div>

          <!-- Active Toggle (Edit Mode) -->
          <div v-if="modalMode === 'edit'" class="pt-1">
            <label class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] cursor-pointer min-h-[56px]">
              <div class="space-y-0.5">
                <span class="text-sm font-bold text-[var(--text-primary)] flex items-center gap-2">
                  <CheckCircle class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                  تفعيل حساب العضو
                </span>
                <p class="text-xs text-[var(--text-secondary)]">يستطيع الدخول للمنصة واستلام الرسائل عند التفعيل</p>
              </div>
              <input
                type="checkbox"
                v-model="form.is_active"
                class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-indigo-600 focus:ring-[var(--accent-soft)] w-5 h-5 shrink-0 cursor-pointer"
              />
            </label>
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="ghost" @click="closeModal">إلغاء</BaseButton>
            <BaseButton
              type="submit"
              form="team-member-form"
              :loading="processing"
              :disabled="form.business_ids.length === 0"
            >
              <CheckCircle v-if="!processing" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ processing ? 'جاري الحفظ...' : (modalMode === 'create' ? 'إضافة العضو' : 'حفظ التغييرات') }}</span>
            </BaseButton>
          </div>
        </template>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>

<script setup>
import { ref, reactive, onMounted, onUnmounted } from 'vue';
import { IonPage, IonRefresher, IonRefresherContent, onIonViewWillEnter } from '@ionic/vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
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
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { showToast, showConfirm } from '@/services/notifications';
import {
  Users,
  UserPlus,
  Search,
  Shield,
  ShieldCheck,
  Headphones,
  CheckCircle,
  Edit2,
  Trash2,
  Building2,
  X,
  Store,
  Sparkles,
  Loader2,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const loading = ref(true);
const members = ref([]);
const businesses = ref([]);
const stats = ref({ total: 0, admins: 0, supervisors: 0, agents: 0, active: 0 });

const searchQuery = ref('');
const roleFilter = ref('');
const businessFilter = ref('');
let searchTimeout = null;

const showModal = ref(false);
const modalMode = ref('create');
const editingMember = ref(null);
const storeRoles = ref({});
const processing = ref(false);
const busyMemberId = ref(null);
const formErrors = ref({});

const form = reactive({
  name: '',
  email: '',
  password: '',
  is_active: true,
  business_ids: [],
});

const fetchTeam = async () => {
  loading.value = true;
  try {
    const params = {};
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
    if (roleFilter.value) params.role = roleFilter.value;
    if (businessFilter.value) params.business_id = businessFilter.value;

    const { data } = await api.get('/team', { params });
    const payload = data.data || {};
    members.value = payload.members || [];
    businesses.value = payload.businesses || [];
    stats.value = payload.stats || { total: 0, admins: 0, supervisors: 0, agents: 0, active: 0 };
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل بيانات فريق العمل.', 'error');
  } finally {
    loading.value = false;
  }
};

const handleRefresh = async (event) => {
  try {
    await fetchTeam();
  } finally {
    event?.target?.complete?.();
  }
};

const onSearchInput = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchTeam();
  }, 350);
};

const setRoleFilter = (role) => {
  roleFilter.value = role;
  fetchTeam();
};

const clearSearch = () => {
  searchQuery.value = '';
  fetchTeam();
};

const roleShortLabel = (role) => {
  if (role === 'admin') return 'مسؤول';
  if (role === 'supervisor') return 'مشرف';
  return 'وكيل';
};

const getRoleBadge = (role) => {
  switch (role) {
    case 'admin':
      return {
        label: 'مسؤول',
        class: 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-500/30',
        icon: ShieldCheck,
      };
    case 'supervisor':
      return {
        label: 'مشرف',
        class: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
        icon: Shield,
      };
    default:
      return {
        label: 'وكيل دعم',
        class: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        icon: Headphones,
      };
  }
};

const openCreateModal = () => {
  if (authStore.isReadOnly) return;
  modalMode.value = 'create';
  editingMember.value = null;
  form.name = '';
  form.email = '';
  form.password = '';
  form.is_active = true;
  form.business_ids = businesses.value.map((b) => b.id);
  const rolesMap = {};
  businesses.value.forEach((b) => {
    rolesMap[b.id] = 'agent';
  });
  storeRoles.value = rolesMap;
  formErrors.value = {};
  showModal.value = true;
};

const openEditModal = (member) => {
  if (authStore.isReadOnly) return;
  modalMode.value = 'edit';
  editingMember.value = member;
  form.name = member.name;
  form.email = member.email;
  form.password = '';
  form.is_active = member.is_active;
  form.business_ids = member.businesses ? member.businesses.map((b) => b.id) : [];

  const rolesMap = {};
  businesses.value.forEach((b) => {
    const assigned = member.businesses?.find((mb) => mb.id === b.id);
    rolesMap[b.id] = assigned?.pivot?.role || member.role || 'agent';
  });
  storeRoles.value = rolesMap;
  formErrors.value = {};
  showModal.value = true;
};

const closeModal = () => {
  showModal.value = false;
  formErrors.value = {};
};

const onStoreToggle = (businessId) => {
  if (form.business_ids.includes(businessId) && !storeRoles.value[businessId]) {
    storeRoles.value[businessId] = 'agent';
  }
};

const submitForm = async () => {
  if (authStore.isReadOnly || processing.value) return;

  const assignments = form.business_ids.map((id) => ({
    business_id: id,
    role: storeRoles.value[id] || 'agent',
  }));

  if (assignments.length === 0) {
    formErrors.value = { assignments: ['يجب اختيار متجر واحد على الأقل.'] };
    return;
  }

  processing.value = true;
  formErrors.value = {};

  try {
    const payload = {
      name: form.name,
      email: form.email,
      assignments,
    };

    if (form.password) {
      payload.password = form.password;
    }

    if (modalMode.value === 'edit') {
      payload.is_active = form.is_active;
      const { data } = await api.put(`/team/${editingMember.value.id}`, payload);
      showToast(data.message || 'تم تحديث بيانات العضو بنجاح.', 'success');
    } else {
      const { data } = await api.post('/team', payload);
      showToast(data.message || 'تم إضافة العضو للفريق بنجاح.', 'success');
    }

    closeModal();
    await fetchTeam();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      formErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'حدث خطأ أثناء حفظ بيانات العضو.', 'error');
    }
  } finally {
    processing.value = false;
  }
};

const toggleMemberStatus = async (member) => {
  if (authStore.isReadOnly || busyMemberId.value) return;
  busyMemberId.value = member.id;
  try {
    const { data } = await api.patch(`/team/${member.id}/toggle-status`);
    if (data.data?.member) {
      const idx = members.value.findIndex((m) => m.id === member.id);
      if (idx !== -1) {
        members.value[idx] = { ...members.value[idx], is_active: data.data.member.is_active };
      }
    }
    showToast(data.message || 'تم تحديث حالة العضو.', 'success');
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تغيير حالة العضو.', 'error');
  } finally {
    busyMemberId.value = null;
  }
};

const deleteMember = async (member) => {
  if (authStore.isReadOnly) return;
  const confirmed = await showConfirm({
    header: 'حذف عضو من الفريق',
    message: `هل أنت متأكد من حذف حساب "${member.name}" بشكل نهائي؟`,
    confirmText: 'حذف العضو',
    cancelText: 'إلغاء',
    destructive: true,
  });

  if (!confirmed) return;

  busyMemberId.value = member.id;
  try {
    const { data } = await api.delete(`/team/${member.id}`);
    showToast(data.message || 'تم حذف العضو بنجاح.', 'success');
    await fetchTeam();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف العضو.', 'error');
  } finally {
    busyMemberId.value = null;
  }
};

onIonViewWillEnter(() => {
  document.title = 'فريق العمل والوكلاء - Vertex';
});

onMounted(() => {
  document.title = 'فريق العمل والوكلاء - Vertex';
  fetchTeam();
});

onUnmounted(() => {
  clearTimeout(searchTimeout);
});
</script>
