<script setup>
import { ref, computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { 
    Pizza, 
    AlertCircle, 
    CheckCircle2, 
    ChevronUp, 
    ChevronDown, 
    X, 
    Plus, 
    Minus, 
    ShoppingBag, 
    Utensils 
} from 'lucide-vue-next';

const props = defineProps({
    products: Array,
    ingredients: Array // Odbieramy składniki z backendu
});

const cart = ref([]);

// Stan do kontrolowania, który przedmiot w koszyku ma otwarte menu modyfikatorów
const activeModifierIndex = ref(null);

const form = useForm({
    type: 'lokal',
    payment_method: 'karta',
    delivery_address: '',
    items: []
});

const page = usePage();
const successMessage = computed(() => page.props.flash?.success);
const errorMessage = computed(() => page.props.errors?.error);

const addToCart = (product, variant) => {
    cart.value.push({
        product_variant_id: variant.id,
        product_name: product.name,
        size_name: variant.size_name,
        price: parseFloat(variant.price),
        quantity: 1,
        modifiers: [] // Tablica na modyfikatory: { ingredient_id, name, action }
    });
    // Automatycznie otwieramy modyfikatory dla nowo dodanej pozycji
    activeModifierIndex.value = cart.value.length - 1;
};

const removeFromCart = (index) => {
    if (activeModifierIndex.value === index) activeModifierIndex.value = null;
    cart.value.splice(index, 1);
};

// Funkcja dodająca/zmieniająca modyfikator dla danej pozycji w koszyku
const toggleModifier = (itemIndex, ingredient, action) => {
    const item = cart.value[itemIndex];
    
    // Szukamy, czy ten składnik ma już przypisaną akcję w tym produkcie
    const existingModIndex = item.modifiers.findIndex(m => m.ingredient_id === ingredient.id);

    if (existingModIndex !== -1) {
        // Jeśli kliknięto tę samą akcję, która już jest – usuwamy modyfikator (cofnięcie zmiany)
        if (item.modifiers[existingModIndex].action === action) {
            item.modifiers.splice(existingModIndex, 1);
        } else {
            // Jeśli akcja jest inna (np. zmiana z REMOVE na ADD), podmieniamy ją
            item.modifiers[existingModIndex].action = action;
        }
    } else {
        // Dodajemy nowy modyfikator
        item.modifiers.push({
            ingredient_id: ingredient.id,
            name: ingredient.name,
            action: action
        });
    }
};

// Pomocnicza funkcja do sprawdzania statusu przycisku modyfikatora
const hasModifier = (itemIndex, ingredientId, action) => {
    const item = cart.value[itemIndex];
    return item?.modifiers.some(m => m.ingredient_id === ingredientId && m.action === action);
};

const cartTotal = computed(() => {
    return cart.value.reduce((sum, item) => sum + (item.price * item.quantity), 0).toFixed(2);
});

const submitOrder = () => {
    form.items = cart.value.map(item => ({
        product_variant_id: item.product_variant_id,
        quantity: item.quantity,
        modifiers: item.modifiers.map(m => ({
            ingredient_id: m.ingredient_id,
            action: m.action
        }))
    }));

    form.post(route('order.store'), {
        onSuccess: () => {
            cart.value = [];
            activeModifierIndex.value = null;
        }
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 p-6 transition-colors duration-200">
        <header class="mb-6 border-b border-slate-200 dark:border-slate-800 pb-4 flex justify-between items-center">
            <h1 class="text-2xl font-bold tracking-wider text-orange-600 dark:text-orange-500 flex items-center space-x-2">
                <Pizza class="w-7 h-7 text-orange-600 dark:text-orange-500 shrink-0" />
                <span>Ingastro</span>
            </h1>
            <span class="bg-slate-200 dark:bg-slate-800 px-3 py-1 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-400">
                Moduł: POS + Modyfikatory
            </span>
        </header>

        <div v-if="successMessage" class="mb-4 p-4 bg-emerald-600 text-white rounded-xl font-bold shadow flex items-center space-x-2">
            <CheckCircle2 class="w-5 h-5 shrink-0" />
            <span>{{ successMessage }}</span>
        </div>
        <div v-if="errorMessage" class="mb-4 p-4 bg-red-600 text-white rounded-xl font-bold shadow flex items-center space-x-2">
            <AlertCircle class="w-5 h-5 shrink-0" />
            <span>{{ errorMessage }}</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
            <div class="lg:col-span-2 bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-lg dark:shadow-xl transition-colors duration-200">
                <h2 class="text-xl font-semibold mb-4 text-slate-800 dark:text-slate-300 flex items-center space-x-2">
                    <Utensils class="w-5 h-5 text-orange-600 dark:text-orange-500" />
                    <span>Menu Restauracji</span>
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-for="product in products" :key="product.id" class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/40 transition-colors">
                        <div class="font-bold text-lg mb-1 text-orange-600 dark:text-orange-400">{{ product.name }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mb-3 uppercase tracking-wider font-semibold">{{ product.category }}</div>
                        
                        <div class="space-y-2">
                            <button 
                                v-for="variant in product.variants" 
                                :key="variant.id"
                                @click="addToCart(product, variant)"
                                class="w-full text-left bg-slate-100 hover:bg-orange-600 hover:text-white dark:bg-slate-800 dark:hover:bg-orange-600 transition-colors px-3 py-2 rounded-xl flex justify-between items-center text-sm text-slate-800 dark:text-slate-200 cursor-pointer group"
                            >
                                <span>{{ variant.size_name }}</span>
                                <span class="font-bold text-orange-600 dark:text-orange-400 group-hover:text-white transition-colors font-mono">{{ variant.price }} zł</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-lg dark:shadow-xl flex flex-col justify-between transition-colors duration-200">
                <div>
                    <h2 class="text-xl font-semibold mb-4 text-slate-800 dark:text-slate-300 flex items-center space-x-2">
                        <ShoppingBag class="w-5 h-5 text-orange-600 dark:text-orange-500" />
                        <span>Aktualny Koszyk</span>
                    </h2>

                    <div v-if="cart.length === 0" class="text-slate-400 dark:text-slate-500 text-center py-8 italic">
                        Koszyk jest pusty.
                    </div>
                    
                    <div v-else class="space-y-3 max-h-[28rem] overflow-y-auto pr-2 mb-4">
                        <div v-for="(item, index) in cart" :key="index" class="bg-slate-50 dark:bg-slate-950/60 rounded-xl border border-slate-200 dark:border-slate-800 p-3 transition-colors">
                            <div class="flex justify-between items-center">
                                <div>
                                    <div class="font-bold text-sm text-slate-900 dark:text-white">{{ item.product_name }}</div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ item.size_name }}</div>
                                </div>
                                <div class="flex items-center space-x-3">
                                    <span class="font-bold text-sm text-orange-600 dark:text-orange-400 font-mono">{{ item.price.toFixed(2) }} zł</span>
                                    <button @click="removeFromCart(index)" class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-600 p-1 rounded-lg transition cursor-pointer">
                                        <X class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>

                            <div v-if="item.modifiers.length > 0" class="mt-2 flex flex-wrap gap-1">
                                <span 
                                    v-for="mod in item.modifiers" 
                                    :key="mod.ingredient_id"
                                    :class="mod.action === 'ADD' ? 'bg-emerald-100 text-emerald-800 border-emerald-300 dark:bg-emerald-900/60 dark:text-emerald-300 dark:border-emerald-700' : 'bg-red-100 text-red-800 border-red-300 dark:bg-red-900/60 dark:text-red-300 dark:border-red-700'"
                                    class="text-[10px] px-2 py-0.5 rounded-md border font-semibold uppercase"
                                >
                                    {{ mod.action === 'ADD' ? '+' : 'bez:' }} {{ mod.name }}
                                </span>
                            </div>

                            <div class="mt-2 pt-2 border-t border-slate-200 dark:border-slate-800 flex justify-between items-center">
                                <button 
                                    @click="activeModifierIndex = activeModifierIndex === index ? null : index"
                                    class="text-xs font-semibold text-orange-600 dark:text-orange-400 hover:text-orange-700 dark:hover:text-orange-300 flex items-center space-x-1 cursor-pointer"
                                >
                                    <component :is="activeModifierIndex === index ? ChevronUp : ChevronDown" class="w-4 h-4 shrink-0" />
                                    <span>{{ activeModifierIndex === index ? 'Ukryj modyfikatory' : 'Składniki / Modyfikacje' }}</span>
                                </button>
                            </div>

                            <div v-if="activeModifierIndex === index" class="mt-3 pt-3 border-t border-slate-200 dark:border-slate-800 space-y-2 bg-slate-100 dark:bg-slate-950 p-2.5 rounded-xl transition-colors">
                                <div v-for="ing in ingredients" :key="ing.id" class="flex justify-between items-center text-xs">
                                    <span class="text-slate-700 dark:text-slate-300 font-medium">{{ ing.name }}</span>
                                    <div class="flex space-x-1">
                                        <button 
                                            @click="toggleModifier(index, ing, 'ADD')"
                                            :class="hasModifier(index, ing.id, 'ADD') ? 'bg-emerald-600 text-white font-bold' : 'bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-400 hover:bg-slate-300 dark:hover:bg-slate-700'"
                                            class="px-2 py-1 rounded-md text-[10px] transition-colors cursor-pointer flex items-center space-x-0.5"
                                        >
                                            <Plus class="w-3 h-3" />
                                            <span>EXTRA</span>
                                        </button>
                                        <button 
                                            @click="toggleModifier(index, ing, 'REMOVE')"
                                            :class="hasModifier(index, ing.id, 'REMOVE') ? 'bg-red-600 text-white font-bold' : 'bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-400 hover:bg-slate-300 dark:hover:bg-slate-700'"
                                            class="px-2 py-1 rounded-md text-[10px] transition-colors cursor-pointer flex items-center space-x-0.5"
                                        >
                                            <Minus class="w-3 h-3" />
                                            <span>BEZ</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <div class="border-t border-slate-200 dark:border-slate-800 pt-4 space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase mb-2">Typ Zamówienia</label>
                            <select v-model="form.type" class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm focus:outline-none focus:border-orange-500 text-slate-900 dark:text-white cursor-pointer font-medium transition">
                                <option value="lokal" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Konsumpcja na miejscu</option>
                                <option value="wynos" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Na wynos</option>
                                <option value="dostawa" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Dostawa pod adres</option>
                            </select>
                        </div>

                        <div v-if="form.type === 'dostawa'">
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase mb-2">Adres Dostawy (Białystok)</label>
                            <input v-model="form.delivery_address" type="text" placeholder="np. ul. Legionowa 10/2" class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm focus:outline-none focus:border-orange-500 text-slate-900 dark:text-white placeholder-slate-400 transition" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase mb-2">Płatność</label>
                            <select v-model="form.payment_method" class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm focus:outline-none focus:border-orange-500 text-slate-900 dark:text-white cursor-pointer font-medium transition">
                                <option value="karta" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Karta płatnicza</option>
                                <option value="gotowka" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Gotówka</option>
                                <option value="BLIK" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">BLIK</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 dark:border-slate-800 pt-4 mt-6">
                    <div class="flex justify-between items-center mb-4">
                        <span class="text-slate-500 dark:text-slate-400 font-semibold">Razem do zapłaty:</span>
                        <span class="text-2xl font-black text-orange-600 dark:text-orange-500 font-mono">{{ cartTotal }} zł</span>
                    </div>

                    <button 
                        @click="submitOrder"
                        :disabled="cart.length === 0 || form.processing"
                        class="w-full bg-orange-600 hover:bg-orange-500 disabled:bg-slate-200 dark:disabled:bg-slate-800 disabled:text-slate-400 dark:disabled:text-slate-500 text-white font-bold py-3 px-4 rounded-xl transition-colors tracking-wide uppercase text-sm cursor-pointer shadow-md"
                    >
                        {{ form.processing ? 'Przetwarzanie...' : 'Zatwierdź i Wyślij (Zapisz w DB)' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>