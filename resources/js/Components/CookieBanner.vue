<script setup>
import { ref, computed, onMounted } from 'vue';
import { Cookie, ShieldCheck, X } from 'lucide-vue-next';

const props = defineProps({
    themeMode: { type: String, default: 'dark' }
});

const emit = defineEmits(['open-privacy']);

const isLight = computed(() => props.themeMode === 'light');
const isVisible = ref(false);
const showDetails = ref(false);

const STORAGE_KEY = 'ingastro_cookie_consent';

onMounted(() => {
    if (typeof window !== 'undefined') {
        const saved = localStorage.getItem(STORAGE_KEY);
        if (!saved) {
            isVisible.value = true;
        }
    }
});

const saveConsent = (level) => {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({
        level, // 'all' | 'essential'
        timestamp: new Date().toISOString()
    }));
    isVisible.value = false;
};
</script>

<template>
    <transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="translate-y-6 opacity-0"
        enter-to-class="translate-y-0 opacity-100"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="translate-y-0 opacity-100"
        leave-to-class="translate-y-6 opacity-0"
    >
        <div
            v-if="isVisible"
            class="fixed bottom-4 inset-x-4 z-50 max-w-4xl mx-auto"
        >
            <div
                :class="isLight
                    ? 'bg-white/95 border-slate-200 text-slate-700 shadow-2xl'
                    : 'bg-slate-900/95 border-slate-800 text-slate-300 shadow-2xl shadow-black/60'"
                class="backdrop-blur-md border rounded-2xl p-4 sm:p-5 space-y-3"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 rounded-xl bg-amber-500/15 border border-amber-500/30 text-amber-500 shrink-0 mt-0.5">
                            <Cookie class="w-5 h-5" />
                        </div>
                        <div class="space-y-1">
                            <h4
                                :class="isLight ? 'text-slate-900' : 'text-white'"
                                class="text-xs sm:text-sm font-black uppercase tracking-wide"
                            >
                                Szanujemy Twoją prywatność (Cookies)
                            </h4>
                            <p class="text-xs leading-relaxed">
                                Używamy plików cookies oraz pamięci lokalnej przeglądarki (<code class="text-amber-500">localStorage</code>), aby zapewnić prawidłowe działanie systemu, utrzymać sesję logowania, zapamiętać zawartość koszyka oraz numer stolika QR. Szczegóły znajdziesz w
                                <button
                                    type="button"
                                    @click="emit('open-privacy')"
                                    class="text-amber-500 hover:text-amber-400 font-bold underline cursor-pointer"
                                >
                                    Polityce Prywatności
                                </button>.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="saveConsent('essential')"
                        class="text-slate-400 hover:text-amber-500 transition p-1 cursor-pointer shrink-0"
                        title="Zamknij (tylko niezbędne)"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- SZCZEGÓŁY TECHNICZNE (ROZWIJANE) -->
                <div
                    v-if="showDetails"
                    :class="isLight ? 'bg-slate-50 border-slate-200' : 'bg-[#0B0F19] border-slate-800'"
                    class="rounded-xl border p-3 text-[11px] space-y-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-emerald-500 flex items-center gap-1.5">
                            <ShieldCheck class="w-3.5 h-3.5" />
                            <span>Niezbędne i funkcjonalne (zawsze aktywne)</span>
                        </span>
                        <span class="text-[10px] uppercase font-mono opacity-70">Sesja, CSRF, Koszyk, Stolik QR</span>
                    </div>
                    <p class="opacity-80 leading-relaxed">
                        Odpowiadają za bezpieczeństwo formularzy, utrzymanie sesji zalogowanego użytkownika oraz zapamiętanie wybranych pozycji w koszyku zamówienia.
                    </p>
                </div>

                <!-- PRZYCISKI DECYZJI -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2 pt-1">
                    <button
                        type="button"
                        @click="showDetails = !showDetails"
                        class="text-[11px] font-bold uppercase tracking-wider text-slate-400 hover:text-amber-500 transition text-left cursor-pointer"
                    >
                        {{ showDetails ? 'Ukryj szczegóły' : 'Szczegóły plików cookies' }}
                    </button>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                        <button
                            type="button"
                            @click="saveConsent('essential')"
                            :class="isLight
                                ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200'
                                : 'bg-slate-800 hover:bg-slate-700 text-slate-300 border-slate-700'"
                            class="px-4 py-2 rounded-xl border text-xs font-bold uppercase tracking-wider transition cursor-pointer"
                        >
                            Tylko niezbędne
                        </button>
                        <button
                            type="button"
                            @click="saveConsent('all')"
                            class="px-5 py-2 rounded-xl bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white text-xs font-black uppercase tracking-wider shadow-md transition cursor-pointer"
                        >
                            Akceptuję wszystkie
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </transition>
</template>