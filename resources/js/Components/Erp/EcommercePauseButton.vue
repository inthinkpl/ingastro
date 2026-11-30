<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { PauseCircle, PlayCircle, Flame, ChevronDown } from 'lucide-vue-next';

const page = usePage();
const isOpen = ref(false);
const isSubmitting = ref(false);

const pausedUntil = computed(() => page.props.ecommercePausedUntil || null);

const setPause = (duration) => {
    if (isSubmitting.value) return;
    isSubmitting.value = true;
    isOpen.value = false;

    router.post(route('ecommerce.pause'), { duration }, {
        preserveScroll: true,
        onFinish: () => {
            isSubmitting.value = false;
        }
    });
};
</script>

<template>
    <div class="relative inline-block text-left">
        <!-- STAN AKTYWNEJ PAUZY (TABAKA) -->
        <button
            v-if="pausedUntil"
            type="button"
            @click="setPause('resume')"
            :disabled="isSubmitting"
            class="bg-red-600 hover:bg-red-500 text-white font-black px-3.5 py-2 rounded-xl text-xs uppercase tracking-wider flex items-center space-x-2 shadow-lg shadow-red-600/30 animate-pulse cursor-pointer"
        >
            <PlayCircle class="w-4 h-4 shrink-0" />
            <span>Sklep wstrzymany do {{ pausedUntil }} — Wznów</span>
        </button>

        <!-- STAN NORMALNY -> PRZYCISK TABAKA -->
        <div v-else>
            <button
                type="button"
                @click="isOpen = !isOpen"
                :disabled="isSubmitting"
                class="bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/40 text-amber-600 dark:text-amber-500 font-bold px-3.5 py-2 rounded-xl text-xs uppercase tracking-wider flex items-center space-x-1.5 transition cursor-pointer"
            >
                <Flame class="w-4 h-4 text-red-500" />
                <span>Tabaka / Wstrzymaj Online</span>
                <ChevronDown class="w-3.5 h-3.5" />
            </button>

            <div
                v-if="isOpen"
                class="absolute right-0 mt-2 w-56 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 shadow-2xl z-50 overflow-hidden divide-y divide-slate-100 dark:divide-slate-800"
            >
                <div class="px-3.5 py-2 text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400">
                    Wstrzymaj zamówienia ze sklepu:
                </div>
                <button type="button" @click="setPause('30')" class="w-full text-left px-3.5 py-2.5 text-xs text-slate-800 dark:text-white hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between cursor-pointer transition">
                    <span>Na 30 minut</span>
                    <PauseCircle class="w-3.5 h-3.5 text-amber-500" />
                </button>
                <button type="button" @click="setPause('60')" class="w-full text-left px-3.5 py-2.5 text-xs text-slate-800 dark:text-white hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between cursor-pointer transition">
                    <span>Na 1 godzinę</span>
                    <PauseCircle class="w-3.5 h-3.5 text-amber-500" />
                </button>
                <button type="button" @click="setPause('120')" class="w-full text-left px-3.5 py-2.5 text-xs text-slate-800 dark:text-white hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between cursor-pointer transition">
                    <span>Na 2 godziny</span>
                    <PauseCircle class="w-3.5 h-3.5 text-amber-500" />
                </button>
                <button type="button" @click="setPause('eod')" class="w-full text-left px-3.5 py-2.5 text-xs text-red-600 dark:text-red-400 font-bold hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between cursor-pointer transition">
                    <span>Do końca dzisiejszego dnia</span>
                    <PauseCircle class="w-3.5 h-3.5 text-red-500 dark:text-red-400" />
                </button>
            </div>
        </div>
    </div>
</template>