<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="تأكيد كلمة المرور" />

        <div class="mb-4 text-xs text-slate-300 leading-relaxed">
            هذه منطقة محمية في النظام. يرجى تأكيد كلمة المرور للمتابعة.
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="password" value="كلمة المرور" class="!text-slate-300 !text-xs" />
                <TextInput
                    id="password"
                    type="password"
                    class="mt-1.5 block w-full !bg-slate-950 !border-slate-800 !text-white rounded-xl text-xs"
                    v-model="form.password"
                    required
                    autocomplete="current-password"
                    autofocus
                />
                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div class="flex justify-end">
                <PrimaryButton
                    class="!bg-blue-600 hover:!bg-blue-500 !rounded-xl !text-xs"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    تأكيد
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
