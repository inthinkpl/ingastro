<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Mail, Lock, Eye, EyeOff, CheckCircle2, ShieldCheck } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const showPassword = ref(false);
const showConfirmPassword = ref(false);

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Ustaw nowe hasło - InGastro" />

        <div class="space-y-2 text-center">
            <div class="mx-auto w-11 h-11 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 mb-2">
                <ShieldCheck class="w-5 h-5" />
            </div>
            <h1 class="text-xl font-black text-slate-900 uppercase tracking-wide">
                Ustaw nowe hasło
            </h1>
            <p class="text-xs text-slate-500 leading-relaxed">
                Wprowadź nowe hasło dostępu do swojego konta w panelu lokalu.
            </p>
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
                        class="w-full bg-slate-50 border border-slate-200 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 focus:outline-none rounded-xl pl-10 pr-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 transition"
                    />
                </div>
                <p v-if="form.errors.email" class="text-red-600 text-xs font-bold mt-1.5">
                    {{ form.errors.email }}
                </p>
            </div>

            <!-- NOWE HASŁO -->
            <div>
                <label for="password" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                    Nowe hasło
                </label>
                <div class="relative">
                    <Lock class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
                    <input
                        id="password"
                        :type="showPassword ? 'text' : 'password'"
                        v-model="form.password"
                        required
                        autocomplete="new-password"
                        placeholder="Minimum 8 znaków"
                        class="w-full bg-slate-50 border border-slate-200 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 focus:outline-none rounded-xl pl-10 pr-10 py-2.5 text-sm text-slate-900 placeholder-slate-400 transition"
                    />
                    <button
                        type="button"
                        @click="showPassword = !showPassword"
                        class="absolute right-3 top-2.5 text-slate-400 hover:text-slate-600 transition cursor-pointer"
                        tabindex="-1"
                    >
                        <EyeOff v-if="showPassword" class="w-4 h-4" />
                        <Eye v-else class="w-4 h-4" />
                    </button>
                </div>
                <p v-if="form.errors.password" class="text-red-600 text-xs font-bold mt-1.5">
                    {{ form.errors.password }}
                </p>
            </div>

            <!-- POTWIERDZENIE HASŁA -->
            <div>
                <label for="password_confirmation" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                    Powtórz nowe hasło
                </label>
                <div class="relative">
                    <Lock class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
                    <input
                        id="password_confirmation"
                        :type="showConfirmPassword ? 'text' : 'password'"
                        v-model="form.password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder="••••••••"
                        class="w-full bg-slate-50 border border-slate-200 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 focus:outline-none rounded-xl pl-10 pr-10 py-2.5 text-sm text-slate-900 placeholder-slate-400 transition"
                    />
                    <button
                        type="button"
                        @click="showConfirmPassword = !showConfirmPassword"
                        class="absolute right-3 top-2.5 text-slate-400 hover:text-slate-600 transition cursor-pointer"
                        tabindex="-1"
                    >
                        <EyeOff v-if="showConfirmPassword" class="w-4 h-4" />
                        <Eye v-else class="w-4 h-4" />
                    </button>
                </div>
                <p v-if="form.errors.password_confirmation" class="text-red-600 text-xs font-bold mt-1.5">
                    {{ form.errors.password_confirmation }}
                </p>
            </div>

            <!-- PRZYCISK ZAPISU -->
            <div class="pt-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-3.5 px-6 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-2 cursor-pointer"
                >
                    <CheckCircle2 class="w-4 h-4" />
                    <span>{{ form.processing ? 'Zapisywanie...' : 'Zapisz nowe hasło i zaloguj' }}</span>
                </button>
            </div>
        </form>
    </GuestLayout>
</template>