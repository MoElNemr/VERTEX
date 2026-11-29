<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Modal from '@/Components/Modal.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import {
    Users,
    UserPlus,
    ShieldCheck,
    Shield,
    Headphones,
    Store,
    CheckCircle2,
    XCircle,
    Edit2,
    Trash2,
    Search,
    Filter,
    Key,
    Sparkles,
    AlertCircle,
    Building2,
    Power,
    Check,
    X
} from 'lucide-vue-next';

const props = defineProps({
    members: Array,
    businesses: Array,
    stats: Object,
    filters: Object,
});

const searchQuery = ref(props.filters?.search || '');
const roleFilter = ref(props.filters?.role || '');
const businessFilter = ref(props.filters?.business_id || '');
let searchDebounceTimer = null;

const showModal = ref(false);
const isEditing = ref(false);
const editingMemberId = ref(null);
const confirmDeleteModal = ref({ open: false, member: null });

// Per-store role mapping: { [businessId]: 'admin' | 'supervisor' | 'agent' }
const storeRoles = ref({});

const form = useForm({
    name: '',
    email: '',
    password: '',
    role: 'agent',
    is_active: true,
    business_ids: [],
});

const openCreateModal = () => {
    isEditing.value = false;
    editingMemberId.value = null;
    form.reset();
    form.clearErrors();
    form.role = 'agent';
    form.is_active = true;
    const defaultIds = props.businesses.length === 1 ? [props.businesses[0].id] : [];
    form.business_ids = defaultIds;
    const rolesMap = {};
    props.businesses.forEach((b) => {
        rolesMap[b.id] = 'agent';
    });
    storeRoles.value = rolesMap;
    showModal.value = true;
};

const openEditModal = (member) => {
    isEditing.value = true;
    editingMemberId.value = member.id;
    form.clearErrors();
    form.name = member.name;
    form.email = member.email;
    form.password = '';
    form.role = member.businesses?.[0]?.pivot?.role || member.role || 'agent';
    form.is_active = Boolean(member.is_active);
    form.business_ids = member.businesses ? member.businesses.map(b => b.id) : [];
    const rolesMap = {};
    props.businesses.forEach((b) => {
        const assigned = member.businesses?.find(mb => mb.id === b.id);
        rolesMap[b.id] = assigned?.pivot?.role || form.role || 'agent';
    });
    storeRoles.value = rolesMap;
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
};

const applyDefaultRoleToSelected = (newRole) => {
    form.role = newRole;
    form.business_ids.forEach((bId) => {
        storeRoles.value[bId] = newRole;
    });
};

const submitForm = () => {
    const transformed = form.transform((data) => ({
        ...data,
        assignments: data.business_ids.map((id) => ({
            business_id: id,
            role: storeRoles.value[id] || data.role || 'agent',
        })),
    }));

    if (isEditing.value) {
        transformed.put(route('team.update', editingMemberId.value), {
            onSuccess: () => closeModal(),
        });
    } else {
        transformed.post(route('team.store'), {
            onSuccess: () => closeModal(),
        });
    }
};

const toggleMemberStatus = (member) => {
    router.patch(route('team.toggle-status', member.id), {}, { preserveScroll: true });
};

const deleteMember = (member) => {
    confirmDeleteModal.value = { open: true, member };
};

const confirmDeleteMember = () => {
    const member = confirmDeleteModal.value.member;
    confirmDeleteModal.value = { open: false, member: null };
    if (member) {
        router.delete(route('team.destroy', member.id), { preserveScroll: true });
    }
};

const selectAllBusinesses = () => {
    form.business_ids = props.businesses.map(b => b.id);
    props.businesses.forEach((b) => {
        if (!storeRoles.value[b.id]) {
            storeRoles.value[b.id] = form.role || 'agent';
        }
    });
};

const deselectAllBusinesses = () => {
    form.business_ids = [];
};

const toggleBusiness = (businessId) => {
    const index = form.business_ids.indexOf(businessId);
    if (index === -1) {
        form.business_ids.push(businessId);
        if (!storeRoles.value[businessId]) {
            storeRoles.value[businessId] = form.role || 'agent';
        }
    } else {
        form.business_ids.splice(index, 1);
    }
};

const setRoleFilter = (role) => {
    roleFilter.value = role;
    applyFilters();
};

const onSearchInput = () => {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        applyFilters();
    }, 350);
};

const applyFilters = () => {
    router.get(
        route('team.index'),
        {
            search: searchQuery.value || undefined,
            role: roleFilter.value || undefined,
            business_id: businessFilter.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
};

const clearSearch = () => {
    clearTimeout(searchDebounceTimer);
    searchQuery.value = '';
    applyFilters();
};

const getRoleBadge = (role) => {
    switch (role) {
        case 'admin':
            return {
                label: 'مسؤول',
                class: 'bg-purple-950/80 text-purple-300 border-purple-800/80',
                icon: ShieldCheck,
                color: 'text-purple-400',
            };
        case 'supervisor':
            return {
                label: 'مشرف',
                class: 'bg-amber-950/80 text-amber-300 border-amber-800/80',
                icon: Shield,
                color: 'text-amber-400',
            };
        default:
            return {
                label: 'وكيل دعم',
                class: 'bg-emerald-950/80 text-emerald-300 border-emerald-800/80',
                icon: Headphones,
                color: 'text-emerald-400',
            };
    }
};
</script>

<template>
    <Head title="إدارة فريق العمل والصلاحيات - VERTEX" />

    <AuthenticatedLayout>
        <!-- Top Hero Section -->
        <div class="border-b border-slate-800 bg-slate-900/60 backdrop-blur-md">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-7">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                    <!-- Title & Subtitle -->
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

                    <!-- Add Member Action -->
                    <div class="flex items-center">
                        <button
                            @click="openCreateModal"
                            class="cursor-pointer inline-flex items-center justify-center gap-2 px-4 py-2.5 sm:px-5 sm:py-3 rounded-xl bg-blue-600 hover:bg-blue-500 active:bg-blue-700 text-white font-bold text-xs sm:text-sm shadow-lg shadow-blue-600/25 transition w-full sm:w-auto"
                        >
                            <UserPlus class="w-4 h-4" />
                            <span>إضافة عضو جديد</span>
                        </button>
                    </div>
                </div>

                <!-- KPI Stats Grid -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
                    <!-- All -->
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

                    <!-- Admins -->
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

                    <!-- Supervisors -->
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

                    <!-- Agents -->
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
            <!-- Search & Filters Bar (Mobile-Optimized) -->
            <div class="bg-slate-900/90 p-3 sm:p-4 rounded-2xl border border-slate-800 space-y-3">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                    <!-- Search Input -->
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
                            @click="clearSearch"
                            class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-200"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <!-- Store Dropdown Filter -->
                    <div class="flex items-center gap-2">
                        <select
                            v-model="businessFilter"
                            @change="applyFilters"
                            class="w-full sm:w-auto bg-slate-950 border border-slate-800 text-slate-200 text-xs sm:text-sm rounded-xl px-3 py-2.5 focus:border-blue-500 focus:outline-none cursor-pointer"
                        >
                            <option value="">جميع المتاجر</option>
                            <option v-for="b in businesses" :key="b.id" :value="b.id">
                                {{ b.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Role Filter Quick Pills (One-touch filter for Mobile & Desktop) -->
                <div class="flex items-center gap-2 overflow-x-auto pb-1 pt-0.5 text-xs">
                    <button
                        @click="setRoleFilter('')"
                        class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
                        :class="roleFilter === ''
                            ? 'bg-blue-600 text-white border-blue-500 shadow-sm'
                            : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-slate-200'"
                    >
                        الكل ({{ stats.total }})
                    </button>
                    <button
                        @click="setRoleFilter('admin')"
                        class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
                        :class="roleFilter === 'admin'
                            ? 'bg-purple-600 text-white border-purple-500 shadow-sm'
                            : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-purple-300'"
                    >
                        مسؤول ({{ stats.admins }})
                    </button>
                    <button
                        @click="setRoleFilter('supervisor')"
                        class="px-3 py-1.5 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
                        :class="roleFilter === 'supervisor'
                            ? 'bg-amber-600 text-white border-amber-500 shadow-sm'
                            : 'bg-slate-950 text-slate-400 border-slate-800 hover:text-amber-300'"
                    >
                        مشرف ({{ stats.supervisors }})
                    </button>
                    <button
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

            <!-- Empty State -->
            <div
                v-if="members.length === 0"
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
                    @click="openCreateModal"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition cursor-pointer"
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
                        <!-- Top Header: Role badge & Status Pill -->
                        <div class="flex items-center justify-between gap-2">
                            <!-- Role Badge -->
                            <span
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold border shadow-sm"
                                :class="getRoleBadge(member.role).class"
                            >
                                <component :is="getRoleBadge(member.role).icon" class="w-3.5 h-3.5" />
                                <span>{{ getRoleBadge(member.role).label }}</span>
                            </span>

                            <!-- Status Toggle -->
                            <button
                                @click="toggleMemberStatus(member)"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold border transition cursor-pointer"
                                :class="member.is_active
                                    ? 'bg-emerald-950/60 text-emerald-300 border-emerald-800/60 hover:bg-rose-950/40 hover:text-rose-300'
                                    : 'bg-rose-950/60 text-rose-300 border-rose-800/60 hover:bg-emerald-950/40 hover:text-emerald-300'"
                                :title="member.is_active ? 'انقر لتعطيل الحساب' : 'انقر لتفعيل الحساب'"
                            >
                                <span class="w-2 h-2 rounded-full" :class="member.is_active ? 'bg-emerald-400' : 'bg-rose-400'"></span>
                                <span>{{ member.is_active ? 'نشط' : 'معطل' }}</span>
                            </button>
                        </div>

                        <!-- Member Info Block -->
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-slate-800 to-slate-700 border border-slate-700 flex items-center justify-center text-white font-black text-sm shrink-0 uppercase shadow-md shadow-slate-950">
                                {{ member.name.charAt(0) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm font-bold text-white truncate">{{ member.name }}</h3>
                                <p class="text-xs text-slate-400 truncate dir-ltr text-right font-mono">{{ member.email }}</p>
                            </div>
                        </div>

                        <!-- Assigned Stores Block -->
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
                                        {{ b.pivot.role === 'admin' ? 'مسؤول' : b.pivot.role === 'supervisor' ? 'مشرف' : 'وكيل' }}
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

                    <!-- Bottom Actions Row -->
                    <div class="mt-4 pt-3 border-t border-slate-800/80 flex items-center justify-between gap-2">
                        <button
                            @click="openEditModal(member)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white text-xs font-semibold border border-slate-700 transition cursor-pointer"
                        >
                            <Edit2 class="w-3.5 h-3.5 text-blue-400" />
                            <span>تعديل الصلاحيات</span>
                        </button>

                        <button
                            @click="deleteMember(member)"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-rose-400 hover:text-rose-300 hover:bg-rose-950/40 text-xs font-semibold transition cursor-pointer"
                            title="حذف العضو"
                        >
                            <Trash2 class="w-3.5 h-3.5" />
                            <span>حذف</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add / Edit Member Modal (Mobile-Optimized) -->
        <Modal :show="showModal" @close="closeModal" max-width="lg">
            <div class="p-5 sm:p-6 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 max-h-[90vh] overflow-y-auto">
                <!-- Modal Header -->
                <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-blue-950/60 text-blue-400 border border-blue-800/50 shrink-0">
                            <UserPlus v-if="!isEditing" class="w-5 h-5" />
                            <Edit2 v-else class="w-5 h-5" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-white">
                                {{ isEditing ? 'تعديل بيانات وصلاحيات العضو' : 'إضافة عضو جديد للفريق' }}
                            </h2>
                            <p class="text-xs text-slate-400">
                                {{ isEditing ? 'حدّث الأدوار أو كلمة المرور أو المتاجر المخصصة' : 'أدخل بيانات العضو وحدد دوره ومتاجره في النظام' }}
                            </p>
                        </div>
                    </div>
                    <button
                        @click="closeModal"
                        class="p-1.5 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Form -->
                <form @submit.prevent="submitForm" class="mt-4 space-y-4">
                    <!-- Name -->
                    <div>
                        <InputLabel for="m_name" value="الاسم الكامل" class="text-slate-300 text-xs font-semibold mb-1" />
                        <TextInput
                            id="m_name"
                            type="text"
                            v-model="form.name"
                            class="block w-full text-right bg-slate-950 border-slate-800 text-slate-100 focus:border-blue-500 rounded-xl text-xs sm:text-sm py-2.5"
                            required
                            placeholder="مثال: أحمد عبد الله"
                        />
                        <InputError class="mt-1 text-xs text-rose-400" :message="form.errors.name" />
                    </div>

                    <!-- Email -->
                    <div>
                        <InputLabel for="m_email" value="البريد الإلكتروني للعمل" class="text-slate-300 text-xs font-semibold mb-1" />
                        <TextInput
                            id="m_email"
                            type="email"
                            v-model="form.email"
                            class="block w-full text-right bg-slate-950 border-slate-800 text-slate-100 focus:border-blue-500 rounded-xl text-xs sm:text-sm py-2.5 font-mono"
                            required
                            placeholder="agent@company.com"
                        />
                        <InputError class="mt-1 text-xs text-rose-400" :message="form.errors.email" />
                    </div>

                    <!-- Password -->
                    <div>
                        <InputLabel
                            for="m_password"
                            :value="isEditing ? 'كلمة المرور الجديدة (اتركها فارغة للإبقاء على الحالية)' : 'تعيين كلمة المرور'"
                            class="text-slate-300 text-xs font-semibold mb-1"
                        />
                        <TextInput
                            id="m_password"
                            type="password"
                            v-model="form.password"
                            class="block w-full text-right bg-slate-950 border-slate-800 text-slate-100 focus:border-blue-500 rounded-xl text-xs sm:text-sm py-2.5"
                            :required="!isEditing"
                            placeholder="••••••••"
                        />
                        <InputError class="mt-1 text-xs text-rose-400" :message="form.errors.password" />
                    </div>

                    <!-- Role Selection Cards (Default Role Template) -->
                    <div>
                        <InputLabel value="الدور الافتراضي (يمكنك تخصيص الدور لكل متجر أدناه)" class="text-slate-300 text-xs font-semibold mb-1.5" />
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <!-- Admin -->
                            <div
                                @click="applyDefaultRoleToSelected('admin')"
                                class="p-3 rounded-xl border cursor-pointer transition flex flex-col justify-between"
                                :class="form.role === 'admin'
                                    ? 'bg-purple-950/60 border-purple-500 text-white shadow-sm ring-1 ring-purple-500/50'
                                    : 'bg-slate-950/80 border-slate-800 text-slate-400 hover:border-slate-700'"
                            >
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center gap-1.5 font-bold text-xs" :class="form.role === 'admin' ? 'text-purple-300' : 'text-slate-300'">
                                        <ShieldCheck class="w-4 h-4 text-purple-400 shrink-0" />
                                        <span>مسؤول</span>
                                    </div>
                                    <Check v-if="form.role === 'admin'" class="w-3.5 h-3.5 text-purple-400" />
                                </div>
                                <p class="text-[10px] text-slate-400 leading-tight">
                                    إدارة الفريق، القنوات، وكافة المحادثات.
                                </p>
                            </div>

                            <!-- Supervisor -->
                            <div
                                @click="applyDefaultRoleToSelected('supervisor')"
                                class="p-3 rounded-xl border cursor-pointer transition flex flex-col justify-between"
                                :class="form.role === 'supervisor'
                                    ? 'bg-amber-950/60 border-amber-500 text-white shadow-sm ring-1 ring-amber-500/50'
                                    : 'bg-slate-950/80 border-slate-800 text-slate-400 hover:border-slate-700'"
                            >
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center gap-1.5 font-bold text-xs" :class="form.role === 'supervisor' ? 'text-amber-300' : 'text-slate-300'">
                                        <Shield class="w-4 h-4 text-amber-400 shrink-0" />
                                        <span>مشرف</span>
                                    </div>
                                    <Check v-if="form.role === 'supervisor'" class="w-3.5 h-3.5 text-amber-400" />
                                </div>
                                <p class="text-[10px] text-slate-400 leading-tight">
                                    متابعة المحادثات وتوزيعها وإسنادها.
                                </p>
                            </div>

                            <!-- Agent -->
                            <div
                                @click="applyDefaultRoleToSelected('agent')"
                                class="p-3 rounded-xl border cursor-pointer transition flex flex-col justify-between"
                                :class="form.role === 'agent'
                                    ? 'bg-emerald-950/60 border-emerald-500 text-white shadow-sm ring-1 ring-emerald-500/50'
                                    : 'bg-slate-950/80 border-slate-800 text-slate-400 hover:border-slate-700'"
                            >
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center gap-1.5 font-bold text-xs" :class="form.role === 'agent' ? 'text-emerald-300' : 'text-slate-300'">
                                        <Headphones class="w-4 h-4 text-emerald-400 shrink-0" />
                                        <span>وكيل دعم</span>
                                    </div>
                                    <Check v-if="form.role === 'agent'" class="w-3.5 h-3.5 text-emerald-400" />
                                </div>
                                <p class="text-[10px] text-slate-400 leading-tight">
                                    الرد على المحادثات المسندة له فقط.
                                </p>
                            </div>
                        </div>
                        <InputError class="mt-1 text-xs text-rose-400" :message="form.errors.role" />
                    </div>

                    <!-- Business Assignments Checklist with Per-Store Roles -->
                    <div class="pt-1">
                        <div class="flex items-center justify-between mb-2">
                            <InputLabel value="المتاجر المصرح بها ودور العضو في كل متجر" class="text-slate-300 text-xs font-semibold" />
                            <div class="flex items-center gap-2 text-[11px]">
                                <button
                                    type="button"
                                    @click="selectAllBusinesses"
                                    class="text-blue-400 hover:underline cursor-pointer"
                                >
                                    تحديد الكل
                                </button>
                                <span class="text-slate-600">|</span>
                                <button
                                    type="button"
                                    @click="deselectAllBusinesses"
                                    class="text-slate-400 hover:underline cursor-pointer"
                                >
                                    إلغاء التحديد
                                </button>
                            </div>
                        </div>

                        <div class="space-y-2 max-h-48 overflow-y-auto p-2 bg-slate-950 rounded-xl border border-slate-800">
                            <div
                                v-for="b in businesses"
                                :key="b.id"
                                class="flex items-center justify-between gap-2 p-2.5 rounded-lg border transition select-none"
                                :class="form.business_ids.includes(b.id)
                                    ? 'bg-blue-950/50 border-blue-600 text-white'
                                    : 'bg-slate-900/60 border-slate-800 text-slate-400 hover:border-slate-700'"
                            >
                                <div
                                    @click="toggleBusiness(b.id)"
                                    class="flex items-center gap-2.5 flex-1 min-w-0 cursor-pointer"
                                >
                                    <div
                                        class="w-4 h-4 rounded border flex items-center justify-center shrink-0"
                                        :class="form.business_ids.includes(b.id) ? 'bg-blue-600 border-blue-500 text-white' : 'border-slate-700'"
                                    >
                                        <Check v-if="form.business_ids.includes(b.id)" class="w-3 h-3 stroke-[3]" />
                                    </div>
                                    <Building2 class="w-4 h-4 text-blue-400 shrink-0" />
                                    <span class="text-xs font-semibold truncate">{{ b.name }}</span>
                                </div>

                                <select
                                    v-if="form.business_ids.includes(b.id)"
                                    v-model="storeRoles[b.id]"
                                    class="bg-slate-900 border border-slate-700 text-slate-100 text-[11px] font-semibold rounded-lg px-2 py-1 focus:border-blue-500 focus:outline-none cursor-pointer shrink-0"
                                >
                                    <option value="agent">وكيل</option>
                                    <option value="supervisor">مشرف</option>
                                    <option value="admin">مسؤول</option>
                                </select>
                            </div>
                        </div>
                        <InputError class="mt-1 text-xs text-rose-400" :message="form.errors.business_ids || form.errors.assignments" />
                    </div>

                    <!-- Modal Actions -->
                    <div class="pt-4 border-t border-slate-800 flex items-center justify-end gap-3">
                        <SecondaryButton @click="closeModal" class="border-slate-700 text-slate-300 hover:bg-slate-800 cursor-pointer text-xs py-2">
                            إلغاء
                        </SecondaryButton>
                        <PrimaryButton
                            class="bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold py-2 px-5 cursor-pointer"
                            :class="{ 'opacity-25': form.processing }"
                            :disabled="form.processing"
                        >
                            {{ isEditing ? 'حفظ التعديلات' : 'إضافة العضو' }}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- Delete Member Confirmation Modal -->
        <Modal :show="confirmDeleteModal.open" @close="confirmDeleteModal = { open: false, member: null }" maxWidth="sm">
            <div class="p-6 bg-slate-900 text-slate-100 border border-slate-800 rounded-2xl space-y-4">
                <div class="flex items-center gap-3 pb-3 border-b border-slate-800">
                    <div class="p-2 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-400">
                        <AlertCircle class="w-5 h-5" />
                    </div>
                    <h3 class="text-sm font-bold text-white">تأكيد حذف العضو</h3>
                </div>
                <p class="text-xs text-slate-300 leading-relaxed">
                    هل أنت متأكد من حذف حساب "{{ confirmDeleteModal.member?.name }}" من فريق العمل؟
                </p>
                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-800">
                    <SecondaryButton @click="confirmDeleteModal = { open: false, member: null }" class="border-slate-700 text-slate-300 hover:bg-slate-800 text-xs">
                        إلغاء
                    </SecondaryButton>
                    <button
                        type="button"
                        @click="confirmDeleteMember"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition cursor-pointer"
                    >
                        تأكيد الحذف
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
