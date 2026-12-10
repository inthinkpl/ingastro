<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowUpDown, Eye, Car, Store, Phone, Receipt, Printer } from 'lucide-vue-next';

const props = defineProps({
    orders: Object,
    currentSortBy: String,
    fiscalConfig: {
        type: Object,
        default: () => ({
            mode: 'manual',
            bridge_url: 'http://localhost:9100/print',
            protocol: 'posnet',
        })
    },
    fiscalizingOrderId: {
        type: [Number, String, null],
        default: null
    }
});

const emit = defineEmits(['toggle-sort', 'open-details', 'fiscalize']);

const isFiscalEnabled = () => (props.fiscalConfig?.mode || 'manual') !== 'disabled';

const getStatusBadge = (status) => {
    switch (status) {
        case 'nowe':
            return { label: 'Nowe', class: 'bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/30' };
        case 'w_przygotowaniu':
            return { label: 'W piecu', class: 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/30' };
        case 'gotowe':
            return { label: 'Gotowe', class: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/30' };
        case 'w_dostawie':
        case 'w drodze':
            return { label: 'W trasie', class: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border-indigo-500/30' };
        case 'dostarczone':
        case 'wydane':
        case 'zrealizowane':
            return { label: 'Zrealizowane', class: 'bg-emerald-600/10 dark:bg-emerald-600/20 text-emerald-700 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' };
        case 'anulowane':
            return { label: 'Anulowane', class: 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/30' };
        default:
            return { label: status, class: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700' };
    }
};
</script>

<template>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl overflow-hidden shadow-md dark:shadow-2xl transition-colors duration-200">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 font-bold uppercase tracking-wider border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th @click="$emit('toggle-sort', 'id')" class="p-4 cursor-pointer hover:text-slate-900 dark:hover:text-white transition">
                            <div class="flex items-center space-x-1">
                                <span>ID</span>
                                <ArrowUpDown class="w-3 h-3 text-amber-500" />
                            </div>
                        </th>
                        <th @click="$emit('toggle-sort', 'created_at')" class="p-4 cursor-pointer hover:text-slate-900 dark:hover:text-white transition">
                            <div class="flex items-center space-x-1">
                                <span>Data i Czas</span>
                                <ArrowUpDown class="w-3 h-3 text-amber-500" />
                            </div>
                        </th>
                        <th class="p-4">Typ & Adres</th>
                        <th class="p-4">Telefon</th>
                        <th class="p-4">Płatność</th>
                        <th v-if="isFiscalEnabled()" class="p-4">Paragon / Druk</th>
                        <th class="p-4">Status Zamówienia</th>
                        <th @click="$emit('toggle-sort', 'total_price')" class="p-4 cursor-pointer hover:text-slate-900 dark:hover:text-white transition">
                            <div class="flex items-center space-x-1">
                                <span>Kwota</span>
                                <ArrowUpDown class="w-3 h-3 text-amber-500" />
                            </div>
                        </th>
                        <th class="p-4 text-right">Akcje</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 font-medium">
                    <tr v-for="order in orders.data" :key="order.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        
                        <td class="p-4 font-mono font-bold text-slate-900 dark:text-white">#{{ order.id }}</td>
                        
                        <td class="p-4 text-slate-600 dark:text-slate-300 whitespace-nowrap">
                            {{ new Date(order.created_at).toLocaleString('pl-PL', { dateStyle: 'short', timeStyle: 'short' }) }}
                        </td>

                        <td class="p-4 space-y-0.5">
                            <div class="flex items-center space-x-1.5 font-bold text-slate-900 dark:text-white">
                                <Car v-if="order.type === 'dostawa'" class="w-3.5 h-3.5 text-amber-500" />
                                <Store v-else class="w-3.5 h-3.5 text-indigo-500 dark:text-indigo-400" />
                                <span>{{ order.type === 'dostawa' ? 'Dostawa' : (order.type === 'lokal' ? `Stolik #${order.table_number || '?'}` : 'Odbiór') }}</span>
                            </div>
                            <p v-if="order.delivery_address" class="text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-xs">
                                {{ order.delivery_address }}
                            </p>
                            <p v-if="order.nip" class="text-[10px] font-mono font-bold text-amber-600 dark:text-amber-400">
                                NIP: {{ order.nip }}
                            </p>
                        </td>

                        <!-- NUMER TELEFONU -->
                        <td class="p-4 whitespace-nowrap">
                            <a 
                                v-if="order.customer_phone || order.phone || order.user?.phone"
                                :href="`tel:${order.customer_phone || order.phone || order.user?.phone}`" 
                                class="inline-flex items-center space-x-1.5 font-mono font-bold text-slate-700 dark:text-slate-200 hover:text-amber-600 dark:hover:text-amber-400 transition"
                            >
                                <Phone class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                                <span>{{ order.customer_phone || order.phone || order.user?.phone }}</span>
                            </a>
                            <span v-else class="text-slate-400 dark:text-slate-600 italic">—</span>
                        </td>

                        <td class="p-4 space-y-0.5">
                            <span class="uppercase font-mono font-bold text-slate-800 dark:text-slate-200 block">{{ order.payment_method }}</span>
                            <span :class="order.payment_status === 'opłacone' ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'" class="text-[10px] font-bold">
                                {{ order.payment_status }}
                            </span>
                        </td>

                        <!-- PARAGON FISKALNY + SZYBKI WYDRUK 80MM -->
                        <td v-if="isFiscalEnabled()" class="p-4 whitespace-nowrap">
                            <div class="flex items-center space-x-1.5">
                                <button
                                    v-if="order.is_fiscalized"
                                    type="button"
                                    @click="$emit('fiscalize', order)"
                                    class="inline-flex items-center space-x-1 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 transition cursor-pointer"
                                    :title="order.fiscal_receipt_number ? `Paragon nr: ${order.fiscal_receipt_number} (kliknij, aby otworzyć podgląd)` : 'Zafiskalizowano (kliknij, aby otworzyć podgląd)'"
                                >
                                    <Receipt class="w-3 h-3 shrink-0" />
                                    <span>OK{{ order.fiscal_receipt_number ? ` #${order.fiscal_receipt_number}` : '' }}</span>
                                </button>

                                <button
                                    v-else
                                    type="button"
                                    @click="$emit('fiscalize', order)"
                                    :disabled="fiscalizingOrderId === order.id"
                                    :class="order.fiscal_status === 'failed'
                                        ? 'bg-red-600 hover:bg-red-500 text-white'
                                        : 'bg-slate-800 hover:bg-amber-600 text-white'"
                                    class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider inline-flex items-center space-x-1 transition cursor-pointer disabled:opacity-50"
                                >
                                    <Receipt class="w-3 h-3 shrink-0" />
                                    <span>{{ fiscalizingOrderId === order.id ? 'Wysyłanie...' : (order.fiscal_status === 'failed' ? 'Ponów' : 'Wystaw') }}</span>
                                </button>

                                <!-- Szybki wydruk termiczny 80 mm -->
                                <a
                                    :href="route('order.printReceipt', order.id)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Szybki wydruk bonu / rachunku 80 mm"
                                    class="p-1.5 rounded-lg bg-slate-100 hover:bg-amber-500/15 dark:bg-slate-800 dark:hover:bg-amber-500/20 text-slate-600 hover:text-amber-600 dark:text-slate-300 dark:hover:text-amber-400 border border-slate-200 dark:border-slate-700 transition inline-flex items-center justify-center"
                                >
                                    <Printer class="w-3.5 h-3.5" />
                                </a>
                            </div>

                            <p v-if="!order.is_fiscalized && order.fiscal_error" class="text-[10px] text-red-500 max-w-[160px] truncate mt-1" :title="order.fiscal_error">
                                {{ order.fiscal_error }}
                            </p>
                        </td>

                        <td class="p-4">
                            <span :class="getStatusBadge(order.status).class" class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border">
                                {{ getStatusBadge(order.status).label }}
                            </span>
                        </td>

                        <td class="p-4 font-mono font-bold text-emerald-600 dark:text-emerald-400 text-sm">
                            {{ Number(order.total_price || order.total || 0).toFixed(2) }} zł
                        </td>

                        <td class="p-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center space-x-1.5">
                                <a
                                    v-if="!isFiscalEnabled()"
                                    :href="route('order.printReceipt', order.id)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Szybki wydruk bonu / rachunku 80 mm"
                                    class="p-1.5 rounded-xl bg-slate-100 hover:bg-amber-500/15 dark:bg-slate-800 dark:hover:bg-amber-500/20 text-slate-600 hover:text-amber-600 dark:text-slate-300 dark:hover:text-amber-400 border border-slate-200 dark:border-slate-700 transition inline-flex items-center justify-center"
                                >
                                    <Printer class="w-3.5 h-3.5" />
                                </a>

                                <button @click="$emit('open-details', order)" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 px-3 py-1.5 rounded-xl font-bold text-xs transition inline-flex items-center space-x-1 cursor-pointer border border-slate-200 dark:border-slate-700">
                                    <Eye class="w-3.5 h-3.5 text-amber-500" />
                                    <span>Szczegóły</span>
                                </button>
                            </div>
                        </td>

                    </tr>

                    <tr v-if="orders.data.length === 0">
                        <td :colspan="isFiscalEnabled() ? 9 : 8" class="p-8 text-center text-slate-400 dark:text-slate-500 italic">
                            Brak zamówień spełniających wybrane kryteria wyszukiwania.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- STRONICOWANIE -->
        <div v-if="orders.links && orders.links.length > 3" class="p-4 bg-slate-50 dark:bg-[#0B0F19] border-t border-slate-200 dark:border-slate-800 flex justify-center space-x-1">
            <Link 
                v-for="(link, i) in orders.links" 
                :key="i" 
                :href="link.url || '#'" 
                v-html="link.label"
                :class="[
                    'px-3 py-1.5 rounded-xl text-xs font-bold transition',
                    link.active ? 'bg-red-600 text-white font-bold' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-slate-800',
                    !link.url ? 'opacity-40 cursor-not-allowed' : ''
                ]"
            />
        </div>
    </div>
</template>