<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
});
</script>

<template>
    <section>
        <header>
            <h2 class="text-base font-bold text-white">
                بيانات الحساب الأساسية
            </h2>

            <p class="mt-1 text-xs text-slate-400">
                تحديث الاسم وعنوان البريد الإلكتروني المرتبط بحسابك.
            </p>
        </header>

        <form
            @submit.prevent="form.patch(route('profile.update'))"
            class="mt-6 space-y-5"
        >
            <div>
                <InputLabel for="name" value="الاسم الكامل" class="!text-slate-300 !text-xs" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1.5 block w-full !bg-slate-950 !border-slate-800 !text-white rounded-xl text-xs"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                />

                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="البريد الإلكتروني" class="!text-slate-300 !text-xs" />

                <TextInput
                    id="email"
                    type="email"
                    dir="ltr"
                    class="mt-1.5 block w-full !bg-slate-950 !border-slate-800 !text-white rounded-xl text-xs"
                    v-model="form.email"
                    required
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="mt-2 text-xs text-amber-300">
                    بريدك الإلكتروني غير موثق بعد.
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="underline text-blue-400 hover:text-blue-300 ms-1"
                    >
                        اضغط هنا لإعادة إرسال رابط التفعيل.
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 text-xs font-medium text-emerald-400"
                >
                    تم إرسال رابط تفعيل جديد إلى بريدك الإلكتروني.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing" class="!bg-blue-600 hover:!bg-blue-500 !rounded-xl !text-xs">
                    حفظ التغييرات
                </PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-xs text-emerald-400 font-semibold"
                    >
                        تم الحفظ بنجاح.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
