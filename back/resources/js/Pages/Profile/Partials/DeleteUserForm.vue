<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="space-y-5">
        <header>
            <h2 class="text-base font-bold text-rose-400">
                حذف الحساب نهائياً
            </h2>

            <p class="mt-1 text-xs text-slate-400 leading-relaxed">
                عند حذف حسابك، سيتم حذف جميع المتاجر والمحادثات والبيانات المرتبطة به نهائياً ولا يمكن التراجع عن هذا الإجراء.
            </p>
        </header>

        <DangerButton @click="confirmUserDeletion" class="!rounded-xl !text-xs">
            حذف الحساب
        </DangerButton>

        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6 bg-slate-900 text-slate-100 border border-slate-800 rounded-2xl">
                <h2 class="text-base font-bold text-white">
                    هل أنت متأكد من رغبتك في حذف الحساب نهائياً؟
                </h2>

                <p class="mt-2 text-xs text-slate-400 leading-relaxed">
                    سيؤدي ذلك إلى إزالة كافة البيانات والمحادثات بشكل دائم. يرجى إدخال كلمة المرور لتأكيد الحذف.
                </p>

                <div class="mt-5">
                    <InputLabel
                        for="password"
                        value="كلمة المرور"
                        class="sr-only"
                    />

                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="mt-1 block w-full !bg-slate-950 !border-slate-800 !text-white rounded-xl text-xs"
                        placeholder="أدخل كلمة المرور للتأكيد"
                        @keyup.enter="deleteUser"
                    />

                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="closeModal" class="!bg-slate-800 !text-slate-300 !border-slate-700 !rounded-xl !text-xs">
                        إلغاء
                    </SecondaryButton>

                    <DangerButton
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                        class="!rounded-xl !text-xs"
                    >
                        تأكيد حذف الحساب
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
