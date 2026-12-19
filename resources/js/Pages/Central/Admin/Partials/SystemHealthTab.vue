<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    Server, Layers, AlertTriangle, CheckCircle2,
    RefreshCw, Trash2, RotateCcw, Clock, Play, Terminal,
    ChevronDown, ChevronUp, Printer, LogIn, ShieldCheck, Sparkles,
    Globe, ShieldAlert, ExternalLink, Cpu, MemoryStick, HardDrive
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
            domain_alerts: [],
            domain_alerts_count: 0,
            last_domain_audit_at: null,
            last_aggregated_at: null,
            last_reminder_at: null,
            last_demo_reset_at: null,
            demo_exists: false,
            archived_count: 0,
            vps: null,
            services_ping: null,
            backup_audit: null,
            production_checks: [],
        }),
    },
});

const expandedJobIds = ref([]);
const processingAction = ref(null);
const verifyingDomainId = ref(null);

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

const recheckSingleDomain = (domainId) => {
    verifyingDomainId.value = domainId;
    router.post(route('central.admin.domains.verify', domainId), {}, {
        preserveScroll: true,
        onFinish: () => {
            verifyingDomainId.value = null;
        },
    });
};

const domainAlertBadge = (item) => {
    if (item.ssl_status === 'error' || ['error', 'mismatch'].includes(item.dns_status)) {
        return {
            label: 'Krytyczny (DNS / SSL)',
            classes: 'bg-red-100 text-red-700 border-red-200',
        };
    }
    if (item.ssl_status === 'expiring') {
        return {
            label: `SSL wygasa za ${item.ssl_days_remaining ?? '?'} dni`,
            classes: 'bg-amber-100 text-amber-800 border-amber-200',
        };
    }
    return {
        label: 'Oczekuje na propagację',
        classes: 'bg-slate-100 text-slate-700 border-slate-200',
    };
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
                    :class="(systemHealth.fiscal_alert_tenants?.length || 0) > 0 || (systemHealth.domain_alerts_count || 0) > 0 ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600'"
                    class="p-3 rounded-xl"
                >
                    <Printer class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Alerty Fiskalne / SSL</div>
                    <div
                        class="text-xl font-black font-mono mt-0.5"
                        :class="(systemHealth.fiscal_alert_tenants?.length || 0) > 0 || (systemHealth.domain_alerts_count || 0) > 0 ? 'text-amber-600' : 'text-slate-900'"
                    >
                        {{ systemHealth.fiscal_alert_tenants?.length || 0 }} <span class="text-xs font-bold text-slate-400">fisk.</span> · {{ systemHealth.domain_alerts_count || 0 }} <span class="text-xs font-bold text-slate-400">SSL</span>
                    </div>
                    <div class="text-[11px] text-slate-400 mt-0.5">
                        Błędy kas (24h) oraz certyfikaty SSL
                    </div>
                </div>
            </div>
        </div>

        <!-- KONDYCJA SPRZĘTOWA VPS & PULS USŁUG -->
        <div v-if="systemHealth.vps" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                        CPU ({{ systemHealth.vps.cpu_cores }} vCPU)
                    </span>
                    <Cpu class="w-4 h-4 text-slate-400" />
                </div>
                <div class="text-lg font-black font-mono text-slate-900 mt-1">
                    {{ systemHealth.vps.load_1m }}
                    <span class="text-xs font-normal text-slate-400">/ {{ systemHealth.vps.load_5m }} / {{ systemHealth.vps.load_15m }}</span>
                </div>
                <div class="text-[11px] text-slate-400 mt-1">Load average (1m / 5m / 15m)</div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pamięć RAM VPS</span>
                    <span
                        class="font-mono text-xs font-black"
                        :class="systemHealth.vps.ram_used_percent >= 85 ? 'text-red-600' : 'text-emerald-600'"
                    >
                        {{ systemHealth.vps.ram_used_percent }}%
                    </span>
                </div>
                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden my-2">
                    <div
                        class="h-full transition-all"
                        :class="systemHealth.vps.ram_used_percent >= 85 ? 'bg-red-500' : 'bg-emerald-500'"
                        :style="{ width: `${Math.min(100, systemHealth.vps.ram_used_percent)}%` }"
                    />
                </div>
                <div class="text-[11px] font-mono text-slate-500 flex items-center justify-between">
                    <span>{{ systemHealth.vps.ram_used_mb }} / {{ systemHealth.vps.ram_total_mb }} MB</span>
                    <MemoryStick class="w-3.5 h-3.5 text-slate-400" />
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Dysk VPS (Storage)</span>
                    <span
                        class="font-mono text-xs font-black"
                        :class="systemHealth.vps.disk_used_percent >= 85 ? 'text-red-600' : 'text-emerald-600'"
                    >
                        {{ systemHealth.vps.disk_used_percent }}%
                    </span>
                </div>
                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden my-2">
                    <div
                        class="h-full transition-all"
                        :class="systemHealth.vps.disk_used_percent >= 85 ? 'bg-red-500' : 'bg-emerald-500'"
                        :style="{ width: `${Math.min(100, systemHealth.vps.disk_used_percent)}%` }"
                    />
                </div>
                <div class="text-[11px] font-mono text-slate-500 flex items-center justify-between">
                    <span>Wolne: {{ systemHealth.vps.disk_free_gb }} / {{ systemHealth.vps.disk_total_gb }} GB</span>
                    <HardDrive class="w-3.5 h-3.5 text-slate-400" />
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-1.5">
                <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Puls Usług & Cron</div>
                <div class="flex items-center justify-between text-xs font-mono">
                    <span class="text-slate-600">MySQL / Redis:</span>
                    <span
                        class="font-bold"
                        :class="systemHealth.services_ping?.mysql_ok && systemHealth.services_ping?.redis_ok ? 'text-emerald-600' : 'text-red-600'"
                    >
                        {{ systemHealth.services_ping?.mysql_ok ? `${systemHealth.services_ping.mysql_ms} ms` : 'ERR' }} · {{ systemHealth.services_ping?.redis_ok ? 'OK' : 'ERR' }}
                    </span>
                </div>
                <div
                    class="text-[11px] font-mono"
                    :class="systemHealth.services_ping?.cron_alive ? 'text-emerald-700' : 'text-amber-600'"
                >
                    Cron: {{ systemHealth.services_ping?.cron_alive ? 'Aktywny' : systemHealth.services_ping?.cron_last_at }}
                </div>
            </div>
        </div>

        <!-- ALERT O BRAKU ŚWIEŻYCH KOPII W TENANT-BACKUPS (>26H) -->
        <div
            v-if="systemHealth.backup_audit && !systemHealth.backup_audit.all_fresh"
            class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-xs flex items-start space-x-3"
        >
            <AlertTriangle class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
            <div>
                <div class="font-black uppercase tracking-wider">
                    Lokale bez świeżej kopii zapasowej (&gt; 26h) w repozytorium backupów:
                </div>
                <div class="mt-1.5 flex flex-wrap gap-1.5">
                    <span
                        v-for="item in systemHealth.backup_audit.stale_tenants"
                        :key="item.tenant_id"
                        class="px-2 py-0.5 rounded bg-white border border-amber-200 font-mono text-[11px]"
                    >
                        <strong>{{ item.tenant_id }}</strong> ({{ item.last_backup_at }})
                    </span>
                </div>
            </div>
        </div>

        <!-- AUDYT KONFIGURACJI PRODUKCYJNEJ (.ENV) -->
        <div v-if="systemHealth.production_checks?.length" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center space-x-2.5">
                <ShieldCheck class="w-5 h-5 text-emerald-600" />
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                        Lista Kontrolna Startu Produkcyjnego (.env & Bezpieczeństwo)
                    </h3>
                    <p class="text-[11px] text-slate-500">
                        Automatyczna weryfikacja ustawień bezpieczeństwa środowiska produkcyjnego
                    </p>
                </div>
            </div>
            <div class="divide-y divide-slate-100">
                <div
                    v-for="check in systemHealth.production_checks"
                    :key="check.key"
                    class="px-6 py-3.5 flex items-center justify-between gap-4 text-xs"
                >
                    <div class="flex items-center space-x-3">
                        <CheckCircle2 v-if="check.passed" class="w-4 h-4 text-emerald-600 shrink-0" />
                        <AlertTriangle v-else class="w-4 h-4 shrink-0" :class="check.level === 'critical' ? 'text-red-600' : 'text-amber-500'" />
                        <div>
                            <div class="font-bold text-slate-900">{{ check.label }}</div>
                            <div class="font-mono text-[11px] text-slate-500">{{ check.details }}</div>
                        </div>
                    </div>
                    <span
                        class="px-2.5 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider shrink-0"
                        :class="check.passed ? 'bg-emerald-50 text-emerald-700' : (check.level === 'critical' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700')"
                    >
                        {{ check.passed ? 'OK' : 'Wymaga uwagi' }}
                    </span>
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
                            Pełna lista zadań z <code class="font-mono">routes/console.php</code> utrzymujących telemetrię, subskrypcje, certyfikaty SSL, demo oraz archiwum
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
                                codziennie 01:30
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

                <!-- CRON 3: MONITORING CERTYFIKATÓW SSL I DELEGACJI DNS -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                tenants:verify-domains
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                co 15 min / 03:30
                            </span>
                            <span class="text-xs font-bold text-slate-800">Audyt rekordów DNS oraz ważności certyfikatów SSL</span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Ostatni audyt CRON:
                            <span class="font-mono font-bold text-slate-700">{{ systemHealth.last_domain_audit_at || 'Brak zarejestrowanego uruchomienia' }}</span>
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="runCronTask('verify-domains', 'central.admin.system.verify_domains')"
                        :disabled="processingAction === 'verify-domains'"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 text-slate-700 hover:text-amber-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        <Globe class="w-3.5 h-3.5 text-amber-500" :class="{ 'animate-spin': processingAction === 'verify-domains' }" />
                        <span>{{ processingAction === 'verify-domains' ? 'Skanowanie...' : 'Audyt SSL teraz' }}</span>
                    </button>
                </div>

                <!-- CRON 4: SPRAWDZANIE WYGASAJĄCYCH SUBSKRYPCJI (PRZYPOMNIENIA) -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                tenants:check-expiring-subscriptions
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                codziennie 08:00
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

                <!-- CRON 5: RESET LOKALU DEMONSTRACYJNEGO -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                demo:reset
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                codziennie 04:30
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

                <!-- CRON 6: CZYSZCZENIE ARCHIWUM -->
                <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="text-xs font-mono font-bold bg-slate-900 text-amber-400 px-2.5 py-0.5 rounded-lg">
                                tenants:purge-archived
                            </code>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                codziennie 04:00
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

        <!-- ALERTY DOMEN & CERTYFIKATÓW SSL -->
        <div
            v-if="systemHealth.domain_alerts && systemHealth.domain_alerts.length > 0"
            class="bg-white rounded-2xl border border-amber-200 shadow-sm overflow-hidden"
        >
            <div class="px-6 py-4 bg-amber-50 border-b border-amber-200 flex items-center justify-between">
                <div class="flex items-center space-x-2.5">
                    <ShieldAlert class="w-5 h-5 text-amber-600" />
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-amber-950">
                            Alerty certyfikatów SSL oraz delegacji DNS ({{ systemHealth.domain_alerts.length }})
                        </h3>
                        <p class="text-[11px] text-amber-800">
                            Certyfikaty wygasające w ciągu 14 dni, błędy SSL lub niepropagowane rekordy DNS lokali
                        </p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-6">Domena</th>
                            <th class="py-3 px-4">Lokal</th>
                            <th class="py-3 px-4">Status Alertu</th>
                            <th class="py-3 px-4">Ważność SSL & Diagnostyka</th>
                            <th class="py-3 px-6 text-right">Akcja</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <tr
                            v-for="alert in systemHealth.domain_alerts"
                            :key="alert.id"
                            class="hover:bg-amber-50/40 transition"
                        >
                            <td class="py-3.5 px-6 font-mono font-bold text-slate-900">
                                <a
                                    :href="'https://' + alert.domain"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center space-x-1 hover:text-amber-600 transition"
                                >
                                    <span>{{ alert.domain }}</span>
                                    <ExternalLink class="w-3.5 h-3.5 text-slate-400" />
                                </a>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-800">{{ alert.company_name }}</div>
                                <div class="font-mono text-[11px] text-slate-500">{{ alert.tenant_id }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                    :class="domainAlertBadge(alert).classes"
                                >
                                    {{ domainAlertBadge(alert).label }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-600">
                                <div v-if="alert.ssl_expires_at" class="font-mono text-[11px]">
                                    Wygasa: <strong class="text-slate-900">{{ alert.ssl_expires_at }}</strong>
                                    <span v-if="alert.ssl_issuer"> ({{ alert.ssl_issuer }})</span>
                                </div>
                                <div v-if="alert.last_error" class="text-red-600 mt-0.5 max-w-md">
                                    {{ alert.last_error }}
                                </div>
                            </td>
                            <td class="py-3.5 px-6 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    @click="recheckSingleDomain(alert.id)"
                                    :disabled="verifyingDomainId === alert.id"
                                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-amber-500 text-white hover:text-slate-950 text-[11px] font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                                >
                                    <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': verifyingDomainId === alert.id }" />
                                    <span>{{ verifyingDomainId === alert.id ? 'Test...' : 'Sprawdź DNS/SSL' }}</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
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