<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Mail, Lock, Eye, EyeOff, ArrowRight, CheckCircle2 } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';

defineProps({
    canResetPassword: {
        type: Boolean,
        default: true,
    },
    status: {
        type: String,
        default: '',
    },
});

const showPassword = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Logowanie do panelu - InGastro" />

        <div class="space-y-1 text-center">
            <h1 class="text-xl font-black text-slate-900 uppercase tracking-wide">
                Zaloguj się do lokalu
            </h1>
            <p class="text-xs text-slate-500">
                Wprowadź dane konta administratora, menedżera lub pracownika
            </p>
        </div>

        <div
            v-if="status"
            class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold flex items-center space-x-2"
        >
            <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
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

            <!-- HASŁO -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="password" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Hasło
                    </label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-[11px] font-bold text-amber-600 hover:text-amber-700 transition"
                    >
                        Nie pamiętasz hasła?
                    </Link>
                </div>

                <div class="relative">
                    <Lock class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
                    <input
                        id="password"
                        :type="showPassword ? 'text' : 'password'"
                        v-model="form.password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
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

            <!-- ZAPAMIĘTAJ MNIE -->
            <div class="flex items-center justify-between pt-1">
                <label class="inline-flex items-center cursor-pointer select-none">
                    <input
                        type="checkbox"
                        v-model="form.remember"
                        class="rounded border-slate-300 text-amber-500 shadow-sm focus:ring-amber-500"
                    />
                    <span class="ms-2 text-xs font-medium text-slate-600">Zapamiętaj sesję na tym urządzeniu</span>
                </label>
            </div>

            <!-- PRZYCISK LOGOWANIA -->
            <div class="pt-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-3.5 px-6 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-2 cursor-pointer"
                >
                    <span>{{ form.processing ? 'Logowanie...' : 'Zaloguj się do panelu' }}</span>
                    <ArrowRight class="w-4 h-4" />
                </button>
            </div>
        </form>
    </GuestLayout>
</template>