<script setup>
import { Utensils, ShoppingBag, Truck, Play, CheckCircle2, Plus, Minus, PackageCheck, Share2, Printer } from 'lucide-vue-next';

const props = defineProps({
    order: Object,
    processing: Boolean
});

const emit = defineEmits(['change-status']);

const getOrderTypeBadge = (type) => {
    switch (type) {
        case 'lokal':
            return { 
                label: 'Lokal', 
                icon: Utensils, 
                class: 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-900' 
            };
        case 'wynos':
            return { 
                label: 'Wynos', 
                icon: ShoppingBag, 
                class: 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-400 border-purple-200 dark:border-purple-900' 
            };
        case 'dostawa':
            return { 
                label: 'Dostawa', 
                icon: Truck, 
                class: 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-900' 
            };
        default:
            return { 
                label: type, 
                icon: Utensils, 
                class: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' 
            };
    }
};
</script>

<template>
    <div 
        :class="[
            order.status === 'gotowe' 
                ? 'border-emerald-500/80 bg-emerald-50/60 dark:bg-emerald-950/20 shadow-emerald-500/10 dark:shadow-emerald-950/30' 
                : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900',
            order.status === 'w_przygotowaniu' 
                ? 'border-amber-500/60 dark:border-amber-500/50 bg-amber-50/20 dark:bg-slate-900/90' 
                : ''
        ]"
        class="border rounded-3xl p-5 shadow-md dark:shadow-xl flex flex-col justify-between space-y-4 transition-colors duration-300"
    >
        <div class="space-y-4">
            <!-- NAGŁÓWEK BONU -->
            <div class="flex justify-between items-center border-b border-slate-200 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2 flex-wrap gap-y-1">
                    <span class="font-black text-lg text-amber-600 dark:text-amber-500 font-mono">#{{ order.id }}</span>
                    
                    <!-- ETYKIETA ŹRÓDŁA ZAMÓWIENIA PYSZNE.PL -->
                    <span 
                        v-if="order.source === 'pyszne'" 
                        class="bg-[#FF5A00]/15 dark:bg-[#FF5A00]/20 text-[#E04F00] dark:text-[#FF5A00] border border-[#FF5A00]/30 dark:border-[#FF5A00]/40 px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider flex items-center space-x-1"
                    >
                        <Share2 class="w-3 h-3" />
                        <span>Pyszne.pl</span>
                    </span>

                    <span v-if="order.table_number" class="text-xs font-bold text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-[#0B0F19] px-2 py-0.5 rounded-md border border-slate-200 dark:border-slate-800">
                        Stolik {{ order.table_number }}
                    </span>
                </div>

                <div class="flex items-center space-x-1.5 shrink-0">
                    <a
                        :href="route('order.printReceipt', order.id)"
                        target="_blank"
                        class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 transition"
                        title="Drukuj bon kuchenny / rachunek (80mm)"
                    >
                        <Printer class="w-3.5 h-3.5" />
                    </a>

                    <span :class="getOrderTypeBadge(order.type).class" class="text-[10px] uppercase font-bold px-2 py-1 rounded-lg border flex items-center space-x-1">
                        <component :is="getOrderTypeBadge(order.type).icon" class="w-3 h-3" />
                        <span>{{ getOrderTypeBadge(order.type).label }}</span>
                    </span>
                </div>
            </div>

            <!-- ADRES DLA DOSTAWY -->
            <p v-if="order.type === 'dostawa' && order.delivery_address" class="text-xs text-slate-500 dark:text-slate-400 -mt-2 truncate font-medium">
                {{ order.delivery_address }}
            </p>

            <!-- UWAGI KLIENTA / DOMOFON ORAZ FAKTURA NIP -->
            <div v-if="order.notes || order.nip" class="-mt-1 space-y-1.5">
                <div
                    v-if="order.notes"
                    class="bg-amber-500/15 border border-amber-500/40 text-amber-800 dark:text-amber-300 rounded-xl px-3 py-2 text-[11px] font-semibold leading-snug"
                >
                    📝 Uwagi: {{ order.notes }}
                </div>
                <div
                    v-if="order.nip"
                    class="bg-sky-500/15 border border-sky-500/40 text-sky-800 dark:text-sky-300 rounded-xl px-3 py-1.5 text-[10px] font-mono font-bold"
                >
                    🧾 FAKTURA VAT — NIP: {{ order.nip }}
                </div>
            </div>

            <!-- POZYCJE DANIOWE (BOM + OPCJE WYBORU) -->
            <div class="space-y-2.5 max-h-[280px] overflow-y-auto pr-1">
                <div 
                    v-for="item in order.items" 
                    :key="item.id" 
                    class="bg-slate-50 dark:bg-[#0B0F19] p-3 rounded-2xl border border-slate-200/80 dark:border-slate-800/80 text-xs space-y-1 transition-colors"
                >
                    <div class="font-bold text-slate-900 dark:text-white flex items-baseline space-x-1.5">
                        <span class="text-amber-600 dark:text-amber-400 font-mono text-sm font-black">{{ item.quantity }}x</span>
                        <span class="text-slate-900 dark:text-slate-100 text-sm">{{ item.variant?.product?.name || 'Produkt' }}</span>
                    </div>

                    <div v-if="item.variant?.size_name" class="text-[11px] text-slate-500 dark:text-slate-400 font-medium pl-5">
                        Rozmiar: <span class="text-slate-700 dark:text-slate-200">{{ item.variant?.size_name }}</span>
                        <span v-if="item.variant?.weight" class="text-slate-400 dark:text-slate-500"> ({{ item.variant.weight }})</span>
                    </div>

                    <!-- WYBRANE OPCJE PRODUKTU (NP. MIĘSO, SOS) -->
                    <div
                        v-if="item.selected_options && item.selected_options.length > 0"
                        class="pl-5 pt-1.5 border-t border-slate-200/60 dark:border-slate-800/60 space-y-0.5 mt-1.5"
                    >
                        <div
                            v-for="(opt, oIdx) in item.selected_options"
                            :key="oIdx"
                            class="text-[11px] font-bold text-amber-600 dark:text-amber-400 flex items-center gap-1"
                        >
                            <span>•</span>
                            <span v-if="opt.group_name" class="text-slate-500 dark:text-slate-400 font-semibold">{{ opt.group_name }}:</span>
                            <span>{{ opt.name }}</span>
                        </div>
                    </div>

                    <!-- MODYFIKATORY (EXTRA / BEZ) -->
                    <div v-if="item.modifiers && item.modifiers.length > 0" class="pl-5 pt-1.5 border-t border-slate-200/60 dark:border-slate-800/60 space-y-1 mt-1.5">
                        <div 
                            v-for="mod in item.modifiers" 
                            :key="mod.id" 
                            :class="mod.action === 'ADD' ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'" 
                            class="text-[10px] uppercase font-bold flex items-center space-x-1"
                        >
                            <Plus v-if="mod.action === 'ADD'" class="w-3 h-3 shrink-0" />
                            <Minus v-else class="w-3 h-3 shrink-0" />
                            <span>{{ mod.action === 'ADD' ? 'EXTRA:' : 'BEZ:' }} {{ mod.ingredient?.name }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- PRZYCISKI AKCJI (MASZYNA STANÓW KDS) -->
        <div class="pt-3 border-t border-slate-200 dark:border-slate-800">
            <!-- KROK 1: NOWE ZAMÓWIENIE -> ROZPOCZNIJ PRACĘ -->
            <button 
                v-if="order.status === 'nowe'"
                @click="$emit('change-status', { orderId: order.id, nextStatus: 'w_przygotowaniu' })"
                :disabled="processing"
                class="w-full bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider transition shadow-lg flex items-center justify-center space-x-2 cursor-pointer disabled:opacity-50"
            >
                <Play class="w-4 h-4 fill-current" />
                <span>Rozpocznij pracę</span>
            </button>

            <!-- KROK 2: W PRZYGOTOWANIU -> OZNACZ JAKO GOTOWE (ZOSTAJE W KDS) -->
            <button 
                v-if="order.status === 'w_przygotowaniu'"
                @click="$emit('change-status', { orderId: order.id, nextStatus: 'gotowe' })"
                :disabled="processing"
                class="w-full bg-blue-600 hover:bg-blue-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider transition shadow-lg flex items-center justify-center space-x-2 cursor-pointer disabled:opacity-50"
            >
                <CheckCircle2 class="w-4 h-4" />
                <span>Oznacz jako gotowe</span>
            </button>

            <!-- KROK 3: GOTOWE -> WYDAJ Z KUCHNI (ZNIKA Z KDS, DLA DOSTAWY USTA W TRASIE) -->
            <button 
                v-if="order.status === 'gotowe'"
                @click="$emit('change-status', { orderId: order.id, nextStatus: 'wydane' })"
                :disabled="processing"
                class="w-full bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider transition shadow-lg flex items-center justify-center space-x-2 cursor-pointer disabled:opacity-50 animate-pulse"
            >
                <Truck v-if="order.type === 'dostawa'" class="w-4 h-4" />
                <PackageCheck v-else class="w-4 h-4" />
                <span>Wydaj z kuchni {{ order.type === 'dostawa' ? '(W trasę)' : '' }}</span>
            </button>
        </div>
    </div>
</template>