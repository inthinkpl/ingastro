<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { KeyRound, CheckCircle2, Save } from 'lucide-vue-next';

const passwordInput = ref(null);
const currentPasswordInput = ref(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value.focus();
            }
        },
    });
};
</script>

<template>
    <section class="space-y-6">
        <!-- NAGŁÓWEK SEKCI -->
        <header class="space-y-1">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white flex items-center space-x-2">
                <KeyRound class="w-5 h-5 text-amber-600 dark:text-amber-500 shrink-0" />
                <span>Zmień Hasło</span>
            </h2>

            <p class="text-xs text-slate-500 dark:text-slate-400">
                Upewnij się, że Twoje konto używa długiego, losowego hasła, aby zachować najwyższy poziom bezpieczeństwa.
            </p>
        </header>

        <!-- FORMULARZ ZMIANY HASŁA -->
        <form @submit.prevent="updatePassword" class="mt-6 space-y-4 max-w-xl">
            <div>
                <InputLabel for="current_password" value="Obecne Hasło" class="text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" />

                <TextInput
                    id="current_password"
                    ref="currentPasswordInput"
                    v-model="form.current_password"
                    type="password"
                    class="mt-1 block w-full bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-amber-500 rounded-xl p-2.5 text-xs transition"
                    autocomplete="current-password"
                    placeholder="Wprowadź obecne hasło"
                />

                <InputError :message="form.errors.current_password" class="mt-1 text-xs text-red-500 dark:text-red-400 font-bold" />
            </div>

            <div>
                <InputLabel for="password" value="Nowe Hasło" class="text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" />

                <TextInput
                    id="password"
                    ref="passwordInput"
                    v-model="form.password"
                    type="password"
                    class="mt-1 block w-full bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-amber-500 rounded-xl p-2.5 text-xs transition"
                    autocomplete="new-password"
                    placeholder="Wprowadź nowe hasło"
                />

                <InputError :message="form.errors.password" class="mt-1 text-xs text-red-500 dark:text-red-400 font-bold" />
            </div>

            <div>
                <InputLabel
                    for="password_confirmation"
                    value="Potwierdź Nowe Hasło"
                    class="text-xs font-bold text-slate-700 dark:text-slate-300 mb-1"
                />

                <TextInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    class="mt-1 block w-full bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-amber-500 rounded-xl p-2.5 text-xs transition"
                    autocomplete="new-password"
                    placeholder="Powtórz nowe hasło"
                />

                <InputError :message="form.errors.password_confirmation" class="mt-1 text-xs text-red-500 dark:text-red-400 font-bold" />
            </div>

            <div class="flex items-center gap-4 pt-2">
                <PrimaryButton :disabled="form.processing" class="cursor-pointer bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider flex items-center space-x-2 transition shadow-md">
                    <Save class="w-4 h-4 shrink-0" />
                    <span>Zapisz Zmiany</span>
                </PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out duration-300"
                    enter-from-class="opacity-0 translate-x-2"
                    leave-active-class="transition ease-in-out duration-300"
                    leave-to-class="opacity-0 translate-x-2"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-xs font-bold text-emerald-600 dark:text-emerald-400 flex items-center space-x-1.5"
                    >
                        <CheckCircle2 class="w-4 h-4 shrink-0" />
                        <span>Zmieniono hasło.</span>
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>