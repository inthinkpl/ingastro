<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    CreditCard, CheckCircle2, AlertTriangle, RefreshCw, Play,
    Save, Copy, ShieldCheck, Clock, Webhook, Ban, CalendarPlus
} from 'lucide-vue-next';

const props = defineProps({
    stripeConfig: {
        type: Object,
        default: () => ({}),
    },
    stripeWebhookEvents: {
        type: Array,
        default: () => [],
    },
    dunningTenants: {
        type: Array,
        default: () => [],
    },
});

const isTesting = ref(false);
const isRunningDunning = ref(false);
const extendingTenantId = ref(null);
const copiedWebhook = ref(false);

const settingsForm = useForm({
    stripe_secret: '',
    stripe_webhook_secret: '',
    grace_period_days: props.stripeConfig?.grace_period_days ?? 7,
    auto_ksef_queue: Boolean(props.stripeConfig?.auto_ksef_queue ?? false),
});

const summary = computed(() => {
    const events = props.stripeWebhookEvents || [];
    const tenants = props.dunningTenants || [];
    return {
        pastDueCount: tenants.filter((t) => t.subscription_status === 'past_due').length,
        suspendedCount: tenants.filter((t) => t.subscription_status === 'suspended').length,
        processedEvents: events.filter((e) => e.status === 'processed').length,
        failedEvents: events.filter((e) => e.status === 'failed').length,
    };
});

const saveSettings = () => {
    settingsForm.put(route('central.admin.billing.stripe.settings'), {
        preserveScroll: true,
        onSuccess: () => {
            settingsForm.stripe_secret = '';
            settingsForm.stripe_webhook_secret = '';
        },
    });
};

const testStripeConnection = () => {
    isTesting.value = true;
    router.post(route('central.admin.billing.stripe.test'), {}, {
        preserveScroll: true,
        onFinish: () => {
            isTesting.value = false;
        },
    });
};

const runDunningNow = () => {
    isRunningDunning.value = true;
    router.post(route('central.admin.billing.dunning.run'), {}, {
        preserveScroll: true,
        onFinish: () => {
            isRunningDunning.value = false;
        },
    });
};

const extendGrace = (tenantId, days = 7) => {
    extendingTenantId.value = tenantId;
    router.post(
        route('central.admin.tenants.grace_extend', tenantId),
        { days },
        {
            preserveScroll: true,
            onFinish: () => {
                extendingTenantId.value = null;
            },
        }
    );
};

const copyWebhookUrl = async () => {
    try {
        await navigator.clipboard.writeText(props.stripeConfig?.webhook_url || '');
        copiedWebhook.value = true;
        setTimeout(() => { copiedWebhook.value = false; }, 2000);
    } catch {
        // Fallback ignorowany
    }
};

const statusBadgeClass = (status) => {
    if (status === 'processed') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (status === 'failed') return 'bg-red-50 text-red-700 border-red-200';
    return 'bg-slate-100 text-slate-600 border-slate-200';
};
</script>

<template>
    <div class="space-y-6">
        <!-- GÓRNE METRYKI -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div
                    class="p-3.5 rounded-xl"
                    :class="stripeConfig.secret_configured ? 'bg-emerald-50 text-emerald-600' : 'bg-red-50 text-red-600'"
                >
                    <CreditCard class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Status Stripe</div>
                    <div class="text-lg font-black uppercase text-slate-900">
                        <span v-if="stripeConfig.mode === 'live'" class="text-emerald-600">LIVE</span>
                        <span v-else-if="stripeConfig.mode === 'test'" class="text-amber-600">TEST</span>
                        <span v-else class="text-red-600">Brak klucza</span>
                    </div>
                    <div class="text-[11px] font-mono text-slate-400 mt-0.5 truncate max-w-[160px]">
                        {{ stripeConfig.secret_masked || 'Nie skonfigurowano' }}
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-amber-50 text-amber-600 rounded-xl">
                    <Clock class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">W karencji (past_due)</div>
                    <div class="text-2xl font-black font-mono text-amber-600">{{ summary.pastDueCount }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Zawieszone: {{ summary.suspendedCount }}</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-blue-50 text-blue-600 rounded-xl">
                    <Webhook class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Webhooki (50 ost.)</div>
                    <div class="text-2xl font-black font-mono text-slate-900">{{ summary.processedEvents }}</div>
                    <div class="text-[11px] mt-0.5" :class="summary.failedEvents > 0 ? 'text-red-600 font-bold' : 'text-slate-400'">
                        Błędy: {{ summary.failedEvents }}
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between gap-2">
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Dunning CRON</div>
                    <div class="text-xs text-slate-600 mt-1">Codziennie o 02:00</div>
                </div>
                <button
                    type="button"
                    @click="runDunningNow"
                    :disabled="isRunningDunning"
                    class="inline-flex items-center space-x-1.5 px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50 shrink-0"
                >
                    <Play class="w-3.5 h-3.5" />
                    <span>{{ isRunningDunning ? 'Skan...' : 'Uruchom' }}</span>
                </button>
            </div>
        </div>

        <!-- KONFIGURACJA I TEST POŁĄCZENIA ZE STRIPE -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-black text-slate-900 flex items-center space-x-2">
                        <ShieldCheck class="w-4 h-4 text-amber-500" />
                        <span>Konfiguracja i test połączenia Stripe</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Klucze zapisywane są do pliku <code>.env</code>. Zostaw puste pole klucza, aby zachować obecną wartość.
                    </p>
                </div>

                <button
                    type="button"
                    @click="testStripeConnection"
                    :disabled="isTesting || !stripeConfig.secret_configured"
                    class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                >
                    <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': isTesting }" />
                    <span>{{ isTesting ? 'Testowanie...' : 'Testuj połączenie' }}</span>
                </button>
            </div>

            <!-- Endpoint URL do wklejenia w panelu Stripe -->
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="text-xs">
                    <span class="font-bold text-slate-600 uppercase text-[10px] tracking-wider block">Adres Webhook (wklej w panelu Stripe):</span>
                    <code class="font-mono text-slate-900 font-semibold break-all">{{ stripeConfig.webhook_url }}</code>
                </div>
                <button
                    type="button"
                    @click="copyWebhookUrl"
                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-white hover:bg-amber-50 border border-slate-200 text-xs font-bold text-slate-700 cursor-pointer shrink-0"
                >
                    <Copy class="w-3.5 h-3.5 text-amber-500" />
                    <span>{{ copiedWebhook ? 'Skopiowano!' : 'Kopiuj URL' }}</span>
                </button>
            </div>

            <form @submit.prevent="saveSettings" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            STRIPE_SECRET (nowy klucz — opcjonalnie)
                        </label>
                        <input
                            v-model="settingsForm.stripe_secret"
                            type="password"
                            autocomplete="off"
                            :placeholder="stripeConfig.secret_masked || 'sk_live_... lub sk_test_...'"
                            class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-mono focus:border-amber-500 focus:ring-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            STRIPE_WEBHOOK_SECRET ({{ stripeConfig.webhook_configured ? 'ustawiony' : 'brak' }})
                        </label>
                        <input
                            v-model="settingsForm.stripe_webhook_secret"
                            type="password"
                            autocomplete="off"
                            placeholder="whsec_... (zostaw puste, aby nie zmieniać)"
                            class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-mono focus:border-amber-500 focus:ring-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Okres karencji — Grace Period (dni)
                        </label>
                        <input
                            v-model.number="settingsForm.grace_period_days"
                            type="number"
                            min="1"
                            max="60"
                            class="w-full max-w-[160px] rounded-xl border-slate-200 bg-slate-50 text-sm font-mono focus:border-amber-500 focus:ring-amber-500"
                        />
                    </div>

                    <div class="flex items-end pb-2">
                        <label class="inline-flex items-center space-x-2.5 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                            <input
                                v-model="settingsForm.auto_ksef_queue"
                                type="checkbox"
                                class="rounded border-slate-300 text-amber-500 focus:ring-amber-500"
                            />
                            <span>Automatycznie kolejkuj faktury ze Stripe do wysyłki KSeF</span>
                        </label>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="settingsForm.processing"
                        class="inline-flex items-center space-x-1.5 px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50"
                    >
                        <Save class="w-4 h-4" />
                        <span>{{ settingsForm.processing ? 'Zapisywanie...' : 'Zapisz ustawienia' }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- LOKALE W OKRESIE KARENCJI / ZAWIESZONE -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-black text-slate-900">Lokale z zaległą płatnością (Dunning & Grace Period)</h3>
                <span class="text-[11px] font-mono text-slate-400">past_due / suspended</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-left">Lokal</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-left">Próby</th>
                            <th class="px-5 py-3 text-left">Koniec karencji</th>
                            <th class="px-5 py-3 text-left">Ostatni błąd</th>
                            <th class="px-5 py-3 text-right">Akcja</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!dunningTenants.length">
                            <td colspan="6" class="px-5 py-8 text-center text-xs text-slate-400 font-medium">
                                Brak lokali z nieudaną płatnością lub zawieszonych.
                            </td>
                        </tr>
                        <tr v-for="t in dunningTenants" :key="t.id" class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3">
                                <div class="font-bold text-xs text-slate-900">{{ t.company_name }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ t.id }}</div>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    :class="t.subscription_status === 'suspended'
                                        ? 'bg-red-50 text-red-700 border-red-200'
                                        : 'bg-amber-50 text-amber-800 border-amber-200'"
                                >
                                    <Ban v-if="t.subscription_status === 'suspended'" class="w-3 h-3" />
                                    <AlertTriangle v-else class="w-3 h-3" />
                                    <span>{{ t.subscription_status }}</span>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs font-mono font-bold text-slate-700">{{ t.dunning_attempts }}</td>
                            <td class="px-5 py-3 text-xs font-mono text-slate-600 whitespace-nowrap">{{ t.grace_period_ends_at || '—' }}</td>
                            <td class="px-5 py-3 text-xs text-slate-600 max-w-xs truncate" :title="t.last_payment_error">
                                {{ t.last_payment_error || '—' }}
                            </td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    @click="extendGrace(t.id, 7)"
                                    :disabled="extendingTenantId === t.id"
                                    class="inline-flex items-center space-x-1 px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                >
                                    <CalendarPlus class="w-3.5 h-3.5" />
                                    <span>+7 dni karencji</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- HISTORIA WEBHOOKÓW STRIPE -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-black text-slate-900">Log zdarzeń webhook Stripe</h3>
                <span class="text-[11px] font-mono text-slate-400">Ostatnie 50 wpisów</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-left">Data</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-left">Typ zdarzenia</th>
                            <th class="px-5 py-3 text-left">Lokal</th>
                            <th class="px-5 py-3 text-left">ID zdarzenia / Błąd</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!stripeWebhookEvents.length">
                            <td colspan="5" class="px-5 py-8 text-center text-xs text-slate-400 font-medium">
                                Nie odebrano jeszcze żadnych zdarzeń z webhooka Stripe.
                            </td>
                        </tr>
                        <tr v-for="ev in stripeWebhookEvents" :key="ev.id" class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3 text-xs font-mono text-slate-500 whitespace-nowrap">{{ ev.processed_at }}</td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    :class="statusBadgeClass(ev.status)"
                                >
                                    <CheckCircle2 v-if="ev.status === 'processed'" class="w-3 h-3" />
                                    <AlertTriangle v-else-if="ev.status === 'failed'" class="w-3 h-3" />
                                    <span>{{ ev.status }}</span>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs font-mono font-bold text-slate-800 whitespace-nowrap">{{ ev.event_type }}</td>
                            <td class="px-5 py-3 text-xs font-mono text-slate-600 whitespace-nowrap">{{ ev.tenant_id || '—' }}</td>
                            <td class="px-5 py-3 text-xs font-mono text-slate-500">
                                <div>{{ ev.stripe_event_id }}</div>
                                <div v-if="ev.error_message" class="text-red-600 font-sans mt-0.5">{{ ev.error_message }}</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>