<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MailCheck, Send, LogOut, CheckCircle2 } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const props = defineProps({
    status: {
        type: String,
        default: '',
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
        <Head title="Weryfikacja adresu e-mail - InGastro" />

        <div class="space-y-2 text-center">
            <div class="mx-auto w-11 h-11 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 mb-2">
                <MailCheck class="w-5 h-5" />
            </div>
            <h1 class="text-xl font-black text-slate-900 uppercase tracking-wide">
                Potwierdź adres e-mail
            </h1>
            <p class="text-xs text-slate-500 leading-relaxed">
                Dziękujemy za rejestrację w systemie InGastro! Zanim przejdziesz dalej, kliknij w link aktywacyjny, który wysłaliśmy na Twój adres e-mail. Jeśli wiadomość nie dotarła, możesz wysłać ją ponownie.
            </p>
        </div>

        <div
            v-if="verificationLinkSent"
            class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold flex items-start space-x-2"
        >
            <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
            <span>Nowy link weryfikacyjny został wysłany na adres e-mail podany podczas rejestracji.</span>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div class="pt-1">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-3.5 px-6 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-2 cursor-pointer"
                >
                    <Send class="w-4 h-4" />
                    <span>{{ form.processing ? 'Wysyłanie...' : 'Wyślij ponownie e-mail weryfikacyjny' }}</span>
                </button>
            </div>

            <div class="pt-3 text-center border-t border-slate-100">
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="inline-flex items-center space-x-1.5 text-xs font-bold text-slate-500 hover:text-red-600 transition cursor-pointer"
                >
                    <LogOut class="w-3.5 h-3.5" />
                    <span>Wyloguj się z konta</span>
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>