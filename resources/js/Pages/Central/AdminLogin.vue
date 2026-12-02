<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ShieldAlert, Mail, Lock, Eye, EyeOff, ArrowRight } from 'lucide-vue-next';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const showPassword = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('central.admin.login.post'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Central HQ - Logowanie Administratora" />

    <div class="min-h-screen flex flex-col justify-center items-center px-4 py-8 bg-slate-950 text-slate-200 font-sans antialiased">
        <div class="mb-6 text-center space-y-3">
            <ApplicationLogo />
            <div class="flex justify-center">
                <span class="inline-flex items-center space-x-1.5 px-3.5 py-1 rounded-full bg-red-500/15 border border-red-500/30 text-red-400 text-xs font-black uppercase tracking-wider">
                    <ShieldAlert class="w-3.5 h-3.5" />
                    <span>Central HQ &bull; Strefa Administracyjna</span>
                </span>
            </div>
        </div>

        <div class="w-full sm:max-w-md bg-slate-900 border border-slate-800 rounded-3xl p-7 sm:p-8 shadow-2xl space-y-6">
            <div class="text-center space-y-1">
                <h1 class="text-lg font-black text-white uppercase tracking-wider">Autoryzacja Super Admina</h1>
                <p class="text-xs text-slate-400">Dostęp wyłącznie dla uprawnionych operatorów platformy</p>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">E-mail operatora</label>
                    <div class="relative">
                        <Mail class="w-4 h-4 text-slate-500 absolute left-3.5 top-3" />
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            autocomplete="username"
                            class="w-full bg-slate-950 border border-slate-800 focus:border-amber-500 focus:outline-none rounded-xl pl-10 pr-3.5 py-2.5 text-sm text-white"
                        />
                    </div>
                    <p v-if="form.errors.email" class="text-red-400 text-xs font-bold mt-1.5">{{ form.errors.email }}</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">Hasło</label>
                    <div class="relative">
                        <Lock class="w-4 h-4 text-slate-500 absolute left-3.5 top-3" />
                        <input
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            autocomplete="current-password"
                            class="w-full bg-slate-950 border border-slate-800 focus:border-amber-500 focus:outline-none rounded-xl pl-10 pr-10 py-2.5 text-sm text-white"
                        />
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="absolute right-3 top-2.5 text-slate-500 hover:text-slate-300 cursor-pointer"
                            tabindex="-1"
                        >
                            <EyeOff v-if="showPassword" class="w-4 h-4" />
                            <Eye v-else class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <label class="inline-flex items-center cursor-pointer select-none">
                    <input type="checkbox" v-model="form.remember" class="rounded border-slate-700 bg-slate-950 text-amber-500" />
                    <span class="ms-2 text-xs text-slate-400">Zapamiętaj sesję</span>
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-3.5 px-6 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg flex items-center justify-center space-x-2 cursor-pointer"
                >
                    <span>{{ form.processing ? 'Weryfikacja...' : 'Zaloguj do Central HQ' }}</span>
                    <ArrowRight class="w-4 h-4" />
                </button>
            </form>
        </div>
    </div>
</template>