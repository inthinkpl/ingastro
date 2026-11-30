<script setup>
import { ref } from 'vue';
import { useForm, router, Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { ShoppingCart } from 'lucide-vue-next';

// Komponenty cząstkowe
import ProductGrid from './Partials/ProductGrid.vue';
import OrderReceiptPanel from './Partials/OrderReceiptPanel.vue';
import ModifierModal from './Partials/ModifierModal.vue';
import StockAlertModal from './Partials/StockAlertModal.vue';
import EcommercePauseButton from '@/Components/Erp/EcommercePauseButton.vue';

const props = defineProps({
    products: { type: Array, default: () => [] },
    ingredients: { type: Array, default: () => [] }
});

const cart = ref([]);
const orderType = ref('lokal');
const tableNumber = ref('');

// Stan okien modalnych
const isModifierModalOpen = ref(false);
const activeProduct = ref(null);
const activeVariant = ref(null);

const isStockAlertOpen = ref(false);
const missingIngredientName = ref('');

// Otwieranie konfiguratora modyfikatorów
const handleSelectVariant = ({ product, variant }) => {
    activeProduct.value = product;
    activeVariant.value = variant;
    isModifierModalOpen.value = true;
};

// Dodanie spersonalizowanego produktu do koszyka
const handleAddToCartFromModal = (customizedItem) => {
    cart.value.push(customizedItem);
    isModifierModalOpen.value = false;
};

const handleRemoveFromCart = (index) => {
    cart.value.splice(index, 1);
};

const form = useForm({
    type: 'lokal',
    payment_method: 'gotówka',
    table_number: null,
    items: []
});

// Wysyłka zamówienia
const submitOrder = () => {
    if (cart.value.length === 0) return;

    form.type = orderType.value;
    form.table_number = orderType.value === 'lokal' ? parseInt(tableNumber.value) : null;
    
    form.items = cart.value.map(item => ({
        product_variant_id: item.variantId,
        quantity: item.quantity,
        modifiers: item.modifiers.map(m => ({
            ingredient_id: m.ingredient_id,
            action: m.action
        }))
    }));

    form.post(route('order.store'), {
        preserveScroll: true,
        onSuccess: () => {
            cart.value = [];
            tableNumber.value = '';
            form.reset();
        },
        onError: (errors) => {
            if (errors.missing_ingredient) {
                missingIngredientName.value = errors.missing_ingredient;
                isStockAlertOpen.value = true;
            }
        }
    });
};

// Wymuszenie przyjęcia zamówienia przy braku surowca
const confirmOrderWithMissingStock = () => {
    isStockAlertOpen.value = false;
    
    router.post(route('order.store'), {
        ...form.data(),
        ignore_stock: true
    }, {
        preserveScroll: true,
        onSuccess: () => {
            cart.value = [];
            tableNumber.value = '';
            form.reset();
        }
    });
};

const cancelOrderWithMissingStock = () => {
    isStockAlertOpen.value = false;
    form.clearErrors('missing_ingredient');
};
</script>

<template>
    <Head title="Kasa POS - Ingastro" />

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 flex flex-col lg:flex-row font-sans transition-colors duration-200">
            
            <!-- LEWA STRONA: MENU PRODUKTÓW -->
            <div class="flex-1 p-6 overflow-y-auto max-h-[calc(100vh-2rem)]">
                <header class="mb-6 border-b border-slate-200 dark:border-slate-800 pb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 transition-colors">
                    <div class="flex items-center space-x-3">
                        <div class="h-10 w-10 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 dark:text-amber-500 shrink-0">
                            <ShoppingCart class="w-5 h-5" />
                        </div>
                        <div>
                            <h1 class="text-xl font-black text-amber-600 dark:text-amber-500 uppercase tracking-wider">Kasa Kelnerska POS</h1>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Wybierz wariant i skomponuj pozycję rachunku.</p>
                        </div>
                    </div>

                    <!-- PRZYCISK TABAKA / WSTRZYMANIE ZAMÓWIEŃ ONLINE -->
                    <EcommercePauseButton />
                </header>

                <ProductGrid 
                    :products="products" 
                    @select-variant="handleSelectVariant" 
                />
            </div>

            <!-- PRAWA STRONA: RACHUNEK KELNERSKI -->
            <div class="w-full lg:w-96 bg-white dark:bg-slate-900 border-t lg:border-t-0 lg:border-l border-slate-200 dark:border-slate-800 p-6 flex flex-col justify-between max-h-screen shrink-0 shadow-xl dark:shadow-2xl transition-colors duration-200">
                <OrderReceiptPanel 
                    :cart="cart"
                    v-model:orderType="orderType"
                    v-model:tableNumber="tableNumber"
                    :processing="form.processing"
                    @remove-item="handleRemoveFromCart"
                    @submit-order="submitOrder"
                />
            </div>

            <!-- OKNO MODALNE: MODYFIKATORY DANIOWE -->
            <ModifierModal 
                :is-open="isModifierModalOpen"
                :product="activeProduct"
                :variant="activeVariant"
                :ingredients="ingredients"
                @close="isModifierModalOpen = false"
                @add-to-cart="handleAddToCartFromModal"
            />

            <!-- OKNO MODALNE: ALERT BRAKU SUROWCA -->
            <StockAlertModal 
                :is-open="isStockAlertOpen"
                :missing-ingredient-name="missingIngredientName"
                @confirm="confirmOrderWithMissingStock"
                @cancel="cancelOrderWithMissingStock"
            />

        </div>
    </AuthenticatedLayout>
</template>