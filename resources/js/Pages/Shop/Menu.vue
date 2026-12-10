<script setup>
import { ref, computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Pizza, ShoppingBag, ShieldCheck, X } from 'lucide-vue-next';
import { useCart } from '@/Composables/useCart';

import Header from '@/Components/Shop/Header.vue';
import CategoryFilter from '@/Components/Shop/CategoryFilter.vue';
import HalfHalfBanner from '@/Components/Shop/HalfHalfBanner.vue';
import HalfHalfModal from '@/Components/Shop/HalfHalfModal.vue';
import ProductOptionsModal from '@/Components/Shop/ProductOptionsModal.vue';
import CartSidebar from '@/Components/Shop/CartSidebar.vue';
import DemoRoleSwitcher from '@/Components/DemoRoleSwitcher.vue';

const props = defineProps({
    hasEcommerceModule: { type: Boolean, default: true },
    hasBomModule: { type: Boolean, default: false },
    hasOnlinePayment: { type: Boolean, default: false },
    cmsSettings: { type: Object, default: () => ({}) },
    products: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    hasMultiLocation: { type: Boolean, default: false },
    ingredients: { type: Array, default: () => [] },
    minOrderAmount: { type: Number, default: 40.00 },
    freeDeliverySettings: { type: Object, default: () => ({ enabled: true, minAmount: 60.00 }) },
    packagingFeeSettings: { type: Object, default: () => ({ enabled: false, amount: 0 }) },
    upsellSettings: { type: Object, default: () => ({ enabled: true }) },
    halfHalfSettings: { type: Object, default: () => ({ enabled: true }) }
});

const page = usePage();
const brandName = computed(() => props.cmsSettings?.restaurant_name || page.props.restaurant?.name || 'Nasz Lokal');

const userThemeOverride = ref(
    typeof window !== 'undefined' ? localStorage.getItem('shop_theme_mode') : null
);
const activeThemeMode = computed(
    () => userThemeOverride.value || page.props.storeSettings?.theme_mode || 'dark'
);
const isLight = computed(() => activeThemeMode.value === 'light');
const toggleThemeMode = (nextMode) => {
    userThemeOverride.value = nextMode;
};

const { cart, addToCart, removeFromCart, clearCart, cartItemsCount } = useCart();

const isHalfHalfModalOpen = ref(false);
const isOptionsModalOpen = ref(false);
const isPrivacyModalOpen = ref(false);
const activeProduct = ref(null);
const activeVariant = ref(null);
const activeCategoryFilter = ref('Wszystko');

const uniqueCategories = computed(() => ['Wszystko', ...new Set(props.products.map(p => p.category))]);

const filteredProducts = computed(() => {
    if (activeCategoryFilter.value === 'Wszystko') return props.products;
    return props.products.filter(p => p.category === activeCategoryFilter.value);
});

const filterProducts = (cat) => {
    activeCategoryFilter.value = cat;
};

const getProductOptionGroups = (product) => {
    return product?.active_option_groups || product?.option_groups || [];
};

const hasProductBomIngredients = (product, variant) => {
    return Boolean(props.hasBomModule && product?.show_bom_ingredients && variant?.ingredients?.length > 0);
};

const isProductCustomizable = (product) => {
    if (getProductOptionGroups(product).length > 0) return true;
    if (!props.hasBomModule || !product?.show_bom_ingredients) return false;
    return (product?.variants || []).some(v => v?.ingredients?.length > 0);
};

const handleVariantSelect = (product, variant) => {
    if (!props.hasEcommerceModule) return;

    const optionGroups = getProductOptionGroups(product);
    const hasBom = hasProductBomIngredients(product, variant);

    if (optionGroups.length > 0 || hasBom) {
        activeProduct.value = product;
        activeVariant.value = variant;
        isOptionsModalOpen.value = true;
        return;
    }

    addToCart({
        variantId: variant.id,
        name: product.name,
        size: variant.size_name,
        price: parseFloat(variant.price),
        quantity: 1,
        selected_options: [],
        modifiers: []
    });
};

const scrollToSection = (id) => {
    const el = document.getElementById(id);
    if (el) el.scrollIntoView({ behavior: 'smooth' });
};

const defaultPrivacyText = computed(() => {
    const addr = props.locations?.[0]?.address || page.props.restaurant?.address || 'adres siedziby lokalu';
    const email = props.cmsSettings?.contact_email || page.props.restaurant?.email || 'adres e-mail lokalu';
    return `Administratorem Twoich danych osobowych jest ${brandName.value} (${addr}). Dane podane podczas składania zamówienia (numer telefonu, adres dostawy) przetwarzane są wyłącznie w celu realizacji zamówienia, dostawy oraz obsługi posprzedażowej zgodnie z art. 6 ust. 1 lit. b RODO. W sprawach dotyczących ochrony danych osobowych skontaktuj się z nami pod adresem: ${email}.`;
});
</script>

<template>
    <Head :title="`Karta Dań - ${brandName}`" />

    <div
        :class="isLight
            ? 'bg-slate-50 text-slate-700'
            : 'bg-[#0B0F19] text-slate-300'"
        class="font-sans antialiased selection:bg-red-500 selection:text-white min-h-screen transition-colors duration-200 flex flex-col pb-16"
    >

        <Header 
            :cart-count="cartItemsCount" 
            :has-ecommerce="hasEcommerceModule"
            :theme-mode="activeThemeMode"
            :cms-settings="cmsSettings"
            :brand-name="brandName"
            @open-cart="scrollToSection('cart-section')" 
            @toggle-theme="toggleThemeMode"
        />

        <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
            
            <div class="space-y-4">
                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-900'"
                    class="flex justify-between items-end border-b pb-4"
                >
                    <div>
                        <h1
                            :class="isLight ? 'text-slate-900' : 'text-white'"
                            class="text-2xl sm:text-3xl font-black uppercase tracking-wide"
                        >
                            Karta Dań
                        </h1>
                        <p
                            :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                            class="text-xs mt-1"
                        >
                            {{ hasEcommerceModule
                                ? 'Wybierz danie, dopasuj składniki i złóż zamówienie online.'
                                : 'Zapoznaj się z naszą aktualną ofertą dań dostępnych w lokalu.' }}
                        </p>
                    </div>
                </div>

                <div
                    v-if="!hasEcommerceModule"
                    :class="isLight
                        ? 'bg-amber-50 border-amber-300 text-amber-800'
                        : 'bg-amber-500/10 border-amber-500/20 text-amber-400'"
                    class="border rounded-2xl p-3.5 flex items-center gap-3 text-xs sm:text-sm font-medium"
                >
                    <ShoppingBag class="w-4 h-4 shrink-0 opacity-80" />
                    <span>Zamawianie online jest obecnie wyłączone. Zapraszamy do składania zamówień telefonicznie lub na miejscu w lokalu.</span>
                </div>

                <CategoryFilter 
                    :categories="uniqueCategories" 
                    :active-category="activeCategoryFilter" 
                    :theme-mode="activeThemeMode"
                    @select-category="filterProducts" 
                />
            </div>

            <HalfHalfBanner 
                v-if="halfHalfSettings?.enabled && hasEcommerceModule" 
                :theme-mode="activeThemeMode"
                @open-modal="isHalfHalfModalOpen = true" 
            />

            <div :class="[hasEcommerceModule ? 'grid grid-cols-1 lg:grid-cols-3 gap-8' : 'block']" class="items-start">
                
                <div :class="[hasEcommerceModule ? 'lg:col-span-2' : 'max-w-5xl mx-auto']" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div 
                        v-for="product in filteredProducts" 
                        :key="product.id" 
                        :class="isLight
                            ? 'bg-white border-slate-200 hover:border-slate-300 shadow-md'
                            : 'bg-slate-900 border-slate-800 hover:border-slate-700 shadow-xl'"
                        class="rounded-2xl overflow-hidden border transition flex flex-col justify-between"
                    >
                        <div>
                            <div
                                :class="isLight ? 'bg-slate-100' : 'bg-slate-950'"
                                class="h-48 overflow-hidden relative"
                            >
                                <img 
                                    v-if="product.image" 
                                    :src="product.image" 
                                    :alt="product.name" 
                                    class="w-full h-full object-cover" 
                                />
                                <div
                                    v-else
                                    :class="isLight ? 'bg-slate-100 text-slate-400' : 'bg-slate-950 text-slate-600'"
                                    class="h-full w-full flex flex-col items-center justify-center"
                                >
                                    <Pizza :class="isLight ? 'text-slate-300' : 'text-slate-700'" class="w-10 h-10" />
                                </div>
                                <span
                                    :class="isLight
                                        ? 'bg-white/90 border-slate-200 text-amber-600 shadow-sm'
                                        : 'bg-slate-950/80 border-slate-800 text-amber-400'"
                                    class="absolute top-3 right-3 backdrop-blur-md px-2.5 py-1 border rounded-full uppercase text-[9px] font-bold tracking-wider"
                                >
                                    {{ product.category }}
                                </span>
                            </div>

                            <div class="p-5 space-y-2">
                                <h4
                                    :class="isLight ? 'text-slate-900' : 'text-white'"
                                    class="text-lg font-bold"
                                >
                                    {{ product.name }}
                                </h4>
                                <p
                                    :class="isLight ? 'text-slate-600' : 'text-slate-400'"
                                    class="text-xs leading-relaxed line-clamp-2"
                                >
                                    {{ product.description || 'Świeże składniki i tradycyjna receptura.' }}
                                </p>
                            </div>
                        </div>

                        <div class="p-5 pt-0 space-y-2">
                            <button 
                                v-for="variant in product.variants" 
                                :key="variant.id"
                                @click="handleVariantSelect(product, variant)"
                                :disabled="!hasEcommerceModule"
                                :class="isLight
                                    ? 'bg-slate-100 hover:bg-red-600 border-slate-200 hover:border-red-500 disabled:hover:bg-slate-100 disabled:hover:border-slate-200'
                                    : 'bg-slate-950 hover:bg-red-600 border-slate-800 hover:border-red-500 disabled:hover:bg-slate-950 disabled:hover:border-slate-800'"
                                class="w-full disabled:opacity-75 disabled:cursor-default border text-xs py-2.5 px-3.5 rounded-xl transition flex justify-between items-center cursor-pointer group"
                            >
                                <span
                                    :class="isLight
                                        ? 'text-slate-700 group-hover:text-white group-disabled:group-hover:text-slate-700'
                                        : 'text-slate-300 group-hover:text-white group-disabled:group-hover:text-slate-300'"
                                    class="font-medium flex items-center gap-1.5"
                                >
                                    <span>{{ variant.size_name }}</span>
                                    <span
                                        v-if="isProductCustomizable(product)"
                                        class="text-[9px] uppercase font-black px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-500 group-hover:bg-white/20 group-hover:text-white"
                                    >
                                        Dostosuj
                                    </span>
                                </span>
                                <span
                                    :class="isLight
                                        ? 'text-amber-600 group-hover:text-white group-disabled:group-hover:text-amber-600'
                                        : 'text-amber-400 group-hover:text-white group-disabled:group-hover:text-amber-400'"
                                    class="font-mono font-bold"
                                >
                                    {{ variant.price }} zł
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="hasEcommerceModule" id="cart-section">
                    <CartSidebar 
                        :cart="cart"
                        :products="products"
                        :min-order-amount="minOrderAmount"
                        :free-delivery-settings="freeDeliverySettings"
                        :packaging-fee-settings="packagingFeeSettings"
                        :upsell-settings="upsellSettings"
                        :has-online-payment="hasOnlinePayment"
                        :theme-mode="activeThemeMode"
                        @remove-item="removeFromCart"
                        @add-to-cart="addToCart"
                        @clear-cart="clearCart"
                        @open-privacy="isPrivacyModalOpen = true"
                    />
                </div>

            </div>

        </main>

        <!-- STOPKA -->
        <footer
            :class="isLight
                ? 'bg-white border-slate-200 text-slate-500'
                : 'bg-slate-950 border-slate-900 text-slate-500'"
            class="border-t py-8 mt-12 transition-colors"
        >
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
                <div>
                    &copy; {{ new Date().getFullYear() }} <strong :class="isLight ? 'text-slate-800' : 'text-slate-300'">{{ brandName }}</strong>. Wszelkie prawa zastrzeżone.
                </div>
                <div class="flex items-center space-x-6">
                    <button
                        type="button"
                        @click="isPrivacyModalOpen = true"
                        class="hover:text-amber-500 transition cursor-pointer underline"
                    >
                        Polityka Prywatności
                    </button>
                </div>
            </div>
        </footer>

        <HalfHalfModal 
            v-if="halfHalfSettings?.enabled && hasEcommerceModule"
            :is-open="isHalfHalfModalOpen" 
            :products="products" 
            :theme-mode="activeThemeMode"
            @close="isHalfHalfModalOpen = false" 
            @add-to-cart="addToCart" 
        />

        <!-- MODAL WYBORU OPCJI + SKŁADNIKI BOM -->
        <ProductOptionsModal
            v-if="hasEcommerceModule"
            :is-open="isOptionsModalOpen"
            :product="activeProduct"
            :variant="activeVariant"
            :has-bom-module="hasBomModule"
            :theme-mode="activeThemeMode"
            @close="isOptionsModalOpen = false"
            @confirm="addToCart"
        />

        <!-- MODAL POLITYKI PRYWATNOŚCI -->
        <div v-if="isPrivacyModalOpen" class="fixed inset-0 bg-black/80 flex items-center justify-center p-4 backdrop-blur-sm z-50">
            <div
                :class="isLight ? 'bg-white border-slate-200 text-slate-700' : 'bg-slate-900 border-slate-800 text-slate-300'"
                class="border rounded-2xl p-6 w-full max-w-2xl shadow-2xl flex flex-col max-h-[85vh]"
            >
                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                    class="border-b pb-3 mb-4 flex justify-between items-center"
                >
                    <h3 class="text-sm font-bold text-amber-500 uppercase tracking-wide flex items-center space-x-2">
                        <ShieldCheck class="w-4 h-4" />
                        <span>Polityka Prywatności — {{ brandName }}</span>
                    </h3>
                    <button type="button" @click="isPrivacyModalOpen = false" class="text-slate-400 hover:text-amber-500 transition cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="overflow-y-auto pr-1 flex-1 text-xs leading-relaxed whitespace-pre-line">
                    {{ cmsSettings?.privacy_policy || defaultPrivacyText }}
                </div>

                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                    class="pt-4 border-t mt-4 flex justify-end"
                >
                    <button
                        type="button"
                        @click="isPrivacyModalOpen = false"
                        class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-5 py-2.5 rounded-xl text-xs uppercase transition cursor-pointer"
                    >
                        Zamknij
                    </button>
                </div>
            </div>
        </div>

        <!-- PŁYWAJĄCY PRZEŁĄCZNIK RÓL W TRYBIE DEMO -->
        <DemoRoleSwitcher />

    </div>
</template>