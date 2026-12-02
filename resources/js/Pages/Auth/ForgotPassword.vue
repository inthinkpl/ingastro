<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Mail, ArrowRight, ArrowLeft, CheckCircle2, KeyRound } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';

defineProps({
    status: {
        type: String,
        default: '',
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head title="Odzyskiwanie hasła - InGastro" />

        <div class="space-y-2 text-center">
            <div class="mx-auto w-11 h-11 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 mb-2">
                <KeyRound class="w-5 h-5" />
            </div>
            <h1 class="text-xl font-black text-slate-900 uppercase tracking-wide">
                Nie pamiętasz hasła?
            </h1>
            <p class="text-xs text-slate-500 leading-relaxed">
                Podaj adres e-mail powiązany z Twoim kontem w lokalu, a wyślemy Ci link umożliwiający ustawienie nowego hasła.
            </p>
        </div>

        <div
            v-if="status"
            class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold flex items-start space-x-2"
        >
            <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
            <span>{{ status }}</span>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <!-- E-MAIL -->
            <div>
                <label for="email" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                    Adres e-mail
                </label>
                <div class="relative">
                    <Mail class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
                    <input
                        id="email"
                        type="email"
                        v-model="form.email"
                        required
                        autofocus
                        autocomplete="username"
                        placeholder="np. biuro@lokal.pl"
                        class="w-full bg-slate-50 border border-slate-200 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 focus:outline-none rounded-xl pl-10 pr-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 transition"
                    />
                </div>
                <p v-if="form.errors.email" class="text-red-600 text-xs font-bold mt-1.5">
                    {{ form.errors.email }}
                </p>
            </div>

            <!-- PRZYCISK WYSYŁKI -->
            <div class="pt-1">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-3.5 px-6 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-2 cursor-pointer"
                >
                    <span>{{ form.processing ? 'Wysyłanie linku...' : 'Wyślij link resetujący hasło' }}</span>
                    <ArrowRight class="w-4 h-4" />
                </button>
            </div>

            <!-- POWRÓT DO LOGOWANIA -->
            <div class="pt-2 text-center border-t border-slate-100">
                <Link
                    :href="route('login')"
                    class="inline-flex items-center space-x-1.5 text-xs font-bold text-slate-500 hover:text-amber-600 transition"
                >
                    <ArrowLeft class="w-3.5 h-3.5" />
                    <span>Wróć do ekranu logowania</span>
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>