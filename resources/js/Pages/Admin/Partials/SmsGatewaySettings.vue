<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { MessageSquare, HelpCircle, ChevronDown, ChevronUp, ExternalLink, Info, CheckCircle2 } from 'lucide-vue-next';

const props = defineProps({
    smsSettings: {
        type: Object,
        default: () => ({
            sms_driver: 'log',
            sms_api_token: '',
            sms_api_secret: '',
            sms_sender_name: '',
        }),
    },
});

const form = useForm({
    sms_driver: props.smsSettings?.sms_driver || 'log',
    sms_api_token: props.smsSettings?.sms_api_token || '',
    sms_api_secret: props.smsSettings?.sms_api_secret || '',
    sms_sender_name: props.smsSettings?.sms_sender_name || '',
});

const testPhone = ref('');
const sendingTest = ref(false);
const showGuide = ref(true);

const submit = () => {
    form.put(route('admin.settings.sms.update'), {
        preserveScroll: true,
    });
};

const sendTestSms = () => {
    if (!testPhone.value) return;
    sendingTest.value = true;
    router.post(
        route('admin.settings.sms.test'),
        { test_phone: testPhone.value },
        {
            preserveScroll: true,
            onFinish: () => {
                sendingTest.value = false;
            },
        }
    );
};
</script>

<template>
    <div class="space-y-6">
        <!-- GŁÓWNY FORMULARZ BRAMKI SMS -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-lg space-y-6 transition-colors">
            <div class="border-b border-slate-100 dark:border-slate-800 pb-4 flex items-start justify-between gap-4">
                <div class="flex items-center space-x-3">
                    <div class="p-2.5 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-600 dark:text-amber-500">
                        <MessageSquare class="w-5 h-5" />
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                            Bramka SMS (Kody OTP Programu Lojalnościowego)
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Skonfiguruj dostawcę wiadomości SMS do wysyłki 4-cyfrowych kodów weryfikacyjnych przy odbiorze rabatów punktowych w koszyku.
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="showGuide = !showGuide"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 text-xs font-bold text-slate-700 dark:text-slate-300 hover:border-amber-500 transition flex items-center space-x-1.5 shrink-0 cursor-pointer"
                >
                    <HelpCircle class="w-3.5 h-3.5 text-amber-500" />
                    <span>Instrukcja konfiguracji</span>
                    <ChevronUp v-if="showGuide" class="w-3.5 h-3.5" />
                    <ChevronDown v-else class="w-3.5 h-3.5" />
                </button>
            </div>

            <!-- ROZWIJANA INSTRUKCJA KONFIGURACJI DLA TENANTA -->
            <div
                v-if="showGuide"
                class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-5 space-y-4 text-xs"
            >
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-2.5">
                    <span class="font-black uppercase tracking-wider text-amber-600 dark:text-amber-400 flex items-center space-x-2">
                        <Info class="w-4 h-4 text-amber-500" />
                        <span>Jak skonfigurować wysyłkę kodów SMS krok po kroku?</span>
                    </span>
                </div>

                <!-- Instrukcja dla SMSAPI.pl -->
                <div v-if="form.sms_driver === 'smsapi'" class="space-y-2.5 text-slate-700 dark:text-slate-300">
                    <div class="flex items-center justify-between">
                        <p class="font-bold text-slate-900 dark:text-white">Konfiguracja konta SMSAPI.pl:</p>
                        <a
                            href="https://www.smsapi.pl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-amber-600 dark:text-amber-400 hover:underline font-bold inline-flex items-center space-x-1"
                        >
                            <span>Panel SMSAPI.pl</span>
                            <ExternalLink class="w-3 h-3" />
                        </a>
                    </div>
                    <ol class="list-decimal list-inside space-y-1.5 leading-relaxed">
                        <li>Zarejestruj konto firmowe w serwisie <strong>SMSAPI.pl</strong>, uzupełnij dane firmy i doładuj saldo na wysyłkę wiadomości.</li>
                        <li>W menu SMSAPI przejdź do <strong>Wiadomości SMS → Pola nadawcy</strong> i dodaj własną nazwę nadawcy (np. nazwę lokalu, maks. 11 znaków bez polskich znaków). Do czasu akceptacji przez operatora pole możesz zostawić puste.</li>
                        <li>Przejdź do <strong>Ustawienia API → Tokeny API (OAuth)</strong>, kliknij <strong>Generuj token</strong> i zaznacz uprawnienie do wysyłki <strong>SMS</strong>.</li>
                        <li>Skopiuj wygenerowany token od razu (ze względów bezpieczeństwa wyświetla się tylko raz) i wklej go poniżej w pole <strong>Token API (Bearer)</strong>.</li>
                        <li>Jeśli w ustawieniach SMSAPI aktywujesz <em>Filtr adresów IP</em>, dopisz w nim adres IP serwera aplikacji.</li>
                    </ol>
                </div>

                <!-- Instrukcja dla SMSLabs -->
                <div v-else-if="form.sms_driver === 'smslabs'" class="space-y-2.5 text-slate-700 dark:text-slate-300">
                    <div class="flex items-center justify-between">
                        <p class="font-bold text-slate-900 dark:text-white">Konfiguracja konta SMSLabs:</p>
                        <a
                            href="https://panel.smslabs.net.pl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-amber-600 dark:text-amber-400 hover:underline font-bold inline-flex items-center space-x-1"
                        >
                            <span>Panel SMSLabs</span>
                            <ExternalLink class="w-3 h-3" />
                        </a>
                    </div>
                    <ol class="list-decimal list-inside space-y-1.5 leading-relaxed">
                        <li>Załóż konto w serwisie <strong>SMSLabs</strong> (<code>panel.smslabs.net.pl</code>) i zasil konto środkami na wysyłkę SMS.</li>
                        <li>Zgłoś i aktywuj nazwę nadawcy (<em>Sender ID</em>, maks. 11 znaków) w zakładce ustawień nadawców.</li>
                        <li>W panelu klienta przejdź do ustawień API i skopiuj dwa klucze autoryzacyjne: <strong>App Key</strong> oraz <strong>Secret Key</strong>.</li>
                        <li>Wklej oba klucze do odpowiednich pól poniżej, zapisz ustawienia i wyślij wiadomość testową.</li>
                    </ol>
                </div>

                <!-- Instrukcja dla trybu testowego / ogólna -->
                <div v-else class="space-y-2.5 text-slate-700 dark:text-slate-300">
                    <p class="font-bold text-slate-900 dark:text-white">
                        {{ form.sms_driver === 'disabled' ? 'Wysyłka SMS jest obecnie wyłączona.' : 'Aktywny tryb testowy (bez wysyłki na telefon):' }}
                    </p>
                    <ul class="space-y-1.5 leading-relaxed">
                        <li class="flex items-start space-x-2">
                            <CheckCircle2 class="w-4 h-4 text-emerald-500 shrink-0 mt-0.5" />
                            <span>Aby uruchomić wysyłkę prawdziwych kodów OTP do klientów, wybierz z listy operatora <strong>SMSAPI.pl</strong> (zalecane, wymaga tylko 1 tokenu API) lub <strong>SMSLabs</strong> (wymaga pary App Key + Secret Key).</span>
                        </li>
                        <li class="flex items-start space-x-2">
                            <CheckCircle2 class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                            <span>W <strong>trybie testowym</strong> system nie pobiera opłat za SMS — wygenerowane 4-cyfrowe kody zapisywane są wyłącznie w logach technicznych serwera.</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- FORMULARZ KONFIGURACJI -->
            <form @submit.prevent="submit" class="space-y-4 text-xs">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            Operator bramki SMS
                        </label>
                        <select
                            v-model="form.sms_driver"
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-amber-500 focus:outline-none transition-colors cursor-pointer"
                        >
                            <option value="log">Tryb testowy (zapis kodów w logach serwera)</option>
                            <option value="smsapi">SMSAPI.pl (Token OAuth / Bearer)</option>
                            <option value="smslabs">SMSLabs (App Key + Secret Key)</option>
                            <option value="disabled">Wyłączona</option>
                        </select>
                    </div>

                    <div v-if="form.sms_driver === 'smsapi' || form.sms_driver === 'smslabs'">
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            Nazwa nadawcy (maks. 11 znaków, opcjonalnie)
                        </label>
                        <input
                            v-model="form.sms_sender_name"
                            type="text"
                            maxlength="11"
                            placeholder="np. Pizzeria"
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none transition-colors"
                        />
                        <p class="text-[11px] text-slate-500 mt-1">
                            Musi być wcześniej zatwierdzona w panelu operatora. Pozostaw puste, aby użyć domyślnego nadawcy.
                        </p>
                        <p v-if="form.errors.sms_sender_name" class="text-red-500 mt-1">
                            {{ form.errors.sms_sender_name }}
                        </p>
                    </div>
                </div>

                <div v-if="form.sms_driver === 'smsapi' || form.sms_driver === 'smslabs'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            {{ form.sms_driver === 'smsapi' ? 'Token API (Bearer)' : 'App Key' }}
                        </label>
                        <input
                            v-model="form.sms_api_token"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Wklej token API..."
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-amber-500 focus:outline-none transition-colors"
                            required
                        />
                        <p v-if="form.errors.sms_api_token" class="text-red-500 mt-1">
                            {{ form.errors.sms_api_token }}
                        </p>
                    </div>

                    <div v-if="form.sms_driver === 'smslabs'">
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            Secret Key
                        </label>
                        <input
                            v-model="form.sms_api_secret"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Wklej Secret Key..."
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-amber-500 focus:outline-none transition-colors"
                            required
                        />
                        <p v-if="form.errors.sms_api_secret" class="text-red-500 mt-1">
                            {{ form.errors.sms_api_secret }}
                        </p>
                    </div>
                </div>

                <div class="flex justify-end pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-6 py-3 rounded-xl bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-bold uppercase tracking-wider shadow-lg transition cursor-pointer disabled:opacity-50"
                    >
                        {{ form.processing ? 'Zapisywanie...' : 'Zapisz ustawienia SMS' }}
                    </button>
                </div>
            </form>

            <!-- TEST WYSYŁKI SMS -->
            <div v-if="form.sms_driver !== 'disabled'" class="pt-4 border-t border-slate-200 dark:border-slate-800 text-xs">
                <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-2">
                    Test wysyłki wiadomości SMS (najpierw zapisz powyższe klucze)
                </label>
                <div class="flex flex-col sm:flex-row gap-3">
                    <input
                        v-model="testPhone"
                        type="text"
                        placeholder="np. 785555455"
                        class="flex-1 bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none transition-colors"
                    />
                    <button
                        type="button"
                        :disabled="sendingTest || !testPhone"
                        @click="sendTestSms"
                        class="px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                    >
                        {{ sendingTest ? 'Wysyłanie...' : 'Wyślij testowy SMS' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>