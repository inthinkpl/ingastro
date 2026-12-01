<script setup>
import { ref, computed, watch } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    isOpen: { type: Boolean, default: false },
    product: { type: Object, default: null },
    variant: { type: Object, default: null },
    themeMode: { type: String, default: 'dark' }
});

const emit = defineEmits(['close', 'add-to-cart']);

const isLight = computed(() => props.themeMode === 'light');
const selectedModifiers = ref([]);

watch(() => props.isOpen, (val) => {
    if (val) selectedModifiers.value = [];
});

const formatPrice = (val) => Number(val || 0).toFixed(2);

const toggleModifier = (ingredient, action) => {
    const extraPrice = parseFloat(ingredient.extra_price || 0);
    const existingIdx = selectedModifiers.value.findIndex(m => m.ingredient_id === ingredient.id);

    if (existingIdx > -1) {
        if (selectedModifiers.value[existingIdx].action === action) {
            selectedModifiers.value.splice(existingIdx, 1);
            return;
        }
        selectedModifiers.value[existingIdx].action = action;
        selectedModifiers.value[existingIdx].extra_price = action === 'ADD' ? extraPrice : 0;
    } else {
        selectedModifiers.value.push({
            ingredient_id: ingredient.id,
            name: ingredient.name,
            action,
            extra_price: action === 'ADD' ? extraPrice : 0
        });
    }
};

const getModifierAction = (ingredientId) => {
    const found = selectedModifiers.value.find(m => m.ingredient_id === ingredientId);
    return found ? found.action : null;
};

const extrasTotal = computed(() => {
    return selectedModifiers.value.reduce((sum, mod) => {
        if (mod.action === 'ADD') {
            return sum + parseFloat(mod.extra_price || 0);
        }
        return sum;
    }, 0);
});

const totalUnitPrice = computed(() => {
    const base = parseFloat(props.variant?.price || 0);
    return Math.round((base + extrasTotal.value) * 100) / 100;
});

const handleConfirm = () => {
    if (!props.product || !props.variant) return;

    emit('add-to-cart', {
        variantId: props.variant.id,
        name: props.product.name,
        size: props.variant.size_name,
        price: totalUnitPrice.value,
        quantity: 1,
        modifiers: [...selectedModifiers.value]
    });

    emit('close');
};
</script>

<template>
    <div v-if="isOpen" class="fixed inset-0 bg-slate-950/75 flex items-center justify-center p-4 backdrop-blur-sm z-50">
        <div
            :class="isLight
                ? 'bg-white border-slate-200 text-slate-800 shadow-2xl'
                : 'bg-slate-900 border-slate-800 text-slate-200 shadow-2xl'"
            class="border rounded-2xl p-6 w-full max-w-md flex flex-col max-h-[85vh] transition-colors duration-200"
        >
            <div
                :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                class="border-b pb-3 mb-4 flex justify-between items-start"
            >
                <div>
                    <h3
                        :class="isLight ? 'text-amber-600' : 'text-amber-400'"
                        class="text-base font-bold uppercase tracking-wide"
                    >
                        Komponujesz własną pizzę
                    </h3>
                    <p
                        :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                        class="text-xs font-medium"
                    >
                        {{ product?.name }} ({{ variant?.size_name }}) — baza {{ formatPrice(variant?.price) }} zł
                    </p>
                </div>
                <button
                    type="button"
                    @click="$emit('close')"
                    :class="isLight ? 'text-slate-400 hover:text-slate-800' : 'text-slate-500 hover:text-white'"
                    class="transition cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="overflow-y-auto space-y-2 pr-1 flex-1">
                <div
                    v-for="ing in variant?.ingredients"
                    :key="ing.id"
                    :class="isLight
                        ? 'bg-slate-50 border-slate-200'
                        : 'bg-[#0B0F19] border-slate-800'"
                    class="p-3 rounded-xl border flex justify-between items-center gap-2 text-xs transition-colors"
                >
                    <div>
                        <span
                            :class="isLight ? 'text-slate-900' : 'text-slate-200'"
                            class="font-bold uppercase tracking-wide text-[11px] block"
                        >
                            {{ ing.name }}
                        </span>
                        <span
                            v-if="Number(ing.extra_price) > 0"
                            :class="isLight ? 'text-emerald-600' : 'text-emerald-400'"
                            class="text-[10px] font-mono font-semibold"
                        >
                            Extra: +{{ formatPrice(ing.extra_price) }} zł
                        </span>
                    </div>

                    <div class="flex space-x-2 shrink-0">
                        <button 
                            type="button"
                            @click="toggleModifier(ing, 'REMOVE')"
                            :class="getModifierAction(ing.id) === 'REMOVE'
                                ? 'bg-red-600 text-white border-red-500 shadow-sm'
                                : (isLight
                                    ? 'bg-white text-red-600 border-slate-200 hover:border-red-500'
                                    : 'bg-slate-900 text-red-400 border-slate-800 hover:border-red-500')"
                            class="px-3 py-1.5 text-[10px] font-bold rounded-lg border uppercase transition cursor-pointer"
                        >
                            Bez
                        </button>
                        <button 
                            type="button"
                            @click="toggleModifier(ing, 'ADD')"
                            :class="getModifierAction(ing.id) === 'ADD'
                                ? 'bg-emerald-600 text-white border-emerald-500 shadow-sm'
                                : (isLight
                                    ? 'bg-white text-emerald-700 border-slate-200 hover:border-emerald-500'
                                    : 'bg-slate-900 text-emerald-400 border-slate-800 hover:border-emerald-500')"
                            class="px-3 py-1.5 text-[10px] font-bold rounded-lg border uppercase transition cursor-pointer"
                        >
                            + Dodaj Extra<template v-if="Number(ing.extra_price) > 0"> (+{{ formatPrice(ing.extra_price) }} zł)</template>
                        </button>
                    </div>
                </div>
            </div>

            <div
                :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                class="pt-4 border-t mt-4 space-y-3"
            >
                <div class="flex items-center justify-between text-xs px-1">
                    <span
                        :class="isLight ? 'text-slate-600' : 'text-slate-400'"
                        class="font-semibold"
                    >
                        Cena pozycji z dodatkami:
                    </span>
                    <span
                        :class="isLight ? 'text-amber-600' : 'text-amber-400'"
                        class="text-base font-black font-mono"
                    >
                        {{ formatPrice(totalUnitPrice) }} zł
                    </span>
                </div>

                <div class="flex space-x-3">
                    <button
                        type="button"
                        @click="$emit('close')"
                        :class="isLight
                            ? 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                            : 'bg-slate-800 hover:bg-slate-700 text-slate-300'"
                        class="w-1/3 py-3 rounded-xl text-xs font-bold uppercase tracking-wider transition cursor-pointer"
                    >
                        Anuluj
                    </button>
                    <button
                        type="button"
                        @click="handleConfirm"
                        class="w-2/3 bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl text-xs uppercase tracking-wider transition shadow-md cursor-pointer"
                    >
                        Dodaj ({{ formatPrice(totalUnitPrice) }} zł)
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>