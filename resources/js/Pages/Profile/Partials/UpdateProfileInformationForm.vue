<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { User, Mail, Save, CheckCircle2, AlertCircle } from 'lucide-vue-next';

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
    <section class="space-y-6">
        <!-- NAGŁÓWEK SEKCI -->
        <header class="space-y-1">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white flex items-center space-x-2">
                <User class="w-5 h-5 text-amber-600 dark:text-amber-500 shrink-0" />
                <span>Informacje o Profilu</span>
            </h2>

            <p class="text-xs text-slate-500 dark:text-slate-400">
                Zaktualizuj dane profilowe swojego konta oraz adres e-mail.
            </p>
        </header>

        <!-- FORMULARZ EDYCJI PROFILU -->
        <form
            @submit.prevent="form.patch(route('profile.update'))"
            class="mt-6 space-y-4 max-w-xl"
        >
            <div>
                <InputLabel for="name" value="Imię i Nazwisko / Nazwa" class="text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-amber-500 rounded-xl p-2.5 text-xs transition"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Wprowadź imię i nazwisko"
                />

                <InputError class="mt-1 text-xs text-red-500 dark:text-red-400 font-bold" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Adres E-mail" class="text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-amber-500 rounded-xl p-2.5 text-xs transition"
                    v-model="form.email"
                    required
                    autocomplete="username"
                    placeholder="Wprowadź adres e-mail"
                />

                <InputError class="mt-1 text-xs text-red-500 dark:text-red-400 font-bold" :message="form.errors.email" />
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null" class="p-4 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900/60 rounded-xl space-y-2">
                <p class="text-xs text-amber-800 dark:text-amber-300 flex items-start space-x-2">
                    <AlertCircle class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                    <span>
                        Twój adres e-mail nie został zweryfikowany.
                        <Link
                            :href="route('verification.send')"
                            method="post"
                            as="button"
                            class="font-bold underline hover:text-amber-950 dark:hover:text-amber-200 transition ml-1"
                        >
                            Kliknij tutaj, aby ponowne wysłać e-mail weryfikacyjny.
                        </Link>
                    </span>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="text-xs font-bold text-emerald-600 dark:text-emerald-400 flex items-center space-x-1.5 pt-1"
                >
                    <CheckCircle2 class="w-4 h-4 shrink-0" />
                    <span>Nowy link weryfikacyjny został wysłany na Twój adres e-mail.</span>
                </div>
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
                        <span>Zapisano dane profilu.</span>
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>