<script setup>
import { ref } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import {
    ShieldCheck, KeyRound, LogOut, LifeBuoy, ArrowLeft
} from 'lucide-vue-next';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
});

const useRecoveryCode = ref(false);

const form = useForm({
    code: '',
});

const toggleMode = () => {
    useRecoveryCode.value = !useRecoveryCode.value;
    form.code = '';
    form.clearErrors();
};

const onCodeInput = (e) => {
    if (useRecoveryCode.value) {
        form.code = e.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 15);
    } else {
        form.code = e.target.value.replace(/\D+/g, '').slice(0, 6);
    }
};

const submit = () => {
    form.post(route('central.admin.2fa.challenge.verify'), {
        preserveScroll: true,
        onError: () => {
            if (!useRecoveryCode.value) {
                form.code = '';
            }
        },
    });
};

const logout = () => {
    router.post(route('central.admin.logout'));
};
</script>

<template>
    <Head title="Weryfikacja 2FA - Super Admin HQ" />

    <div class="min-h-screen bg-slate-50 flex items-center justify-center p-6 font-sans text-slate-800">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-200 shadow-xl overflow-hidden">
            <!-- Nagłówek -->
            <div class="bg-slate-900 px-8 py-6 text-white flex items-center justify-between">
                <div class="flex items-center space-x-3.5">
                    <div class="p-3 bg-amber-500 rounded-xl text-slate-950 shadow-lg shadow-amber-500/20">
                        <ShieldCheck class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-lg font-black tracking-tight">
                            Weryfikacja <span class="text-amber-400">2FA</span>
                        </h1>
                        <p class="text-xs text-slate-400 font-mono truncate max-w-[200px]" :title="email">
                            {{ email }}
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="logout"
                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold transition cursor-pointer"
                    title="Wyloguj i wróć do logowania"
                >
                    <LogOut class="w-3.5 h-3.5" />
                    <span>Wyloguj</span>
                </button>
            </div>

            <div class="p-8 space-y-6">
                <div class="space-y-1.5 text-center">
                    <div class="inline-flex items-center justify-center w-11 h-11 rounded-2xl bg-amber-50 text-amber-600 mb-1">
                        <LifeBuoy v-if="useRecoveryCode" class="w-5 h-5" />
                        <KeyRound v-else class="w-5 h-5" />
                    </div>
                    <h2 class="text-base font-black text-slate-900">
                        {{ useRecoveryCode ? 'Użyj kodu zapasowego' : 'Potwierdź logowanie' }}
                    </h2>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        <template v-if="useRecoveryCode">
                            Wpisz jeden z zapisanych jednorazowych kodów zapasowych (np. <span class="font-mono font-semibold text-slate-700">AB12C-DE34F</span>).
                        </template>
                        <template v-else>
                            Otwórz aplikację uwierzytelniającą i wpisz aktualny 6-cyfrowy kod dla <strong>InGastro HQ</strong>.
                        </template>
                    </p>
                </div>

                <form @submit.prevent="submit" class="space-y-5">
                    <div>
                        <input
                            :value="form.code"
                            @input="onCodeInput"
                            type="text"
                            :inputmode="useRecoveryCode ? 'text' : 'numeric'"
                            :autocomplete="useRecoveryCode ? 'off' : 'one-time-code'"
                            :placeholder="useRecoveryCode ? 'XXXXX-XXXXX' : '000000'"
                            :maxlength="useRecoveryCode ? 15 : 6"
                            autofocus
                            class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3.5 text-center font-mono font-black text-slate-900 placeholder-slate-300 focus:border-amber-500 focus:ring-amber-500"
                            :class="useRecoveryCode ? 'text-lg tracking-[0.2em]' : 'text-2xl tracking-[0.5em]'"
                            required
                        />
                        <p v-if="form.errors.code" class="text-xs text-red-600 font-bold mt-2 text-center">
                            {{ form.errors.code }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing || (!useRecoveryCode && form.code.length !== 6) || (useRecoveryCode && form.code.length < 5)"
                        class="w-full inline-flex items-center justify-center space-x-2 px-5 py-3.5 rounded-2xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-lg shadow-amber-500/20 cursor-pointer disabled:opacity-50"
                    >
                        <ShieldCheck class="w-4 h-4" />
                        <span>{{ form.processing ? 'Sprawdzanie...' : 'Zweryfikuj i zaloguj' }}</span>
                    </button>
                </form>

                <!-- Przełącznik trybu TOTP / kod zapasowy -->
                <div class="pt-4 border-t border-slate-100 text-center">
                    <button
                        type="button"
                        @click="toggleMode"
                        class="inline-flex items-center space-x-1.5 text-xs font-bold text-slate-600 hover:text-amber-600 transition cursor-pointer"
                    >
                        <ArrowLeft v-if="useRecoveryCode" class="w-3.5 h-3.5" />
                        <span>
                            {{ useRecoveryCode ? 'Wróć do 6-cyfrowego kodu z aplikacji' : 'Nie mam dostępu do aplikacji — użyj kodu zapasowego' }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>