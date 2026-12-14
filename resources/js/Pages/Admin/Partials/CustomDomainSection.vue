<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { Globe, Copy, Check, RefreshCw, ShieldCheck, Trash2, Sparkles, ExternalLink } from 'lucide-vue-next';

const props = defineProps({
    customDomains: {
        type: Object,
        default: () => ({
            has_feature: false,
            is_demo: false,
            domains: [],
            cname_target: '',
            server_ipv4: null,
            max_domains: 3,
        }),
    },
});

const emit = defineEmits(['open-subscription']);

const copiedKey = ref(null);
const verifyingId = ref(null);
const primaryId = ref(null);
const deletingId = ref(null);

const form = useForm({
    domain: '',
});

const isDemo = computed(() => {
    if (Boolean(props.customDomains?.is_demo)) return true;
    if (typeof window !== 'undefined') {
        return window.location.hostname.toLowerCase().startsWith('demo.');
    }
    return false;
});

const domainsList = computed(() => props.customDomains?.domains ?? []);
const customCount = computed(
    () => domainsList.value.filter((d) => d.type === 'custom').length
);
const maxDomains = computed(() => props.customDomains?.max_domains ?? 3);
const canAddMore = computed(() => !isDemo.value && customCount.value < maxDomains.value);

const copyToClipboard = async (value, key) => {
    if (!value) return;
    try {
        await navigator.clipboard.writeText(value);
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = null;
        }, 2000);
    } catch (e) {
        const el = document.createElement('textarea');
        el.value = value;
        document.body.appendChild(el);
        el.select();
        document.execCommand('copy');
        document.body.removeChild(el);
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = null;
        }, 2000);
    }
};

const submitDomain = () => {
    if (isDemo.value) return;
    form.post(route('admin.settings.domains.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('domain');
        },
    });
};

const verifyDomain = (domainId) => {
    verifyingId.value = domainId;
    router.post(
        route('admin.settings.domains.verify', domainId),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                verifyingId.value = null;
            },
        }
    );
};

const setPrimaryDomain = (domain) => {
    if (isDemo.value || !domain.can_set_primary || domain.is_primary) return;
    if (
        !confirm(
            `Czy na pewno chcesz ustawić adres "${domain.domain}" jako główną domenę swojego lokalu?`
        )
    ) {
        return;
    }

    primaryId.value = domain.id;
    router.post(
        route('admin.settings.domains.set_primary', domain.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                primaryId.value = null;
            },
        }
    );
};

const deleteDomain = (domain) => {
    if (isDemo.value || domain.type === 'subdomain') return;
    if (
        !confirm(
            `Czy na pewno chcesz odpiąć własną domenę "${domain.domain}" od lokalu?`
        )
    ) {
        return;
    }

    deletingId.value = domain.id;
    router.delete(route('admin.settings.domains.destroy', domain.id), {
        preserveScroll: true,
        onFinish: () => {
            deletingId.value = null;
        },
    });
};

const dnsBadgeClass = (status) => {
    switch (status) {
        case 'verified':
            return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20';
        case 'mismatch':
            return 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20';
        case 'error':
            return 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/20';
        default:
            return 'bg-slate-500/10 text-slate-600 dark:text-slate-400 border-slate-500/20';
    }
};

const dnsStatusLabel = (status) => {
    switch (status) {
        case 'verified':
            return 'DNS Zweryfikowany';
        case 'mismatch':
            return 'Niezgodny rekord DNS';
        case 'error':
            return 'Błąd odczytu DNS';
        default:
            return 'Oczekuje na DNS';
    }
};

const sslBadgeClass = (status) => {
    switch (status) {
        case 'active':
            return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20';
        case 'expiring_soon':
            return 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20';
        case 'expired':
        case 'invalid':
            return 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/20';
        default:
            return 'bg-slate-500/10 text-slate-600 dark:text-slate-400 border-slate-500/20';
    }
};

const sslStatusLabel = (status) => {
    switch (status) {
        case 'active':
            return 'SSL Aktywny';
        case 'expiring_soon':
            return 'SSL Wygasa wkrótce';
        case 'expired':
            return 'SSL Wygasł';
        case 'invalid':
            return 'Brak / Błąd SSL';
        default:
            return 'SSL Oczekuje';
    }
};
</script>

<template>
    <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-lg overflow-hidden transition-colors">
        <!-- NAGŁÓWEK SEKCJI -->
        <div class="px-6 py-5 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-start space-x-3">
                <div class="p-2.5 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-600 dark:text-amber-500 mt-0.5">
                    <Globe class="w-5 h-5" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                            Własna Domena (White-Label URL)
                        </h2>
                        <span
                            v-if="customDomains.has_feature"
                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20"
                        >
                            Moduł aktywny ({{ customCount }}/{{ maxDomains }})
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20"
                        >
                            Dodatek Premium
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Uruchom stronę lokalu i zamawianie online pod własnym adresem internetowym (np.
                        <span class="font-mono text-slate-700 dark:text-slate-300">zamow.mojarestauracja.pl</span>).
                    </p>
                </div>
            </div>
        </div>

        <!-- PAYWALL GDY BRAK MODUŁU custom_domain -->
        <div v-if="!customDomains.has_feature" class="p-6">
            <div class="rounded-2xl bg-gradient-to-br from-slate-900 via-slate-800 to-slate-950 border border-slate-800 text-white p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                <div class="space-y-2 max-w-2xl">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-400 text-[11px] font-bold uppercase tracking-wider">
                        <Sparkles class="w-3.5 h-3.5" />
                        <span>Moduł: Własna Domena (Custom Domain)</span>
                    </div>
                    <h3 class="text-lg font-black">
                        Buduj własną markę bez subdomeny platformy
                    </h3>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Podłącz do {{ maxDomains }} własnych domen lub subdomen z automatyczną weryfikacją rekordów DNS,
                        monitorem certyfikatu SSL oraz pełną ochroną przed utratą dostępu do panelu.
                    </p>
                </div>
                <div class="shrink-0">
                    <button
                        type="button"
                        @click="emit('open-subscription')"
                        class="inline-flex items-center justify-center px-5 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 cursor-pointer"
                    >
                        Odblokuj w Subskrypcji
                    </button>
                </div>
            </div>
        </div>

        <!-- AKTYWNY KREATOR I LISTA DOMEN -->
        <div v-else class="p-6 space-y-6">
            <!-- BANER TRYBU DEMONSTRACYJNEGO -->
            <div
                v-if="isDemo"
                class="rounded-xl bg-amber-500/10 border border-amber-500/30 px-4 py-3 text-xs text-amber-800 dark:text-amber-300 flex items-center justify-between gap-3"
            >
                <span>
                    <strong>Tryb demonstracyjny (podgląd):</strong> Moduł Własna Domena jest odblokowany do wglądu, jednak podpinanie i modyfikacja domen są wyłączone na koncie demo.
                </span>
            </div>

            <!-- KROK 1: INSTRUKCJA KONFIGURACJI DNS -->
            <div class="rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 p-4 sm:p-5 space-y-4">
                <div>
                    <h3 class="text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider">
                        1. Skonfiguruj rekordy DNS u rejestratora swojej domeny
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Zaloguj się do panelu DNS (np. Cloudflare, OVH, home.pl, nazwa.pl) i dodaj jeden z poniższych rekordów:
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Opcja A: Subdomena (CNAME - Zalecana) -->
                    <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 p-4 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400 bg-amber-500/10 border border-amber-500/20 px-2 py-0.5 rounded">
                                Zalecane: Subdomena (np. zamow.twojadomena.pl)
                            </span>
                            <span class="text-[11px] font-mono font-bold text-slate-500">Typ: CNAME</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-lg px-3 py-2">
                            <div class="min-w-0">
                                <div class="text-[10px] text-slate-500 uppercase font-bold">Wartość docelowa (Target)</div>
                                <div class="text-xs font-mono font-bold text-slate-900 dark:text-white truncate">
                                    {{ customDomains.cname_target || '—' }}
                                </div>
                            </div>
                            <button
                                v-if="customDomains.cname_target"
                                type="button"
                                @click="copyToClipboard(customDomains.cname_target, 'cname')"
                                class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition cursor-pointer"
                            >
                                <Check v-if="copiedKey === 'cname'" class="w-3.5 h-3.5 text-emerald-500" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copiedKey === 'cname' ? 'Skopiowano' : 'Kopiuj' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Opcja B: Domena główna / Apex (Rekord A) -->
                    <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 p-4 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded">
                                Domena główna / Apex (np. twojadomena.pl)
                            </span>
                            <span class="text-[11px] font-mono font-bold text-slate-500">Typ: A</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-lg px-3 py-2">
                            <div class="min-w-0">
                                <div class="text-[10px] text-slate-500 uppercase font-bold">Adres IPv4 serwera</div>
                                <div class="text-xs font-mono font-bold text-slate-900 dark:text-white truncate">
                                    {{ customDomains.server_ipv4 || 'Skontaktuj się z administratorem' }}
                                </div>
                            </div>
                            <button
                                v-if="customDomains.server_ipv4"
                                type="button"
                                @click="copyToClipboard(customDomains.server_ipv4, 'ipv4')"
                                class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition cursor-pointer"
                            >
                                <Check v-if="copiedKey === 'ipv4'" class="w-3.5 h-3.5 text-emerald-500" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copiedKey === 'ipv4' ? 'Skopiowano' : 'Kopiuj' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- KROK 2: FORMULARZ DODAWANIA WŁASNEJ DOMENY -->
            <form @submit.prevent="submitDomain" class="space-y-2">
                <label class="block text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider">
                    2. Podłącz adres domeny do lokalu
                </label>
                <div class="flex flex-col sm:flex-row gap-3">
                    <input
                        v-model="form.domain"
                        type="text"
                        placeholder="np. zamow.mojarestauracja.pl"
                        :disabled="!canAddMore || form.processing"
                        class="flex-1 bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-xs font-mono text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none disabled:opacity-50"
                    />
                    <button
                        type="submit"
                        :disabled="!canAddMore || form.processing || !form.domain.trim()"
                        class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 disabled:opacity-50 text-white text-xs font-bold uppercase tracking-wider shadow-lg transition shrink-0 cursor-pointer"
                    >
                        {{ isDemo ? 'Wyłączone w Demo' : (form.processing ? 'Sprawdzanie DNS...' : 'Dodaj i zweryfikuj domenę') }}
                    </button>
                </div>
                <p v-if="form.errors.domain" class="text-xs font-bold text-red-500">
                    {{ form.errors.domain }}
                </p>
                <p v-if="!isDemo && !canAddMore" class="text-xs text-amber-600 dark:text-amber-400">
                    Osiągnięto maksymalny limit {{ maxDomains }} własnych domen dla tego lokalu.
                </p>
            </form>

            <!-- KROK 3: TABELA PODPIĘTYCH DOMEN -->
            <div class="space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                    <h3 class="text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider">
                        3. Aktywne adresy lokalu
                    </h3>
                    <span class="text-[11px] text-slate-500 dark:text-slate-400">
                        Ochrona Anti-Lockout: główną domeną może zostać tylko adres ze zweryfikowanym DNS.
                    </span>
                </div>

                <div class="overflow-x-auto border border-slate-200 dark:border-slate-800 rounded-2xl">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-100 dark:bg-slate-950 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400">
                            <tr>
                                <th class="px-4 py-3 text-left">Domena</th>
                                <th class="px-4 py-3 text-left">Status DNS</th>
                                <th class="px-4 py-3 text-left">Certyfikat SSL</th>
                                <th class="px-4 py-3 text-right">Akcje</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="dom in domainsList" :key="dom.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                                <!-- Nazwa i rola domeny -->
                                <td class="px-4 py-3.5 align-top">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a
                                            :href="'https://' + dom.domain"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 font-mono font-bold text-slate-900 dark:text-white hover:text-amber-600 dark:hover:text-amber-400"
                                        >
                                            <span>{{ dom.domain }}</span>
                                            <ExternalLink class="w-3 h-3 opacity-60" />
                                        </a>
                                        <span
                                            v-if="dom.is_primary"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-amber-500 text-slate-950"
                                        >
                                            Główna (Primary)
                                        </span>
                                        <span
                                            v-if="dom.type === 'subdomain'"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400"
                                        >
                                            Systemowa
                                        </span>
                                    </div>
                                    <p
                                        v-if="dom.last_error"
                                        class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 max-w-md"
                                    >
                                        {{ dom.last_error }}
                                    </p>
                                </td>

                                <!-- Status DNS -->
                                <td class="px-4 py-3.5 align-top">
                                    <span
                                        :class="dnsBadgeClass(dom.dns_status)"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    >
                                        {{ dnsStatusLabel(dom.dns_status) }}
                                    </span>
                                    <div v-if="dom.dns_checked_at" class="text-[10px] font-mono text-slate-400 mt-1">
                                        Sprawdzono: {{ dom.dns_checked_at }}
                                    </div>
                                </td>

                                <!-- Status SSL -->
                                <td class="px-4 py-3.5 align-top">
                                    <span
                                        :class="sslBadgeClass(dom.ssl_status)"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    >
                                        {{ sslStatusLabel(dom.ssl_status) }}
                                    </span>
                                    <div v-if="dom.ssl_expires_at" class="text-[10px] font-mono text-slate-500 dark:text-slate-400 mt-1">
                                        Ważny do: {{ dom.ssl_expires_at }}
                                        <span v-if="dom.ssl_days_remaining !== null">
                                            ({{ dom.ssl_days_remaining }} dni)
                                        </span>
                                    </div>
                                </td>

                                <!-- Akcje -->
                                <td class="px-4 py-3.5 align-top text-right">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                        <button
                                            v-if="dom.type === 'custom'"
                                            type="button"
                                            @click="verifyDomain(dom.id)"
                                            :disabled="verifyingId === dom.id"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-[11px] font-bold text-slate-700 dark:text-slate-200 disabled:opacity-50 transition cursor-pointer"
                                        >
                                            <RefreshCw :class="{ 'animate-spin': verifyingId === dom.id }" class="w-3 h-3" />
                                            <span>{{ verifyingId === dom.id ? 'Weryfikacja...' : 'Sprawdź DNS / SSL' }}</span>
                                        </button>

                                        <button
                                            v-if="!dom.is_primary"
                                            type="button"
                                            @click="setPrimaryDomain(dom)"
                                            :disabled="isDemo || !dom.can_set_primary || primaryId === dom.id"
                                            :title="
                                                isDemo
                                                    ? 'Zmiana domeny głównej jest wyłączona w trybie demo'
                                                    : (dom.can_set_primary
                                                        ? 'Ustaw jako główny adres lokalu'
                                                        : 'Wymagana pozytywna weryfikacja DNS przed ustawieniem jako główna')
                                            "
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-amber-500/30 bg-amber-500/10 hover:bg-amber-500/20 text-[11px] font-bold text-amber-700 dark:text-amber-400 disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer"
                                        >
                                            <ShieldCheck class="w-3 h-3" />
                                            <span>Ustaw jako główną</span>
                                        </button>

                                        <button
                                            v-if="dom.type === 'custom'"
                                            type="button"
                                            @click="deleteDomain(dom)"
                                            :disabled="isDemo || deletingId === dom.id"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-500/30 bg-rose-500/10 hover:bg-rose-500/20 text-[11px] font-bold text-rose-600 dark:text-rose-400 disabled:opacity-50 transition cursor-pointer"
                                        >
                                            <Trash2 class="w-3 h-3" />
                                            <span>Odepnij</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>