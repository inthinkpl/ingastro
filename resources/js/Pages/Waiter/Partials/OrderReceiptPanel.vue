<script setup>
import { computed } from 'vue';
import { Receipt, Utensils, ShoppingBag, Truck, Trash2, Send } from 'lucide-vue-next';

const props = defineProps({
    cart: {
        type: Array,
        default: () => []
    },
    orderType: String,
    tableNumber: [String, Number],
    processing: Boolean
});

const emit = defineEmits(['update:orderType', 'update:tableNumber', 'remove-item', 'submit-order']);

const totalSum = computed(() => {
    return (props.cart || [])
        .reduce((sum, item) => sum + (Number(item.price || 0) * Number(item.quantity || 1)), 0)
        .toFixed(2);
});

const isSubmitDisabled = computed(() => {
    if (!props.cart || props.cart.length === 0 || props.processing) return true;
    if (props.orderType === 'lokal' && !props.tableNumber) return true;
    return false;
});
</script>

<template>
    <div class="flex flex-col h-full justify-between space-y-4">
        <div>
            <h2 class="text-xs font-bold text-slate-800 dark:text-slate-300 uppercase tracking-widest mb-4 border-b border-slate-200 dark:border-slate-800 pb-2 flex items-center space-x-2 transition-colors">
                <Receipt class="w-4 h-4 text-amber-500" />
                <span>Aktualny Rachunek</span>
            </h2>
            
            <!-- SELEKTOR TYPU ZAMÓWIENIA -->
            <div class="grid grid-cols-3 gap-2 mb-4">
                <button 
                    type="button"
                    @click="$emit('update:orderType', 'lokal')" 
                    :class="orderType === 'lokal' 
                        ? 'bg-red-600 text-white border-red-600 font-bold shadow-md' 
                        : 'bg-slate-50 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'" 
                    class="py-2.5 text-xs uppercase tracking-wider font-bold rounded-xl border transition-colors flex flex-col items-center justify-center space-y-1 cursor-pointer"
                >
                    <Utensils class="w-3.5 h-3.5" />
                    <span>Lokal</span>
                </button>
                <button 
                    type="button"
                    @click="$emit('update:orderType', 'wynos')" 
                    :class="orderType === 'wynos' 
                        ? 'bg-red-600 text-white border-red-600 font-bold shadow-md' 
                        : 'bg-slate-50 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'" 
                    class="py-2.5 text-xs uppercase tracking-wider font-bold rounded-xl border transition-colors flex flex-col items-center justify-center space-y-1 cursor-pointer"
                >
                    <ShoppingBag class="w-3.5 h-3.5" />
                    <span>Wynos</span>
                </button>
                <button 
                    type="button"
                    @click="$emit('update:orderType', 'dostawa')" 
                    :class="orderType === 'dostawa' 
                        ? 'bg-red-600 text-white border-red-600 font-bold shadow-md' 
                        : 'bg-slate-50 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'" 
                    class="py-2.5 text-xs uppercase tracking-wider font-bold rounded-xl border transition-colors flex flex-col items-center justify-center space-y-1 cursor-pointer"
                >
                    <Truck class="w-3.5 h-3.5" />
                    <span>Dostawa</span>
                </button>
            </div>

            <!-- NUMER STOLIKA -->
            <div v-if="orderType === 'lokal'" class="mb-4">
                <label class="block text-[10px] uppercase font-bold text-slate-600 dark:text-slate-400 mb-1">
                    Numer Stolika <span class="text-red-500">*</span>
                </label>
                <input 
                    :value="tableNumber" 
                    @input="$emit('update:tableNumber', $event.target.value)"
                    type="number" 
                    min="1"
                    placeholder="np. 4" 
                    class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 font-mono font-bold focus:border-red-500 focus:outline-none transition-colors" 
                />
            </div>

            <!-- POZYCJE RACHUNKU -->
            <div class="space-y-2 overflow-y-auto max-h-[45vh] pr-1">
                <div v-for="(item, idx) in cart" :key="idx" class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 p-3 rounded-xl flex flex-col text-xs space-y-2 transition-colors">
                    <div class="flex justify-between items-start">
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white">{{ item.name }}</div>
                            <div class="text-slate-500 dark:text-slate-400 text-[11px]">
                                {{ item.baseSize || item.size }} x {{ item.quantity }}
                            </div>
                        </div>
                        <div class="flex items-center space-x-3">
                            <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 text-sm">
                                {{ (Number(item.price || 0) * Number(item.quantity || 1)).toFixed(2) }} zł
                            </span>
                            <button type="button" @click="$emit('remove-item', idx)" class="text-slate-400 hover:text-red-600 dark:text-slate-500 dark:hover:text-red-400 font-bold p-1 cursor-pointer transition-colors">
                                <Trash2 class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <!-- WYBRANE OPCJE PRODUKTU (NP. MIĘSO, SOSY) -->
                    <div
                        v-if="item.selected_options && item.selected_options.length > 0"
                        class="pt-1.5 border-t border-slate-200/80 dark:border-slate-800/80 space-y-0.5"
                    >
                        <div
                            v-for="(opt, oIdx) in item.selected_options"
                            :key="oIdx"
                            class="text-[10px] font-bold text-amber-600 dark:text-amber-400 flex items-center justify-between"
                        >
                            <span>• {{ opt.group_name ? `${opt.group_name}: ` : '' }}{{ opt.name }}</span>
                            <span v-if="Number(opt.price || 0) > 0" class="font-mono text-slate-500 dark:text-slate-400">
                                +{{ Number(opt.price).toFixed(2) }} zł
                            </span>
                        </div>
                    </div>
                    
                    <!-- TAGI MODYFIKATORÓW -->
                    <div v-if="item.modifiers && item.modifiers.length > 0" class="flex flex-wrap gap-1 pt-1.5 border-t border-slate-200/80 dark:border-slate-800/80">
                        <span 
                            v-for="mod in item.modifiers" 
                            :key="mod.ingredient_id"
                            :class="mod.action === 'ADD' 
                                ? 'bg-emerald-50 dark:bg-emerald-950/80 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-900' 
                                : 'bg-red-50 dark:bg-red-950/80 text-red-700 dark:text-red-400 border-red-200 dark:border-red-900'"
                            class="text-[9px] font-bold px-1.5 py-0.5 rounded-md border uppercase"
                        >
                            {{ mod.action === 'ADD' ? '+' : '-' }} {{ mod.name }}
                        </span>
                    </div>
                </div>

                <div v-if="cart.length === 0" class="text-center py-12 text-xs text-slate-400 dark:text-slate-500 italic">
                    Rachunek jest obecnie pusty.
                </div>
            </div>
        </div>

        <!-- DOLNE PODSUMOWANIE -->
        <div class="border-t border-slate-200 dark:border-slate-800 pt-4 transition-colors">
            <div class="flex justify-between items-center mb-4">
                <span class="text-xs text-slate-500 dark:text-slate-400 uppercase font-bold">Suma:</span>
                <span class="text-2xl font-black font-mono text-emerald-600 dark:text-emerald-400">{{ totalSum }} zł</span>
            </div>
            
            <button 
                type="button"
                @click="$emit('submit-order')"
                :disabled="isSubmitDisabled"
                class="w-full bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 disabled:opacity-40 text-white font-bold py-3.5 rounded-xl text-xs uppercase tracking-wider shadow-lg flex items-center justify-center space-x-2 cursor-pointer transition"
            >
                <Send class="w-4 h-4" />
                <span>{{ processing ? 'Rejestracja...' : (orderType === 'lokal' && !tableNumber ? 'Podaj numer stolika' : 'Wyślij na kuchnię') }}</span>
            </button>
        </div>
    </div>
</template>