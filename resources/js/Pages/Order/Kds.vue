<script setup>
import { ref, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { 
    Monitor, 
    Pizza, 
    ChefHat, 
    Check, 
    Plus, 
    X, 
    Clock, 
    Wifi, 
    UtensilsCrossed 
} from 'lucide-vue-next';

const props = defineProps({
    initialOrders: Array
});

const orders = ref([...props.initialOrders]);

onMounted(() => {
    window.Echo.channel('kds')
        .listen('.order.placed', (e) => {
            orders.value.push(e.order);
        });
});

// Prawdziwa aktualizacja statusu w bazie danych przez Inertia PATCH
const changeStatus = (orderId, nextStatus) => {
    router.patch(route('orders.updateStatus', orderId), { 
        status: nextStatus 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            // Po udanej aktualizacji w DB, synchronizujemy nasz lokalny stan z nowymi propsami
            orders.value = [...props.initialOrders];
        }
    });
};

const formatTime = (dateTimeString) => {
    const date = new Date(dateTimeString);
    return date.toLocaleTimeString('pl-PL', { hour: '2-digit', minute: '2-digit' });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 p-6 transition-colors duration-200">
        
        <!-- NAGŁÓWEK -->
        <header class="mb-6 border-b border-slate-200 dark:border-slate-800 pb-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div class="flex items-center space-x-3">
                <div class="h-10 w-10 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                    <Monitor class="w-6 h-6" />
                </div>
                <div>
                    <h1 class="text-2xl font-black tracking-wider text-emerald-600 dark:text-emerald-400 uppercase">Monitor Kuchenny (KDS)</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">System realizacji zamówień na kuchni w czasie rzeczywistym</p>
                </div>
            </div>

            <div class="flex items-center space-x-4 text-xs font-semibold">
                <span class="flex items-center text-slate-600 dark:text-slate-400 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-3 py-1.5 rounded-xl shadow-sm">
                    <Wifi class="w-3.5 h-3.5 text-emerald-500 mr-2 animate-pulse" />
                    <span>Serwer Reverb: Online</span>
                </span>
                <span class="bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 px-3 py-1.5 rounded-xl font-mono">
                    Do zrobienia: {{ orders.length }}
                </span>
            </div>
        </header>

        <!-- STAN PUSTY - BRAK ZAMÓWIEŃ -->
        <div v-if="orders.length === 0" class="flex flex-col items-center justify-center py-24 text-slate-400 dark:text-slate-500 space-y-3">
            <div class="h-16 w-16 rounded-3xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-400 dark:text-slate-600">
                <UtensilsCrossed class="w-8 h-8" />
            </div>
            <p class="text-lg font-bold text-slate-600 dark:text-slate-400">Brak oczekujących zamówień</p>
            <p class="text-xs text-slate-400 dark:text-slate-500">Kuchnia gotowa na przyjęcie nowych bonów.</p>
        </div>

        <!-- SIATKA BONÓW KUCHENNYCH -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <div 
                v-for="order in orders" 
                :key="order.id" 
                :class="order.status === 'w trakcie' ? 'border-blue-500/60 shadow-blue-500/10' : 'border-slate-200 dark:border-slate-800'"
                class="bg-white dark:bg-slate-900 border rounded-2xl overflow-hidden shadow-lg dark:shadow-2xl flex flex-col justify-between transition-all duration-300"
            >
                <!-- PASEK NAGŁÓWKA BONU -->
                <div 
                    :class="order.status === 'w trakcie' ? 'bg-blue-50 dark:bg-blue-950/80 border-blue-200 dark:border-blue-900 text-blue-900 dark:text-blue-200' : 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-200'"
                    class="p-4 border-b flex justify-between items-center transition-colors"
                >
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider block">Zamówienie</span>
                        <div :class="order.status === 'w trakcie' ? 'text-blue-600 dark:text-blue-400' : 'text-emerald-600 dark:text-emerald-400'" class="text-lg font-black font-mono">
                            #{{ order.id }}
                        </div>
                    </div>
                    <div class="text-right">
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider block">Status: {{ order.status }}</span>
                        <div class="text-xs font-bold text-slate-700 dark:text-slate-300 font-mono flex items-center justify-end space-x-1 mt-0.5">
                            <Clock class="w-3 h-3 text-slate-400" />
                            <span>{{ formatTime(order.created_at) }}</span>
                        </div>
                    </div>
                </div>

                <!-- TREŚĆ BONU / POZYCJE -->
                <div class="p-4 flex-grow space-y-4">
                    <div class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest border-b border-slate-100 dark:border-slate-800 pb-1">
                        Pozycje:
                    </div>
                    
                    <div v-for="item in order.items" :key="item.id" class="border-b border-slate-100 dark:border-slate-800/80 pb-3 last:border-0">
                        <div class="flex justify-between items-start">
                            <div class="font-extrabold text-slate-900 dark:text-slate-100 text-sm">
                                <span class="text-orange-600 dark:text-orange-400 text-base mr-1 font-mono font-black">{{ item.quantity }}x</span> 
                                {{ item.variant.product.name }}
                            </div>
                            <span class="text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 px-2 py-0.5 rounded-md font-semibold shrink-0 ml-2">
                                {{ item.variant.size_name }}
                            </span>
                        </div>

                        <!-- MODYFIKATORY SKŁADNIKÓW -->
                        <div v-if="item.modifiers && item.modifiers.length > 0" class="mt-2 space-y-1">
                            <div 
                                v-for="mod in item.modifiers" 
                                :key="mod.id"
                                :class="mod.action === 'ADD' ? 'bg-emerald-50 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 border-emerald-200 dark:border-emerald-900' : 'bg-red-50 dark:bg-red-950 text-red-800 dark:text-red-300 border-red-200 dark:border-red-900'"
                                class="text-[11px] px-2 py-0.5 rounded-md border font-bold uppercase tracking-wide flex items-center space-x-1"
                            >
                                <component :is="mod.action === 'ADD' ? Plus : X" class="w-3 h-3 shrink-0" />
                                <span>{{ mod.action === 'ADD' ? 'EXTRA:' : 'BEZ:' }} {{ mod.ingredient.name }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STOPKA BONU / PRZYCISKI AKCJI -->
                <div class="p-4 bg-slate-50 dark:bg-slate-950/60 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2 transition-colors">
                    <span class="text-[10px] uppercase font-bold px-2 py-1 rounded-lg bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-slate-700">
                        {{ order.type }}
                    </span>
                    
                    <button 
                        v-if="order.status === 'nowe'"
                        @click="changeStatus(order.id, 'w trakcie')"
                        class="bg-orange-600 hover:bg-orange-500 text-white font-black text-xs py-2 px-3.5 rounded-xl transition-colors uppercase tracking-wider flex items-center space-x-1.5 cursor-pointer shadow-sm"
                    >
                        <ChefHat class="w-4 h-4" />
                        <span>Rozpocznij produkcję</span>
                    </button>

                    <button 
                        v-if="order.status === 'w trakcie'"
                        @click="changeStatus(order.id, 'gotowe')"
                        class="bg-blue-600 hover:bg-blue-500 text-white font-black text-xs py-2 px-3.5 rounded-xl transition-colors uppercase tracking-wider flex items-center space-x-1.5 cursor-pointer shadow-sm"
                    >
                        <Check class="w-4 h-4" />
                        <span>Wydaj z kuchni</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>