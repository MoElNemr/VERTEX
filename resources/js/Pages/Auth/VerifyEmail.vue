<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head title="تأكيد البريد الإلكتروني" />

        <div class="mb-4 text-xs text-slate-300 leading-relaxed">
            شكراً لتسجيلك! يرجى تأكيد بريدك الإلكتروني عبر الرابط المرسل إليك. إذا لم يصلك البريد، يمكنك طلب إرسال رابط جديد.
        </div>

        <div
            class="mb-4 text-xs font-semibold text-emerald-400"
            v-if="verificationLinkSent"
        >
            تم إرسال رابط تأكيد جديد إلى بريدك الإلكتروني المسجل.
        </div>

        <form @submit.prevent="submit">
            <div class="mt-4 flex items-center justify-between gap-3">
                <PrimaryButton
                    class="!bg-blue-600 hover:!bg-blue-500 !rounded-xl !text-xs"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    إعادة إرسال رابط التأكيد
                </PrimaryButton>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="text-xs text-slate-400 underline hover:text-white transition"
                >
                    تسجيل الخروج
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
