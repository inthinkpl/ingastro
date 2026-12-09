<script setup>
import { ref, computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Pizza, X, CheckCircle2 } from 'lucide-vue-next';

const props = defineProps({
    isOpen: { type: Boolean, default: false },
    products: { type: Array, default: () => [] },
    themeMode: { type: String, default: '' }
});

const emit = defineEmits(['close', 'add-to-cart']);

const page = usePage();
const isLight = computed(() => {
    const mode = props.themeMode || page.props.storeSettings?.theme_mode || 'dark';
    return mode === 'light';
});

const pizzaProducts = computed(() => props.products.filter(p => p.category?.toLowerCase() === 'pizza'));

const availableSizes = computed(() => {
    const sizeMap = new Map();
    pizzaProducts.value.forEach(p => {
        p.variants?.forEach(v => {
            if (!sizeMap.has(v.size_name)) {
                sizeMap.set(v.size_name, v.size_name);
            }
        });
    });
    return Array.from(sizeMap.keys());
});

const selectedSize = ref('');
const selectedLeft = ref(pizzaProducts.value[0] || null);
const selectedRight = ref(pizzaProducts.value[1] || pizzaProducts.value[0] || null);

if (availableSizes.value.length > 0) {
    selectedSize.value = availableSizes.value[0];
}

watch(
    () => [props.isOpen, pizzaProducts.value],
    () => {
        if (!selectedSize.value && availableSizes.value.length > 0) {
            selectedSize.value = availableSizes.value[0];
        }
        if (!selectedLeft.value && pizzaProducts.value.length > 0) {
            selectedLeft.value = pizzaProducts.value[0];
        }
        if (!selectedRight.value && pizzaProducts.value.length > 0) {
            selectedRight.value = pizzaProducts.value[1] || pizzaProducts.value[0];
        }
    },
    { immediate: true }
);

const calculatedPrice = computed(() => {
    if (!selectedLeft.value || !selectedRight.value || !selectedSize.value) return 0;
    const leftVar = selectedLeft.value.variants?.find(v => v.size_name === selectedSize.value);
    const rightVar = selectedRight.value.variants?.find(v => v.size_name === selectedSize.value);
    return Math.max(leftVar ? parseFloat(leftVar.price) : 0, rightVar ? parseFloat(rightVar.price) : 0);
});

const handleAddToCart = () => {
    if (!selectedLeft.value || !selectedRight.value || !selectedSize.value) return;

    const leftVar = selectedLeft.value.variants?.find(v => v.size_name === selectedSize.value);
    const rightVar = selectedRight.value.variants?.find(v => v.size_name === selectedSize.value);

    if (!leftVar || !rightVar) {
        alert('Jeden z wybranych smaków nie posiada tego rozmiaru.');
        return;
    }

    emit('add-to-cart', {
        variantId: leftVar.id,
        name: `Pizza ½ na ½ (${selectedLeft.value.name} + ${selectedRight.value.name})`,
        size: selectedSize.value,
        price: calculatedPrice.value,
        quantity: 1,
        modifiers: []
    });

    emit('close');
};
</script>

<template>
    <div
        v-if="isOpen"
        :class="isLight ? 'bg-slate-900/50' : 'bg-black/80'"
        class="fixed inset-0 flex items-center justify-center p-4 backdrop-blur-sm z-50 transition-colors"
    >
        <div
            :class="isLight
                ? 'bg-white border-slate-200 text-slate-700'
                : 'bg-slate-900 border-slate-800 text-slate-300'"
            class="border rounded-2xl p-6 w-full max-w-lg shadow-2xl flex flex-col max-h-[90vh] transition-colors"
        >
            <!-- NAGŁÓWEK -->
            <div
                :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                class="border-b pb-3 mb-4 flex justify-between items-start"
            >
                <div>
                    <h3
                        :class="isLight ? 'text-amber-600' : 'text-amber-400'"
                        class="text-sm font-bold uppercase tracking-wide flex items-center space-x-1.5"
                    >
                        <Pizza class="w-4 h-4" />
                        <span>Konfigurator Pizzy Pół na Pół</span>
                    </h3>
                    <p
                        :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                        class="text-xs mt-0.5"
                    >
                        Wybierz rozmiar oraz dwa smaki, które chcesz połączyć.
                    </p>
                </div>
                <button
                    type="button"
                    @click="$emit('close')"
                    :class="isLight ? 'text-slate-400 hover:text-slate-900' : 'text-slate-500 hover:text-white'"
                    class="transition cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- TREŚĆ -->
            <div class="overflow-y-auto space-y-5 pr-1 flex-1">
                <div class="space-y-2">
                    <label
                        :class="isLight ? 'text-slate-700' : 'text-slate-300'"
                        class="block text-xs font-bold uppercase tracking-wide"
                    >
                        1. Wybierz Rozmiar:
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <button 
                            v-for="size in availableSizes" 
                            :key="size"
                            type="button"
                            @click="selectedSize = size"
                            :class="selectedSize === size
                                ? 'bg-amber-500 text-slate-950 font-black border-amber-500 shadow-sm'
                                : (isLight
                                    ? 'bg-slate-50 text-slate-700 border-slate-200 hover:border-slate-300'
                                    : 'bg-[#0B0F19] text-slate-300 border-slate-800 hover:border-slate-700')"
                            class="p-2.5 rounded-xl border text-xs uppercase font-bold transition cursor-pointer text-center"
                        >
                            {{ size }}
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <label
                        :class="isLight ? 'text-slate-700' : 'text-slate-300'"
                        class="block text-xs font-bold uppercase tracking-wide"
                    >
                        2. Pierwsza Połówka (Lewa Strona):
                    </label>
                    <select
                        v-model="selectedLeft"
                        :class="isLight
                            ? 'bg-slate-50 border-slate-200 text-slate-900 focus:bg-white'
                            : 'bg-[#0B0F19] border-slate-800 text-white'"
                        class="w-full border focus:border-amber-500 focus:outline-none rounded-xl p-2.5 text-xs uppercase font-bold transition cursor-pointer"
                    >
                        <option v-for="p in pizzaProducts" :key="p.id" :value="p">{{ p.name }}</option>
                    </select>
                </div>

                <div class="space-y-2">
                    <label
                        :class="isLight ? 'text-slate-700' : 'text-slate-300'"
                        class="block text-xs font-bold uppercase tracking-wide"
                    >
                        3. Druga Połówka (Prawa Strona):
                    </label>
                    <select
                        v-model="selectedRight"
                        :class="isLight
                            ? 'bg-slate-50 border-slate-200 text-slate-900 focus:bg-white'
                            : 'bg-[#0B0F19] border-slate-800 text-white'"
                        class="w-full border focus:border-amber-500 focus:outline-none rounded-xl p-2.5 text-xs uppercase font-bold transition cursor-pointer"
                    >
                        <option v-for="p in pizzaProducts" :key="p.id" :value="p">{{ p.name }}</option>
                    </select>
                </div>

                <div
                    :class="isLight
                        ? 'bg-slate-50 border-slate-200'
                        : 'bg-[#0B0F19] border-slate-800'"
                    class="p-4 rounded-xl border space-y-2"
                >
                    <span
                        :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                        class="text-[11px] font-bold uppercase tracking-wider block"
                    >
                        Podsumowanie Twojej Pizzy:
                    </span>
                    <div
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-xs font-bold flex justify-between items-center"
                    >
                        <span>½ {{ selectedLeft?.name }} + ½ {{ selectedRight?.name }}</span>
                    </div>
                    <div
                        :class="isLight ? 'text-slate-600 border-slate-200' : 'text-slate-400 border-slate-800'"
                        class="text-xs flex justify-between items-center pt-1 border-t"
                    >
                        <span>
                            Rozmiar:
                            <strong :class="isLight ? 'text-slate-900' : 'text-slate-200'">{{ selectedSize }}</strong>
                        </span>
                        <span
                            :class="isLight ? 'text-emerald-600' : 'text-emerald-400'"
                            class="text-base font-black font-mono"
                        >
                            {{ calculatedPrice.toFixed(2) }} zł
                        </span>
                    </div>
                </div>
            </div>

            <!-- STOPKA -->
            <div
                :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                class="flex space-x-3 pt-4 border-t mt-4"
            >
                <button
                    type="button"
                    @click="$emit('close')"
                    :class="isLight
                        ? 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                        : 'bg-slate-800 hover:bg-slate-700 text-slate-300'"
                    class="w-1/3 py-2.5 rounded-xl text-xs font-bold uppercase transition cursor-pointer"
                >
                    Anuluj
                </button>
                <button
                    type="button"
                    @click="handleAddToCart"
                    class="w-2/3 bg-amber-500 hover:bg-amber-600 text-slate-950 font-extrabold py-2.5 rounded-xl text-xs uppercase transition shadow-md cursor-pointer flex items-center justify-center space-x-1.5"
                >
                    <CheckCircle2 class="w-4 h-4" />
                    <span>Dodaj Pół na Pół do koszyka</span>
                </button>
            </div>
        </div>
    </div>
</template>