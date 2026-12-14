<script setup>
import { ref, computed, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import {
    FileText, Download, Search, CheckCircle2, Clock, Receipt,
    Plus, FileSpreadsheet, X, Mail, Send, ShieldCheck, AlertCircle,
    FileCode2, RefreshCw, FileCheck2, Copy, Check, Settings2,
    Building2, KeyRound, Wifi, ChevronDown, ChevronUp, Save, Trash2
} from 'lucide-vue-next';

const props = defineProps({
    invoices: {
        type: Array,
        default: () => [],
    },
    tenants: {
        type: Array,
        default: () => [],
    },
    ksefConfig: {
        type: Object,
        default: () => ({
            enabled: true,
            env: 'test',
            has_token: false,
            token_masked: '',
            auto_send: false,
            pkwiu: '62.01.11.0',
            vat_rate: 23,
            seller_name: 'InGastro SaaS',
            seller_nip: '',
            seller_address: '',
            seller_postal_code: '',
            seller_city: '',
            seller_country: 'PL',
            seller_bank_account: '',
            seller_email: '',
        }),
    },
});

const searchQuery = ref('');
const selectedMonth = ref('all');
const selectedKsefStatus = ref('all');
const isIssueModalOpen = ref(false);
const isSettingsOpen = ref(!props.ksefConfig?.seller_nip);

const sendingInvoiceId = ref(null);
const checkingUpoId = ref(null);
const isBatchSending = ref(false);
const isTestingConnection = ref(false);
const copiedKsefId = ref(null);

const settingsForm = useForm({
    seller_name: props.ksefConfig?.seller_name || '',
    seller_nip: props.ksefConfig?.seller_nip || '',
    seller_address: props.ksefConfig?.seller_address || '',
    seller_postal_code: props.ksefConfig?.seller_postal_code || '',
    seller_city: props.ksefConfig?.seller_city || '',
    seller_country: props.ksefConfig?.seller_country || 'PL',
    seller_bank_account: props.ksefConfig?.seller_bank_account || '',
    seller_email: props.ksefConfig?.seller_email || '',
    ksef_enabled: Boolean(props.ksefConfig?.enabled ?? true),
    ksef_env: props.ksefConfig?.env || 'test',
    ksef_token: '',
    clear_ksef_token: false,
    ksef_auto_send: Boolean(props.ksefConfig?.auto_send ?? false),
    ksef_pkwiu: props.ksefConfig?.pkwiu || '62.01.11.0',
    ksef_vat_rate: Number(props.ksefConfig?.vat_rate ?? 23),
});

watch(
    () => props.ksefConfig,
    (cfg) => {
        if (!cfg) return;
        settingsForm.seller_name = cfg.seller_name || '';
        settingsForm.seller_nip = cfg.seller_nip || '';
        settingsForm.seller_address = cfg.seller_address || '';
        settingsForm.seller_postal_code = cfg.seller_postal_code || '';
        settingsForm.seller_city = cfg.seller_city || '';
        settingsForm.seller_country = cfg.seller_country || 'PL';
        settingsForm.seller_bank_account = cfg.seller_bank_account || '';
        settingsForm.seller_email = cfg.seller_email || '';
        settingsForm.ksef_enabled = Boolean(cfg.enabled ?? true);
        settingsForm.ksef_env = cfg.env || 'test';
        settingsForm.ksef_token = '';
        settingsForm.clear_ksef_token = false;
        settingsForm.ksef_auto_send = Boolean(cfg.auto_send ?? false);
        settingsForm.ksef_pkwiu = cfg.pkwiu || '62.01.11.0';
        settingsForm.ksef_vat_rate = Number(cfg.vat_rate ?? 23);
    },
    { deep: true }
);

const saveKsefSettings = () => {
    settingsForm.put(route('central.admin.invoices.ksef.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            settingsForm.ksef_token = '';
            settingsForm.clear_ksef_token = false;
        },
    });
};

const testKsefConnection = () => {
    if (isTestingConnection.value) return;

    isTestingConnection.value = true;
    router.post(
        route('central.admin.invoices.ksef.test'),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isTestingConnection.value = false;
            },
        }
    );
};

const selectableTenants = computed(() => {
    return (props.tenants || []).filter((t) => t.id !== 'demo');
});

const issueForm = useForm({
    tenant_id: '',
    description: 'Abonament miesięczny InGastro SaaS',
    amount: '',
    send_email: true,
});

const openIssueModal = () => {
    issueForm.reset();
    issueForm.clearErrors();
    if (selectableTenants.value.length > 0) {
        issueForm.tenant_id = selectableTenants.value[0].id;
    }
    isIssueModalOpen.value = true;
};

const closeIssueModal = () => {
    isIssueModalOpen.value = false;
};

const submitManualInvoice = () => {
    issueForm
        .transform((data) => ({
            ...data,
            amount: data.amount === '' || data.amount === null ? null : Number(data.amount),
        }))
        .post(route('central.admin.invoices.store'), {
            preserveScroll: true,
            onSuccess: () => {
                closeIssueModal();
            },
        });
};

const availableMonths = computed(() => {
    const set = new Set();
    props.invoices.forEach((inv) => {
        if (inv.month_key) set.add(inv.month_key);
    });
    const currentMonth = new Date().toISOString().slice(0, 7);
    set.add(currentMonth);
    return Array.from(set).sort().reverse();
});

const exportMonthKey = computed(() => {
    if (selectedMonth.value !== 'all') {
        return selectedMonth.value;
    }
    return availableMonths.value[0] || new Date().toISOString().slice(0, 7);
});

const filteredInvoices = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return props.invoices.filter((inv) => {
        if (selectedMonth.value !== 'all' && inv.month_key !== selectedMonth.value) {
            return false;
        }
        if (selectedKsefStatus.value !== 'all' && inv.ksef_status !== selectedKsefStatus.value) {
            return false;
        }
        if (!q) return true;

        return (
            String(inv.number || '').toLowerCase().includes(q) ||
            String(inv.company_name || '').toLowerCase().includes(q) ||
            String(inv.nip || '').toLowerCase().includes(q) ||
            String(inv.tenant_id || '').toLowerCase().includes(q) ||
            String(inv.description || '').toLowerCase().includes(q) ||
            String(inv.ksef_reference_number || '').toLowerCase().includes(q)
        );
    });
});

const ksefStats = computed(() => {
    return props.invoices.reduce(
        (acc, inv) => {
            if (inv.ksef_status === 'accepted') acc.accepted++;
            else if (inv.ksef_status === 'pending') acc.pending++;
            else if (inv.ksef_status === 'error') acc.error++;
            else acc.notSent++;
            return acc;
        },
        { accepted: 0, pending: 0, error: 0, notSent: 0 }
    );
});

const sendableFilteredCount = computed(() => {
    return filteredInvoices.value.filter((inv) => inv.can_send_ksef).length;
});

const summary = computed(() => {
    return filteredInvoices.value.reduce(
        (acc, inv) => {
            acc.net += Number(inv.amount_net || 0);
            acc.vat += Number(inv.amount_vat || 0);
            acc.gross += Number(inv.amount_gross || 0);
            return acc;
        },
        { net: 0, vat: 0, gross: 0 }
    );
});

const formatMoney = (val) => {
    return Number(val || 0).toLocaleString('pl-PL', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

const sendSingleToKsef = (inv) => {
    if (!inv.can_send_ksef || sendingInvoiceId.value) return;

    sendingInvoiceId.value = inv.id;
    router.post(
        route('central.admin.invoices.ksef.send', inv.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                sendingInvoiceId.value = null;
            },
        }
    );
};

const checkUpoStatus = (inv) => {
    if (checkingUpoId.value) return;

    checkingUpoId.value = inv.id;
    router.post(
        route('central.admin.invoices.ksef.check_upo', inv.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                checkingUpoId.value = null;
            },
        }
    );
};

const sendBatchToKsef = () => {
    if (sendableFilteredCount.value === 0 || isBatchSending.value) return;

    const ids = filteredInvoices.value
        .filter((inv) => inv.can_send_ksef)
        .map((inv) => inv.id);

    isBatchSending.value = true;
    router.post(
        route('central.admin.invoices.ksef.send_batch'),
        {
            invoice_ids: ids,
            month: selectedMonth.value !== 'all' ? selectedMonth.value : null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                isBatchSending.value = false;
            },
        }
    );
};

const copyKsefNumber = async (inv) => {
    if (!inv.ksef_reference_number) return;
    try {
        await navigator.clipboard.writeText(inv.ksef_reference_number);
        copiedKsefId.value = inv.id;
        setTimeout(() => {
            if (copiedKsefId.value === inv.id) {
                copiedKsefId.value = null;
            }
        }, 2000);
    } catch (e) {
    }
};
</script>

<template>
    <div class="space-y-6 pt-4">
        <!-- PASEK STATUSU BRAMKI KSeF FA(3) + PRZYCISKI KONFIGURACJI I TESTU -->
        <div class="bg-slate-900 text-white rounded-2xl p-4 sm:p-5 shadow-sm space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-start sm:items-center space-x-3.5">
                    <div class="p-2.5 rounded-xl bg-amber-500/20 text-amber-400 shrink-0">
                        <ShieldCheck class="w-6 h-6" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-black uppercase tracking-wider text-white">
                                Bramka KSeF (Schemat FA(3))
                            </span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-black uppercase',
                                    ksefConfig.enabled
                                        ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'
                                        : 'bg-red-500/20 text-red-300 border border-red-500/40'
                                ]"
                            >
                                {{ ksefConfig.enabled ? 'Aktywna' : 'Wyłączona' }}
                            </span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-black uppercase',
                                    ksefConfig.env === 'prod'
                                        ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'
                                        : 'bg-amber-500/20 text-amber-300 border border-amber-500/40'
                                ]"
                            >
                                Środowisko: {{ (ksefConfig.env || 'test').toUpperCase() }}
                            </span>
                            <span
                                v-if="ksefConfig.has_token"
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300"
                            >
                                Token MF zapisany ({{ ksefConfig.token_masked }})
                            </span>
                            <span
                                v-else
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-300 border border-slate-700"
                            >
                                Brak tokena MF (tryb symulacji)
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1 font-mono">
                            Wystawca: <span class="text-slate-200 font-semibold">{{ ksefConfig.seller_name || 'Nie skonfigurowano' }}</span>
                            · NIP: <span class="text-amber-400 font-bold">{{ ksefConfig.seller_nip || 'Brak NIP' }}</span>
                            · VAT: <span class="text-slate-200">{{ ksefConfig.vat_rate }}%</span>
                            · Auto-wysyłka: <span class="text-slate-200">{{ ksefConfig.auto_send ? 'TAK' : 'NIE' }}</span>
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="testKsefConnection"
                        :disabled="isTestingConnection"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                        title="Zweryfikuj dane NIP oraz połączenie/autoryzację z bramką KSeF MF"
                    >
                        <Wifi class="w-3.5 h-3.5" :class="{ 'animate-pulse': isTestingConnection }" />
                        <span>{{ isTestingConnection ? 'Testowanie...' : 'Testuj połączenie z KSeF' }}</span>
                    </button>

                    <button
                        type="button"
                        @click="isSettingsOpen = !isSettingsOpen"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-amber-400 border border-slate-700 text-xs font-black uppercase tracking-wider transition cursor-pointer"
                    >
                        <Settings2 class="w-3.5 h-3.5" />
                        <span>Ustawienia Sprzedawcy & KSeF</span>
                        <ChevronUp v-if="isSettingsOpen" class="w-3.5 h-3.5" />
                        <ChevronDown v-else class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <!-- ROZWIJANY PANEL KONFIGURACJI SPRZEDAWCY I BRAMKI KSeF -->
            <form
                v-if="isSettingsOpen"
                @submit.prevent="saveKsefSettings"
                class="pt-4 border-t border-slate-800 space-y-5"
            >
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- KOLUMNA 1: DANE SPRZEDAWCY (INVOICE_SELLER_*) -->
                    <div class="bg-slate-800/70 border border-slate-700/80 rounded-2xl p-4 space-y-3.5">
                        <div class="flex items-center space-x-2 text-amber-400">
                            <Building2 class="w-4 h-4" />
                            <h3 class="text-xs font-black uppercase tracking-wider">
                                Dane Sprzedawcy (Wystawca Faktur SaaS)
                            </h3>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Nazwa firmy (Sprzedawca)</label>
                                <input
                                    v-model="settingsForm.seller_name"
                                    type="text"
                                    required
                                    placeholder="np. InGastro Sp. z o.o."
                                    class="w-full bg-slate-900 border-slate-700 text-white rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p v-if="settingsForm.errors.seller_name" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_name }}</p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">NIP (10 cyfr)</label>
                                <input
                                    v-model="settingsForm.seller_nip"
                                    type="text"
                                    maxlength="13"
                                    required
                                    placeholder="1234567890"
                                    class="w-full bg-slate-900 border-slate-700 text-white font-mono rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p v-if="settingsForm.errors.seller_nip" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_nip }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Ulica i numer</label>
                                <input
                                    v-model="settingsForm.seller_address"
                                    type="text"
                                    required
                                    placeholder="ul. Innowacyjna 10/4"
                                    class="w-full bg-slate-900 border-slate-700 text-white rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p v-if="settingsForm.errors.seller_address" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_address }}</p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Kod pocztowy</label>
                                <input
                                    v-model="settingsForm.seller_postal_code"
                                    type="text"
                                    required
                                    placeholder="00-001"
                                    class="w-full bg-slate-900 border-slate-700 text-white font-mono rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p v-if="settingsForm.errors.seller_postal_code" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_postal_code }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Miejscowość</label>
                                <input
                                    v-model="settingsForm.seller_city"
                                    type="text"
                                    required
                                    placeholder="Warszawa"
                                    class="w-full bg-slate-900 border-slate-700 text-white rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p v-if="settingsForm.errors.seller_city" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_city }}</p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Kod kraju</label>
                                <input
                                    v-model="settingsForm.seller_country"
                                    type="text"
                                    maxlength="2"
                                    required
                                    placeholder="PL"
                                    class="w-full bg-slate-900 border-slate-700 text-white font-mono uppercase rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">E-mail na fakturze</label>
                                <input
                                    v-model="settingsForm.seller_email"
                                    type="email"
                                    placeholder="faktury@ingastro.pl"
                                    class="w-full bg-slate-900 border-slate-700 text-white rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p v-if="settingsForm.errors.seller_email" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_email }}</p>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Numer rachunku bankowego (26 cyfr / IBAN)</label>
                            <input
                                v-model="settingsForm.seller_bank_account"
                                type="text"
                                placeholder="12 1050 0000 0000 1234 5678 9012"
                                class="w-full bg-slate-900 border-slate-700 text-white font-mono rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                            />
                            <p v-if="settingsForm.errors.seller_bank_account" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.seller_bank_account }}</p>
                        </div>
                    </div>

                    <!-- KOLUMNA 2: USTAWIENIA BRAMKI KSeF FA(3) -->
                    <div class="bg-slate-800/70 border border-slate-700/80 rounded-2xl p-4 space-y-3.5">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-2 text-emerald-400">
                                <KeyRound class="w-4 h-4" />
                                <h3 class="text-xs font-black uppercase tracking-wider">
                                    Konfiguracja Bramki KSeF (MF)
                                </h3>
                            </div>

                            <label class="inline-flex items-center space-x-2 cursor-pointer">
                                <input
                                    v-model="settingsForm.ksef_enabled"
                                    type="checkbox"
                                    class="w-4 h-4 text-amber-500 bg-slate-900 border-slate-600 rounded focus:ring-amber-500"
                                />
                                <span class="text-[11px] font-bold text-slate-300">Integracja aktywna</span>
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Środowisko API</label>
                                <select
                                    v-model="settingsForm.ksef_env"
                                    class="w-full bg-slate-900 border-slate-700 text-white rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                >
                                    <option value="test">TEST (ksef-test.mf.gov.pl)</option>
                                    <option value="demo">DEMO (ksef-demo.mf.gov.pl)</option>
                                    <option value="prod">PROD (ksef.mf.gov.pl)</option>
                                </select>
                                <p v-if="settingsForm.errors.ksef_env" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.ksef_env }}</p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Stawka VAT (%)</label>
                                <select
                                    v-model="settingsForm.ksef_vat_rate"
                                    class="w-full bg-slate-900 border-slate-700 text-white font-mono rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                >
                                    <option :value="23">23%</option>
                                    <option :value="8">8%</option>
                                    <option :value="5">5%</option>
                                    <option :value="0">0%</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase text-slate-400 mb-1">Symbol PKWiU</label>
                                <input
                                    v-model="settingsForm.ksef_pkwiu"
                                    type="text"
                                    placeholder="62.01.11.0"
                                    class="w-full bg-slate-900 border-slate-700 text-white font-mono rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-[11px] font-bold uppercase text-slate-400">
                                    Token autoryzacyjny KSeF (szyfrowany w bazie)
                                </label>
                                <span v-if="ksefConfig.has_token" class="text-[10px] font-mono text-emerald-400">
                                    Zapisany: {{ ksefConfig.token_masked }}
                                </span>
                            </div>

                            <input
                                v-model="settingsForm.ksef_token"
                                type="password"
                                autocomplete="new-password"
                                :disabled="settingsForm.clear_ksef_token"
                                :placeholder="ksefConfig.has_token ? 'Pozostaw puste, aby zachować aktualny token, lub wklej nowy...' : 'Wklej token wygenerowany w Aplikacji Podatnika KSeF...'"
                                class="w-full bg-slate-900 border-slate-700 text-white font-mono rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500 disabled:opacity-40"
                            />
                            <p v-if="settingsForm.errors.ksef_token" class="text-[11px] text-red-400 mt-1">{{ settingsForm.errors.ksef_token }}</p>

                            <label
                                v-if="ksefConfig.has_token"
                                class="inline-flex items-center space-x-2 mt-2 cursor-pointer text-[11px] text-red-300 hover:text-red-200"
                            >
                                <input
                                    v-model="settingsForm.clear_ksef_token"
                                    type="checkbox"
                                    class="w-3.5 h-3.5 text-red-500 bg-slate-900 border-slate-600 rounded focus:ring-red-500"
                                />
                                <Trash2 class="w-3 h-3" />
                                <span>Usuń zapisany token KSeF przy zapisie (powrót do trybu symulacji w TEST/DEMO)</span>
                            </label>
                        </div>

                        <div class="pt-1">
                            <label class="flex items-start space-x-2.5 cursor-pointer">
                                <input
                                    v-model="settingsForm.ksef_auto_send"
                                    type="checkbox"
                                    class="w-4 h-4 mt-0.5 text-amber-500 bg-slate-900 border-slate-600 rounded focus:ring-amber-500"
                                />
                                <span class="text-xs text-slate-300">
                                    <strong class="text-white">Automatyczna wysyłka do KSeF</strong> natychmiast po wystawieniu faktury (Stripe Webhook / ręczne wystawienie w HQ)
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <p class="text-[11px] text-slate-400">
                        Zapisane ustawienia nadpisują wartości domyślne z <code class="text-slate-300">.env</code> i działają natychmiast po kliknięciu Zapisz.
                    </p>

                    <div class="flex items-center space-x-2.5">
                        <button
                            type="button"
                            @click="testKsefConnection"
                            :disabled="isTestingConnection"
                            class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-600 text-emerald-300 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                        >
                            <Wifi class="w-3.5 h-3.5" :class="{ 'animate-pulse': isTestingConnection }" />
                            <span>{{ isTestingConnection ? 'Testowanie...' : 'Testuj połączenie' }}</span>
                        </button>

                        <button
                            type="submit"
                            :disabled="settingsForm.processing"
                            class="inline-flex items-center space-x-1.5 px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20 cursor-pointer disabled:opacity-50"
                        >
                            <Save class="w-3.5 h-3.5" />
                            <span>{{ settingsForm.processing ? 'Zapisywanie...' : 'Zapisz ustawienia Sprzedawcy & KSeF' }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- KARTY PODSUMOWANIA REJESTRU VAT -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Wartość Netto (wybrany zakres)</div>
                <div class="text-2xl font-black font-mono text-slate-900 mt-1">
                    {{ formatMoney(summary.net) }} <span class="text-xs font-sans text-slate-500">PLN</span>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Podatek VAT ({{ ksefConfig.vat_rate || 23 }}%)</div>
                <div class="text-2xl font-black font-mono text-slate-700 mt-1">
                    {{ formatMoney(summary.vat) }} <span class="text-xs font-sans text-slate-500">PLN</span>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-amber-200 p-5 shadow-sm">
                <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Wartość Brutto ({{ filteredInvoices.length }} dok.)</div>
                <div class="text-2xl font-black font-mono text-amber-600 mt-1">
                    {{ formatMoney(summary.gross) }} <span class="text-xs font-sans text-slate-500">PLN</span>
                </div>
            </div>
        </div>

        <!-- PASEK FILTRÓW I AKCJI KSeF / KSIĘGOWOŚĆ -->
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3">
            <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
                <div class="relative flex-1">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Szukaj po numerze FV, numerze KSeF, NIP-ie, nazwie firmy lub subdomenie..."
                        class="w-full pl-10 pr-4 py-2 border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <div class="flex items-center space-x-1.5">
                        <label class="text-xs font-bold uppercase text-slate-500">Okres:</label>
                        <select
                            v-model="selectedMonth"
                            class="border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        >
                            <option value="all">Wszystkie miesiące</option>
                            <option v-for="m in availableMonths" :key="m" :value="m">{{ m }}</option>
                        </select>
                    </div>

                    <div class="flex items-center space-x-1.5">
                        <label class="text-xs font-bold uppercase text-slate-500">KSeF:</label>
                        <select
                            v-model="selectedKsefStatus"
                            class="border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        >
                            <option value="all">Wszystkie statusy ({{ invoices.length }})</option>
                            <option value="not_sent">Niewysłane ({{ ksefStats.notSent }})</option>
                            <option value="accepted">Przyjęte w KSeF ({{ ksefStats.accepted }})</option>
                            <option value="pending">Przetwarzane ({{ ksefStats.pending }})</option>
                            <option value="error">Błąd wysyłki ({{ ksefStats.error }})</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2.5 pt-2 border-t border-slate-100">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="sendBatchToKsef"
                        :disabled="sendableFilteredCount === 0 || isBatchSending"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-40"
                        title="Wyślij wszystkie kwalifikujące się faktury z widocznego filtra do KSeF"
                    >
                        <Send class="w-3.5 h-3.5" :class="{ 'animate-pulse': isBatchSending }" />
                        <span>
                            {{ isBatchSending ? 'Wysyłanie do KSeF...' : `Wyślij zbiorczo do KSeF (${sendableFilteredCount})` }}
                        </span>
                    </button>

                    <a
                        :href="route('central.admin.invoices.export.csv', { month: exportMonthKey }, false)"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-emerald-50 border border-slate-200 hover:border-emerald-300 text-slate-700 hover:text-emerald-800 text-xs font-bold uppercase tracking-wider transition"
                        :title="`Pobierz rejestr sprzedaży VAT CSV za okres ${exportMonthKey}`"
                    >
                        <FileSpreadsheet class="w-4 h-4 text-emerald-600" />
                        <span>Eksport CSV ({{ exportMonthKey }})</span>
                    </a>

                    <a
                        :href="route('central.admin.invoices.export.jpk_fa', { month: exportMonthKey }, false)"
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-indigo-50 border border-slate-200 hover:border-indigo-300 text-slate-700 hover:text-indigo-800 text-xs font-bold uppercase tracking-wider transition"
                        :title="`Pobierz plik kontrolny JPK_FA(4) XML za okres ${exportMonthKey}`"
                    >
                        <FileCode2 class="w-4 h-4 text-indigo-600" />
                        <span>JPK_FA(4) XML ({{ exportMonthKey }})</span>
                    </a>
                </div>

                <button
                    type="button"
                    @click="openIssueModal"
                    class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20 cursor-pointer"
                >
                    <Plus class="w-4 h-4" />
                    <span>Wystaw fakturę VAT</span>
                </button>
            </div>
        </div>

        <!-- TABELA FAKTUR VAT & KSeF -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-5">Numer Faktury</th>
                            <th class="py-3.5 px-4">Data</th>
                            <th class="py-3.5 px-4">Nabywca / Lokal</th>
                            <th class="py-3.5 px-4 text-right">Netto / Brutto</th>
                            <th class="py-3.5 px-4">Status KSeF / Nr KSeF</th>
                            <th class="py-3.5 px-5 text-right">Akcje KSeF & Dokumenty</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        <tr v-if="filteredInvoices.length === 0">
                            <td colspan="6" class="py-12 text-center text-slate-400">
                                <Receipt class="w-8 h-8 mx-auto mb-2 opacity-40" />
                                <p class="text-xs font-bold uppercase tracking-wider">Brak faktur spełniających kryteria wyszukiwania</p>
                            </td>
                        </tr>

                        <tr v-for="inv in filteredInvoices" :key="inv.id" class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-5 whitespace-nowrap">
                                <div class="flex items-center space-x-2 font-mono font-bold text-slate-900">
                                    <FileText class="w-4 h-4 text-amber-500 shrink-0" />
                                    <span>{{ inv.number }}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 truncate max-w-[200px] mt-0.5" :title="inv.description">
                                    {{ inv.description }}
                                </div>
                            </td>

                            <td class="py-3.5 px-4 font-mono text-xs text-slate-600 whitespace-nowrap">
                                {{ inv.issued_at }}
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-xs">{{ inv.company_name }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">
                                    NIP: {{ inv.nip }} · <span class="text-amber-600 font-semibold">{{ inv.tenant_id }}</span>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">
                                <div class="text-[11px] text-slate-500">{{ formatMoney(inv.amount_net) }} zł netto</div>
                                <div class="text-xs font-black text-slate-900">{{ formatMoney(inv.amount_gross) }} zł brutto</div>
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="flex flex-col items-start space-y-1">
                                    <span
                                        v-if="inv.ksef_status === 'accepted'"
                                        class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-100 text-emerald-800"
                                    >
                                        <ShieldCheck class="w-3 h-3" />
                                        <span>Przyjęta w KSeF</span>
                                    </span>

                                    <span
                                        v-else-if="inv.ksef_status === 'pending'"
                                        class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-blue-100 text-blue-800"
                                    >
                                        <Clock class="w-3 h-3" />
                                        <span>Przetwarzana</span>
                                    </span>

                                    <span
                                        v-else-if="inv.ksef_status === 'error'"
                                        class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-red-100 text-red-800"
                                        :title="inv.ksef_error"
                                    >
                                        <AlertCircle class="w-3 h-3" />
                                        <span>Błąd KSeF</span>
                                    </span>

                                    <span
                                        v-else
                                        class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-100 text-slate-600"
                                    >
                                        <span>Niewysłana</span>
                                    </span>

                                    <div v-if="inv.ksef_reference_number" class="flex items-center space-x-1">
                                        <span class="text-[10px] font-mono text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded">
                                            {{ inv.ksef_reference_number }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="copyKsefNumber(inv)"
                                            class="text-slate-400 hover:text-slate-700 p-0.5 cursor-pointer"
                                            title="Kopiuj numer KSeF"
                                        >
                                            <Check v-if="copiedKsefId === inv.id" class="w-3 h-3 text-emerald-600" />
                                            <Copy v-else class="w-3 h-3" />
                                        </button>
                                    </div>

                                    <p
                                        v-if="inv.ksef_status === 'error' && inv.ksef_error"
                                        class="text-[10px] text-red-600 max-w-[230px] truncate"
                                        :title="inv.ksef_error"
                                    >
                                        {{ inv.ksef_error }}
                                    </p>

                                    <span
                                        v-if="!inv.can_send_ksef && inv.ksef_status !== 'accepted'"
                                        class="text-[10px] text-amber-700 font-semibold"
                                    >
                                        Uzupełnij 10-cyfrowy NIP lokalu
                                    </span>
                                </div>
                            </td>

                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end flex-wrap gap-1.5">
                                    <!-- Wyślij do KSeF -->
                                    <button
                                        v-if="inv.can_send_ksef"
                                        type="button"
                                        @click="sendSingleToKsef(inv)"
                                        :disabled="sendingInvoiceId === inv.id"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-[10px] font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                                        title="Wyślij fakturę XML FA(3) do KSeF"
                                    >
                                        <Send class="w-3 h-3" :class="{ 'animate-pulse': sendingInvoiceId === inv.id }" />
                                        <span>{{ sendingInvoiceId === inv.id ? 'Wysyłanie...' : 'Wyślij KSeF' }}</span>
                                    </button>

                                    <!-- Sprawdź status / pobierz UPO -->
                                    <button
                                        v-if="inv.ksef_status === 'pending'"
                                        type="button"
                                        @click="checkUpoStatus(inv)"
                                        :disabled="checkingUpoId === inv.id"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-[10px] font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                                        title="Sprawdź status sesji w MF KSeF i pobierz UPO"
                                    >
                                        <RefreshCw class="w-3 h-3" :class="{ 'animate-spin': checkingUpoId === inv.id }" />
                                        <span>Sprawdź UPO</span>
                                    </button>

                                    <!-- Pobierz UPO XML -->
                                    <a
                                        v-if="inv.has_ksef_upo"
                                        :href="route('central.admin.invoices.ksef.upo', inv.id, false)"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-[10px] font-black uppercase tracking-wider transition"
                                        title="Pobierz Urzędowe Poświadczenie Odbioru (UPO XML)"
                                    >
                                        <FileCheck2 class="w-3 h-3" />
                                        <span>UPO</span>
                                    </a>

                                    <!-- Pobierz XML FA(3) -->
                                    <a
                                        v-if="inv.has_ksef_xml"
                                        :href="route('central.admin.invoices.ksef.xml', inv.id, false)"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-indigo-100 text-slate-700 hover:text-indigo-800 border border-slate-200 text-[10px] font-bold uppercase tracking-wider transition"
                                        title="Pobierz plik strukturalny e-Faktury XML FA(3)"
                                    >
                                        <FileCode2 class="w-3 h-3 text-indigo-600" />
                                        <span>FA(3)</span>
                                    </a>

                                    <!-- Pobierz PDF -->
                                    <a
                                        :href="route('central.admin.invoices.download', inv.id, false)"
                                        target="_blank"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-xl bg-slate-900 hover:bg-amber-500 text-white hover:text-slate-950 text-[10px] font-bold uppercase tracking-wider transition"
                                        title="Pobierz wizualizację faktury PDF"
                                    >
                                        <Download class="w-3 h-3" />
                                        <span>PDF</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MODAL RĘCZNEGO WYSTAWIENIA FAKTURY VAT -->
        <div
            v-if="isIssueModalOpen"
            class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
        >
            <div class="bg-white rounded-2xl border border-slate-200 w-full max-w-lg shadow-2xl overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                    <div class="flex items-center space-x-2.5">
                        <div class="p-2 bg-amber-500/15 text-amber-600 rounded-xl">
                            <Receipt class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                                Wystaw Fakturę VAT (Ręcznie)
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                Wygeneruj dokument PDF oraz XML FA(3) dla wybranego lokalu
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="closeIssueModal"
                        class="text-slate-400 hover:text-slate-600 p-1 rounded-lg transition cursor-pointer"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitManualInvoice" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Wybierz lokal (Tenant)</label>
                        <select
                            v-model="issueForm.tenant_id"
                            required
                            class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        >
                            <option value="" disabled>-- Wybierz lokal --</option>
                            <option v-for="t in selectableTenants" :key="t.id" :value="t.id">
                                {{ t.restaurant_name }} ({{ t.id }}) — NIP: {{ t.nip || 'brak' }}
                            </option>
                        </select>
                        <p v-if="issueForm.errors.tenant_id" class="text-xs text-red-600 mt-1">{{ issueForm.errors.tenant_id }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Pozycja / Tytuł na fakturze</label>
                        <input
                            v-model="issueForm.description"
                            type="text"
                            required
                            placeholder="np. Abonament miesięczny InGastro SaaS"
                            class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        />
                        <p v-if="issueForm.errors.description" class="text-xs text-red-600 mt-1">{{ issueForm.errors.description }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">
                            Kwota netto PLN <span class="text-slate-400 font-normal normal-case">(opcjonalnie — puste = suma aktywnych modułów lokalu)</span>
                        </label>
                        <input
                            v-model="issueForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="Auto z modułów lokalu"
                            class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500"
                        />
                        <p v-if="issueForm.errors.amount" class="text-xs text-red-600 mt-1">{{ issueForm.errors.amount }}</p>
                    </div>

                    <div class="pt-1">
                        <label class="flex items-center space-x-2.5 cursor-pointer">
                            <input
                                type="checkbox"
                                v-model="issueForm.send_email"
                                class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500"
                            />
                            <Mail class="w-4 h-4 text-slate-400" />
                            <span class="text-xs font-bold text-slate-700">
                                Wyślij wygenerowaną fakturę PDF na adres e-mail właściciela lokalu
                            </span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end space-x-3 pt-4 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeIssueModal"
                            class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer"
                        >
                            Anuluj
                        </button>

                        <button
                            type="submit"
                            :disabled="issueForm.processing || !issueForm.tenant_id"
                            class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20 cursor-pointer disabled:opacity-50"
                        >
                            {{ issueForm.processing ? 'Generowanie...' : 'Wystaw i zapisz fakturę' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>