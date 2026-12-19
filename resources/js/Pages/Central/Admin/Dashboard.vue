<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    CheckCircle2, TrendingUp, ShieldAlert, Building2,
    LogOut, RefreshCw, AlertTriangle, ShoppingBag, MessageSquare, KeyRound
} from 'lucide-vue-next';

import TenantsTab from './Partials/TenantsTab.vue';
import TenantsCrmTools from './Partials/TenantsCrmTools.vue';
import TenantModals from './Partials/TenantModals.vue';
import DomainsTab from './Partials/DomainsTab.vue';
import ModulesTab from './Partials/ModulesTab.vue';
import EmailTemplatesTab from './Partials/EmailTemplatesTab.vue';
import AnnouncementTab from './Partials/AnnouncementTab.vue';
import InvoicesTab from './Partials/InvoicesTab.vue';
import AuditLogsTab from './Partials/AuditLogsTab.vue';
import SystemHealthTab from './Partials/SystemHealthTab.vue';
import CouponsTab from './Partials/CouponsTab.vue';
import DatabaseOpsTab from './Partials/DatabaseOpsTab.vue';
import TeamTab from './Partials/TeamTab.vue';
import AlertsTab from './Partials/AlertsTab.vue';
import IndustryTemplatesTab from './Partials/IndustryTemplatesTab.vue';
import BillingTab from './Partials/BillingTab.vue';
import AnalyticsTab from './Partials/AnalyticsTab.vue';

const props = defineProps({
    tenants: Array,
    domains: Array,
    domainConfig: Object,
    modules: Array,
    moduleBreakdown: Array,
    emailTemplates: Array,
    reminderLogs: Array,
    auditLogs: Array,
    systemHealth: Object,
    databaseOps: Object,
    announcement: Object,
    invoices: Array,
    ksefConfig: Object,
    coupons: Array,
    stats: Object,
    lastAggregatedAt: String,
    currentTab: {
        type: String,
        default: 'active'
    },
    currentAdminRole: {
        type: String,
        default: 'support'
    },
    teamMembers: {
        type: Array,
        default: () => []
    },
    alertRecipients: {
        type: Array,
        default: () => []
    },
    alertLogs: {
        type: Array,
        default: () => []
    },
    alertEventTypes: {
        type: Object,
        default: () => ({})
    },
    industryTemplates: {
        type: Array,
        default: () => []
    },
    stripeConfig: {
        type: Object,
        default: () => ({})
    },
    stripeWebhookEvents: {
        type: Array,
        default: () => []
    },
    dunningTenants: {
        type: Array,
        default: () => []
    },
    analytics: {
        type: Object,
        default: () => null
    }
});

const activeTab = ref('tenants');
const isRefreshingStats = ref(false);

const isCreateTenantModalOpen = ref(false);
const editingTenant = ref(null);

const isOwner = computed(() => props.currentAdminRole === 'owner');

const pendingKsefCount = computed(() => {
    return (props.invoices || []).filter(
        (inv) => inv.ksef_status === 'not_sent' || inv.ksef_status === 'error'
    ).length;
});

const customDomainsCount = computed(() => {
    return (props.domains || []).filter((d) => d.type === 'custom').length;
});

const domainIssuesCount = computed(() => {
    return (props.domains || []).filter(
        (d) => d.dns_status !== 'verified' || !['active', 'expiring'].includes(d.ssl_status)
    ).length;
});

const logoutSuperAdmin = () => {
    router.post(route('central.admin.logout'));
};

const refreshUsageStats = () => {
    isRefreshingStats.value = true;
    router.post(route('central.admin.stats.refresh'), {}, {
        preserveScroll: true,
        onFinish: () => {
            isRefreshingStats.value = false;
        }
    });
};

const formatCurrency = (val) => {
    return Number(val || 0).toLocaleString('pl-PL', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
};
</script>

<template>
    <Head title="Super Admin HQ - InGastro" />

    <div class="min-h-screen bg-slate-50 text-slate-800 font-sans p-6 lg:p-10">
        <div class="max-w-7xl mx-auto space-y-6">

            <!-- KOMUNIKATY FLASH (SUKCES / BŁĄD) -->
            <div
                v-if="$page.props.flash?.success"
                class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center space-x-2"
            >
                <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                <span>{{ $page.props.flash.success }}</span>
            </div>

            <div
                v-if="$page.props.flash?.error"
                class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-800 text-xs font-bold flex items-center space-x-2"
            >
                <AlertTriangle class="w-4 h-4 text-red-600 shrink-0" />
                <span>{{ $page.props.flash.error }}</span>
            </div>

            <!-- JEDNORAZOWE KODY ZAPASOWE 2FA -->
            <div
                v-if="$page.props.flash?.recovery_codes?.length"
                class="p-5 rounded-2xl bg-amber-50 border border-amber-300 text-amber-950 space-y-3 shadow-sm"
            >
                <div class="flex items-center space-x-2 text-xs font-black uppercase tracking-wider">
                    <KeyRound class="w-4 h-4 text-amber-600 shrink-0" />
                    <span>Zapisz swoje jednorazowe kody zapasowe 2FA (nie pojawią się ponownie):</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-xs font-bold">
                    <div
                        v-for="code in $page.props.flash.recovery_codes"
                        :key="code"
                        class="px-3 py-2 rounded-xl bg-white border border-amber-200 text-center select-all"
                    >
                        {{ code }}
                    </div>
                </div>
            </div>

            <!-- NAGŁÓWEK HQ -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center space-x-3">
                    <div class="p-3 bg-amber-500 rounded-xl text-slate-950 shadow-lg shadow-amber-500/20">
                        <ShieldAlert class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight flex items-center gap-2.5 flex-wrap">
                            <span>Super Admin <span class="text-amber-500">HQ</span></span>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border"
                                :class="isOwner
                                    ? 'bg-amber-50 text-amber-800 border-amber-300'
                                    : 'bg-slate-100 text-slate-600 border-slate-200'"
                            >
                                {{ isOwner ? 'Owner' : 'Support' }}
                            </span>
                        </h1>
                        <p class="text-xs text-slate-500 font-mono">
                            Ostatnia agregacja telemetrii: {{ lastAggregatedAt || 'Brak danych (kliknij Odśwież)' }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center space-x-2.5">
                    <button
                        type="button"
                        @click="refreshUsageStats"
                        :disabled="isRefreshingStats"
                        class="inline-flex items-center space-x-2 px-4 py-2.5 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 text-slate-700 hover:text-amber-700 text-xs font-bold uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50"
                        title="Przelicz statystyki użycia wszystkich baz tenantów"
                    >
                        <RefreshCw class="w-4 h-4 text-amber-500" :class="{ 'animate-spin': isRefreshingStats }" />
                        <span>{{ isRefreshingStats ? 'Przeliczanie...' : 'Odśwież telemetrię' }}</span>
                    </button>

                    <button
                        type="button"
                        @click="logoutSuperAdmin"
                        class="inline-flex items-center space-x-2 px-4 py-2.5 rounded-xl bg-white hover:bg-red-50 border border-slate-200 hover:border-red-200 text-slate-700 hover:text-red-600 text-xs font-bold uppercase tracking-wider transition shadow-sm cursor-pointer"
                        title="Wyloguj z panelu Central HQ"
                    >
                        <LogOut class="w-4 h-4 text-red-500" />
                        <span>Wyloguj</span>
                    </button>
                </div>
            </div>

            <!-- GŁÓWNE KARTY KPI SAAS -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-3.5 bg-amber-50 text-amber-600 rounded-xl"><TrendingUp class="w-6 h-6" /></div>
                    <div>
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Miesięczny MRR</div>
                        <div class="text-2xl font-black font-mono text-amber-600">{{ formatCurrency(stats.monthly_mrr) }} <span class="text-sm text-slate-500">zł</span></div>
                        <div class="text-[11px] text-slate-400 mt-0.5">{{ stats.active_subscriptions }} płatnych · {{ stats.trial_tenants }} trial</div>
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-3.5 bg-emerald-50 text-emerald-600 rounded-xl"><ShoppingBag class="w-6 h-6" /></div>
                    <div>
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Obrót lokali (GMV 30d)</div>
                        <div class="text-2xl font-black font-mono text-slate-900">{{ formatCurrency(stats.gmv_30d) }} <span class="text-sm text-slate-500">zł</span></div>
                        <div class="text-[11px] text-emerald-600 font-semibold mt-0.5">{{ stats.orders_30d }} zamówień w 30 dni</div>
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-3.5 bg-blue-50 text-blue-600 rounded-xl"><Building2 class="w-6 h-6" /></div>
                    <div>
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Lokale / Archiwum</div>
                        <div class="text-2xl font-black text-slate-900">
                            {{ stats.total_tenants }}
                            <span v-if="stats.archived_tenants > 0" class="text-sm font-bold text-red-500">/ {{ stats.archived_tenants }} arch.</span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5 flex items-center space-x-1">
                            <MessageSquare class="w-3 h-3" />
                            <span>SMS w tym mies.: {{ stats.sms_sent_month }}</span>
                        </div>
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div :class="stats.at_risk_tenants > 0 || stats.fiscal_errors_24h > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'" class="p-3.5 rounded-xl">
                        <AlertTriangle v-if="stats.at_risk_tenants > 0 || stats.fiscal_errors_24h > 0" class="w-6 h-6" />
                        <CheckCircle2 v-else class="w-6 h-6" />
                    </div>
                    <div>
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Alerty i Ryzyko Churn</div>
                        <div class="text-2xl font-black" :class="stats.at_risk_tenants > 0 ? 'text-red-600' : 'text-slate-900'">
                            {{ stats.at_risk_tenants }} <span class="text-xs font-bold text-slate-500">zagrożonych</span>
                        </div>
                        <div class="text-[11px] mt-0.5" :class="stats.fiscal_errors_24h > 0 ? 'text-red-600 font-bold' : 'text-slate-400'">
                            Błędy fiskalne (24h): {{ stats.fiscal_errors_24h }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- ZAKŁADKI NAWIGACJI GŁÓWNEJ -->
            <div class="flex items-center space-x-1.5 border-b border-slate-200 pt-2 overflow-x-auto">
                <button @click="activeTab = 'tenants'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer', activeTab === 'tenants' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    Lokale & Telemetria
                </button>
                <button @click="activeTab = 'analytics'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer', activeTab === 'analytics' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    Analityka SaaS
                </button>
                <button @click="activeTab = 'domains'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'domains' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    <span>Domeny & SSL</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ customDomainsCount }}</span>
                    <span
                        v-if="domainIssuesCount > 0"
                        class="px-1.5 py-0.5 rounded-full text-[9px] bg-amber-500 text-slate-950 font-mono font-black"
                        title="Domeny wymagające weryfikacji DNS lub SSL"
                    >
                        !{{ domainIssuesCount }}
                    </span>
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'templates'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'templates' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    <span>Szablony & Klon</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ industryTemplates?.length || 0 }}</span>
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'modules'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer', activeTab === 'modules' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    Moduły & MRR
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'coupons'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'coupons' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    <span>Kody Rabatowe</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ coupons?.length || 0 }}</span>
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'billing'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'billing' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    <span>Stripe & Dunning</span>
                    <span
                        v-if="dunningTenants?.length"
                        class="px-1.5 py-0.5 rounded-full text-[9px] bg-amber-500 text-slate-950 font-mono font-black"
                        title="Lokale z zaległą płatnością lub zawieszone"
                    >
                        {{ dunningTenants.length }}
                    </span>
                </button>
                <button @click="activeTab = 'invoices'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'invoices' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    <span>Faktury VAT & KSeF</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ invoices?.length || 0 }}</span>
                    <span
                        v-if="pendingKsefCount > 0"
                        class="px-1.5 py-0.5 rounded-full text-[9px] bg-amber-500 text-slate-950 font-mono font-black"
                        title="Faktury oczekujące na wysyłkę do KSeF"
                    >
                        KSeF: {{ pendingKsefCount }}
                    </span>
                </button>
                <button @click="activeTab = 'emails'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer', activeTab === 'emails' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    Powiadomienia
                </button>
                <button @click="activeTab = 'announcement'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'announcement' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    <span>Komunikat</span>
                    <span v-if="announcement?.is_active" class="h-2 w-2 rounded-full bg-emerald-500"></span>
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'database'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'database' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    <span>Bazy & Backupy</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ databaseOps?.backups?.length || 0 }}</span>
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'team'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'team' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    <span>Zespół & 2FA</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ teamMembers?.length || 0 }}</span>
                </button>
                <button
                    v-if="isOwner"
                    @click="activeTab = 'alerts'"
                    :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'alerts' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']"
                >
                    <span>Alerty</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ alertRecipients?.length || 0 }}</span>
                </button>
                <button @click="activeTab = 'audit'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'audit' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    <span>Audyt</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono">{{ auditLogs?.length || 0 }}</span>
                </button>
                <button @click="activeTab = 'system'" :class="['px-4 py-3 font-bold text-xs tracking-wider uppercase border-b-2 transition-all whitespace-nowrap cursor-pointer flex items-center space-x-1.5', activeTab === 'system' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    <span>System & Kolejki</span>
                    <span
                        v-if="(systemHealth?.failed_jobs_count || 0) > 0"
                        class="px-2 py-0.5 rounded-full text-[10px] bg-red-600 text-white font-mono font-black"
                    >
                        {{ systemHealth.failed_jobs_count }}
                    </span>
                </button>
            </div>

            <!-- ZAKŁADKA 1: LOKALE & TELEMETRIA -->
            <div v-if="activeTab === 'tenants'" class="space-y-4">
                <TenantsCrmTools
                    :tenants="tenants"
                    :current-tab="currentTab"
                />

                <TenantsTab
                    :tenants="tenants"
                    :modules="modules"
                    :stats="stats"
                    :current-tab="currentTab"
                    @open-create="isCreateTenantModalOpen = true"
                    @open-edit="(tenant) => editingTenant = tenant"
                />
            </div>

            <!-- ZAKŁADKA 2: ANALITYKA ZARZĄDCZA SAAS (MRR, ARR, CHURN, ARPU) -->
            <AnalyticsTab
                v-if="activeTab === 'analytics'"
                :initial-analytics="analytics"
                :auth-role="currentAdminRole"
            />

            <!-- ZAKŁADKA 3: WŁASNE DOMENY LOKALI, TESTER DNS & SSL -->
            <DomainsTab
                v-if="activeTab === 'domains'"
                :domains="domains"
                :tenants="tenants"
                :domain-config="domainConfig"
            />

            <!-- ZAKŁADKA 4: SZABLONY BRANŻOWE & KLONOWANIE LOKALI (TYLKO OWNER) -->
            <IndustryTemplatesTab
                v-if="activeTab === 'templates' && isOwner"
                :industry-templates="industryTemplates"
                :tenants="tenants"
            />

            <!-- ZAKŁADKA 5: MODUŁY, CENNIK & MRR (TYLKO OWNER) -->
            <ModulesTab
                v-if="activeTab === 'modules' && isOwner"
                :modules="modules"
                :module-breakdown="moduleBreakdown"
                :total-mrr="stats.monthly_mrr"
            />

            <!-- ZAKŁADKA 6: KODY RABATOWE & PROMOCJE (TYLKO OWNER) -->
            <CouponsTab
                v-if="activeTab === 'coupons' && isOwner"
                :coupons="coupons"
                :modules="modules"
            />

            <!-- ZAKŁADKA 7: STRIPE BILLING, WEBHOOKI & DUNNING (TYLKO OWNER) -->
            <BillingTab
                v-if="activeTab === 'billing' && isOwner"
                :stripe-config="stripeConfig"
                :stripe-webhook-events="stripeWebhookEvents"
                :dunning-tenants="dunningTenants"
            />

            <!-- ZAKŁADKA 8: REJESTR FAKTUR VAT & KSeF -->
            <InvoicesTab
                v-if="activeTab === 'invoices'"
                :invoices="invoices"
                :tenants="tenants"
                :ksef-config="ksefConfig"
            />

            <!-- ZAKŁADKA 9: POWIADOMIENIA E-MAIL -->
            <EmailTemplatesTab
                v-if="activeTab === 'emails'"
                :email-templates="emailTemplates"
                :reminder-logs="reminderLogs"
            />

            <!-- ZAKŁADKA 10: KOMUNIKAT GLOBALNY -->
            <AnnouncementTab
                v-if="activeTab === 'announcement'"
                :announcement="announcement"
            />

            <!-- ZAKŁADKA 11: BAZY DANYCH & KOPIE ZAPASOWE SQL (TYLKO OWNER) -->
            <DatabaseOpsTab
                v-if="activeTab === 'database' && isOwner"
                :database-ops="databaseOps"
            />

            <!-- ZAKŁADKA 12: ZESPÓŁ HQ & 2FA (TYLKO OWNER) -->
            <TeamTab
                v-if="activeTab === 'team' && isOwner"
                :team-members="teamMembers"
            />

            <!-- ZAKŁADKA 13: CENTRUM ALERTÓW OPERACYJNYCH HQ (TYLKO OWNER) -->
            <AlertsTab
                v-if="activeTab === 'alerts' && isOwner"
                :alert-recipients="alertRecipients"
                :alert-logs="alertLogs"
                :alert-event-types="alertEventTypes"
            />

            <!-- ZAKŁADKA 14: DZIENNIK AUDYTU -->
            <AuditLogsTab
                v-if="activeTab === 'audit'"
                :audit-logs="auditLogs"
            />

            <!-- ZAKŁADKA 15: SYSTEM & KOLEJKI -->
            <SystemHealthTab
                v-if="activeTab === 'system'"
                :system-health="systemHealth"
            />

        </div>
    </div>

    <!-- MODALE TWORZENIA I EDYCJI LOKALU -->
    <TenantModals
        :is-create-open="isCreateTenantModalOpen"
        :editing-tenant="editingTenant"
        :modules="modules"
        @close-create="isCreateTenantModalOpen = false"
        @close-edit="editingTenant = null"
    />
</template>