<script setup>
import { ref, computed, watch } from 'vue';
import { X, Check, AlertCircle, ShoppingBag, Plus, Minus } from 'lucide-vue-next';

const props = defineProps({
    isOpen: { type: Boolean, default: false },
    product: { type: Object, default: null },
    variant: { type: Object, default: null },
    hasBomModule: { type: Boolean, default: false },
    themeMode: { type: String, default: 'dark' }
});

const emit = defineEmits(['close', 'confirm']);

const isLight = computed(() => props.themeMode === 'light');
const quantity = ref(1);
const selectedMap = ref({}); // { [groupId]: number[] }
const selectedModifiers = ref([]); // [{ ingredient_id, name, action: 'ADD'|'REMOVE', extra_price }]

const optionGroups = computed(() => {
    if (!props.product) return [];
    return props.product.active_option_groups || props.product.option_groups || [];
});

// Składniki BOM pokazują się wtedy, gdy moduł BOM jest aktywny oraz produkt ma zaznaczony ptaszek show_bom_ingredients
const bomIngredients = computed(() => {
    if (!props.hasBomModule || !props.product || !props.variant) return [];
    if (!props.product.show_bom_ingredients) return [];
    return props.variant.ingredients || [];
});

const getGroupOptions = (group) => {
    return group.active_options || group.options || [];
};

const formatPrice = (val) => Number(val || 0).toFixed(2);

// Reset przy otwarciu nowego produktu/wariantu
watch(
    () => [props.isOpen, props.product?.id, props.variant?.id],
    ([open]) => {
        if (!open) return;
        quantity.value = 1;
        selectedModifiers.value = [];
        const initial = {};
        for (const group of optionGroups.value) {
            initial[group.id] = [];
        }
        selectedMap.value = initial;
    },
    { immediate: true }
);

const isOptionSelected = (groupId, optionId) => {
    return (selectedMap.value[groupId] || []).includes(optionId);
};

const toggleOption = (group, option) => {
    const current = [...(selectedMap.value[group.id] || [])];

    if (group.selection_type === 'single') {
        selectedMap.value = {
            ...selectedMap.value,
            [group.id]: [option.id]
        };
        return;
    }

    const idx = current.indexOf(option.id);
    if (idx !== -1) {
        current.splice(idx, 1);
    } else {
        if (group.max_selections && current.length >= Number(group.max_selections)) {
            return;
        }
        current.push(option.id);
    }

    selectedMap.value = {
        ...selectedMap.value,
        [group.id]: current
    };
};

// Modyfikatory składników BOM (Bez / + Dodaj Extra)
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

const isGroupValid = (group) => {
    const chosenCount = (selectedMap.value[group.id] || []).length;
    const minReq = group.is_required ? Math.max(1, Number(group.min_selections || 1)) : 0;
    return chosenCount >= minReq;
};

const missingRequiredGroups = computed(() => {
    return optionGroups.value.filter(g => !isGroupValid(g));
});

const canConfirm = computed(() => missingRequiredGroups.value.length === 0);

const selectedOptionsSnapshot = computed(() => {
    const list = [];
    for (const group of optionGroups.value) {
        const chosenIds = selectedMap.value[group.id] || [];
        const options = getGroupOptions(group);
        for (const opt of options) {
            if (chosenIds.includes(opt.id)) {
                list.push({
                    group_id: group.id,
                    group_name: group.name,
                    option_id: opt.id,
                    name: opt.name,
                    price: parseFloat(opt.price_modifier || 0)
                });
            }
        }
    }
    return list;
});

const optionsExtrasTotal = computed(() => {
    return selectedOptionsSnapshot.value.reduce((sum, opt) => sum + opt.price, 0);
});

const bomExtrasTotal = computed(() => {
    return selectedModifiers.value.reduce((sum, mod) => {
        if (mod.action === 'ADD') {
            return sum + parseFloat(mod.extra_price || 0);
        }
        return sum;
    }, 0);
});

const unitPrice = computed(() => {
    const base = parseFloat(props.variant?.price || 0);
    return Number((base + optionsExtrasTotal.value + bomExtrasTotal.value).toFixed(2));
});

const totalPrice = computed(() => {
    return Number((unitPrice.value * quantity.value).toFixed(2));
});

const handleConfirm = () => {
    if (!canConfirm.value || !props.product || !props.variant) return;

    const optionsSummary = selectedOptionsSnapshot.value.map(o => o.name).join(', ');
    const displaySize = optionsSummary
        ? `${props.variant.size_name} (${optionsSummary})`
        : props.variant.size_name;

    emit('confirm', {
        variantId: props.variant.id,
        name: props.product.name,
        size: displaySize,
        baseSize: props.variant.size_name,
        price: unitPrice.value,
        quantity: quantity.value,
        selected_options: selectedOptionsSnapshot.value,
        modifiers: [...selectedModifiers.value]
    });

    emit('close');
};
</script>

<template>
    <div
        v-if="isOpen && product && variant"
        class="fixed inset-0 bg-black/80 flex items-center justify-center p-4 backdrop-blur-sm z-50"
    >
        <div
            :class="isLight
                ? 'bg-white border-slate-200 text-slate-800'
                : 'bg-slate-900 border-slate-800 text-slate-200'"
            class="border rounded-3xl w-full max-w-xl shadow-2xl flex flex-col max-h-[90vh] overflow-hidden"
        >
            <!-- NAGŁÓWEK -->
            <div
                :class="isLight ? 'border-slate-200 bg-slate-50' : 'border-slate-800 bg-slate-950/60'"
                class="px-6 py-4 border-b flex items-start justify-between gap-4"
            >
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-amber-500">
                        Dostosuj zamówienie
                    </span>
                    <h3
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-lg font-black leading-tight mt-0.5"
                    >
                        {{ product.name }} — {{ variant.size_name }}
                    </h3>
                    <p
                        v-if="product.description"
                        :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                        class="text-xs mt-1 line-clamp-2"
                    >
                        {{ product.description }}
                    </p>
                </div>

                <button
                    type="button"
                    @click="emit('close')"
                    class="p-2 rounded-xl text-slate-400 hover:text-amber-500 transition cursor-pointer shrink-0"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- LISTA GRUP OPCJI + SKŁADNIKI BOM -->
            <div class="p-6 overflow-y-auto space-y-6 flex-1">
                <!-- 1. GRUPY WYBORU -->
                <div
                    v-for="group in optionGroups"
                    :key="group.id"
                    :class="[
                        !isGroupValid(group)
                            ? (isLight ? 'border-red-300 bg-red-50/40' : 'border-red-500/40 bg-red-950/10')
                            : (isLight ? 'border-slate-200 bg-slate-50/60' : 'border-slate-800 bg-slate-950/40')
                    ]"
                    class="rounded-2xl border p-4 space-y-3 transition-colors"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h4
                                :class="isLight ? 'text-slate-900' : 'text-white'"
                                class="text-sm font-black uppercase tracking-wide"
                            >
                                {{ group.name }}
                            </h4>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                <template v-if="group.selection_type === 'single'">
                                    Wybierz 1 opcję
                                </template>
                                <template v-else-if="group.max_selections">
                                    Wybierz maksymalnie {{ group.max_selections }} opcji
                                </template>
                                <template v-else>
                                    Możesz wybrać wiele opcji
                                </template>
                            </p>
                        </div>

                        <span
                            v-if="group.is_required"
                            :class="isGroupValid(group)
                                ? 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30'
                                : 'bg-red-500/15 text-red-500 border-red-500/30'"
                            class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider border shrink-0"
                        >
                            {{ isGroupValid(group) ? 'Wybrano' : 'Wymagane' }}
                        </span>
                        <span
                            v-else
                            class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-500/10 text-slate-400 border border-slate-500/20 shrink-0"
                        >
                            Opcjonalne
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button
                            v-for="opt in getGroupOptions(group)"
                            :key="opt.id"
                            type="button"
                            @click="toggleOption(group, opt)"
                            :class="[
                                isOptionSelected(group.id, opt.id)
                                    ? 'bg-amber-500/15 border-amber-500 text-amber-500 shadow-sm'
                                    : (isLight
                                        ? 'bg-white border-slate-200 text-slate-700 hover:border-slate-300'
                                        : 'bg-slate-900 border-slate-800 text-slate-300 hover:border-slate-700')
                            ]"
                            class="p-3 rounded-xl border text-left transition flex items-center justify-between gap-2 cursor-pointer"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    :class="[
                                        group.selection_type === 'single' ? 'rounded-full' : 'rounded-md',
                                        isOptionSelected(group.id, opt.id)
                                            ? 'bg-amber-500 border-amber-500 text-slate-950'
                                            : 'border-slate-500/50'
                                    ]"
                                    class="w-4 h-4 border flex items-center justify-center shrink-0"
                                >
                                    <Check v-if="isOptionSelected(group.id, opt.id)" class="w-3 h-3 stroke-[3]" />
                                </span>
                                <span
                                    :class="isOptionSelected(group.id, opt.id)
                                        ? (isLight ? 'text-slate-900 font-bold' : 'text-white font-bold')
                                        : 'font-medium'"
                                    class="text-xs truncate"
                                >
                                    {{ opt.name }}
                                </span>
                            </div>

                            <span
                                v-if="parseFloat(opt.price_modifier || 0) > 0"
                                class="text-[11px] font-mono font-bold text-amber-500 shrink-0"
                            >
                                +{{ parseFloat(opt.price_modifier).toFixed(2) }} zł
                            </span>
                        </button>
                    </div>
                </div>

                <!-- 2. SKŁADNIKI DANIA Z RECEPTURY BOM (BEZ / EXTRA) -->
                <div
                    v-if="bomIngredients.length > 0"
                    :class="isLight ? 'border-slate-200 bg-slate-50/60' : 'border-slate-800 bg-slate-950/40'"
                    class="rounded-2xl border p-4 space-y-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h4
                                :class="isLight ? 'text-slate-900' : 'text-white'"
                                class="text-sm font-black uppercase tracking-wide"
                            >
                                Składniki dania (Bez / Extra)
                            </h4>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                Usuń wybrany składnik lub dodaj podwójną porcję extra.
                            </p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-500/10 text-slate-400 border border-slate-500/20 shrink-0">
                            Opcjonalne
                        </span>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="ing in bomIngredients"
                            :key="ing.id"
                            :class="isLight
                                ? 'bg-white border-slate-200'
                                : 'bg-slate-900 border-slate-800'"
                            class="p-2.5 rounded-xl border flex justify-between items-center gap-2 text-xs transition-colors"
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
                                            ? 'bg-slate-50 text-red-600 border-slate-200 hover:border-red-500'
                                            : 'bg-slate-950 text-red-400 border-slate-800 hover:border-red-500')"
                                    class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg border uppercase transition cursor-pointer"
                                >
                                    Bez
                                </button>
                                <button
                                    type="button"
                                    @click="toggleModifier(ing, 'ADD')"
                                    :class="getModifierAction(ing.id) === 'ADD'
                                        ? 'bg-emerald-600 text-white border-emerald-500 shadow-sm'
                                        : (isLight
                                            ? 'bg-slate-50 text-emerald-700 border-slate-200 hover:border-emerald-500'
                                            : 'bg-slate-950 text-emerald-400 border-slate-800 hover:border-emerald-500')"
                                    class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg border uppercase transition cursor-pointer"
                                >
                                    + Extra<template v-if="Number(ing.extra_price) > 0"> (+{{ formatPrice(ing.extra_price) }} zł)</template>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STOPKA Z WALIDACJĄ I PRZYCISKIEM DODANIA DO KOSZYKA -->
            <div
                :class="isLight ? 'border-slate-200 bg-slate-50' : 'border-slate-800 bg-slate-950/80'"
                class="px-6 py-4 border-t space-y-3"
            >
                <div
                    v-if="missingRequiredGroups.length > 0"
                    class="flex items-center gap-2 text-xs font-bold text-red-500"
                >
                    <AlertCircle class="w-4 h-4 shrink-0" />
                    <span>
                        Wybierz obowiązkowe opcje: {{ missingRequiredGroups.map(g => g.name).join(', ') }}
                    </span>
                </div>

                <div class="flex items-center justify-between gap-4">
                    <!-- LICZNIK ILOŚCI -->
                    <div
                        :class="isLight ? 'bg-white border-slate-200' : 'bg-slate-900 border-slate-800'"
                        class="flex items-center border rounded-xl overflow-hidden"
                    >
                        <button
                            type="button"
                            @click="quantity = Math.max(1, quantity - 1)"
                            class="p-2.5 text-slate-400 hover:text-amber-500 transition cursor-pointer"
                        >
                            <Minus class="w-4 h-4" />
                        </button>
                        <span class="px-3 text-sm font-black font-mono">{{ quantity }}</span>
                        <button
                            type="button"
                            @click="quantity++"
                            class="p-2.5 text-slate-400 hover:text-amber-500 transition cursor-pointer"
                        >
                            <Plus class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- PRZYCISK DODAJ DO KOSZYKA -->
                    <button
                        type="button"
                        @click="handleConfirm"
                        :disabled="!canConfirm"
                        class="flex-1 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 disabled:from-slate-600 disabled:to-slate-700 disabled:opacity-50 disabled:cursor-not-allowed text-white font-black text-xs uppercase tracking-wider py-3.5 px-5 rounded-xl shadow-lg transition flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <ShoppingBag class="w-4 h-4" />
                        <span>Dodaj do koszyka • {{ totalPrice.toFixed(2) }} zł</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>