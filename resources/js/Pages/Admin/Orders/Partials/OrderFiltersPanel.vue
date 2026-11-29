<script setup>
import { Calendar, Search } from 'lucide-vue-next';

const props = defineProps({
    filters: Object
});

const emit = defineEmits(['apply', 'set-preset', 'custom-date-change']);
</script>

<template>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 space-y-4 shadow-md dark:shadow-xl transition-colors duration-200">
        
        <!-- SZYBKIE PRESETY DATY -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800/80 pb-3">
            <div class="flex items-center space-x-2">
                <Calendar class="w-4 h-4 text-amber-500" />
                <span class="text-xs font-bold uppercase text-slate-700 dark:text-slate-300">Zakres Czasowy:</span>
            </div>

            <div class="flex flex-wrap gap-2">
                <button 
                    @click="$emit('set-preset', 'today')" 
                    :class="filters.preset_date === 'today' ? 'bg-red-600 text-white font-bold' : 'bg-slate-100 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold uppercase border transition cursor-pointer"
                >
                    Dzisiaj
                </button>
                <button 
                    @click="$emit('set-preset', 'yesterday')" 
                    :class="filters.preset_date === 'yesterday' ? 'bg-red-600 text-white font-bold' : 'bg-slate-100 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold uppercase border transition cursor-pointer"
                >
                    Wczoraj
                </button>
                <button 
                    @click="$emit('set-preset', 'this_week')" 
                    :class="filters.preset_date === 'this_week' ? 'bg-red-600 text-white font-bold' : 'bg-slate-100 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold uppercase border transition cursor-pointer"
                >
                    Ten Tydzień
                </button>
                <button 
                    @click="$emit('set-preset', 'this_month')" 
                    :class="filters.preset_date === 'this_month' ? 'bg-red-600 text-white font-bold' : 'bg-slate-100 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border-slate-200 dark:border-slate-800'"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold uppercase border transition cursor-pointer"
                >
                    Ten Miesiąc
                </button>
            </div>
        </div>

        <!-- FILTRY INPUTÓW -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="flex space-x-2">
                <input 
                    v-model="filters.date_from" 
                    @change="$emit('custom-date-change')"
                    type="date" 
                    class="w-1/2 bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 font-medium focus:border-red-500 transition-colors" 
                />
                <input 
                    v-model="filters.date_to" 
                    @change="$emit('custom-date-change')"
                    type="date" 
                    class="w-1/2 bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 font-medium focus:border-red-500 transition-colors" 
                />
            </div>

            <select 
                v-model="filters.status" 
                @change="$emit('apply')" 
                class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 font-medium focus:border-red-500 transition-colors"
            >
                <option value="all" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Wszystkie Statusy</option>
                <option value="nowe" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Nowe</option>
                <option value="w_przygotowaniu" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">W piecu</option>
                <option value="gotowe" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Gotowe</option>
                <option value="w_dostawie" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">W trasie</option>
                <option value="dostarczone" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Dostarczone / Wydane</option>
                <option value="anulowane" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Anulowane</option>
            </select>

            <select 
                v-model="filters.type" 
                @change="$emit('apply')" 
                class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 font-medium focus:border-red-500 transition-colors"
            >
                <option value="all" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Wszystkie Typy (Dostawa / Wynos)</option>
                <option value="dostawa" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Dostawa Kurierem</option>
                <option value="wynos" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Odbiór Osobisty</option>
            </select>

            <div class="relative">
                <input 
                    v-model="filters.search" 
                    @keyup.enter="$emit('apply')"
                    type="text" 
                    placeholder="Szukaj ID lub adresu..." 
                    class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 pl-9 font-medium placeholder:text-slate-400 dark:placeholder:text-slate-600 focus:border-red-500 transition-colors" 
                />
                <Search class="w-4 h-4 text-slate-400 dark:text-slate-500 absolute left-3 top-3" />
            </div>
        </div>

    </div>
</template>