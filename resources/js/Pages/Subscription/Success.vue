<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CheckCircle2, Calendar, CreditCard, PackageCheck,
    ArrowRight, ExternalLink, Clock, Mail
} from 'lucide-vue-next';

const props = defineProps({
    summary: {
        type: Object,
        required: true
    },
    restaurantName: {
        type: String,
        default: 'Twój lokal'
    }
});

const formattedExpirationDate = computed(() => {
    if (props.summary?.is_trial) {
        return props.summary?.trial_ends_at || props.summary?.valid_until || '—';
    }
    return props.summary?.valid_until || '—';
});

const formatCurrency = (val) => {
    return Number(val || 0).toLocaleString('pl-PL', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
};

const openStripePortal = () => {
    router.post(route('subscription.portal'));
};
</script>

<template>
    <Head title="Potwierdzenie subskrypcji - InGastro" />

    <div class="min-h-screen bg-slate-50 text-slate-800 font-sans flex items-center justify-center p-6">
        <div class="max-w-2xl w-full bg-white rounded-3xl border border-slate-200 shadow-xl overflow-hidden">

            <!-- NAGŁÓWEK SUKCESU -->
            <div class="bg-slate-900 text-white p-8 text-center space-y-3">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-400 mx-auto">
                    <CheckCircle2 class="w-9 h-9" />
                </div>
                <h1 class="text-2xl sm:text-3xl font-black tracking-tight">
                    {{ summary.is_trial ? 'Subskrypcja aktywowana (Trial)' : 'Dziękujemy za płatność!' }}
                </h1>
                <p class="text-sm text-slate-300 max-w-md mx-auto">
                    Pakiet modułów dla lokalu <strong class="text-white">{{ restaurantName }}</strong> został pomyślnie aktywowany.
                </p>
            </div>

            <div class="p-6 sm:p-8 space-y-6">

                <!-- INFORMACJA O OKRESIE PRÓBNYM (JEŚLI DOTYCZY) -->
                <div
                    v-if="summary.is_trial"
                    class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start space-x-3"
                >
                    <Clock class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <div>
                        <p class="font-bold">Korzystasz z bezpłatnego okresu próbnego</p>
                        <p class="mt-0.5 text-amber-800">
                            Pierwsze automatyczne pobranie kwoty nastąpi po zakończeniu okresu próbnego
                            <strong v-if="summary.trial_ends_at">({{ summary.trial_ends_at }})</strong>.
                        </p>
                    </div>
                </div>

                <!-- KARTY PODSUMOWANIA: KWOTA I WAŻNOŚĆ -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex items-center space-x-3.5">
                        <div class="p-2.5 rounded-xl bg-white border border-slate-200 text-amber-600">
                            <CreditCard class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                {{ summary.is_trial ? 'Abonament po trialu' : 'Opłacona kwota' }}
                            </div>
                            <div class="text-xl font-black font-mono text-slate-900">
                                {{ formatCurrency(summary.is_trial ? summary.amount_recurring : (summary.amount_paid || summary.amount_recurring)) }}
                                <span class="text-xs font-bold text-slate-500">{{ summary.currency }}</span>
                            </div>
                            <div v-if="!summary.is_trial && summary.amount_recurring > 0" class="text-[11px] text-slate-500">
                                Cyklicznie: {{ formatCurrency(summary.amount_recurring) }} {{ summary.currency }} / mies.
                            </div>
                        </div>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex items-center space-x-3.5">
                        <div class="p-2.5 rounded-xl bg-white border border-slate-200 text-emerald-600">
                            <Calendar class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                {{ summary.is_trial ? 'Koniec okresu próbnego' : 'Subskrypcja ważna do' }}
                            </div>
                            <div class="text-xl font-black font-mono text-slate-900">
                                {{ formattedExpirationDate }}
                            </div>
                            <div class="text-[11px] text-slate-500">
                                Automatyczne odnowienie miesięczne
                            </div>
                        </div>
                    </div>
                </div>

                <!-- LISTA ZAKUPIONYCH MODUŁÓW -->
                <div class="space-y-3">
                    <div class="flex items-center space-x-2 text-xs font-black uppercase tracking-wider text-slate-500">
                        <PackageCheck class="w-4 h-4 text-amber-500" />
                        <span>Aktywowane moduły ({{ summary.modules.length }})</span>
                    </div>

                    <div v-if="summary.modules.length" class="divide-y divide-slate-100 rounded-2xl border border-slate-200 overflow-hidden">
                        <div
                            v-for="mod in summary.modules"
                            :key="mod.key"
                            class="flex items-center justify-between gap-4 p-4 bg-white hover:bg-slate-50/60 transition"
                        >
                            <div>
                                <div class="text-sm font-bold text-slate-900">{{ mod.name }}</div>
                                <div v-if="mod.description" class="text-xs text-slate-500 mt-0.5">{{ mod.description }}</div>
                            </div>
                            <div class="text-right shrink-0 font-mono text-sm font-black text-slate-800">
                                {{ formatCurrency(mod.price_monthly) }}
                                <span class="text-[10px] font-bold text-slate-400">zł/m</span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-500 text-center">
                        Lista modułów zostanie zaktualizowana w panelu ustawień po przetworzeniu webhooka Stripe.
                    </div>
                </div>

                <!-- INFORMACJA O POTWIERDZENIU E-MAIL -->
                <div
                    v-if="summary.customer_email"
                    class="flex items-center space-x-2 text-xs text-slate-500 bg-slate-50 px-4 py-3 rounded-xl border border-slate-200"
                >
                    <Mail class="w-4 h-4 text-slate-400 shrink-0" />
                    <span>
                        Potwierdzenie oraz faktura VAT zostaną wysłane na adres:
                        <strong class="text-slate-700">{{ summary.customer_email }}</strong>
                    </span>
                </div>

                <!-- PRZYCISKI AKCJI -->
                <div class="flex flex-col sm:flex-row items-center gap-3 pt-2">
                    <Link
                        :href="route('admin.settings.edit', { tab: 'subscription' })"
                        class="w-full sm:flex-1 inline-flex items-center justify-center space-x-2 px-5 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20"
                    >
                        <span>Przejdź do panelu lokalu</span>
                        <ArrowRight class="w-4 h-4" />
                    </Link>

                    <button
                        type="button"
                        @click="openStripePortal"
                        class="w-full sm:w-auto inline-flex items-center justify-center space-x-2 px-5 py-3 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer"
                    >
                        <span>Zarządzaj kartą (Stripe)</span>
                        <ExternalLink class="w-3.5 h-3.5 text-slate-400" />
                    </button>
                </div>

                <p v-if="summary.session_id" class="text-[10px] text-center font-mono text-slate-400 break-all">
                    ID sesji: {{ summary.session_id }}
                </p>
            </div>
        </div>
    </div>
</template>