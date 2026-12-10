<script setup>
import { ref, computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import {
    Plus, Edit2, Archive, RotateCcw, Trash2, LogIn,
    AlertTriangle, Sparkles, Search, CalendarPlus, HardDrive, MessageSquare
} from 'lucide-vue-next';

const props = defineProps({
    tenants: Array,
    modules: Array,
    stats: Object,
    currentTab: String,
});

const emit = defineEmits(['open-create', 'open-edit']);

const searchQuery = ref('');
const quickFilter = ref('all'); // 'all' | 'at_risk' | 'trial' | 'upsell'

const filteredTenants = computed(() => {
    return props.tenants.filter((t) => {
        const q = searchQuery.value.toLowerCase().trim();
        if (q) {
            const matchesText =
                (t.restaurant_name || '').toLowerCase().includes(q) ||
                (t.id || '').toLowerCase().includes(q) ||
                (t.company_name || '').toLowerCase().includes(q) ||
                (t.nip || '').includes(q) ||
                (t.email || '').toLowerCase().includes(q);
            if (!matchesText) return false;
        }

        if (quickFilter.value === 'at_risk') {
            return (t.usage && t.usage.health_score < 40) || (t.usage && t.usage.fiscal_errors_24h > 0);
        }
        if (quickFilter.value === 'trial') {
            return ['trialing', 'on_trial'].includes(t.subscription_status);
        }
        if (quickFilter.value === 'upsell') {
            return Boolean(t.usage?.upsell_suggestion);
        }

        return true;
    });
});

const getTenantMrr = (features) => {
    return features.reduce((sum, key) => {
        const mod = props.modules.find(m => m.key === key);
        return sum + (mod ? Number(mod.price_monthly) : 0);
    }, 0);
};

const getStatusBadge = (status) => {
    const maps = {
        'active': { color: 'bg-emerald-100 text-emerald-800', label: 'Aktywny' },
        'trialing': { color: 'bg-blue-100 text-blue-800', label: 'Trial' },
        'on_trial': { color: 'bg-blue-100 text-blue-800', label: 'Trial' },
        'expired': { color: 'bg-red-100 text-red-800', label: 'Wygasł' },
        'cancelled': { color: 'bg-gray-100 text-gray-800', label: 'Anulowany' },
    };
    return maps[status] || { color: 'bg-slate-100 text-slate-800', label: status };
};

const getHealthBadge = (score) => {
    if (score >= 70) return { bg: 'bg-emerald-100 text-emerald-800 border-emerald-200', bar: 'bg-emerald-500', label: 'Zdrowy' };
    if (score >= 40) return { bg: 'bg-amber-100 text-amber-800 border-amber-200', bar: 'bg-amber-500', label: 'Średni' };
    return { bg: 'bg-red-100 text-red-800 border-red-200', bar: 'bg-red-500', label: 'Ryzyko' };
};

const impersonateTenant = (id) => {
    router.post(route('central.admin.tenants.impersonate', id));
};

const extendTenant = (id, days = 7) => {
    router.post(route('central.admin.tenants.extend', id), { days }, { preserveScroll: true });
};

const archiveTenant = (id) => {
    if (confirm(`Czy na pewno chcesz przenieść tenanta '${id}' do archiwum? Będzie miał 60 dni na odnowienie subskrypcji zanim dane zostaną usunięte.`)) {
        router.put(route('central.admin.tenants.archive', id));
    }
};

const restoreTenant = (id) => {
    router.put(route('central.admin.tenants.restore', id));
};

const forceDeleteTenant = (id) => {
    if (confirm(`UWAGA! Czy na pewno chcesz BEZPOWROTNIE usunąć tenanta '${id}' wraz z jego bazą danych i plikami? Tej operacji nie można cofnąć!`)) {
        router.delete(route('central.admin.tenants.force_delete', id));
    }
};
</script>

<template>
    <div class="space-y-4 pt-3">
        <!-- PASEK FILTRÓW I WYSZUKIWANIA -->
        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <!-- Przełącznik Aktywni / Archiwum -->
                <div class="flex items-center space-x-1 bg-slate-200/70 p-1 rounded-xl">
                    <Link
                        :href="route('central.admin.dashboard', { status: 'active' })"
                        :class="[
                            'px-3.5 py-1.5 rounded-lg text-xs font-bold uppercase tracking-wider transition-all',
                            (currentTab || 'active') === 'active' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
                        ]"
                    >
                        Aktywni
                    </Link>

                    <Link
                        :href="route('central.admin.dashboard', { status: 'archived' })"
                        :class="[
                            'px-3.5 py-1.5 rounded-lg text-xs font-bold uppercase tracking-wider transition-all flex items-center space-x-1.5',
                            currentTab === 'archived' ? 'bg-red-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'
                        ]"
                    >
                        <span>Archiwum (60d)</span>
                        <span v-if="stats.archived_tenants > 0" class="px-1.5 py-0.5 text-[10px] bg-red-100 text-red-800 rounded-full font-bold">
                            {{ stats.archived_tenants }}
                        </span>
                    </Link>
                </div>

                <!-- Szybkie filtry telemetrii -->
                <div v-if="(currentTab || 'active') === 'active'" class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        @click="quickFilter = 'all'"
                        :class="quickFilter === 'all' ? 'bg-slate-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                    >
                        Wszystkie ({{ tenants.length }})
                    </button>
                    <button
                        type="button"
                        @click="quickFilter = 'at_risk'"
                        :class="quickFilter === 'at_risk' ? 'bg-red-600 text-white' : 'bg-white text-red-600 hover:bg-red-50 border border-red-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                    >
                        Zagrożone / Błędy
                    </button>
                    <button
                        type="button"
                        @click="quickFilter = 'trial'"
                        :class="quickFilter === 'trial' ? 'bg-blue-600 text-white' : 'bg-white text-blue-600 hover:bg-blue-50 border border-blue-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                    >
                        Trial 14d
                    </button>
                    <button
                        type="button"
                        @click="quickFilter = 'upsell'"
                        :class="quickFilter === 'upsell' ? 'bg-amber-500 text-slate-950' : 'bg-white text-amber-700 hover:bg-amber-50 border border-amber-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                    >
                        Szansa Upsell
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <div class="relative flex-1 sm:w-64">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        type="text"
                        v-model="searchQuery"
                        placeholder="Szukaj lokalu, NIP, e-mail..."
                        class="w-full pl-9 pr-3 py-2 border-slate-200 rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <button
                    @click="emit('open-create')"
                    class="flex items-center space-x-2 bg-slate-900 hover:bg-slate-800 text-white px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wider transition cursor-pointer shrink-0"
                >
                    <Plus class="w-4 h-4" />
                    <span>Dodaj Lokal</span>
                </button>
            </div>
        </div>

        <!-- TABELA LOKALI -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
            <table class="w-full text-left text-sm whitespace-nowrap">
                <thead class="bg-slate-50 text-slate-500 border-b border-slate-200 uppercase text-[11px] font-bold tracking-wider">
                    <tr>
                        <th class="px-5 py-3.5">Lokal / Firma</th>
                        <th class="px-5 py-3.5">Kondycja (Health)</th>
                        <th class="px-5 py-3.5">Aktywność (30d / 7d)</th>
                        <th class="px-5 py-3.5">Status / Wygasa</th>
                        <th class="px-5 py-3.5">Moduły & MRR</th>
                        <th class="px-5 py-3.5 text-right">Akcje Wsparcia</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="tenant in filteredTenants" :key="tenant.id" class="hover:bg-slate-50/90 transition">
                        <!-- LOKAL / FIRMA -->
                        <td class="px-5 py-4">
                            <div class="flex items-center space-x-2">
                                <span class="font-bold text-slate-900">{{ tenant.restaurant_name }}</span>
                                <span v-if="tenant.id === 'demo'" class="px-1.5 py-0.5 bg-indigo-100 text-indigo-700 rounded text-[10px] font-black uppercase">DEMO</span>
                            </div>
                            <div class="font-mono text-xs text-slate-500">{{ tenant.domain }}</div>
                            <div class="text-[11px] text-slate-400 mt-0.5" v-if="tenant.company_name || tenant.nip">
                                {{ tenant.company_name }} <span v-if="tenant.nip" class="font-mono">(NIP: {{ tenant.nip }})</span>
                            </div>
                        </td>

                        <!-- KONDYCJA / ONBOARDING / ALERTY -->
                        <td class="px-5 py-4">
                            <div v-if="tenant.usage" class="space-y-1.5 w-36">
                                <div class="flex items-center justify-between text-xs">
                                    <span :class="['px-2 py-0.5 rounded border text-[10px] font-bold uppercase', getHealthBadge(tenant.usage.health_score).bg]">
                                        {{ getHealthBadge(tenant.usage.health_score).label }} ({{ tenant.usage.health_score }}%)
                                    </span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :class="getHealthBadge(tenant.usage.health_score).bar"
                                        :style="{ width: `${tenant.usage.health_score}%` }"
                                    ></div>
                                </div>

                                <!-- Pasek postępu onboardingu dla Triala -->
                                <div v-if="['trialing', 'on_trial'].includes(tenant.subscription_status)" class="text-[10px] text-blue-600 font-semibold">
                                    Konfiguracja: {{ tenant.usage.onboarding_progress }}% ({{ tenant.usage.products_count }} dań)
                                </div>

                                <!-- Ostrzeżenie o błędach fiskalnych -->
                                <div v-if="tenant.usage.fiscal_errors_24h > 0" class="flex items-center space-x-1 text-[10px] font-bold text-red-600">
                                    <AlertTriangle class="w-3 h-3 shrink-0" />
                                    <span>{{ tenant.usage.fiscal_errors_24h }} błędów drukarki (24h)</span>
                                </div>
                            </div>
                            <span v-else class="text-xs text-slate-400 italic">Brak telemetrii</span>
                        </td>

                        <!-- AKTYWNOŚĆ ZAMÓWIEŃ I ZASOBY -->
                        <td class="px-5 py-4 text-xs">
                            <div v-if="tenant.usage" class="space-y-1">
                                <div class="font-bold text-slate-800">
                                    {{ tenant.usage.orders_last_30d }} zam. (30d)
                                    <span class="text-slate-400 font-normal">/ {{ tenant.usage.orders_last_7d }} (7d)</span>
                                </div>
                                <div class="text-[11px] text-slate-500 font-mono">
                                    POS: {{ tenant.usage.orders_pos_30d }} · WWW: {{ tenant.usage.orders_shop_30d }} · Pyszne: {{ tenant.usage.orders_pyszne_30d }}
                                </div>
                                <div class="flex items-center space-x-3 text-[10px] text-slate-400">
                                    <span>Ost. zam.: <strong class="text-slate-600">{{ tenant.usage.last_order_at }}</strong></span>
                                    <span class="inline-flex items-center gap-0.5"><MessageSquare class="w-2.5 h-2.5" /> {{ tenant.usage.sms_sent_month }}</span>
                                    <span class="inline-flex items-center gap-0.5"><HardDrive class="w-2.5 h-2.5" /> {{ tenant.usage.storage_mb }}MB</span>
                                </div>
                            </div>
                            <span v-else class="text-xs text-slate-400">-</span>
                        </td>

                        <!-- STATUS I DATA WYGAŚNIĘCIA -->
                        <td class="px-5 py-4">
                            <span :class="['px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase', getStatusBadge(tenant.subscription_status).color]">
                                {{ getStatusBadge(tenant.subscription_status).label }}
                            </span>
                            <div class="text-slate-600 font-mono text-xs mt-1">
                                {{ tenant.subscription_ends_at || 'Bezterminowo' }}
                            </div>
                            <div
                                v-if="tenant.days_to_expire !== null && tenant.days_to_expire <= 7 && tenant.days_to_expire >= 0"
                                class="text-[10px] font-bold text-amber-600 mt-0.5"
                            >
                                Wygasa za {{ tenant.days_to_expire }} dni!
                            </div>
                        </td>

                        <!-- MODUŁY, UPSELL I MRR -->
                        <td class="px-5 py-4">
                            <div class="font-mono font-black text-amber-600 text-sm mb-1">
                                {{ tenant.subscription_status === 'active' ? getTenantMrr(tenant.enabled_features) : 0 }} zł <span class="text-[10px] text-slate-400 font-sans font-normal">/ mies.</span>
                            </div>
                            <div class="flex flex-wrap gap-1 max-w-[220px]">
                                <span v-for="feat in tenant.enabled_features" :key="feat" class="px-1.5 py-0.5 bg-slate-100 border border-slate-200 text-slate-600 rounded text-[9px] font-bold uppercase tracking-wider">
                                    {{ modules.find(m => m.key === feat)?.name || feat }}
                                </span>
                            </div>
                            <div v-if="tenant.usage?.upsell_suggestion" class="mt-1.5 inline-flex items-center space-x-1 px-2 py-0.5 bg-amber-50 border border-amber-200 text-amber-800 rounded text-[10px] font-bold">
                                <Sparkles class="w-3 h-3 text-amber-500 shrink-0" />
                                <span class="truncate max-w-[210px]" :title="tenant.usage.upsell_suggestion">{{ tenant.usage.upsell_suggestion }}</span>
                            </div>
                        </td>

                        <!-- AKCJE -->
                        <td class="px-5 py-4 text-right">
                            <div v-if="!tenant.archived_at" class="flex items-center justify-end space-x-1.5">
                                <!-- Impersonacja -->
                                <button
                                    type="button"
                                    @click="impersonateTenant(tenant.id)"
                                    class="px-2.5 py-1.5 bg-indigo-50 hover:bg-indigo-600 text-indigo-700 hover:text-white border border-indigo-200 rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer"
                                    title="Zaloguj się bezpośrednio jako administrator tego lokalu"
                                >
                                    <LogIn class="w-3.5 h-3.5" />
                                    <span>Zaloguj</span>
                                </button>

                                <!-- Szybkie +7 dni -->
                                <button
                                    type="button"
                                    @click="extendTenant(tenant.id, 7)"
                                    class="px-2 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer"
                                    title="Przedłuż ważność konta o +7 dni"
                                >
                                    <CalendarPlus class="w-3.5 h-3.5" />
                                    <span>+7d</span>
                                </button>

                                <!-- Edycja -->
                                <button
                                    type="button"
                                    @click="emit('open-edit', tenant)"
                                    class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer"
                                    title="Pełna edycja lokalu i modułów"
                                >
                                    <Edit2 class="w-4 h-4" />
                                </button>

                                <!-- Archiwizacja -->
                                <button
                                    type="button"
                                    @click="archiveTenant(tenant.id)"
                                    class="p-2 text-amber-600 hover:bg-amber-50 rounded-lg transition cursor-pointer"
                                    title="Przenieś do archiwum (60 dni)"
                                >
                                    <Archive class="w-4 h-4" />
                                </button>
                            </div>

                            <div v-else class="flex items-center justify-end space-x-2">
                                <span class="text-xs text-slate-500 font-mono">
                                    Kasacja za: <strong class="text-amber-600 font-bold">{{ tenant.days_left_to_purge }}d</strong>
                                </span>

                                <button @click="restoreTenant(tenant.id)" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer">
                                    <RotateCcw class="w-3.5 h-3.5" />
                                    <span>Przywróć</span>
                                </button>

                                <button @click="forceDeleteTenant(tenant.id)" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer">
                                    <Trash2 class="w-3.5 h-3.5" />
                                    <span>Usuń Trwale</span>
                                </button>
                            </div>
                        </td>
                    </tr>

                    <tr v-if="filteredTenants.length === 0">
                        <td colspan="6" class="p-8 text-center text-slate-500 italic">
                            Brak lokali spełniających wybrane kryteria.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>