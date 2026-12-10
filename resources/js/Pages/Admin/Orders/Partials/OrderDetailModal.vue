<script setup>
import { X, Receipt, Printer } from 'lucide-vue-next';

const props = defineProps({
    isOpen: Boolean,
    order: Object,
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

const emit = defineEmits(['close', 'update-status', 'fiscalize']);
</script>

<template>
    <div v-if="isOpen && order" class="fixed inset-0 bg-black/70 dark:bg-black/80 flex items-center justify-center p-4 backdrop-blur-sm z-50 transition-colors">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 w-full max-w-2xl shadow-2xl space-y-6 max-h-[90vh] overflow-y-auto transition-colors duration-200">
            
            <!-- NAGŁÓWEK MODALA -->
            <div class="border-b border-slate-200 dark:border-slate-800 pb-4 flex justify-between items-start">
                <div>
                    <span class="text-xs font-bold text-amber-600 dark:text-amber-500 uppercase tracking-widest block">Szczegóły Zamówienia</span>
                    <h2 class="text-2xl font-black text-slate-900 dark:text-white font-mono">Zamówienie #{{ order.id }}</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Złożone: {{ new Date(order.created_at).toLocaleString('pl-PL') }}
                        <span v-if="order.nip" class="ml-2 font-mono font-bold text-amber-600 dark:text-amber-400">• NIP: {{ order.nip }}</span>
                    </p>
                </div>
                <button @click="$emit('close')" class="text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-white transition cursor-pointer">
                    <X class="w-6 h-6" />
                </button>
            </div>

            <!-- RĘCZNA ZMIANA STATUSU -->
            <div class="bg-slate-50 dark:bg-[#0B0F19] p-4 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-2">
                <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400">Ręczna zmiana statusu w kuchni/systemie:</label>
                <div class="flex flex-wrap gap-2">
                    <button @click="$emit('update-status', { orderId: order.id, status: 'nowe' })" class="px-3 py-1.5 rounded-xl text-xs font-bold border bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/30 hover:bg-blue-500/20 transition cursor-pointer">Nowe</button>
                    <button @click="$emit('update-status', { orderId: order.id, status: 'w_przygotowaniu' })" class="px-3 py-1.5 rounded-xl text-xs font-bold border bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/30 hover:bg-amber-500/20 transition cursor-pointer">W piecu</button>
                    <button @click="$emit('update-status', { orderId: order.id, status: 'gotowe' })" class="px-3 py-1.5 rounded-xl text-xs font-bold border bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 hover:bg-emerald-500/20 transition cursor-pointer">Gotowe</button>
                    <button @click="$emit('update-status', { orderId: order.id, status: 'w_dostawie' })" class="px-3 py-1.5 rounded-xl text-xs font-bold border bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border-indigo-500/30 hover:bg-indigo-500/20 transition cursor-pointer">W trasie</button>
                    <button @click="$emit('update-status', { orderId: order.id, status: 'dostarczone' })" class="px-3 py-1.5 rounded-xl text-xs font-bold border bg-emerald-600/10 dark:bg-emerald-600/20 text-emerald-700 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40 hover:bg-emerald-600/20 transition cursor-pointer">Zrealizowane</button>
                    <button @click="$emit('update-status', { orderId: order.id, status: 'anulowane' })" class="px-3 py-1.5 rounded-xl text-xs font-bold border bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/30 hover:bg-red-500/20 transition cursor-pointer">Anuluj</button>
                </div>
            </div>

            <!-- STATUS PARAGONU FISKALNEGO + WYDRUK TERMICZNY 80MM -->
            <div
                class="bg-slate-50 dark:bg-[#0B0F19] p-4 rounded-2xl border border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            >
                <div>
                    <span class="block text-[10px] font-bold uppercase text-slate-500">Paragon & Wydruk Termiczny:</span>
                    <template v-if="(fiscalConfig?.mode || 'manual') !== 'disabled'">
                        <div v-if="order.is_fiscalized" class="text-xs font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">
                            Zafiskalizowano{{ order.fiscal_receipt_number ? ` • Paragon #${order.fiscal_receipt_number}` : '' }}
                            <span v-if="order.fiscalized_at" class="text-slate-400 font-normal">({{ new Date(order.fiscalized_at).toLocaleString('pl-PL') }})</span>
                        </div>
                        <div v-else class="text-xs font-bold text-amber-600 dark:text-amber-400 mt-0.5">
                            Oczekuje na wystawienie paragonu
                            <span v-if="order.fiscal_error" class="block text-[11px] text-red-500 font-normal mt-0.5">Błąd: {{ order.fiscal_error }}</span>
                        </div>
                    </template>
                    <div v-else class="text-xs font-semibold text-slate-600 dark:text-slate-400 mt-0.5">
                        Wydruk bonu / rachunku niefiskalnego (80 mm)
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a
                        :href="route('order.printReceipt', order.id)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold uppercase tracking-wider bg-white hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 inline-flex items-center space-x-1.5 transition"
                    >
                        <Printer class="w-3.5 h-3.5 text-amber-500" />
                        <span>Drukuj 80mm</span>
                    </a>

                    <button
                        v-if="(fiscalConfig?.mode || 'manual') !== 'disabled' && !order.is_fiscalized"
                        type="button"
                        @click="$emit('fiscalize', order)"
                        :disabled="fiscalizingOrderId === order.id"
                        class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-900 dark:bg-amber-500 hover:bg-amber-600 dark:hover:bg-amber-400 text-white dark:text-slate-950 inline-flex items-center space-x-1.5 transition cursor-pointer disabled:opacity-50"
                    >
                        <Receipt class="w-3.5 h-3.5" />
                        <span>{{ fiscalizingOrderId === order.id ? 'Fiskalizacja...' : (order.fiscal_status === 'failed' ? 'Ponów paragon' : 'Wystaw paragon') }}</span>
                    </button>
                </div>
            </div>

            <!-- POZYCJE DAŃ -->
            <div class="space-y-3">
                <h3 class="text-xs font-bold uppercase text-slate-600 dark:text-slate-400 tracking-wider">Zamówione Pozycje:</h3>
                <div class="space-y-2">
                    <div v-for="item in order.items" :key="item.id" class="bg-slate-50 dark:bg-[#0B0F19] p-3.5 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-1">
                        <div class="flex justify-between items-start">
                            <div>
                                <h4 class="font-bold text-slate-900 dark:text-white uppercase text-xs sm:text-sm">
                                    {{ item.quantity }}x {{ item.variant?.product?.name || item.name || 'Pizza' }}
                                    <span class="text-slate-500 dark:text-slate-400 font-normal text-xs ml-1">({{ item.variant?.size_name }})</span>
                                </h4>
                                <span class="text-[10px] font-mono text-slate-400">
                                    VAT {{ Number(item.vat_rate ?? item.variant?.product?.vat_rate ?? 8) }}% (PTU {{ item.fiscal_ptu || item.variant?.product?.fiscal_ptu || 'B' }})
                                </span>
                            </div>
                            <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 text-xs sm:text-sm">
                                {{ Number(item.subtotal ?? (Number(item.price ?? item.unit_price ?? 0) * item.quantity)).toFixed(2) }} zł
                            </span>
                        </div>

                        <!-- MODYFIKATORY -->
                        <div v-if="item.modifiers && item.modifiers.length > 0" class="flex flex-wrap gap-1 pt-1 border-t border-slate-200/60 dark:border-slate-800/80">
                            <span v-for="mod in item.modifiers" :key="mod.id" :class="mod.action === 'ADD' ? 'bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-900' : 'bg-red-50 dark:bg-red-950 text-red-700 dark:text-red-400 border-red-200 dark:border-red-900'" class="text-[9px] font-bold px-1.5 py-0.5 rounded border uppercase">
                                {{ mod.action === 'ADD' ? '+ Extra' : '- Bez' }} {{ mod.ingredient?.name || mod.name }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="Number(order.packaging_cost || 0) > 0" class="flex justify-between items-center text-xs text-slate-600 dark:text-slate-400">
                <span>Opłata za opakowanie:</span>
                <span class="font-mono font-bold">{{ Number(order.packaging_cost).toFixed(2) }} zł</span>
            </div>

            <!-- RAZEM DO ZAPŁATY -->
            <div class="bg-slate-50 dark:bg-[#0B0F19] p-4 rounded-2xl border border-slate-200 dark:border-slate-800 flex justify-between items-center">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-500 block">Metoda Płatności:</span>
                    <span class="text-xs font-bold text-slate-900 dark:text-white uppercase">{{ order.payment_method }} ({{ order.payment_status }})</span>
                </div>
                <div class="text-right">
                    <span class="text-[10px] uppercase font-bold text-slate-500 block">Razem Do Zapłaty:</span>
                    <span class="text-2xl font-black font-mono text-emerald-600 dark:text-emerald-400">{{ Number(order.total_price || 0).toFixed(2) }} zł</span>
                </div>
            </div>

        </div>
    </div>
</template>