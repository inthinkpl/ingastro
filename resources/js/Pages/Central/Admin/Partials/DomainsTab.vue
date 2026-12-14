<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    Globe, ShieldCheck, ShieldAlert, RefreshCw, Plus, Trash2,
    Star, Copy, Check, ExternalLink, Search, Info, AlertTriangle, Server
} from 'lucide-vue-next';

const props = defineProps({
    domains: {
        type: Array,
        default: () => [],
    },
    tenants: {
        type: Array,
        default: () => [],
    },
    domainConfig: {
        type: Object,
        default: () => ({ central_host: 'ingastro.pl', server_ipv4: null }),
    },
});

const searchQuery = ref('');
const filterType = ref('all'); // all | custom | subdomain | issues
const verifyingId = ref(null);
const verifyingAll = ref(false);
const copiedText = ref('');
const selectedGuideId = ref(null);

const availableTenants = computed(() =>
    (props.tenants || []).filter((t) => t.id !== 'demo')
);

const addForm = useForm({
    tenant_id: availableTenants.value[0]?.id || '',
    domain: '',
    is_primary: false,
});

const selectedTenantObj = computed(() =>
    availableTenants.value.find((t) => t.id === addForm.tenant_id) || null
);

const normalizedPreviewDomain = computed(() => {
    return (addForm.domain || '')
        .toLowerCase()
        .trim()
        .replace(/^https?:\/\//i, '')
        .split('/')[0]
        .split(':')[0]
        .replace(/\.+$/, '');
});

const previewSubdomainHost = computed(() => {
    if (!normalizedPreviewDomain.value) return 'zamow';
    const parts = normalizedPreviewDomain.value.split('.');
    return parts.length > 2 ? parts[0] : 'zamow';
});

const statsSummary = computed(() => {
    const all = props.domains || [];
    const custom = all.filter((d) => d.type === 'custom');
    const verified = all.filter(
        (d) => d.dns_status === 'verified' && ['active', 'expiring'].includes(d.ssl_status)
    );
    const issues = all.filter(
        (d) => d.dns_status !== 'verified' || !['active', 'expiring'].includes(d.ssl_status)
    );

    return {
        total: all.length,
        customCount: custom.length,
        verifiedCount: verified.length,
        issuesCount: issues.length,
    };
});

const filteredDomains = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();

    return (props.domains || []).filter((item) => {
        if (filterType.value === 'custom' && item.type !== 'custom') return false;
        if (filterType.value === 'subdomain' && item.type !== 'subdomain') return false;
        if (
            filterType.value === 'issues' &&
            item.dns_status === 'verified' &&
            ['active', 'expiring'].includes(item.ssl_status)
        ) {
            return false;
        }

        if (!q) return true;

        return (
            (item.domain || '').toLowerCase().includes(q) ||
            (item.tenant_id || '').toLowerCase().includes(q) ||
            (item.company_name || '').toLowerCase().includes(q)
        );
    });
});

const copyValue = async (text) => {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        copiedText.value = text;
        setTimeout(() => {
            if (copiedText.value === text) copiedText.value = '';
        }, 2000);
    } catch (e) {
        // Ignoruj brak dostępu do schowka
    }
};

const submitAddDomain = () => {
    addForm.post(route('central.admin.domains.store'), {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset('domain', 'is_primary');
        },
    });
};

const verifySingleDomain = (domainItem) => {
    verifyingId.value = domainItem.id;
    router.post(
        route('central.admin.domains.verify', domainItem.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                verifyingId.value = null;
            },
        }
    );
};

const verifyAll = () => {
    verifyingAll.value = true;
    router.post(
        route('central.admin.domains.verify_all'),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                verifyingAll.value = false;
            },
        }
    );
};

const setPrimary = (domainItem) => {
    router.patch(
        route('central.admin.domains.primary', domainItem.id),
        {},
        { preserveScroll: true }
    );
};

const removeDomain = (domainItem) => {
    if (!confirm(`Czy na pewno chcesz odpiąć własną domenę ${domainItem.domain} od lokalu ${domainItem.tenant_id}?`)) {
        return;
    }
    router.delete(route('central.admin.domains.destroy', domainItem.id), {
        preserveScroll: true,
    });
};

const dnsBadgeClass = (status) => {
    switch (status) {
        case 'verified':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'mismatch':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'error':
            return 'bg-red-50 text-red-700 border-red-200';
        default:
            return 'bg-slate-100 text-slate-600 border-slate-200';
    }
};

const dnsLabel = (status) => {
    switch (status) {
        case 'verified':
            return 'DNS Zweryfikowany';
        case 'mismatch':
            return 'Niezgodny cel DNS';
        case 'error':
            return 'Błąd DNS';
        default:
            return 'Oczekuje na DNS';
    }
};

const sslBadgeClass = (status) => {
    switch (status) {
        case 'active':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'expiring':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'error':
            return 'bg-red-50 text-red-700 border-red-200';
        default:
            return 'bg-slate-100 text-slate-600 border-slate-200';
    }
};

const sslLabel = (status) => {
    switch (status) {
        case 'active':
            return 'SSL Aktywny';
        case 'expiring':
            return 'SSL Wygasa wkrótce';
        case 'error':
            return 'Błąd SSL';
        default:
            return 'Brak SSL / Oczekuje';
    }
};
</script>

<template>
    <div class="space-y-6">
        <!-- GÓRNE METRYKI DOMEN & SSL -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-blue-50 text-blue-600 rounded-xl">
                    <Globe class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Wszystkie domeny</div>
                    <div class="text-2xl font-black font-mono text-slate-900">{{ statsSummary.total }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5 font-mono">{{ domainConfig.central_host }}</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-amber-50 text-amber-600 rounded-xl">
                    <Star class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Domeny własne</div>
                    <div class="text-2xl font-black font-mono text-amber-600">{{ statsSummary.customCount }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Custom Domains lokali</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-emerald-50 text-emerald-600 rounded-xl">
                    <ShieldCheck class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">DNS & SSL Aktywne</div>
                    <div class="text-2xl font-black font-mono text-emerald-600">{{ statsSummary.verifiedCount }}</div>
                    <div class="text-[11px] text-emerald-600 font-semibold mt-0.5">Certyfikat HTTPS poprawny</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div
                    class="p-3.5 rounded-xl"
                    :class="statsSummary.issuesCount > 0 ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-500'"
                >
                    <ShieldAlert class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Wymagające uwagi</div>
                    <div
                        class="text-2xl font-black font-mono"
                        :class="statsSummary.issuesCount > 0 ? 'text-red-600' : 'text-slate-900'"
                    >
                        {{ statsSummary.issuesCount }}
                    </div>
                    <button
                        type="button"
                        @click="verifyAll"
                        :disabled="verifyingAll"
                        class="text-[11px] font-bold text-amber-600 hover:text-amber-700 mt-0.5 cursor-pointer disabled:opacity-50"
                    >
                        {{ verifyingAll ? 'Skanowanie DNS/SSL...' : 'Uruchom audyt wszystkich →' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- FORMULARZ DODAWANIA WŁASNEJ DOMENY -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-black text-slate-900">Przypisz własną domenę lokalu (Custom Domain)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Podepnij własną domenę lub subdomenę restauracji (np. <span class="font-mono font-semibold text-slate-700">zamow.restauracja.pl</span>). System automatycznie zweryfikuje rekordy DNS i certyfikat SSL.
                    </p>
                </div>

                <div
                    v-if="domainConfig.server_ipv4"
                    class="inline-flex items-center space-x-2 px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs"
                >
                    <Server class="w-3.5 h-3.5 text-slate-500" />
                    <span class="text-slate-500 font-semibold">IP serwera (rekord A):</span>
                    <code class="font-mono font-bold text-slate-900">{{ domainConfig.server_ipv4 }}</code>
                    <button
                        type="button"
                        @click="copyValue(domainConfig.server_ipv4)"
                        class="p-1 text-slate-500 hover:text-amber-600 cursor-pointer"
                        title="Kopiuj IP serwera"
                    >
                        <Check v-if="copiedText === domainConfig.server_ipv4" class="w-3.5 h-3.5 text-emerald-600" />
                        <Copy v-else class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <form @submit.prevent="submitAddDomain" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-4">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Wybierz lokal
                    </label>
                    <select
                        v-model="addForm.tenant_id"
                        class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-medium text-slate-800 focus:border-amber-500 focus:ring-amber-500"
                        required
                    >
                        <option v-for="t in availableTenants" :key="t.id" :value="t.id">
                            {{ t.restaurant_name || t.company_name || t.id }} ({{ t.id }})
                        </option>
                    </select>
                </div>

                <div class="md:col-span-5">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Adres domeny własnej
                    </label>
                    <input
                        v-model="addForm.domain"
                        type="text"
                        placeholder="np. zamow.pizzeriaroma.pl"
                        class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-mono text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                        required
                    />
                    <p v-if="addForm.errors.domain" class="text-xs text-red-600 font-semibold mt-1">
                        {{ addForm.errors.domain }}
                    </p>
                </div>

                <div class="md:col-span-3 flex items-center justify-between gap-3">
                    <label class="inline-flex items-center space-x-2 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                        <input
                            v-model="addForm.is_primary"
                            type="checkbox"
                            class="rounded border-slate-300 text-amber-500 focus:ring-amber-500"
                        />
                        <span>Domena główna</span>
                    </label>

                    <button
                        type="submit"
                        :disabled="addForm.processing || !addForm.tenant_id"
                        class="inline-flex items-center space-x-1.5 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50 whitespace-nowrap"
                    >
                        <Plus class="w-4 h-4" />
                        <span>{{ addForm.processing ? 'Dodawanie...' : 'Dodaj domenę' }}</span>
                    </button>
                </div>
            </form>

            <!-- INSTRUKCJA KONFIGURACJI DNS DO SKOPIOWANIA DLA WŁAŚCICIELA LOKALU -->
            <div v-if="selectedTenantObj" class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2.5">
                <div class="font-bold text-slate-800 flex items-center space-x-1.5">
                    <Info class="w-4 h-4 text-amber-500 shrink-0" />
                    <span>
                        Konfiguracja DNS u rejestratora domeny dla lokalu
                        <span class="text-amber-600">{{ selectedTenantObj.restaurant_name || selectedTenantObj.id }}</span>:
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="bg-white p-3 rounded-xl border border-slate-200">
                        <div class="text-[10px] font-black uppercase tracking-wider text-amber-600">
                            Wariant A (Zalecany dla subdomeny, np. zamow.domena.pl)
                        </div>
                        <div class="mt-1.5 font-mono text-[11px] text-slate-700 space-y-1">
                            <div>Typ: <strong class="text-slate-900">CNAME</strong> · Nazwa/Host: <strong class="text-slate-900">{{ previewSubdomainHost }}</strong></div>
                            <div class="flex items-center justify-between gap-2">
                                <span>Wartość: <strong class="text-emerald-700">{{ selectedTenantObj.system_subdomain }}</strong></span>
                                <button
                                    type="button"
                                    @click="copyValue(selectedTenantObj.system_subdomain)"
                                    class="inline-flex items-center space-x-1 px-2 py-0.5 rounded bg-slate-100 hover:bg-amber-100 text-slate-700 font-sans font-bold text-[10px] cursor-pointer"
                                >
                                    <Check v-if="copiedText === selectedTenantObj.system_subdomain" class="w-3 h-3 text-emerald-600" />
                                    <Copy v-else class="w-3 h-3" />
                                    <span>{{ copiedText === selectedTenantObj.system_subdomain ? 'Skopiowano' : 'Kopiuj' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white p-3 rounded-xl border border-slate-200">
                        <div class="text-[10px] font-black uppercase tracking-wider text-blue-600">
                            Wariant B (Dla domeny głównej Apex, np. domena.pl)
                        </div>
                        <div class="mt-1.5 font-mono text-[11px] text-slate-700 space-y-1">
                            <div>Typ: <strong class="text-slate-900">A</strong> · Nazwa/Host: <strong class="text-slate-900">@</strong></div>
                            <div class="flex items-center justify-between gap-2">
                                <span>Wartość: <strong class="text-emerald-700">{{ domainConfig.server_ipv4 || 'Adres IP serwera SaaS' }}</strong></span>
                                <button
                                    v-if="domainConfig.server_ipv4"
                                    type="button"
                                    @click="copyValue(domainConfig.server_ipv4)"
                                    class="inline-flex items-center space-x-1 px-2 py-0.5 rounded bg-slate-100 hover:bg-amber-100 text-slate-700 font-sans font-bold text-[10px] cursor-pointer"
                                >
                                    <Check v-if="copiedText === domainConfig.server_ipv4" class="w-3 h-3 text-emerald-600" />
                                    <Copy v-else class="w-3 h-3" />
                                    <span>{{ copiedText === domainConfig.server_ipv4 ? 'Skopiowano' : 'Kopiuj' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- FILTRY I PRZYCISK ZBIORCZEGO TESTU -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="filterType = 'all'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="filterType === 'all' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                >
                    Wszystkie ({{ statsSummary.total }})
                </button>
                <button
                    type="button"
                    @click="filterType = 'custom'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="filterType === 'custom' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                >
                    Własne ({{ statsSummary.customCount }})
                </button>
                <button
                    type="button"
                    @click="filterType = 'subdomain'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="filterType === 'subdomain' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                >
                    Systemowe ({{ statsSummary.total - statsSummary.customCount }})
                </button>
                <button
                    type="button"
                    @click="filterType = 'issues'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="filterType === 'issues' ? 'bg-red-600 text-white border-red-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                >
                    Ostrzeżenia ({{ statsSummary.issuesCount }})
                </button>
            </div>

            <div class="flex items-center gap-2.5">
                <div class="relative">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Szukaj domeny lub lokalu..."
                        class="pl-9 pr-3 py-2 rounded-xl border-slate-200 bg-white text-xs text-slate-800 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                    />
                </div>

                <button
                    type="button"
                    @click="verifyAll"
                    :disabled="verifyingAll"
                    class="inline-flex items-center space-x-2 px-4 py-2 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 text-slate-700 hover:text-amber-700 text-xs font-bold uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50 whitespace-nowrap"
                >
                    <RefreshCw class="w-3.5 h-3.5 text-amber-500" :class="{ 'animate-spin': verifyingAll }" />
                    <span>{{ verifyingAll ? 'Skanowanie...' : 'Testuj wszystkie DNS & SSL' }}</span>
                </button>
            </div>
        </div>

        <!-- TABELA DOMEN -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5 text-left">Domena & Typ</th>
                            <th class="px-5 py-3.5 text-left">Lokal (Tenant)</th>
                            <th class="px-5 py-3.5 text-left">Status DNS & Rekordy</th>
                            <th class="px-5 py-3.5 text-left">Certyfikat SSL / TLS</th>
                            <th class="px-5 py-3.5 text-right">Akcje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="filteredDomains.length === 0">
                            <td colspan="5" class="px-5 py-10 text-center text-xs text-slate-400 font-medium">
                                Brak domen spełniających wybrane kryteria filtrowania.
                            </td>
                        </tr>

                        <tr
                            v-for="item in filteredDomains"
                            :key="item.id"
                            class="hover:bg-slate-50/80 transition"
                        >
                            <!-- DOMENA -->
                            <td class="px-5 py-4 align-top">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <a
                                        :href="'https://' + item.domain"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center space-x-1 font-mono font-bold text-slate-900 hover:text-amber-600 transition"
                                    >
                                        <span>{{ item.domain }}</span>
                                        <ExternalLink class="w-3.5 h-3.5 text-slate-400" />
                                    </a>

                                    <span
                                        v-if="item.is_primary"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-800 border border-amber-300"
                                    >
                                        Główna
                                    </span>

                                    <span
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                        :class="item.type === 'custom'
                                            ? 'bg-purple-50 text-purple-700 border-purple-200'
                                            : 'bg-slate-100 text-slate-600 border-slate-200'"
                                    >
                                        {{ item.type === 'custom' ? 'Custom Domain' : 'Subdomena' }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-1 font-mono">
                                    Dodano: {{ item.created_at }}
                                    <span v-if="item.dns_checked_at"> · Test: {{ item.dns_checked_at }}</span>
                                </div>
                            </td>

                            <!-- LOKAL -->
                            <td class="px-5 py-4 align-top">
                                <div class="font-bold text-slate-800 text-xs">{{ item.company_name }}</div>
                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">{{ item.tenant_id }}</div>
                            </td>

                            <!-- DNS -->
                            <td class="px-5 py-4 align-top">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                    :class="dnsBadgeClass(item.dns_status)"
                                >
                                    {{ dnsLabel(item.dns_status) }}
                                </span>

                                <div class="mt-1.5 text-[11px] font-mono text-slate-500 space-y-0.5">
                                    <div v-if="item.dns_records?.cname?.length">
                                        CNAME: <span class="text-slate-800 font-semibold">{{ item.dns_records.cname.join(', ') }}</span>
                                    </div>
                                    <div v-if="item.dns_records?.a?.length">
                                        A: <span class="text-slate-800 font-semibold">{{ item.dns_records.a.join(', ') }}</span>
                                    </div>
                                    <div v-if="item.type === 'custom' && item.dns_status !== 'verified'" class="text-amber-700">
                                        Cel CNAME: {{ item.cname_target }}
                                    </div>
                                </div>

                                <div
                                    v-if="item.last_error"
                                    class="mt-1.5 flex items-start space-x-1 text-[11px] text-red-600 max-w-xs leading-snug"
                                >
                                    <AlertTriangle class="w-3.5 h-3.5 shrink-0 mt-0.5" />
                                    <span>{{ item.last_error }}</span>
                                </div>
                            </td>

                            <!-- SSL -->
                            <td class="px-5 py-4 align-top">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                    :class="sslBadgeClass(item.ssl_status)"
                                >
                                    {{ sslLabel(item.ssl_status) }}
                                </span>

                                <div v-if="item.ssl_issuer" class="mt-1.5 text-[11px] text-slate-600">
                                    Wystawca: <strong class="text-slate-800">{{ item.ssl_issuer }}</strong>
                                </div>
                                <div v-if="item.ssl_expires_at" class="text-[11px] font-mono text-slate-500">
                                    Ważny do: {{ item.ssl_expires_at }}
                                    <span v-if="item.ssl_days_remaining !== null">
                                        ({{ item.ssl_days_remaining }} dni)
                                    </span>
                                </div>
                            </td>

                            <!-- AKCJE -->
                            <td class="px-5 py-4 align-top text-right">
                                <div class="inline-flex flex-wrap justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="verifySingleDomain(item)"
                                        :disabled="verifyingId === item.id"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                    >
                                        <RefreshCw class="w-3 h-3" :class="{ 'animate-spin': verifyingId === item.id }" />
                                        <span>{{ verifyingId === item.id ? 'Test...' : 'Testuj DNS & SSL' }}</span>
                                    </button>

                                    <button
                                        v-if="item.type === 'custom'"
                                        type="button"
                                        @click="selectedGuideId = selectedGuideId === item.id ? null : item.id"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                    >
                                        DNS Info
                                    </button>

                                    <button
                                        v-if="!item.is_primary"
                                        type="button"
                                        @click="setPrimary(item)"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                    >
                                        Ustaw główną
                                    </button>

                                    <button
                                        v-if="item.type === 'custom'"
                                        type="button"
                                        @click="removeDomain(item)"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-bold transition cursor-pointer"
                                        title="Odepnij własną domenę"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>

                                <!-- ROZWIJANA INSTRUKCJA DNS -->
                                <div
                                    v-if="selectedGuideId === item.id"
                                    class="mt-2 text-left bg-slate-50 border border-slate-200 rounded-xl p-3 text-[11px] text-slate-700 max-w-xs ml-auto space-y-1"
                                >
                                    <div class="font-bold text-slate-900">Wymagane rekordy DNS:</div>
                                    <div class="font-mono">
                                        CNAME → <strong class="text-emerald-700">{{ item.cname_target }}</strong>
                                    </div>
                                    <div v-if="domainConfig.server_ipv4" class="font-mono">
                                        lub A → <strong class="text-emerald-700">{{ domainConfig.server_ipv4 }}</strong>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>