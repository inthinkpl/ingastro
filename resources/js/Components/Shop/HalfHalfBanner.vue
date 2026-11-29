<script setup>
import { computed } from 'vue';
import { Pizza } from 'lucide-vue-next';

const props = defineProps({
    themeMode: { type: String, default: 'dark' }
});

defineEmits(['open-modal']);

const isLight = computed(() => props.themeMode === 'light');
</script>

<template>
    <div
        :class="isLight
            ? 'bg-gradient-to-r from-amber-50 via-red-50 to-amber-50 border-amber-300 shadow-md'
            : 'bg-gradient-to-r from-amber-500/10 via-red-600/10 to-amber-500/10 border-amber-500/30 shadow-xl'"
        class="mb-12 border rounded-2xl p-6 flex flex-col sm:flex-row items-center justify-between gap-4"
    >
        <div class="flex items-center space-x-4">
            <div
                :class="isLight
                    ? 'bg-amber-500/15 border-amber-400/40 text-amber-600'
                    : 'bg-amber-500/20 border-amber-500/40 text-amber-400'"
                class="p-3 border rounded-2xl shrink-0"
            >
                <Pizza class="w-8 h-8" />
            </div>
            <div>
                <h3
                    :class="isLight ? 'text-slate-900' : 'text-white'"
                    class="text-base sm:text-lg font-black uppercase tracking-wide"
                >
                    Nie możesz się zdecydować? Stwórz Pizzę Pół na Pół! 🍕🍕
                </h3>
                <p
                    :class="isLight ? 'text-slate-600' : 'text-slate-300'"
                    class="text-xs mt-0.5"
                >
                    Połącz dwa dowolne smaki na jednej pizzy. Cena zostanie automatycznie obliczona.
                </p>
            </div>
        </div>
        <button 
            @click="$emit('open-modal')"
            class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-black px-6 py-3 rounded-xl text-xs uppercase tracking-wider transition cursor-pointer shrink-0 shadow-lg"
        >
            Skomponuj Pół na Pół
        </button>
    </div>
</template>