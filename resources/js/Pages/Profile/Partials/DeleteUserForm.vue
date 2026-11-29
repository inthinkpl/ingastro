<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { Trash2, AlertTriangle } from 'lucide-vue-next';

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
    <section class="space-y-6">
        <!-- NAGŁÓWEK SEKCI -->
        <header class="space-y-1">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white flex items-center space-x-2">
                <Trash2 class="w-5 h-5 text-red-600 dark:text-red-500 shrink-0" />
                <span>Usuń Konto</span>
            </h2>

            <p class="text-xs text-slate-500 dark:text-slate-400">
                Po usunięciu konta wszystkie jego zasoby i dane zostaną trwale usunięte. Przed usunięciem konta pobierz wszelkie dane lub informacje, które chcesz zachować.
            </p>
        </header>

        <DangerButton @click="confirmUserDeletion" class="cursor-pointer flex items-center space-x-2">
            <Trash2 class="w-4 h-4 shrink-0" />
            <span>Usuń Konto</span>
        </DangerButton>

        <!-- MODAL POTWIERDZENIA -->
        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl space-y-4 transition-colors duration-200">
                
                <div class="flex items-start space-x-3">
                    <div class="p-2.5 bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900/60 rounded-xl text-red-600 dark:text-red-400 shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">
                            Czy na pewno chcesz usunąć swoje konto?
                        </h2>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Po usunięciu konta wszystkie jego zasoby i dane zostaną trwale usunięte. Wprowadź swoje hasło, aby potwierdzić chęć trwałego usunięcia konta.
                        </p>
                    </div>
                </div>

                <div class="mt-4">
                    <InputLabel
                        for="password"
                        value="Hasło"
                        class="sr-only"
                    />

                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="mt-1 block w-full bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-red-500 rounded-xl p-2.5 text-xs transition"
                        placeholder="Wprowadź swoje hasło"
                        @keyup.enter="deleteUser"
                    />

                    <InputError :message="form.errors.password" class="mt-2 text-xs text-red-500 dark:text-red-400 font-bold" />
                </div>

                <div class="mt-6 flex justify-end space-x-3">
                    <SecondaryButton @click="closeModal" class="cursor-pointer">
                        Anuluj
                    </SecondaryButton>

                    <DangerButton
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                        class="cursor-pointer"
                    >
                        Usuń Konto
                    </DangerButton>
                </div>

            </div>
        </Modal>
    </section>
</template>