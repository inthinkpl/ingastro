<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { CreditCard, Save, CheckCircle2, Wifi, Copy, Check } from 'lucide-vue-next';

const props = defineProps({
    onlinePaymentsEnabled: { type: Boolean, default: false },
    payuEnv: { type: String, default: 'sandbox' },
    payuPosId: { type: String, default: '' },
    payuClientId: { type: String, default: '' },
    payuClientSecret: { type: String, default: '' },
    payuSecondKey: { type: String, default: '' },
    payuWebhookUrl: { type: String, default: '' },
});

const form = useForm({
    online_payments_enabled: props.onlinePaymentsEnabled,
    payu_env: props.payuEnv || 'sandbox',
    payu_pos_id: props.payuPosId || '',
    payu_client_id: props.payuClientId || '',
    payu_client_secret: props.payuClientSecret || '',
    payu_second_key: props.payuSecondKey || '',
});

const testingConnection = ref(false);
const copiedWebhook = ref(false);

const savePaymentSettings = () => {
    form.post(route('admin.settings.payment'), {
        preserveScroll: true,
    });
};

const testPayuConnection = () => {
    testingConnection.value = true;
    router.post(
        route('admin.settings.payment.test'),
        {
            payu_env: form.payu_env,
            payu_client_id: form.payu_client_id,
            payu_client_secret: form.payu_client_secret,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                testingConnection.value = false;
            },
        }
    );
};

const copyWebhookUrl = async () => {
    if (!props.payuWebhookUrl) return;
    await navigator.clipboard.writeText(props.payuWebhookUrl);
    copiedWebhook.value = true;
    setTimeout(() => {
        copiedWebhook.value = false;
    }, 2000);
};
</script>

<template>
    <form
        @submit.prevent="savePaymentSettings"
        class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 space-y-6 shadow-md dark:shadow-xl text-xs transition-colors duration-200"
    >
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-3">
            <h2 class="text-xs font-bold uppercase tracking-widest text-slate-800 dark:text-slate-300 flex items-center space-x-2">
                <CreditCard class="w-4 h-4 text-emerald-500" />
                <span>Płatności Online — Bramka PayU (BLIK, Karty, Szybkie Przelewy)</span>
            </h2>

            <span
                :class="form.online_payments_enabled
                    ? 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30'
                    : 'bg-slate-500/15 text-slate-400 border-slate-500/30'"
                class="px-2.5 py-1 rounded-full border text-[10px] font-bold uppercase tracking-wider inline-flex items-center gap-1.5 self-start sm:self-auto"
            >
                <CheckCircle2 v-if="form.online_payments_enabled" class="w-3.5 h-3.5" />
                <span>{{ form.online_payments_enabled ? 'Aktywne w sklepie' : 'Wyłączone w sklepie' }}</span>
            </span>
        </div>

        <!-- GŁÓWNY PRZEŁĄCZNIK AKTYWACJI PŁATNOŚCI ONLINE -->
        <label class="flex items-center justify-between p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-[#0B0F19] cursor-pointer select-none">
            <div class="space-y-0.5 pr-4">
                <div class="font-bold text-slate-900 dark:text-white text-xs">
                    Udostępnij klientom płatności online PayU w sklepie internetowym
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                    Po włączeniu klienci zamawiający na stronie WWW będą mogli zapłacić BLIK-iem, kartą lub szybkim przelewem przez PayU.
                </div>
            </div>
            <input
                type="checkbox"
                v-model="form.online_payments_enabled"
                class="w-5 h-5 rounded text-emerald-600 focus:ring-0 bg-white dark:bg-slate-900 border-slate-300 dark:border-slate-700 cursor-pointer"
            />
        </label>

        <!-- KONFIGURACJA KLUCZY PAYU -->
        <div class="space-y-4 pt-2">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h3 class="font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider text-[10px]">
                        Dane dostępowe punktu płatności (POS) z panelu PayU
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Znajdziesz je w panelu PayU w zakładce: <strong>Płatności elektroniczne → Moje sklepy → Wybrany punkt płatności (POS)</strong>.
                    </p>
                </div>

                <div class="flex bg-slate-100 dark:bg-[#0B0F19] p-1 rounded-xl border border-slate-200 dark:border-slate-800 self-start">
                    <button
                        type="button"
                        @click="form.payu_env = 'sandbox'"
                        :class="form.payu_env === 'sandbox'
                            ? 'bg-amber-500 text-slate-950 font-bold'
                            : 'text-slate-600 dark:text-slate-500 hover:text-slate-900 dark:hover:text-slate-300'"
                        class="px-3 py-1 rounded-lg text-[10px] uppercase transition cursor-pointer"
                    >
                        Sandbox (Testy)
                    </button>
                    <button
                        type="button"
                        @click="form.payu_env = 'production'"
                        :class="form.payu_env === 'production'
                            ? 'bg-emerald-600 text-white font-bold'
                            : 'text-slate-600 dark:text-slate-500 hover:text-slate-900 dark:hover:text-slate-300'"
                        class="px-3 py-1 rounded-lg text-[10px] uppercase transition cursor-pointer"
                    >
                        Production (Na żywo)
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">
                        Merchant POS ID (pos_id)
                    </label>
                    <input
                        v-model="form.payu_pos_id"
                        type="text"
                        placeholder="np. 300742"
                        :required="form.online_payments_enabled"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-emerald-500 focus:outline-none transition-colors"
                    />
                    <p v-if="form.errors.payu_pos_id" class="text-red-500 text-[11px] mt-1">{{ form.errors.payu_pos_id }}</p>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">
                        OAuth Client ID (client_id)
                    </label>
                    <input
                        v-model="form.payu_client_id"
                        type="text"
                        placeholder="np. 300742"
                        :required="form.online_payments_enabled"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-emerald-500 focus:outline-none transition-colors"
                    />
                    <p v-if="form.errors.payu_client_id" class="text-red-500 text-[11px] mt-1">{{ form.errors.payu_client_id }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">
                        OAuth Client Secret (client_secret)
                    </label>
                    <input
                        v-model="form.payu_client_secret"
                        type="password"
                        autocomplete="new-password"
                        placeholder="••••••••••••••••••••••••••••••••"
                        :required="form.online_payments_enabled"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-emerald-500 focus:outline-none transition-colors"
                    />
                    <p v-if="form.errors.payu_client_secret" class="text-red-500 text-[11px] mt-1">{{ form.errors.payu_client_secret }}</p>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">
                        Second Key (MD5 — podpis powiadomień)
                    </label>
                    <input
                        v-model="form.payu_second_key"
                        type="password"
                        autocomplete="new-password"
                        placeholder="••••••••••••••••••••••••••••••••"
                        :required="form.online_payments_enabled"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-emerald-500 focus:outline-none transition-colors"
                    />
                    <p v-if="form.errors.payu_second_key" class="text-red-500 text-[11px] mt-1">{{ form.errors.payu_second_key }}</p>
                </div>
            </div>

            <!-- ADRES POWIADOMIEŃ WEBHOOK -->
            <div v-if="payuWebhookUrl" class="p-3.5 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        Adres powiadomień (Notify URL / Webhook) dla tego lokalu:
                    </div>
                    <div class="font-mono text-[11px] text-slate-800 dark:text-slate-300 truncate mt-0.5">
                        {{ payuWebhookUrl }}
                    </div>
                </div>
                <button
                    type="button"
                    @click="copyWebhookUrl"
                    class="px-3 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 text-[10px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 hover:border-amber-500 hover:text-amber-500 transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer"
                >
                    <Check v-if="copiedWebhook" class="w-3.5 h-3.5 text-emerald-500" />
                    <Copy v-else class="w-3.5 h-3.5" />
                    <span>{{ copiedWebhook ? 'Skopiowano' : 'Kopiuj URL' }}</span>
                </button>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-4 border-t border-slate-200 dark:border-slate-800">
            <button
                type="button"
                @click="testPayuConnection"
                :disabled="testingConnection || !form.payu_client_id || !form.payu_client_secret"
                class="px-5 py-3 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-emerald-500 hover:text-emerald-500 font-bold uppercase tracking-wider text-xs transition inline-flex items-center justify-center gap-2 cursor-pointer disabled:opacity-40"
            >
                <Wifi class="w-4 h-4" />
                <span>{{ testingConnection ? 'Sprawdzanie OAuth2...' : 'Testuj połączenie z PayU' }}</span>
            </button>

            <button
                type="submit"
                :disabled="form.processing"
                class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-700 hover:to-teal-600 text-white font-bold px-8 py-3 rounded-xl uppercase tracking-wider text-xs transition shadow-lg inline-flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
            >
                <Save class="w-4 h-4" />
                <span>{{ form.processing ? 'Zapisywanie...' : 'Zapisz Konfigurację PayU' }}</span>
            </button>
        </div>
    </form>
</template>