<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    Server, Layers, AlertTriangle, CheckCircle2,
    RefreshCw, Trash2, RotateCcw, Clock, Play, Terminal,
    ChevronDown, ChevronUp, Printer, LogIn, ShieldCheck, Sparkles
} from 'lucide-vue-next';

const props = defineProps({
    systemHealth: {
        type: Object,
        default: () => ({
            php_version: '—',
            laravel_version: '—',
            queue_driver: 'sync',
            cache_driver: 'file',
            app_env: 'production',
            pending_jobs_count: 0,
            failed_jobs_count: 0,
            failed_jobs: [],
            fiscal_alert_tenants: [],
            last_aggregated_at: null,
            last_reminder_at: null,
            last_demo_reset_at: null,
            demo_exists: false,
            archived_count: 0,
        }),
    },
});

const expandedJobIds = ref([]);
const processingAction = ref(null);

const toggleExpandJob = (id) => {
    const idx = expandedJobIds.value.indexOf(id);
    if (idx === -1) {
        expandedJobIds.value.push(id);
    } else {
        expandedJobIds.value.splice(idx, 1);
    }
};

const runCronTask = (taskKey, routeName, confirmMsg = null) => {
    if (confirmMsg && !confirm(confirmMsg)) return;

    processingAction.value = taskKey;
    router.post(route(routeName), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingAction.value = null;
        },
    });
};

const retryJob = (id) => {
    processingAction.value = `retry-${id}`;
    router.post(route('central.admin.system.retry_job', id), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingAction.value = null;
        },
    });
};

const retryAllJobs = () => {
    if (!confirm('Czy na pewno chcesz ponownie uruchomić wszystkie nieudane zadania z kolejki?')) return;

    processingAction.value = 'retry-all';
    router.post(route('central.admin.system.retry_all_jobs'), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingAction.value = null;
        },
    });
};

const forgetJob = (id) => {
    if (!confirm(`Czy na pewno chcesz trwale usunąć zadanie #${id} z listy błędów?`)) return;

    processingAction.value = `forget-${id}`;
    router.delete(route('central.admin.system.forget_job', id), {
        preserveScroll: true,
        onFinish: () => {
            processingAction.value = null;
        },
    });
};

const flushAllJobs = () => {
    if (!confirm('Czy na pewno chcesz wyczyścić całą historię nieudanych zadań (queue:flush)? Tej operacji nie można cofnąć.')) return;

    processingAction.value = 'flush-all';
    router.delete(route('central.admin.system.flush_jobs'), {
        preserveScroll: true,
        onFinish: () => {
            processingAction.value = null;
        },
    });
};

const impersonateTenant = (tenantId) => {
    router.post(route('central.admin.tenants.impersonate', tenantId));
};
</script>

<template>
    <div class="space-y-6">
        <!-- KARTY ŚRODOWISKA I KOLEJEK -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div class="p-3 bg-slate-900 text-amber-400 rounded-xl">
                    <Server class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Środowisko Runtime</div>
                    <div class="text-sm font-black font-mono text-slate-900 mt-0.5">
                        PHP {{ systemHealth.php_version }} · Laravel {{ systemHealth.laravel_version }}
                    </div>
                    <div class="text-[11px] text-slate-400 font-mono uppercase mt-0.5">
                        ENV: {{ systemHealth.app_env }}
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div class="p-3 bg-blue-50 text-blue-600 rounded-xl">
                    <Layers class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Sterowniki Kolejki & Cache</div>
                    <div class="text-sm font-black font-mono text-slate-900 mt-0.5 uppercase">
                        Queue: {{ systemHealth.queue_driver }} · Cache: {{ systemHealth.cache_driver }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5">
                        Oczekujące w kolejce: <span class="font-bold text-slate-800">{{ systemHealth.pending_jobs_count }}</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div
                    :class="systemHealth.failed_jobs_count > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'"
                    class="p-3 rounded-xl"
                >
                    <AlertTriangle v-if="systemHealth.failed_jobs_count > 0" class="w-5 h-5" />
                    <CheckCircle2 v-else class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Nieudane Zadania (Failed)</div>
                    <div
                        class="text-xl font-black font-mono mt-0.5"
                        :class="systemHealth.failed_jobs_count > 0 ? 'text-red-600' : 'text-emerald-600'"
                    >
                        {{ systemHealth.failed_jobs_count }}
                    </div>
                    <div class="text-[11px] text-slate-400 mt-0.5">
                        Tabela <code class="font-mono">failed_jobs</code>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div
                    :class="(systemHealth.fiscal_alert_tenants?.length || 0) > 0 ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600'"
                    class="p-3 rounded-xl"
                >
                    <Printer class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Lokale z Błędami Fiskalnymi</div>
                    <div
                        class="text-xl font-black font-mono mt-0.5"
                        :class="(systemHealth.fiscal_alert_tenants?.length || 0) > 0 ? 'text-amber-600' : 'text-slate-900'"
                    >
                        {{ systemHealth.fiscal_alert_tenants?.length || 0 }}
                    </div>
                    <div class="text-[11px] text-slate-400 mt-0.5">
                        W ciągu ostatnich 24 godzin
                    </div>
                </div>
            </div>
        </div>

        <!-- HARMONOGRAM ZADAŃ CRON & RĘCZNE WYZWALACZE -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <div class="flex items-center space-x-2.5">
                    <Clock class="w-5 h-5 text-amber-500" />
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                            Harmonogram Zadań Systemowych (CRON)
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Pełna lista zadań z <code class="font-mono">routes/console.php</code> utrzymujących telemetrię, subskrypcje, demo oraz archiwum
                        </p>
                    </div>
                </div>
            </div>

            <div class="divide-y divide-slate-100">
                <!-- CRON 1: AGREGACJA TELEMETRII -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                tenants:aggregate-stats
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                co godzinę
                            </span>
                            <span class="text-xs font-bold text-slate-800">Agregacja telemetrii i Health Score</span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Ostatnie wykonanie: <span class="font-mono font-bold text-slate-700">{{ systemHealth.last_aggregated_at || 'Brak danych' }}</span>
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="runCronTask('stats', 'central.admin.stats.refresh')"
                        :disabled="processingAction === 'stats'"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 text-slate-700 hover:text-amber-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <RefreshCw class="w-3.5 h-3.5 text-amber-500" :class="{ 'animate-spin': processingAction === 'stats' }" />
                        <span>{{ processingAction === 'stats' ? 'Przeliczanie...' : 'Uruchom teraz' }}</span>
                    </button>
                </div>

                <!-- CRON 2: WERYFIKACJA STATUSÓW SUBSKRYPCJI -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                app:check-subscriptions
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                codziennie 00:00
                            </span>
                            <span class="text-xs font-bold text-slate-800">Weryfikacja wygasłych subskrypcji i aktualizacja statusów</span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Sprawdza daty ważności kont (<code class="font-mono">subscription_ends_at</code>) i zmienia status wygasłych subskrypcji.
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="runCronTask('check-subs', 'central.admin.system.check_subscriptions')"
                        :disabled="processingAction === 'check-subs'"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 text-slate-700 hover:text-amber-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <ShieldCheck class="w-3.5 h-3.5 text-amber-500" />
                        <span>{{ processingAction === 'check-subs' ? 'Weryfikacja...' : 'Weryfikuj teraz' }}</span>
                    </button>
                </div>

                <!-- CRON 3: SPRAWDZANIE WYGASAJĄCYCH SUBSKRYPCJI (PRZYPOMNIENIA) -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                tenants:check-expiring-subscriptions
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                codziennie 09:00
                            </span>
                            <span class="text-xs font-bold text-slate-800">Wysyłka przypomnień e-mail (7, 3 i 1 dzień przed wygaśnięciem)</span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Ostatnie przypomnienie: <span class="font-mono font-bold text-slate-700">{{ systemHealth.last_reminder_at || 'Brak wysłanych przypomnień' }}</span>
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="runCronTask('reminders', 'central.admin.reminders.run')"
                        :disabled="processingAction === 'reminders'"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 text-slate-700 hover:text-amber-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <Play class="w-3.5 h-3.5 text-amber-500" />
                        <span>{{ processingAction === 'reminders' ? 'Sprawdzanie...' : 'Sprawdź teraz' }}</span>
                    </button>
                </div>

                <!-- CRON 4: RESET LOKALU DEMONSTRACYJNEGO -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                demo:reset
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                co 3 godziny
                            </span>
                            <span class="text-xs font-bold text-slate-800">Reset środowiska demonstracyjnego (tenant: demo)</span>
                            <span
                                v-if="!systemHealth.demo_exists"
                                class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold"
                            >
                                Brak lokalu demo
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Ostatni zapis w <code class="font-mono">logs/demo-reset.log</code>:
                            <span class="font-mono font-bold text-slate-700">{{ systemHealth.last_demo_reset_at || 'Brak pliku logu' }}</span>
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="runCronTask('demo-reset', 'central.admin.system.reset_demo', 'Czy na pewno chcesz teraz zresetować bazę i dane lokalu demonstracyjnego (demo:reset)?')"
                        :disabled="processingAction === 'demo-reset'"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-blue-50 border border-slate-200 hover:border-blue-300 text-slate-700 hover:text-blue-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <Sparkles class="w-3.5 h-3.5 text-blue-500" />
                        <span>{{ processingAction === 'demo-reset' ? 'Resetowanie...' : 'Resetuj demo teraz' }}</span>
                    </button>
                </div>

                <!-- CRON 5: CZYSZCZENIE ARCHIWUM -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                tenants:purge-archived
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                codziennie 00:00
                            </span>
                            <span class="text-xs font-bold text-slate-800">Czyszczenie lokali w archiwum powyżej 60 dni</span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Aktualnie w archiwum: <span class="font-mono font-bold text-slate-700">{{ systemHealth.archived_count }}</span> lokali (usuwane są wyłącznie konta po upływie 60 dni karencji)
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="runCronTask('purge', 'central.admin.system.purge_archived', 'Czy uruchomić procedurę sprawdzania i trwałego usuwania lokali przebywających w archiwum dłużej niż 60 dni?')"
                        :disabled="processingAction === 'purge'"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-red-50 border border-slate-200 hover:border-red-200 text-slate-700 hover:text-red-600 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <Trash2 class="w-3.5 h-3.5 text-red-500" />
                        <span>{{ processingAction === 'purge' ? 'Wykonywanie...' : 'Wykonaj czystkę' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ALERTY FISKALNE PER LOKAL -->
        <div
            v-if="systemHealth.fiscal_alert_tenants && systemHealth.fiscal_alert_tenants.length > 0"
            class="bg-white rounded-2xl border border-red-200 shadow-sm overflow-hidden"
        >
            <div class="px-6 py-4 bg-red-50 border-b border-red-200 flex items-center justify-between">
                <div class="flex items-center space-x-2.5">
                    <AlertTriangle class="w-5 h-5 text-red-600" />
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-red-900">
                            Lokale wymagające interwencji fiskalnej (24h)
                        </h3>
                        <p class="text-[11px] text-red-700">
                            Wykryto błędy komunikacji z drukarką fiskalną lub kasą w poniższych restauracjach
                        </p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-6">Lokal (ID)</th>
                            <th class="py-3 px-4">Firma</th>
                            <th class="py-3 px-4">Błędy fiskalne (24h)</th>
                            <th class="py-3 px-4">Ostatnie zamówienie</th>
                            <th class="py-3 px-6 text-right">Szybka akcja</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <tr
                            v-for="item in systemHealth.fiscal_alert_tenants"
                            :key="item.tenant_id"
                            class="hover:bg-red-50/40 transition"
                        >
                            <td class="py-3.5 px-6 font-mono font-bold text-slate-900">
                                {{ item.tenant_id }}
                            </td>
                            <td class="py-3.5 px-4 text-slate-700 font-medium">
                                {{ item.company_name }}
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-black bg-red-100 text-red-700 font-mono">
                                    {{ item.fiscal_errors_24h }} błędów
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500">
                                {{ item.last_order_at }}
                            </td>
                            <td class="py-3.5 px-6 text-right">
                                <button
                                    type="button"
                                    @click="impersonateTenant(item.tenant_id)"
                                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-amber-500 text-white hover:text-slate-950 text-[11px] font-black uppercase tracking-wider transition cursor-pointer"
                                >
                                    <LogIn class="w-3.5 h-3.5" />
                                    <span>Zaloguj do lokalu</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- KOLEJKA NIEUDANYCH ZADAŃ (FAILED JOBS) -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center space-x-2.5">
                    <Terminal class="w-5 h-5 text-slate-700" />
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                            Nieudane zadania w kolejce (Failed Jobs)
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Zadania asynchroniczne (e-maile, webhooki, raporty), które zakończyły się wyjątkiem
                        </p>
                    </div>
                </div>

                <div v-if="systemHealth.failed_jobs && systemHealth.failed_jobs.length > 0" class="flex items-center space-x-2">
                    <button
                        type="button"
                        @click="retryAllJobs"
                        :disabled="processingAction === 'retry-all'"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Ponów wszystkie</span>
                    </button>

                    <button
                        type="button"
                        @click="flushAllJobs"
                        :disabled="processingAction === 'flush-all'"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-red-50 border border-slate-200 hover:border-red-200 text-slate-700 hover:text-red-600 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                    >
                        <Trash2 class="w-3.5 h-3.5 text-red-500" />
                        <span>Wyczyść listę</span>
                    </button>
                </div>
            </div>

            <div v-if="!systemHealth.failed_jobs || systemHealth.failed_jobs.length === 0" class="p-12 text-center">
                <CheckCircle2 class="w-10 h-10 text-emerald-500 mx-auto mb-2.5" />
                <p class="text-sm font-bold text-slate-800">Kolejka zadań działa bezbłędnie</p>
                <p class="text-xs text-slate-500 mt-1">
                    Brak nieudanych zadań w tabeli <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">failed_jobs</code>.
                </p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-5">ID</th>
                            <th class="py-3.5 px-4">Kolejka</th>
                            <th class="py-3.5 px-4">Klasa zadania / Wyjątek</th>
                            <th class="py-3.5 px-4">Data błędu</th>
                            <th class="py-3.5 px-5 text-right">Akcje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <template v-for="job in systemHealth.failed_jobs" :key="job.id">
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-3.5 px-5 font-mono font-bold text-slate-700 whitespace-nowrap">
                                    #{{ job.id }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[11px] font-bold">
                                        {{ job.queue }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-mono font-bold text-slate-900">{{ job.job_name }}</div>
                                    <div class="text-[11px] text-red-600 font-mono mt-0.5 break-all">
                                        {{ job.exception_summary }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                    {{ job.failed_at }}
                                </td>
                                <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center space-x-1.5">
                                        <button
                                            type="button"
                                            @click="toggleExpandJob(job.id)"
                                            class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition cursor-pointer"
                                            title="Pokaż pełny ślad błędu (Stack Trace)"
                                        >
                                            <span>Log</span>
                                            <ChevronUp v-if="expandedJobIds.includes(job.id)" class="w-3.5 h-3.5" />
                                            <ChevronDown v-else class="w-3.5 h-3.5" />
                                        </button>

                                        <button
                                            type="button"
                                            @click="retryJob(job.id)"
                                            :disabled="processingAction === `retry-${job.id}`"
                                            class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-bold transition cursor-pointer disabled:opacity-50"
                                            title="Ponów zadanie"
                                        >
                                            <RotateCcw class="w-3.5 h-3.5" />
                                            <span>Ponów</span>
                                        </button>

                                        <button
                                            type="button"
                                            @click="forgetJob(job.id)"
                                            :disabled="processingAction === `forget-${job.id}`"
                                            class="inline-flex items-center p-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 transition cursor-pointer disabled:opacity-50"
                                            title="Usuń zadanie"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="expandedJobIds.includes(job.id)" class="bg-slate-900 text-slate-100">
                                <td colspan="5" class="p-4">
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-amber-400 mb-1.5">
                                        Szczegóły wyjątku (UUID: {{ job.uuid || 'brak' }})
                                    </div>
                                    <pre class="text-[11px] font-mono text-red-300 overflow-x-auto whitespace-pre-wrap leading-relaxed">{{ job.exception_full }}</pre>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>