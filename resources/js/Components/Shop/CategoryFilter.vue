<script setup>
import { computed } from 'vue';

const props = defineProps({
    categories: { type: Array, required: true },
    activeCategory: { type: String, default: 'Wszystko' },
    themeMode: { type: String, default: 'dark' }
});

defineEmits(['select-category']);

const isLight = computed(() => props.themeMode === 'light');
</script>

<template>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-8">
        <button 
            v-for="cat in categories" 
            :key="cat"
            @click="$emit('select-category', cat)"
            :class="[
                activeCategory === cat 
                    ? 'bg-gradient-to-r from-red-600 via-red-600 to-amber-600 text-white border-red-500 shadow-lg shadow-red-600/25 scale-[1.02]' 
                    : (isLight
                        ? 'bg-white text-slate-700 border-slate-200 hover:border-slate-300 hover:bg-slate-100 hover:text-slate-900 shadow-sm'
                        : 'bg-slate-900/90 text-slate-300 border-slate-800 hover:border-slate-700 hover:bg-slate-800/80 hover:text-white shadow-md')
            ]"
            class="relative py-4 px-5 rounded-2xl border transition-all duration-300 flex items-center justify-between cursor-pointer group text-left overflow-hidden"
        >
            <span class="font-black text-xs sm:text-sm uppercase tracking-wider block z-10">
                {{ cat }}
            </span>

            <span 
                v-if="activeCategory === cat" 
                class="flex h-2.5 w-2.5 relative z-10"
            >
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-400"></span>
            </span>
            <span 
                v-else 
                :class="isLight ? 'bg-slate-300' : 'bg-slate-700'"
                class="w-1.5 h-1.5 rounded-full group-hover:bg-amber-500 transition"
            ></span>
        </button>
    </div>
</template>