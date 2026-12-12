<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    FileText, Download, Search, CheckCircle2, Clock, Receipt,
    Plus, FileSpreadsheet, X, Mail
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
});

const searchQuery = ref('');
const selectedMonth = ref('all');
const isIssueModalOpen = ref(false);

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
    return Array.from(set).sort().reverse();
});

const filteredInvoices = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return props.invoices.filter((inv) => {
        if (selectedMonth.value !== 'all' && inv.month_key !== selectedMonth.value) {
            return false;
        }
        if (!q) return true;

        return (
            String(inv.number || '').toLowerCase().includes(q) ||
            String(inv.company_name || '').toLowerCase().includes(q) ||
            String(inv.nip || '').toLowerCase().includes(q) ||
            String(inv.tenant_id || '').toLowerCase().includes(q) ||
            String(inv.description || '').toLowerCase().includes(q)
        );
    });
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

const exportCsv = () => {
    const headers = [
        'Numer Faktury',
        'Data wystawienia',
        'Nabywca',
        'NIP',
        'Lokal (ID)',
        'Tytuł / Opis',
        'Netto (PLN)',
        'VAT (PLN)',
        'Brutto (PLN)',
        'Status',
    ];

    const escapeCell = (val) => {
        const str = String(val ?? '').replace(/"/g, '""');
        return `"${str}"`;
    };

    const rows = filteredInvoices.value.map((inv) => [
        inv.number,
        inv.issued_at || '',
        inv.company_name || '',
        inv.nip || '',
        inv.tenant_id || '',
        inv.description || '',
        Number(inv.amount_net || 0).toFixed(2).replace('.', ','),
        Number(inv.amount_vat || 0).toFixed(2).replace('.', ','),
        Number(inv.amount_gross || 0).toFixed(2).replace('.', ','),
        inv.status === 'paid' ? 'Opłacona' : inv.status,
    ]);

    const csvContent =
        '\uFEFF' +
        [headers.map(escapeCell).join(';'), ...rows.map((r) => r.map(escapeCell).join(';'))].join('\r\n');

    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    const periodSuffix = selectedMonth.value === 'all' ? 'wszystkie' : selectedMonth.value;

    link.href = url;
    link.setAttribute('download', `rejestr_faktury_vat_${periodSuffix}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
};
</script>

<template>
    <div class="space-y-6 pt-4">
        <!-- KARTY PODSUMOWANIA REJESTRU VAT -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Wartość Netto (wybrany zakres)</div>
                <div class="text-2xl font-black font-mono text-slate-900 mt-1">
                    {{ formatMoney(summary.net) }} <span class="text-xs font-sans text-slate-500">PLN</span>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Podatek VAT (23%)</div>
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

        <!-- PASEK FILTRÓW I AKCJI -->
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            <div class="relative flex-1">
                <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Szukaj po numerze FV, NIP-ie, nazwie firmy lub subdomenie..."
                    class="w-full pl-10 pr-4 py-2 border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <div class="flex items-center space-x-2">
                    <label class="text-xs font-bold uppercase text-slate-500">Okres:</label>
                    <select
                        v-model="selectedMonth"
                        class="border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                    >
                        <option value="all">Wszystkie miesiące</option>
                        <option v-for="m in availableMonths" :key="m" :value="m">{{ m }}</option>
                    </select>
                </div>

                <button
                    type="button"
                    @click="exportCsv"
                    :disabled="filteredInvoices.length === 0"
                    class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 hover:border-slate-300 text-slate-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer disabled:opacity-40"
                    title="Eksportuj widoczne faktury do pliku CSV dla księgowości"
                >
                    <FileSpreadsheet class="w-4 h-4 text-emerald-600" />
                    <span>Eksport CSV</span>
                </button>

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

        <!-- TABELA FAKTUR VAT -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-5">Numer Faktury</th>
                            <th class="py-3.5 px-4">Data</th>
                            <th class="py-3.5 px-4">Nabywca / Lokal</th>
                            <th class="py-3.5 px-4">Tytuł / Opis</th>
                            <th class="py-3.5 px-4 text-right">Netto</th>
                            <th class="py-3.5 px-4 text-right">Brutto</th>
                            <th class="py-3.5 px-4 text-center">Status</th>
                            <th class="py-3.5 px-5 text-right">Dokument</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        <tr v-if="filteredInvoices.length === 0">
                            <td colspan="8" class="py-12 text-center text-slate-400">
                                <Receipt class="w-8 h-8 mx-auto mb-2 opacity-40" />
                                <p class="text-xs font-bold uppercase tracking-wider">Brak faktur spełniających kryteria wyszukiwania</p>
                            </td>
                        </tr>

                        <tr v-for="inv in filteredInvoices" :key="inv.id" class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-5 font-mono font-bold text-slate-900 whitespace-nowrap">
                                <div class="flex items-center space-x-2">
                                    <FileText class="w-4 h-4 text-amber-500 shrink-0" />
                                    <span>{{ inv.number }}</span>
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

                            <td class="py-3.5 px-4 text-xs text-slate-600 max-w-xs truncate" :title="inv.description">
                                {{ inv.description }}
                            </td>

                            <td class="py-3.5 px-4 text-right font-mono text-xs text-slate-600 whitespace-nowrap">
                                {{ formatMoney(inv.amount_net) }} zł
                            </td>

                            <td class="py-3.5 px-4 text-right font-mono font-black text-slate-900 whitespace-nowrap">
                                {{ formatMoney(inv.amount_gross) }} zł
                            </td>

                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <span
                                    v-if="inv.status === 'paid'"
                                    class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-100 text-emerald-800"
                                >
                                    <CheckCircle2 class="w-3 h-3" />
                                    <span>Opłacona</span>
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-800"
                                >
                                    <Clock class="w-3 h-3" />
                                    <span>{{ inv.status }}</span>
                                </span>
                            </td>

                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <a
                                    :href="route('central.admin.invoices.download', inv.id, false)"
                                    target="_blank"
                                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-amber-500 text-white hover:text-slate-950 text-[11px] font-bold uppercase tracking-wider transition"
                                >
                                    <Download class="w-3.5 h-3.5" />
                                    <span>PDF</span>
                                </a>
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
                                Wygeneruj dokument PDF dla wybranego lokalu gastronomicznego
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
                            Kwota brutto PLN <span class="text-slate-400 font-normal normal-case">(opcjonalnie — puste = suma aktywnych modułów lokalu)</span>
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
                            {{ issueForm.processing ? 'Generowanie PDF...' : 'Wystaw i zapisz fakturę' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>