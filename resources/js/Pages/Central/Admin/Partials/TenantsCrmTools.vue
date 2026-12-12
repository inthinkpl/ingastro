<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    FileSpreadsheet, Mail, Send, X, Users, CheckSquare, Square, Search
} from 'lucide-vue-next';

const props = defineProps({
    tenants: {
        type: Array,
        default: () => [],
    },
    currentTab: {
        type: String,
        default: 'active',
    },
});

const isMailingModalOpen = ref(false);
const tenantSearch = ref('');

const prodTenants = computed(() => {
    return (props.tenants || []).filter((t) => t.id !== 'demo');
});

const filteredSelectableTenants = computed(() => {
    const q = tenantSearch.value.trim().toLowerCase();
    if (!q) return prodTenants.value;

    return prodTenants.value.filter((t) =>
        String(t.restaurant_name || '').toLowerCase().includes(q) ||
        String(t.id || '').toLowerCase().includes(q) ||
        String(t.email || '').toLowerCase().includes(q) ||
        String(t.company_name || '').toLowerCase().includes(q)
    );
});

const mailingForm = useForm({
    recipient_mode: 'all_active',
    selected_ids: [],
    subject: '',
    body: "Cześć {{admin_name}},\n\nInformujemy o nowościach w systemie InGastro dla lokalu {{restaurant_name}}.\n\nTwój panel administracyjny:\n{{login_url}}\n\nPozdrawiamy,\nZespół InGastro",
    is_test: false,
    test_email: 'kontakt@ingastro.pl',
});

const targetRecipientsCount = computed(() => {
    const list = prodTenants.value.filter((t) => Boolean(t.email));

    if (mailingForm.recipient_mode === 'all_active') {
        return list.length;
    }
    if (mailingForm.recipient_mode === 'paid') {
        return list.filter((t) => t.subscription_status === 'active').length;
    }
    if (mailingForm.recipient_mode === 'trial') {
        return list.filter((t) => ['trialing', 'on_trial'].includes(t.subscription_status)).length;
    }
    if (mailingForm.recipient_mode === 'at_risk') {
        return list.filter((t) => (t.usage?.health_score ?? 100) < 40).length;
    }
    if (mailingForm.recipient_mode === 'selected') {
        return list.filter((t) => mailingForm.selected_ids.includes(t.id)).length;
    }
    return 0;
});

const openMailingModal = () => {
    mailingForm.clearErrors();
    isMailingModalOpen.value = true;
};

const closeMailingModal = () => {
    isMailingModalOpen.value = false;
};

const toggleTenantSelection = (id) => {
    const idx = mailingForm.selected_ids.indexOf(id);
    if (idx === -1) {
        mailingForm.selected_ids.push(id);
    } else {
        mailingForm.selected_ids.splice(idx, 1);
    }
};

const selectAllFiltered = () => {
    const ids = filteredSelectableTenants.value.map((t) => t.id);
    mailingForm.selected_ids = Array.from(new Set([...mailingForm.selected_ids, ...ids]));
};

const clearSelection = () => {
    mailingForm.selected_ids = [];
};

const insertVariable = (varName) => {
    mailingForm.body += ` {{${varName}}}`;
};

const sendTest = () => {
    mailingForm.is_test = true;
    mailingForm.post(route('central.admin.tenants.broadcast_email', {}, false), {
        preserveScroll: true,
    });
};

const sendBroadcast = () => {
    if (targetRecipientsCount.value === 0) return;

    if (!confirm(`Czy na pewno chcesz wysłać tę wiadomość e-mail do ${targetRecipientsCount.value} lokali?`)) {
        return;
    }

    mailingForm.is_test = false;
    mailingForm.post(route('central.admin.tenants.broadcast_email', {}, false), {
        preserveScroll: true,
        onSuccess: () => {
            closeMailingModal();
        },
    });
};

const exportTenantsCsv = () => {
    const headers = [
        'ID (Subdomena)',
        'Domena',
        'Nazwa Restauracji',
        'Status Subskrypcji',
        'Ważna do',
        'Właściciel / Admin',
        'E-mail',
        'Telefon',
        'Nazwa Firmy',
        'NIP',
        'Ulica i numer',
        'Kod pocztowy',
        'Miasto',
        'Aktywne Moduły',
        'Zamówienia (30d)',
        'Obrót GMV 30d (PLN)',
        'Health Score',
        'Data utworzenia',
    ];

    const escapeCell = (val) => {
        const str = String(val ?? '').replace(/"/g, '""');
        return `"${str}"`;
    };

    const rows = prodTenants.value.map((t) => [
        t.id,
        t.domain || '',
        t.restaurant_name || '',
        t.subscription_status || '',
        t.subscription_ends_at || '',
        t.admin_name || '',
        t.email || '',
        t.phone || '',
        t.company_name || '',
        t.nip || '',
        t.address || '',
        t.postal_code || '',
        t.city || '',
        Array.isArray(t.enabled_features) ? t.enabled_features.join(', ') : '',
        t.usage?.orders_last_30d ?? 0,
        Number(t.usage?.gmv_last_30d ?? 0).toFixed(2).replace('.', ','),
        t.usage?.health_score ?? '',
        t.created_at || '',
    ]);

    const csvContent =
        '\uFEFF' +
        [headers.map(escapeCell).join(';'), ...rows.map((r) => r.map(escapeCell).join(';'))].join('\r\n');

    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    const dateStamp = new Date().toISOString().slice(0, 10);

    link.href = url;
    link.setAttribute('download', `baza_lokali_ingastro_${props.currentTab}_${dateStamp}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
};
</script>

<template>
    <div class="bg-white rounded-2xl border border-slate-200 px-5 py-3.5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center space-x-2.5">
            <div class="p-2 rounded-xl bg-slate-100 text-slate-700">
                <Users class="w-4 h-4" />
            </div>
            <div>
                <div class="text-xs font-black uppercase tracking-wider text-slate-800">
                    Narzędzia CRM & Komunikacja z Lokalami
                </div>
                <div class="text-[11px] text-slate-500">
                    Eksportuj bazę kontaktową do CSV lub wyślij zbiorczą wiadomość e-mail do wybranych restauracji
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <button
                type="button"
                @click="exportTenantsCsv"
                :disabled="prodTenants.length === 0"
                class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 hover:border-slate-300 text-slate-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-40"
            >
                <FileSpreadsheet class="w-4 h-4 text-emerald-600" />
                <span>Eksport bazy CSV ({{ prodTenants.length }})</span>
            </button>

            <button
                v-if="currentTab === 'active'"
                type="button"
                @click="openMailingModal"
                :disabled="prodTenants.length === 0"
                class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-amber-500 text-white hover:text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-40"
            >
                <Mail class="w-4 h-4" />
                <span>Masowy Mailing</span>
            </button>
        </div>
    </div>

    <!-- MODAL MASOWEJ WYSYŁKI E-MAIL (MAILING HQ) -->
    <div
        v-if="isMailingModalOpen"
        class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
    >
        <div class="bg-white rounded-2xl border border-slate-200 w-full max-w-4xl shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div class="flex items-center space-x-2.5">
                    <div class="p-2 bg-amber-500/15 text-amber-600 rounded-xl">
                        <Mail class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                            Masowa wysyłka wiadomości e-mail (Mailing HQ)
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Spersonalizowana wiadomość do właścicieli lokali gastronomicznych
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="closeMailingModal"
                    class="text-slate-400 hover:text-slate-600 p-1 rounded-lg transition cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="flex flex-col lg:flex-row overflow-hidden flex-1">
                <!-- LEWA KOLUMNA: TREŚĆ WIADOMOŚCI -->
                <form @submit.prevent="sendBroadcast" class="flex-1 p-6 space-y-4 overflow-y-auto border-b lg:border-b-0 lg:border-r border-slate-100">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1.5">Grupa odbiorców</label>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <button
                                type="button"
                                @click="mailingForm.recipient_mode = 'all_active'"
                                :class="mailingForm.recipient_mode === 'all_active' ? 'bg-amber-500 text-slate-950 border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="px-3 py-2 rounded-xl border text-xs transition cursor-pointer text-left"
                            >
                                Wszystkie aktywne
                            </button>
                            <button
                                type="button"
                                @click="mailingForm.recipient_mode = 'paid'"
                                :class="mailingForm.recipient_mode === 'paid' ? 'bg-amber-500 text-slate-950 border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="px-3 py-2 rounded-xl border text-xs transition cursor-pointer text-left"
                            >
                                Tylko płatne (Active)
                            </button>
                            <button
                                type="button"
                                @click="mailingForm.recipient_mode = 'trial'"
                                :class="mailingForm.recipient_mode === 'trial' ? 'bg-amber-500 text-slate-950 border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="px-3 py-2 rounded-xl border text-xs transition cursor-pointer text-left"
                            >
                                Tylko Trial
                            </button>
                            <button
                                type="button"
                                @click="mailingForm.recipient_mode = 'at_risk'"
                                :class="mailingForm.recipient_mode === 'at_risk' ? 'bg-red-600 text-white border-red-600 font-black' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="px-3 py-2 rounded-xl border text-xs transition cursor-pointer text-left"
                            >
                                Zagrożone (Churn)
                            </button>
                            <button
                                type="button"
                                @click="mailingForm.recipient_mode = 'selected'"
                                :class="mailingForm.recipient_mode === 'selected' ? 'bg-slate-900 text-white border-slate-900 font-black' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="px-3 py-2 rounded-xl border text-xs transition cursor-pointer text-left col-span-2 sm:col-span-2"
                            >
                                Wybrane ręcznie ({{ mailingForm.selected_ids.length }})
                            </button>
                        </div>
                    </div>

                    <!-- LISTA WYBORU RĘCZNEGO -->
                    <div v-if="mailingForm.recipient_mode === 'selected'" class="bg-slate-50 rounded-xl border border-slate-200 p-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="relative flex-1">
                                <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    v-model="tenantSearch"
                                    type="text"
                                    placeholder="Filtruj lokale..."
                                    class="w-full pl-8 pr-3 py-1.5 text-xs border-slate-200 rounded-lg focus:ring-amber-500 focus:border-amber-500"
                                />
                            </div>
                            <button type="button" @click="selectAllFiltered" class="text-[11px] font-bold text-amber-700 hover:underline cursor-pointer">
                                Zaznacz wszystkie
                            </button>
                            <button type="button" @click="clearSelection" class="text-[11px] font-bold text-slate-500 hover:underline cursor-pointer">
                                Wyczyść
                            </button>
                        </div>

                        <div class="max-h-40 overflow-y-auto divide-y divide-slate-200/70 bg-white rounded-lg border border-slate-200">
                            <div
                                v-for="t in filteredSelectableTenants"
                                :key="t.id"
                                @click="toggleTenantSelection(t.id)"
                                class="px-3 py-2 flex items-center justify-between text-xs hover:bg-amber-50/60 cursor-pointer"
                            >
                                <div class="flex items-center space-x-2 min-w-0">
                                    <CheckSquare v-if="mailingForm.selected_ids.includes(t.id)" class="w-4 h-4 text-amber-600 shrink-0" />
                                    <Square v-else class="w-4 h-4 text-slate-300 shrink-0" />
                                    <span class="font-bold text-slate-800 truncate">{{ t.restaurant_name }}</span>
                                    <span class="text-slate-400 font-mono text-[11px]">({{ t.id }})</span>
                                </div>
                                <span class="font-mono text-[11px] text-slate-500 truncate ml-2">{{ t.email || 'brak e-mail' }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Temat wiadomości</label>
                        <input
                            v-model="mailingForm.subject"
                            type="text"
                            required
                            placeholder="np. Nowa funkcja w InGastro — {{restaurant_name}}"
                            class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        />
                        <p v-if="mailingForm.errors.subject" class="text-xs text-red-600 mt-1">{{ mailingForm.errors.subject }}</p>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold uppercase text-slate-500">Treść wiadomości (tekst lub HTML)</label>
                            <span class="text-[11px] font-bold text-emerald-700">
                                Odbiorców z e-mailem: {{ targetRecipientsCount }}
                            </span>
                        </div>
                        <textarea
                            v-model="mailingForm.body"
                            rows="8"
                            required
                            class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500"
                        ></textarea>
                        <p v-if="mailingForm.errors.body" class="text-xs text-red-600 mt-1">{{ mailingForm.errors.body }}</p>
                    </div>

                    <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeMailingModal"
                            class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer"
                        >
                            Anuluj
                        </button>

                        <button
                            type="submit"
                            :disabled="mailingForm.processing || targetRecipientsCount === 0"
                            class="inline-flex items-center space-x-1.5 px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20 cursor-pointer disabled:opacity-50"
                        >
                            <Send class="w-3.5 h-3.5" />
                            <span>
                                {{ mailingForm.processing && !mailingForm.is_test ? 'Wysyłanie...' : `Wyślij do ${targetRecipientsCount} lokali` }}
                            </span>
                        </button>
                    </div>
                </form>

                <!-- PRAWA KOLUMNA: ZMIENNE I WYSYŁKA TESTOWA -->
                <div class="w-full lg:w-72 bg-slate-50 p-6 overflow-y-auto space-y-6 shrink-0">
                    <div>
                        <h4 class="text-xs font-bold uppercase text-slate-500 mb-2.5 border-b border-slate-200 pb-2">
                            Wstaw zmienną (kliknij)
                        </h4>
                        <div class="space-y-2">
                            <button
                                v-for="(desc, key) in {
                                    admin_name: 'Imię właściciela lokalu',
                                    restaurant_name: 'Nazwa restauracji',
                                    company_name: 'Pełna nazwa firmy',
                                    nip: 'NIP firmy',
                                    login_url: 'Link logowania do lokalu',
                                    expires_at: 'Data ważności konta'
                                }"
                                :key="key"
                                type="button"
                                @click="insertVariable(key)"
                                class="w-full text-left p-2 rounded-lg bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 transition cursor-pointer"
                            >
                                <code class="text-xs font-mono font-bold text-amber-700">{{ `\{\{${key}\}\}` }}</code>
                                <span class="block text-[11px] text-slate-500 mt-0.5">{{ desc }}</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold uppercase text-slate-500 mb-2.5 border-b border-slate-200 pb-2">
                            Test przed wysyłką
                        </h4>
                        <div class="space-y-2.5">
                            <input
                                v-model="mailingForm.test_email"
                                type="email"
                                placeholder="Twój adres e-mail"
                                class="w-full border-slate-200 rounded-xl text-xs focus:ring-amber-500 focus:border-amber-500"
                            />
                            <button
                                type="button"
                                @click="sendTest"
                                :disabled="mailingForm.processing || !mailingForm.test_email"
                                class="w-full py-2 px-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                            >
                                {{ mailingForm.processing && mailingForm.is_test ? 'Wysyłanie testu...' : 'Wyślij test na e-mail' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>