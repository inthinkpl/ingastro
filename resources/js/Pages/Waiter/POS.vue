<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { useForm, router, Head } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { ShoppingCart, Utensils, Banknote, CreditCard, Printer, Receipt } from 'lucide-vue-next';

// Komponenty cząstkowe
import ProductGrid from './Partials/ProductGrid.vue';
import OrderReceiptPanel from './Partials/OrderReceiptPanel.vue';
import StockAlertModal from './Partials/StockAlertModal.vue';
import ProductOptionsModal from '@/Components/Shop/ProductOptionsModal.vue';
import EcommercePauseButton from '@/Components/Erp/EcommercePauseButton.vue';

const props = defineProps({
    products: { type: Array, default: () => [] },
    ingredients: { type: Array, default: () => [] },
    unpaidTableOrders: { type: Array, default: () => [] },
    fiscalConfig: {
        type: Object,
        default: () => ({
            mode: 'manual',
            bridge_url: 'http://localhost:9100/print',
            protocol: 'posnet',
        })
    }
});

const cart = ref([]);
const orderType = ref('lokal');
const tableNumber = ref('');
const settlingOrderId = ref(null);
const fiscalizingOrderId = ref(null);

// Stan okien modalnych
const isOptionsModalOpen = ref(false);
const activeProduct = ref(null);
const activeVariant = ref(null);

const isStockAlertOpen = ref(false);
const missingIngredientName = ref('');

let refreshInterval = null;

onMounted(() => {
    refreshInterval = setInterval(() => {
        router.reload({
            only: ['unpaidTableOrders'],
            preserveScroll: true,
            preserveState: true
        });
    }, 15000);

    if (window.Echo) {
        window.Echo.channel('kds').listen('.order.placed', () => {
            router.reload({
                only: ['unpaidTableOrders'],
                preserveScroll: true,
                preserveState: true
            });
        });
    }
});

onUnmounted(() => {
    if (refreshInterval) clearInterval(refreshInterval);
    if (window.Echo) window.Echo.leaveChannel('kds');
});

// Otwieranie konfiguratora (opcje produktu i/lub składniki z BOM) albo natychmiastowe dodanie na rachunek
const handleSelectVariant = ({ product, variant }) => {
    activeProduct.value = product;
    activeVariant.value = variant;

    const optionGroups = product?.active_option_groups || product?.option_groups || [];
    const hasBomIngredients = Boolean(product?.show_bom_ingredients) && (variant?.ingredients?.length > 0);

    if (optionGroups.length > 0 || hasBomIngredients) {
        isOptionsModalOpen.value = true;
        return;
    }

    // Produkt prosty (np. napoje, sosy, dania bez BOM) — dodajemy od razu do rachunku
    const existingIndex = cart.value.findIndex(
        (item) =>
            item.variantId === variant.id &&
            (!item.selected_options || item.selected_options.length === 0) &&
            (!item.modifiers || item.modifiers.length === 0)
    );

    if (existingIndex !== -1) {
        cart.value[existingIndex].quantity += 1;
        return;
    }

    cart.value.push({
        variantId: variant.id,
        name: product.name,
        size: variant.size_name || variant.name || 'Standard',
        baseSize: variant.size_name || variant.name || 'Standard',
        price: Number(variant.price || 0),
        quantity: 1,
        selected_options: [],
        modifiers: [],
    });
};

// Dodanie spersonalizowanego produktu z modala do koszyka
const handleAddToCartFromModal = (customizedItem) => {
    cart.value.push({
        ...customizedItem,
        selected_options: customizedItem.selected_options || [],
        modifiers: customizedItem.modifiers || []
    });
    isOptionsModalOpen.value = false;
};

const handleRemoveFromCart = (index) => {
    cart.value.splice(index, 1);
};

const form = useForm({
    source: 'pos',
    type: 'lokal',
    payment_method: 'gotówka',
    table_number: null,
    items: []
});

// Wysyłka zamówienia
const submitOrder = () => {
    if (cart.value.length === 0) return;

    form.source = 'pos';
    form.type = orderType.value;
    form.table_number = orderType.value === 'lokal' ? parseInt(tableNumber.value) : null;
    
    form.items = cart.value.map(item => ({
        product_variant_id: item.variantId,
        quantity: item.quantity,
        selected_options: item.selected_options || [],
        modifiers: (item.modifiers || []).map(m => ({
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
        source: 'pos',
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

// Rozliczenie rachunku stolika (QR / Sala)
const settleTableOrder = (orderId, method) => {
    if (settlingOrderId.value) return;
    settlingOrderId.value = orderId;

    router.patch(route('pos.orders.markPaid', orderId), {
        payment_method: method
    }, {
        preserveScroll: true,
        onFinish: () => {
            settlingOrderId.value = null;
        }
    });
};

// Wystawienie / oznaczenie paragonu fiskalnego (mostek lokalny, kasa wirtualna lub tryb ręczny)
const handleFiscalizeOrder = async (order) => {
    const mode = props.fiscalConfig?.mode || 'manual';
    if (mode === 'disabled' || order.is_fiscalized || fiscalizingOrderId.value) return;

    fiscalizingOrderId.value = order.id;

    try {
        if (mode === 'local_bridge') {
            const prepResponse = await axios.post(route('pos.orders.fiscalize', order.id), {
                action: 'prepare_bridge',
            });

            const bridgeResponse = await axios.post(prepResponse.data.bridge_url, prepResponse.data.payload, {
                timeout: 8000,
            });

            router.post(
                route('pos.orders.fiscalize', order.id),
                {
                    action: 'confirm',
                    fiscal_receipt_number: bridgeResponse.data?.receipt_number || null,
                },
                {
                    preserveScroll: true,
                    onFinish: () => { fiscalizingOrderId.value = null; },
                }
            );
            return;
        }

        const receiptNumber = mode === 'manual'
            ? window.prompt('Opcjonalnie wpisz numer paragonu z kasy (lub kliknij OK, aby oznaczyć):', '')
            : null;

        if (mode === 'manual' && receiptNumber === null) {
            fiscalizingOrderId.value = null;
            return;
        }

        router.post(
            route('pos.orders.fiscalize', order.id),
            {
                action: 'confirm',
                fiscal_receipt_number: receiptNumber || null,
            },
            {
                preserveScroll: true,
                onFinish: () => { fiscalizingOrderId.value = null; },
            }
        );
    } catch (err) {
        const errorMsg = err.response?.data?.message || err.message || 'Brak połączenia z mostkiem drukarki fiskalnej';
        router.post(
            route('pos.orders.fiscalize', order.id),
            {
                action: 'confirm',
                fiscal_error: errorMsg,
            },
            {
                preserveScroll: true,
                onFinish: () => { fiscalizingOrderId.value = null; },
            }
        );
    }
};

const getOrderTotal = (order) => {
    return Number(order.total_price ?? order.total ?? 0).toFixed(2);
};
</script>

<template>
    <Head title="Kasa POS - Ingastro" />

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 flex flex-col lg:flex-row font-sans transition-colors duration-200">
            
            <!-- LEWA STRONA: MENU PRODUKTÓW + OTWARTE STOLIKI -->
            <div class="flex-1 p-6 overflow-y-auto max-h-[calc(100vh-2rem)] space-y-6">
                <header class="border-b border-slate-200 dark:border-slate-800 pb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 transition-colors">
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

                <!-- KOMUNIKAT SUKCESU PO WYSŁANIU ZAMÓWIENIA NA KUCHNIĘ -->
                <div
                    v-if="$page.props.flash?.success"
                    class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-900 text-emerald-700 dark:text-emerald-400 px-4 py-3 rounded-2xl text-xs font-bold"
                >
                    {{ $page.props.flash.success }}
                </div>

                <!-- NIEOPŁACONE ZAMÓWIENIA STOLIKOWE (QR / SALA) -->
                <section
                    v-if="unpaidTableOrders.length > 0"
                    class="bg-white dark:bg-slate-900 border border-amber-500/40 rounded-2xl p-4 shadow-md space-y-3"
                >
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-2">
                            <Utensils class="w-4 h-4 text-amber-500" />
                            <h2 class="text-xs font-black uppercase tracking-wider text-slate-900 dark:text-white">
                                Otwarte Rachunki Stolikowe ({{ unpaidTableOrders.length }})
                            </h2>
                        </div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">
                            Do rozliczenia przy stoliku
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                        <div
                            v-for="order in unpaidTableOrders"
                            :key="order.id"
                            class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-3.5 flex flex-col justify-between space-y-3"
                        >
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="bg-amber-500 text-slate-950 font-black text-xs px-2.5 py-0.5 rounded-lg">
                                        Stolik #{{ order.table_number || '?' }}
                                    </span>
                                    <span class="font-mono font-black text-sm text-emerald-600 dark:text-emerald-400">
                                        {{ getOrderTotal(order) }} zł
                                    </span>
                                </div>

                                <div class="text-[11px] text-slate-600 dark:text-slate-400 space-y-1.5 leading-snug">
                                    <div v-for="item in order.items" :key="item.id" class="space-y-0.5">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200">
                                            {{ item.quantity }}× {{ item.variant?.product?.name || 'Pozycja' }}
                                            <span v-if="item.variant?.size_name" class="text-[10px] text-slate-500 font-normal">
                                                ({{ item.variant.size_name }})
                                            </span>
                                        </span>

                                        <span
                                            v-if="item.selected_options && item.selected_options.length > 0"
                                            class="block pl-3 text-[10px] font-semibold text-amber-600 dark:text-amber-400"
                                        >
                                            • {{ item.selected_options.map(o => o.name).join(', ') }}
                                        </span>

                                        <div
                                            v-if="item.modifiers && item.modifiers.length > 0"
                                            class="pl-3 flex flex-wrap gap-1 pt-0.5"
                                        >
                                            <span
                                                v-for="mod in item.modifiers"
                                                :key="mod.id"
                                                :class="mod.action === 'REMOVE'
                                                    ? 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/30'
                                                    : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-500/30'"
                                                class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded border"
                                            >
                                                {{ mod.action === 'REMOVE' ? 'Bez: ' : '+ Extra: ' }}{{ mod.ingredient?.name || mod.name || 'Składnik' }}
                                            </span>
                                        </div>
                                    </div>

                                    <p
                                        v-if="order.notes"
                                        class="text-[10px] font-semibold text-amber-700 dark:text-amber-300 bg-amber-500/10 border border-amber-500/30 rounded-md px-2 py-1 mt-1"
                                    >
                                        📝 {{ order.notes }}
                                    </p>
                                </div>
                            </div>

                            <div class="space-y-1.5 pt-2 border-t border-slate-200 dark:border-slate-800">
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="settleTableOrder(order.id, 'gotówka')"
                                        :disabled="settlingOrderId === order.id"
                                        class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[10px] uppercase py-2 px-2 rounded-lg flex items-center justify-center space-x-1 transition cursor-pointer disabled:opacity-50"
                                        title="Rozlicz gotówką"
                                    >
                                        <Banknote class="w-3.5 h-3.5 shrink-0" />
                                        <span>Gotówka</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="settleTableOrder(order.id, 'karta')"
                                        :disabled="settlingOrderId === order.id"
                                        class="flex-1 bg-blue-600 hover:bg-blue-500 text-white font-bold text-[10px] uppercase py-2 px-2 rounded-lg flex items-center justify-center space-x-1 transition cursor-pointer disabled:opacity-50"
                                        title="Rozlicz kartą (terminal)"
                                    >
                                        <CreditCard class="w-3.5 h-3.5 shrink-0" />
                                        <span>Karta</span>
                                    </button>

                                    <a
                                        :href="route('order.printReceipt', order.id)"
                                        target="_blank"
                                        class="p-2 bg-slate-200 dark:bg-slate-800 hover:bg-slate-300 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-lg transition"
                                        title="Wydrukuj bon niefiskalny 80mm"
                                    >
                                        <Printer class="w-3.5 h-3.5" />
                                    </a>
                                </div>

                                <!-- FISKALIZACJA / PARAGON -->
                                <div v-if="(fiscalConfig?.mode || 'manual') !== 'disabled'">
                                    <div
                                        v-if="order.is_fiscalized"
                                        class="w-full py-1.5 px-2.5 rounded-lg text-[10px] font-black uppercase bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 flex items-center justify-center space-x-1"
                                    >
                                        <Receipt class="w-3 h-3 shrink-0" />
                                        <span>Paragon OK{{ order.fiscal_receipt_number ? ` #${order.fiscal_receipt_number}` : '' }}</span>
                                    </div>

                                    <button
                                        v-else
                                        type="button"
                                        @click="handleFiscalizeOrder(order)"
                                        :disabled="fiscalizingOrderId === order.id"
                                        :class="order.fiscal_status === 'failed'
                                            ? 'bg-red-600 hover:bg-red-500 text-white'
                                            : 'bg-slate-800 dark:bg-slate-800 hover:bg-amber-600 text-white'"
                                        class="w-full py-1.5 px-2.5 rounded-lg text-[10px] font-black uppercase tracking-wider flex items-center justify-center space-x-1 transition cursor-pointer disabled:opacity-50"
                                    >
                                        <Receipt class="w-3 h-3 shrink-0" />
                                        <span>{{ fiscalizingOrderId === order.id ? 'Fiskalizacja...' : (order.fiscal_status === 'failed' ? 'Ponów paragon' : 'Paragon fiskalny') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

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

            <!-- OKNO MODALNE: WYBÓR OPCJI PRODUKTU + SKŁADNIKI BOM -->
            <ProductOptionsModal
                :is-open="isOptionsModalOpen"
                :product="activeProduct"
                :variant="activeVariant"
                :has-bom-module="true"
                @close="isOptionsModalOpen = false"
                @confirm="handleAddToCartFromModal"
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