<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import {
    ShieldCheck, Copy, Check, KeyRound, LogOut,
    AlertTriangle, Smartphone, ExternalLink
} from 'lucide-vue-next';

const props = defineProps({
    secret: {
        type: String,
        required: true,
    },
    otpAuthUri: {
        type: String,
        required: true,
    },
    email: {
        type: String,
        required: true,
    },
});

const copiedSecret = ref(false);
const copiedUri = ref(false);

const form = useForm({
    code: '',
});

const formattedSecret = computed(() => {
    return (props.secret || '').replace(/(.{4})/g, '$1 ').trim();
});

const copyText = async (text, target) => {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        if (target === 'secret') {
            copiedSecret.value = true;
            setTimeout(() => { copiedSecret.value = false; }, 2000);
        } else {
            copiedUri.value = true;
            setTimeout(() => { copiedUri.value = false; }, 2000);
        }
    } catch (e) {
        // Brak dostępu do schowka
    }
};

const onCodeInput = (e) => {
    form.code = e.target.value.replace(/\D+/g, '').slice(0, 6);
};

const submit = () => {
    form.post(route('central.admin.2fa.setup.confirm'), {
        preserveScroll: true,
    });
};

const logout = () => {
    router.post(route('central.admin.logout'));
};
</script>

<template>
    <Head title="Konfiguracja 2FA - Super Admin HQ" />

    <div class="min-h-screen bg-slate-50 flex items-center justify-center p-6 font-sans text-slate-800">
        <div class="w-full max-w-lg bg-white rounded-3xl border border-slate-200 shadow-xl overflow-hidden">
            <!-- Nagłówek -->
            <div class="bg-slate-900 px-8 py-6 text-white flex items-center justify-between">
                <div class="flex items-center space-x-3.5">
                    <div class="p-3 bg-amber-500 rounded-xl text-slate-950 shadow-lg shadow-amber-500/20">
                        <ShieldCheck class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-lg font-black tracking-tight">
                            Konfiguracja <span class="text-amber-400">2FA (TOTP)</span>
                        </h1>
                        <p class="text-xs text-slate-400 font-mono">{{ email }}</p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="logout"
                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold transition cursor-pointer"
                    title="Wyloguj"
                >
                    <LogOut class="w-3.5 h-3.5" />
                    <span>Wyloguj</span>
                </button>
            </div>

            <div class="p-8 space-y-6">
                <!-- Ostrzeżenie o wymogu -->
                <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 flex items-start space-x-3 text-xs text-amber-900">
                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <p class="leading-relaxed">
                        Dostęp do panelu <strong>Super Admin HQ</strong> wymaga aktywnego uwierzytelniania dwuskładnikowego.
                        Dodaj poniższy klucz do aplikacji <strong>Google Authenticator</strong>, <strong>1Password</strong> lub <strong>Authy</strong>, a następnie wpisz 6-cyfrowy kod.
                    </p>
                </div>

                <!-- Krok 1: Sekret -->
                <div class="space-y-3">
                    <div class="flex items-center space-x-2 text-xs font-black uppercase tracking-wider text-slate-500">
                        <Smartphone class="w-4 h-4 text-amber-500" />
                        <span>Krok 1 — Dodaj klucz w aplikacji</span>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <div>
                            <div class="text-[11px] font-bold text-slate-500 mb-1">Klucz konfiguracji (Base32):</div>
                            <div class="flex items-center justify-between gap-2 bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                                <code class="font-mono text-sm font-bold text-slate-900 tracking-wider select-all break-all">
                                    {{ formattedSecret }}
                                </code>
                                <button
                                    type="button"
                                    @click="copyText(secret, 'secret')"
                                    class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-800 text-xs font-bold transition shrink-0 cursor-pointer"
                                >
                                    <Check v-if="copiedSecret" class="w-3.5 h-3.5 text-emerald-600" />
                                    <Copy v-else class="w-3.5 h-3.5" />
                                    <span>{{ copiedSecret ? 'Skopiowano' : 'Kopiuj' }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <a
                                :href="otpAuthUri"
                                class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-white hover:bg-amber-50 border border-slate-200 text-slate-700 text-xs font-bold transition"
                            >
                                <ExternalLink class="w-3.5 h-3.5 text-amber-500" />
                                <span>Otwórz w aplikacji 2FA</span>
                            </a>

                            <button
                                type="button"
                                @click="copyText(otpAuthUri, 'uri')"
                                class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-200 text-slate-600 text-xs font-bold transition cursor-pointer"
                            >
                                <Check v-if="copiedUri" class="w-3.5 h-3.5 text-emerald-600" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copiedUri ? 'Skopiowano URI' : 'Kopiuj link otpauth://' }}</span>
                            </button>
                        </div>

                        <p class="text-[11px] text-slate-400">
                            Parametry ręczne: typ <strong>TOTP (czasowy)</strong>, <strong>6 cyfr</strong>, interwał <strong>30 s</strong>, algorytm <strong>SHA-1</strong>.
                        </p>
                    </div>
                </div>

                <!-- Krok 2: Weryfikacja -->
                <form @submit.prevent="submit" class="space-y-4">
                    <div class="flex items-center space-x-2 text-xs font-black uppercase tracking-wider text-slate-500">
                        <KeyRound class="w-4 h-4 text-amber-500" />
                        <span>Krok 2 — Potwierdź 6-cyfrowym kodem</span>
                    </div>

                    <div>
                        <input
                            :value="form.code"
                            @input="onCodeInput"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            placeholder="000000"
                            maxlength="6"
                            class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3.5 text-center font-mono text-2xl font-black tracking-[0.5em] text-slate-900 placeholder-slate-300 focus:border-amber-500 focus:ring-amber-500"
                            required
                        />
                        <p v-if="form.errors.code" class="text-xs text-red-600 font-bold mt-2 text-center">
                            {{ form.errors.code }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing || form.code.length !== 6"
                        class="w-full inline-flex items-center justify-center space-x-2 px-5 py-3.5 rounded-2xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-lg shadow-amber-500/20 cursor-pointer disabled:opacity-50"
                    >
                        <ShieldCheck class="w-4 h-4" />
                        <span>{{ form.processing ? 'Weryfikacja...' : 'Aktywuj 2FA i przejdź do HQ' }}</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>