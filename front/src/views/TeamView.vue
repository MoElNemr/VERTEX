<template>
  <ion-page>
    <AppShellLayout>
      <!-- Top Hero Section -->
      <div class="border-b border-slate-800 bg-slate-900/60 backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-7">
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1.5">
              <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold bg-blue-950/70 text-blue-300 border border-blue-800/60">
                <Sparkles class="w-3.5 h-3.5 text-blue-400" />
                <span>فريق العمل والصلاحيات</span>
              </div>
              <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white flex items-center gap-3">
                <span>فريق العمل والوكلاء</span>
                <span class="text-xs px-2.5 py-0.5 rounded-full bg-slate-800 text-slate-300 font-mono border border-slate-700">
                  {{ stats.total }} أعضاء
                </span>
              </h1>
              <p class="text-xs sm:text-sm text-slate-400 max-w-2xl leading-relaxed">
                أضف أعضاء الفريق ووكلاء الدعم وحدد أدوارهم والمتاجر المخصصة لهم مع عزل تام للبيانات.
              </p>
            </div>

            <div class="flex items-center gap-2">
              <button
                type="button"
                @click="openCreateModal"
                :disabled="authStore.isReadOnly"
                class="cursor-pointer inline-flex items-center justify-center gap-2 px-4 py-2.5 sm:px-5 sm:py-3 rounded-xl bg-blue-600 hover:bg-blue-500 active:bg-blue-700 text-white font-bold text-xs sm:text-sm shadow-lg shadow-blue-600/25 transition w-full sm:w-auto disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <UserPlus class="w-4 h-4" />
                <span>إضافة عضو جديد</span>
              </button>
            </div>
          </div>

          <!-- KPI Stats Grid -->
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div
              @click="setRoleFilter('')"
              class="bg-slate-900/90 border border-slate-800 rounded-xl p-3 sm:p-4 flex items-center justify-between cursor-pointer transition hover:border-slate-700"
              :class="roleFilter === '' ? 'ring-1 ring-blue-500/50 border-blue-500/50' : ''"
            >
              <div class="space-y-0.5">
                <span class="block text-[11px] font-semibold text-slate-400">إجمالي الفريق</span>
                <span class="text-xl sm:text-2xl font-black text-white">{{ stats.total }}</span>
              </div>
              <div class="p-2 sm:p-2.5 rounded-xl bg-blue-950/60 text-blue-400 border border-blue-800/40 shrink-0">
                <Users class="w-4 h-4 sm:w-5 sm:h-5" />
              </div>
            </div>

            <div
              @click="setRoleFilter('admin')"
              class="bg-slate-900/90 border border-slate-800 rounded-xl p-3 sm:p-4 flex items-center justify-between cursor-pointer transition hover:border-slate-700"
              :class="roleFilter === 'admin' ? 'ring-1 ring-purple-500/50 border-purple-500/50' : ''"
            >
              <div class="space-y-0.5">
                <span class="block text-[11px] font-semibold text-purple-300">المسؤولين</span>
                <span class="text-xl sm:text-2xl font-black text-white">{{ stats.admins }}</span>
              </div>
              <div class="p-2 sm:p-2.5 rounded-xl bg-purple-950/60 text-purple-400 border border-purple-800/40 shrink-0">
                <ShieldCheck class="w-4 h-4 sm:w-5 sm:h-5" />
              </div>
            </div>

            <div
              @click="setRoleFilter('supervisor')"
              class="bg-slate-900/90 border border-slate-800 rounded-xl p-3 sm:p-4 flex items-center justify-between cursor-pointer transition hover:border-slate-700"
              :class="roleFilter === 'supervisor' ? 'ring-1 ring-amber-500/50 border-amber-500/50' : ''"
            >
              <div class="space-y-0.5">
                <span class="block text-[11px] font-semibold text-amber-300">المشرفين</span>
                <span class="text-xl sm:text-2xl font-black text-white">{{ stats.supervisors }}</span>
              </div>
              <div class="p-2 sm:p-2.5 rounded-xl bg-amber-950/60 text-amber-400 border border-amber-800/40 shrink-0">
                <Shield class="w-4 h-4 sm:w-5 sm:h-5" />
              </div>
            </div>

            <div
              @click="setRoleFilter('agent')"
              class="bg-slate-900/90 border border-slate-800 rounded-xl p-3 sm:p-4 flex items-center justify-between cursor-pointer transition hover:border-slate-700"
              :class="roleFilter === 'agent' ? 'ring-1 ring-emerald-500/50 border-emerald-500/50' : ''"
            >
              <div class="space-y-0.5">
                <span class="block text-[11px] font-semibold text-emerald-300">وكلاء الدعم</span>
                <span class="text-xl sm:text-2xl font-black text-white">{{ stats.agents }}</span>
              </div>
              <div class="p-2 sm:p-2.5 rounded-xl bg-emerald-950/60 text-emerald-400 border border-emerald-800/40 shrink-0">
                <Headphones class="w-4 h-4 sm:w-5 sm:h-5" />
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Main Content Area -->
      <div class="py-5 sm:py-7 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5 sm:space-y-6 w-full">
        <!-- Read-only notice -->
        <div
          v-if="authStore.isReadOnly"
          class="bg-amber-950/30 border border-amber-800/50 rounded-2xl p-3.5 text-xs text-amber-200 flex items-center gap-2"
        >
          <Shield class="w-4 h-4 text-amber-400 shrink-0" />
          <span>الحساب في وضع القراءة فقط — لا يمكن تعديل أعضاء الفريق حالياً.</span>
        </div>

        <!-- Search & Filters Bar -->
        <div class="bg-slate-900/90 p-3 sm:p-4 rounded-2xl border border-slate-800 space-y-3">
          <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="relative flex-1">
              <Search class="w-4 h-4 text-slate-400 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                type="text"
                v-model="searchQuery"
                @input="onSearchInput"
                placeholder="ابحث بالاسم أو البريد الإلكتروني..."
                class="w-full pr-10 pl-9 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs sm:text-sm text-slate-100 placeholder-slate-500 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
              />
              <button
                v-if="searchQuery"
                type="button"
                @click="clearSearch"
                class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-200"
              >
                <X class="w-3.5 h-3.5" />
              </button>
            </div>

            <div class="flex items-center gap-2">
              <select
                v-model="businessFilter"
                @change="fetchTeam"
                class="w-full sm:w-auto bg-slate-950 border border-slate-800 text-slate-200 text-xs sm:text-sm rounded-xl px-3 py-2.5 focus:border-blue-500 focus:outline-none cursor-pointer"
              >
                <option value="">جميع المتاجر</option>
                <option v-for="b in businesses" :key="b.id" :value="b.id">
                  {{ b.name }}
                </option>
              </select>
            </div>
          </div>

          <div class="flex items-center gap-2 overflow-x-auto pb-1 pt-0.5 text-xs">
            <button
              type="button"
              @click="setRoleFilter('')"
              class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === ''
                ? 'bg-blue-600 text-white border-blue-500 shadow-sm'
                : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-slate-200'"
            >
              الكل ({{ stats.total }})
            </button>
            <button
              type="button"
              @click="setRoleFilter('admin')"
              class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === 'admin'
                ? 'bg-purple-600 text-white border-purple-500 shadow-sm'
                : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-purple-300'"
            >
              مسؤول ({{ stats.admins }})
            </button>
            <button
              type="button"
              @click="setRoleFilter('supervisor')"
              class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === 'supervisor'
                ? 'bg-amber-600 text-white border-amber-500 shadow-sm'
                : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-amber-300'"
            >
              مشرف ({{ stats.supervisors }})
            </button>
            <button
              type="button"
              @click="setRoleFilter('agent')"
              class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
              :class="roleFilter === 'agent'
                ? 'bg-emerald-600 text-white border-emerald-500 shadow-sm'
                : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-emerald-300'"
            >
              وكيل دعم ({{ stats.agents }})
            </button>
          </div>
        </div>

        <!-- Loading State -->
        <div v-if="loading && members.length === 0" class="flex justify-center py-12">
          <Loader2 class="w-8 h-8 text-blue-500 animate-spin" />
        </div>

        <!-- Empty State -->
        <div
          v-else-if="members.length === 0"
          class="bg-slate-900/60 border border-slate-800/80 rounded-2xl p-8 sm:p-12 text-center"
        >
          <div class="w-14 h-14 mx-auto mb-4 rounded-2xl bg-blue-950/50 border border-blue-800/50 flex items-center justify-center text-blue-400">
            <Users class="w-7 h-7" />
          </div>
          <h3 class="text-base sm:text-lg font-bold text-white mb-1">لا يوجد أعضاء مطابقين</h3>
          <p class="text-xs sm:text-sm text-slate-400 max-w-md mx-auto mb-6">
            لم نجد أعضاء فريق يطابقون خيارات البحث أو التصفية الحالية.
          </p>
          <button
            type="button"
            @click="openCreateModal"
            :disabled="authStore.isReadOnly"
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition cursor-pointer disabled:opacity-50"
          >
            <UserPlus class="w-4 h-4" />
            <span>إضافة عضو جديد</span>
          </button>
        </div>

        <!-- Responsive Members Grid Cards -->
        <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
          <div
            v-for="member in members"
            :key="member.id"
            class="bg-slate-900/90 border rounded-2xl p-4 sm:p-5 flex flex-col justify-between transition hover:border-slate-700 shadow-md relative"
            :class="member.is_active ? 'border-slate-800' : 'border-rose-950/70 bg-slate-900/60 opacity-80'"
          >
            <div class="space-y-4">
              <div class="flex items-center justify-between gap-2">
                <span
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold border shadow-sm"
                  :class="getRoleBadge(member.role).class"
                >
                  <component :is="getRoleBadge(member.role).icon" class="w-3.5 h-3.5" />
                  <span>{{ getRoleBadge(member.role).label }}</span>
                </span>

                <button
                  type="button"
                  @click="toggleMemberStatus(member)"
                  :disabled="authStore.isReadOnly || busyMemberId === member.id"
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold border transition cursor-pointer disabled:opacity-50"
                  :class="member.is_active
                    ? 'bg-emerald-950/60 text-emerald-300 border-emerald-800/60 hover:bg-rose-950/40 hover:text-rose-300'
                    : 'bg-rose-950/60 text-rose-300 border-rose-800/60 hover:bg-emerald-950/40 hover:text-emerald-300'"
                  :title="member.is_active ? 'انقر لتعطيل الحساب' : 'انقر لتفعيل الحساب'"
                >
                  <span class="w-2 h-2 rounded-full" :class="member.is_active ? 'bg-emerald-400' : 'bg-rose-400'"></span>
                  <span>{{ member.is_active ? 'نشط' : 'معطل' }}</span>
                </button>
              </div>

              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-slate-800 to-slate-700 border border-slate-700 flex items-center justify-center text-white font-black text-sm shrink-0 uppercase shadow-md shadow-slate-950">
                  {{ member.name?.charAt(0) || '؟' }}
                </div>
                <div class="min-w-0 flex-1">
                  <h3 class="text-sm font-bold text-white truncate">{{ member.name }}</h3>
                  <p class="text-xs text-slate-400 truncate text-right font-mono" dir="ltr">{{ member.email }}</p>
                </div>
              </div>

              <div class="pt-3 border-t border-slate-800/80">
                <div class="flex items-center justify-between text-[11px] font-semibold text-slate-400 mb-2">
                  <span class="flex items-center gap-1.5">
                    <Store class="w-3.5 h-3.5 text-blue-400" />
                    <span>المتاجر المخصصة:</span>
                  </span>
                  <span class="font-mono text-slate-300">
                    {{ member.businesses ? member.businesses.length : 0 }} متجر
                  </span>
                </div>

                <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                  <span
                    v-for="b in member.businesses"
                    :key="b.id"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800/90 text-[11px] font-medium text-slate-200 border border-slate-700/60"
                  >
                    <Building2 class="w-3 h-3 text-slate-400 shrink-0" />
                    <span class="truncate max-w-[110px]">{{ b.name }}</span>
                    <span
                      v-if="b.pivot?.role"
                      class="text-[9px] px-1 py-0.5 rounded bg-slate-900/90 text-slate-400 font-bold shrink-0"
                    >
                      {{ roleShortLabel(b.pivot.role) }}
                    </span>
                  </span>
                  <span
                    v-if="!member.businesses || member.businesses.length === 0"
                    class="text-[11px] text-rose-400 italic py-0.5"
                  >
                    غير مخصص لأي متجر
                  </span>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-800/80 flex items-center justify-between gap-2">
              <button
                type="button"
                @click="openEditModal(member)"
                :disabled="authStore.isReadOnly"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white text-xs font-semibold border border-slate-700 transition cursor-pointer disabled:opacity-50"
              >
                <Edit2 class="w-3.5 h-3.5 text-blue-400" />
                <span>تعديل الصلاحيات</span>
              </button>

              <button
                type="button"
                @click="deleteMember(member)"
                :disabled="authStore.isReadOnly || busyMemberId === member.id"
                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-rose-400 hover:text-rose-300 hover:bg-rose-950/40 text-xs font-semibold transition cursor-pointer disabled:opacity-50"
                title="حذف العضو"
              >
                <Trash2 class="w-3.5 h-3.5" />
                <span>حذف</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Add / Edit Member Modal -->
      <Modal :show="showModal" @close="closeModal" max-width="lg">
        <div class="p-5 sm:p-6 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between border-b border-slate-800 pb-4 mb-5">
            <div class="flex items-center gap-2.5">
              <div class="p-2 rounded-xl bg-blue-950/70 text-blue-400 border border-blue-800/50">
                <UserPlus v-if="modalMode === 'create'" class="w-5 h-5" />
                <Edit2 v-else class="w-5 h-5" />
              </div>
              <div>
                <h2 class="text-base sm:text-lg font-extrabold text-white">
                  {{ modalMode === 'create' ? 'إضافة عضو جديد للفريق' : 'تعديل صلاحيات العضو' }}
                </h2>
                <p class="text-[11px] text-slate-400">
                  {{ modalMode === 'create' ? 'قم بإنشاء حساب موظف جديد وتحديد صلاحياته ومتاجره' : 'قم بتحديث بيانات الصلاحيات أو تفعيل / تعطيل الوصول للمتاجر' }}
                </p>
              </div>
            </div>
            <button type="button" @click="closeModal" class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800">
              <X class="w-4 h-4" />
            </button>
          </div>

          <form @submit.prevent="submitForm" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <InputLabel for="member-name" value="الاسم الكامل" class="text-slate-300 mb-1" />
                <TextInput
                  id="member-name"
                  v-model="form.name"
                  type="text"
                  class="w-full text-xs sm:text-sm bg-slate-950 border-slate-800 text-white"
                  placeholder="مثال: أحمد محمد"
                  required
                />
                <InputError :message="formErrors.name" class="mt-1" />
              </div>

              <div>
                <InputLabel for="member-email" value="البريد الإلكتروني للدخول" class="text-slate-300 mb-1" />
                <TextInput
                  id="member-email"
                  v-model="form.email"
                  type="email"
                  class="w-full text-xs sm:text-sm bg-slate-950 border-slate-800 text-white text-left"
                  dir="ltr"
                  placeholder="agent@store.com"
                  required
                />
                <InputError :message="formErrors.email" class="mt-1" />
              </div>
            </div>

            <div>
              <InputLabel
                for="member-password"
                :value="modalMode === 'create' ? 'كلمة المرور' : 'كلمة المرور (اتركه فارغاً للإبقاء على الحالية)'"
                class="text-slate-300 mb-1"
              />
              <TextInput
                id="member-password"
                v-model="form.password"
                type="password"
                class="w-full text-xs sm:text-sm bg-slate-950 border-slate-800 text-white text-left"
                dir="ltr"
                :required="modalMode === 'create'"
                placeholder="••••••••"
              />
              <InputError :message="formErrors.password" class="mt-1" />
            </div>

            <!-- Business Assignments with Per-Store Role -->
            <div class="pt-1">
              <div class="flex items-center justify-between mb-2">
                <InputLabel value="المتاجر والصلاحيات المخصصة لكل متجر" class="text-slate-300" />
                <span class="text-[11px] font-mono text-slate-400">
                  تم اختيار: <strong class="text-blue-400">{{ form.business_ids.length }}</strong> من {{ businesses.length }}
                </span>
              </div>

              <div class="bg-slate-950/90 border border-slate-800 rounded-xl p-3 max-h-60 overflow-y-auto space-y-2">
                <div
                  v-for="b in businesses"
                  :key="b.id"
                  class="flex items-center justify-between gap-2 p-2.5 rounded-lg border transition"
                  :class="form.business_ids.includes(b.id) ? 'bg-blue-950/20 border-blue-800/50' : 'border-slate-800/60 hover:bg-slate-900'"
                >
                  <label class="flex items-center gap-2.5 cursor-pointer min-w-0 flex-1">
                    <input
                      type="checkbox"
                      :value="b.id"
                      v-model="form.business_ids"
                      @change="onStoreToggle(b.id)"
                      class="rounded bg-slate-900 border-slate-700 text-blue-600 focus:ring-blue-500 w-4 h-4 shrink-0"
                    />
                    <span class="text-xs font-semibold text-slate-200 truncate flex-1">{{ b.name }}</span>
                  </label>

                  <select
                    v-if="form.business_ids.includes(b.id)"
                    v-model="storeRoles[b.id]"
                    @click.stop
                    class="text-[11px] bg-slate-900 border border-slate-700 text-slate-200 rounded-lg px-2 py-1 focus:border-blue-500 focus:outline-none shrink-0"
                  >
                    <option value="agent">وكيل دعم</option>
                    <option value="supervisor">مشرف</option>
                    <option value="admin">مسؤول</option>
                  </select>
                </div>

                <p v-if="businesses.length === 0" class="text-xs text-slate-500 text-center py-2">
                  لا توجد متاجر مسجلة لإضافتها.
                </p>
              </div>

              <!-- Quick Reference Role Legend -->
              <div class="mt-2.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <div class="p-2 rounded-lg bg-purple-950/20 border border-purple-800/40 text-[10px]">
                  <span class="font-bold text-purple-300 flex items-center gap-1">
                    <ShieldCheck class="w-3 h-3" /> مسؤول:
                  </span>
                  <span class="text-slate-400">كل الصلاحيات (الإعدادات والفريق)</span>
                </div>
                <div class="p-2 rounded-lg bg-amber-950/20 border border-amber-800/40 text-[10px]">
                  <span class="font-bold text-amber-300 flex items-center gap-1">
                    <Shield class="w-3 h-3" /> مشرف:
                  </span>
                  <span class="text-slate-400">متابعة المحادثات والتوزيع</span>
                </div>
                <div class="p-2 rounded-lg bg-emerald-950/20 border border-emerald-800/40 text-[10px]">
                  <span class="font-bold text-emerald-300 flex items-center gap-1">
                    <Headphones class="w-3 h-3" /> وكيل دعم:
                  </span>
                  <span class="text-slate-400">المحادثات المسندة إليه فقط</span>
                </div>
              </div>

              <InputError :message="formErrors.assignments" class="mt-1" />
            </div>

            <!-- Active Toggle (Edit Mode) -->
            <div v-if="modalMode === 'edit'" class="pt-1">
              <label class="flex items-center justify-between p-3 rounded-xl bg-slate-950/70 border border-slate-800 cursor-pointer">
                <div class="space-y-0.5">
                  <span class="text-xs font-bold text-white flex items-center gap-2">
                    <CheckCircle class="w-4 h-4 text-emerald-400" />
                    تفعيل حساب العضو
                  </span>
                  <p class="text-[11px] text-slate-400">يستطيع الدخول للمنصة واستلام الرسائل عند التفعيل</p>
                </div>
                <input
                  type="checkbox"
                  v-model="form.is_active"
                  class="rounded bg-slate-900 border-slate-700 text-blue-600 focus:ring-blue-500 w-4 h-4"
                />
              </label>
            </div>

            <!-- Modal Footer Buttons -->
            <div class="pt-4 border-t border-slate-800 flex items-center justify-end gap-2.5">
              <button
                type="button"
                @click="closeModal"
                class="px-4 py-2 rounded-xl text-xs font-bold text-slate-300 hover:text-white hover:bg-slate-800 transition cursor-pointer"
              >
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="processing || form.business_ids.length === 0"
                class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg shadow-blue-600/20 disabled:opacity-50 disabled:cursor-not-allowed transition cursor-pointer"
              >
                <Loader2 v-if="processing" class="w-4 h-4 animate-spin" />
                <CheckCircle v-else class="w-4 h-4" />
                <span>{{ processing ? 'جاري الحفظ...' : (modalMode === 'create' ? 'إضافة العضو' : 'حفظ التغييرات') }}</span>
              </button>
            </div>
          </form>
        </div>
      </Modal>
    </AppShellLayout>
  </ion-page>
</template>

<script setup>
import { ref, reactive, onMounted, onUnmounted } from 'vue';
import { IonPage } from '@ionic/vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import Modal from '@/components/Modal.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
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
        class: 'bg-purple-950/80 text-purple-300 border-purple-800/80',
        icon: ShieldCheck,
      };
    case 'supervisor':
      return {
        label: 'مشرف',
        class: 'bg-amber-950/80 text-amber-300 border-amber-800/80',
        icon: Shield,
      };
    default:
      return {
        label: 'وكيل دعم',
        class: 'bg-emerald-950/80 text-emerald-300 border-emerald-800/80',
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

onMounted(() => {
  fetchTeam();
});

onUnmounted(() => {
  clearTimeout(searchTimeout);
});
</script>
