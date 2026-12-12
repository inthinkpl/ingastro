<script setup>
import { ref, computed } from 'vue';
import {
    History, Search, ShieldAlert, UserCheck, CreditCard,
    FileText, Mail, Settings, ChevronDown, ChevronUp, Globe
} from 'lucide-vue-next';

const props = defineProps({
    auditLogs: {
        type: Array,
        default: () => [],
    },
});

const searchQuery = ref('');
const selectedCategory = ref('all');
const expandedIds = ref([]);

const toggleExpand = (id) => {
    const idx = expandedIds.value.indexOf(id);
    if (idx === -1) {
        expandedIds.value.push(id);
    } else {
        expandedIds.value.splice(idx, 1);
    }
};

const actionMeta = (action) => {
    const map = {
        'tenant.impersonated': {
            label: 'Impersonacja lokalu',
            category: 'security',
            badgeClass: 'bg-purple-100 text-purple-800 border-purple-200',
            icon: UserCheck,
        },
        'tenant.created': {
            label: 'Utworzenie lokalu',
            category: 'tenants',
            badgeClass: 'bg-emerald-100 text-emerald-800 border-emerald-200',
            icon: ShieldAlert,
        },
        'tenant.updated': {
            label: 'Edycja lokalu / modułów',
            category: 'tenants',
            badgeClass: 'bg-blue-100 text-blue-800 border-blue-200',
            icon: CreditCard,
        },
        'tenant.subscription_extended': {
            label: 'Przedłużenie konta',
            category: 'tenants',
            badgeClass: 'bg-amber-100 text-amber-800 border-amber-200',
            icon: CreditCard,
        },
        'tenant.archived': {
            label: 'Archiwizacja lokalu',
            category: 'tenants',
            badgeClass: 'bg-orange-100 text-orange-800 border-orange-200',
            icon: ShieldAlert,
        },
        'tenant.restored': {
            label: 'Przywrócenie z archiwum',
            category: 'tenants',
            badgeClass: 'bg-emerald-100 text-emerald-800 border-emerald-200',
            icon: ShieldAlert,
        },
        'tenant.force_deleted': {
            label: 'Trwałe usunięcie',
            category: 'security',
            badgeClass: 'bg-red-100 text-red-800 border-red-200',
            icon: ShieldAlert,
        },
        'tenant.broadcast_email': {
            label: 'Masowy mailing',
            category: 'communication',
            badgeClass: 'bg-indigo-100 text-indigo-800 border-indigo-200',
            icon: Mail,
        },
        'invoice.manual_issued': {
            label: 'Ręczna faktura VAT',
            category: 'billing',
            badgeClass: 'bg-emerald-100 text-emerald-800 border-emerald-200',
            icon: FileText,
        },
        'module.updated': {
            label: 'Zmiana cennika modułu',
            category: 'billing',
            badgeClass: 'bg-amber-100 text-amber-800 border-amber-200',
            icon: Settings,
        },
        'module.created': {
            label: 'Nowy moduł SaaS',
            category: 'billing',
            badgeClass: 'bg-emerald-100 text-emerald-800 border-emerald-200',
            icon: Settings,
        },
        'email_template.updated': {
            label: 'Edycja szablonu e-mail',
            category: 'communication',
            badgeClass: 'bg-slate-100 text-slate-800 border-slate-200',
            icon: Mail,
        },
        'announcement.updated': {
            label: 'Komunikat globalny',
            category: 'communication',
            badgeClass: 'bg-amber-100 text-amber-800 border-amber-200',
            icon: Mail,
        },
        'system.stats_refreshed': {
            label: 'Przeliczenie telemetrii',
            category: 'system',
            badgeClass: 'bg-slate-100 text-slate-700 border-slate-200',
            icon: Settings,
        },
        'system.expiration_check': {
            label: 'Sprawdzenie wygaśnięć',
            category: 'system',
            badgeClass: 'bg-slate-100 text-slate-700 border-slate-200',
            icon: Settings,
        },
    };

    return map[action] || {
        label: action,
        category: 'system',
        badgeClass: 'bg-slate-100 text-slate-700 border-slate-200',
        icon: History,
    };
};

const filteredLogs = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return (props.auditLogs || []).filter((log) => {
        const meta = actionMeta(log.action);
        if (selectedCategory.value !== 'all' && meta.category !== selectedCategory.value) {
            return false;
        }

        if (!q) return true;

        return (
            String(log.summary || '').toLowerCase().includes(q) ||
            String(log.admin_email || '').toLowerCase().includes(q) ||
            String(log.target_id || '').toLowerCase().includes(q) ||
            String(log.action || '').toLowerCase().includes(q) ||
            String(log.ip_address || '').toLowerCase().includes(q)
        );
    });
});
</script>

<template>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <!-- NAGŁÓWEK I FILTRY -->
        <div class="p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center space-x-3">
                <div class="p-2.5 bg-slate-900 text-amber-400 rounded-xl">
                    <History class="w-5 h-5" />
                </div>
                <div>
                    <h2 class="text-base font-black uppercase tracking-wider text-slate-900">
                        Dziennik Audytu Super Admin HQ
                    </h2>
                    <p class="text-xs text-slate-500">
                        Rejestr bezpieczeństwa i zmian administracyjnych (ostatnie {{ auditLogs.length }} operacji)
                    </p>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <!-- KATEGORIE -->
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="cat in [
                            { key: 'all', label: 'Wszystkie' },
                            { key: 'security', label: 'Bezpieczeństwo / Impersonacja' },
                            { key: 'tenants', label: 'Lokale' },
                            { key: 'billing', label: 'Faktury i Cennik' },
                            { key: 'communication', label: 'Komunikacja' },
                        ]"
                        :key="cat.key"
                        type="button"
                        @click="selectedCategory = cat.key"
                        :class="selectedCategory === cat.key
                            ? 'bg-slate-900 text-white font-black'
                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200 font-bold'"
                        class="px-3 py-1.5 rounded-xl text-[11px] uppercase tracking-wider transition cursor-pointer"
                    >
                        {{ cat.label }}
                    </button>
                </div>

                <!-- WYSZUKIWARKA -->
                <div class="relative min-w-[230px]">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Szukaj po lokalu, adminie, IP..."
                        class="w-full pl-9 pr-3 py-2 text-xs border-slate-200 rounded-xl focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>
            </div>
        </div>

        <!-- PUSTY STAN -->
        <div v-if="filteredLogs.length === 0" class="p-12 text-center">
            <History class="w-10 h-10 text-slate-300 mx-auto mb-3" />
            <p class="text-sm font-bold text-slate-700">Brak wpisów w dzienniku audytu</p>
            <p class="text-xs text-slate-500 mt-1">
                Upewnij się, że migracja <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">php artisan migrate</code> została uruchomiona lub zmień filtry wyszukiwania.
            </p>
        </div>

        <!-- TABELA ZDARZEŃ -->
        <div v-else class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-5">Data i czas</th>
                        <th class="py-3.5 px-4">Administrator</th>
                        <th class="py-3.5 px-4">Typ operacji</th>
                        <th class="py-3.5 px-4">Opis zdarzenia</th>
                        <th class="py-3.5 px-4">Adres IP</th>
                        <th class="py-3.5 px-5 text-right">Szczegóły</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <template v-for="log in filteredLogs" :key="log.id">
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-5 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                                {{ log.created_at }}
                            </td>
                            <td class="py-3.5 px-4 font-bold text-slate-800 whitespace-nowrap">
                                {{ log.admin_email }}
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span
                                    :class="actionMeta(log.action).badgeClass"
                                    class="inline-flex items-center space-x-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-bold"
                                >
                                    <component :is="actionMeta(log.action).icon" class="w-3.5 h-3.5" />
                                    <span>{{ actionMeta(log.action).label }}</span>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-700 font-medium">
                                <span>{{ log.summary }}</span>
                                <span
                                    v-if="log.target_id"
                                    class="ml-2 inline-block px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]"
                                >
                                    {{ log.target_type }}: {{ log.target_id }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                <span class="inline-flex items-center space-x-1">
                                    <Globe class="w-3 h-3 text-slate-400" />
                                    <span>{{ log.ip_address || '—' }}</span>
                                </span>
                            </td>
                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <button
                                    v-if="log.changes"
                                    type="button"
                                    @click="toggleExpand(log.id)"
                                    class="inline-flex items-center space-x-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-800 text-[11px] font-bold transition cursor-pointer"
                                >
                                    <span>JSON</span>
                                    <ChevronUp v-if="expandedIds.includes(log.id)" class="w-3.5 h-3.5" />
                                    <ChevronDown v-else class="w-3.5 h-3.5" />
                                </button>
                                <span v-else class="text-slate-300 text-[11px]">—</span>
                            </td>
                        </tr>

                        <!-- ROZWIJANY PODGLĄD ZMIAN (DIFF / PAYLOAD) -->
                        <tr v-if="log.changes && expandedIds.includes(log.id)" class="bg-slate-900 text-slate-100">
                            <td colspan="6" class="p-4">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-amber-400 mb-1.5">
                                    Zarejestrowane parametry zmiany (przed / po)
                                </div>
                                <pre class="text-[11px] font-mono text-emerald-300 overflow-x-auto leading-relaxed">{{ JSON.stringify(log.changes, null, 2) }}</pre>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</template>