<script setup>
import { ref, computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Pizza, MapPin, CheckCircle2, Phone, ShoppingBag } from 'lucide-vue-next';
import { useCart } from '@/Composables/useCart';

// Komponenty sklepowe z resources/js/Components/Shop/
import Header from '@/Components/Shop/Header.vue';
import HeroSection from '@/Components/Shop/HeroSection.vue';
import CategoryFilter from '@/Components/Shop/CategoryFilter.vue';
import HalfHalfBanner from '@/Components/Shop/HalfHalfBanner.vue';
import HalfHalfModal from '@/Components/Shop/HalfHalfModal.vue';
import ModifierModal from '@/Components/Shop/ModifierModal.vue';
import CartSidebar from '@/Components/Shop/CartSidebar.vue';
import ContactSection from '@/Components/Shop/ContactSection.vue';

const props = defineProps({
    hasEcommerceModule: { type: Boolean, default: true },
    themeMode: { type: String, default: null }, // Opcjonalny fallback z propsów kontrolera
    products: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    hasMultiLocation: { type: Boolean, default: false },
    minOrderAmount: { type: Number, default: 40.00 },
    freeDeliverySettings: { type: Object, default: () => ({ enabled: true, minAmount: 60.00 }) },
    upsellSettings: { type: Object, default: () => ({ enabled: true }) },
    halfHalfSettings: { type: Object, default: () => ({ enabled: true }) }
});

const page = usePage();

// Pobieranie motywu z globalnych danych Inertia (HandleInertiaRequests) lub z propsów
const activeThemeMode = computed(() => {
    return props.themeMode || page.props.storeSettings?.theme_mode || 'dark';
});

const isLight = computed(() => activeThemeMode.value === 'light');

// Composable Koszyka
const { cart, addToCart, removeFromCart, clearCart, cartItemsCount } = useCart();

// STAN SELEKCJI LOKALIZACJI
const selectedLocation = ref(
    props.locations.length > 0 ? props.locations[0] : null
);

// Zmiana aktywnego lokalu
const selectLocation = (loc) => {
    if (selectedLocation.value?.id === loc.id) return;

    if (cart.value.length > 0) {
        const confirmChange = confirm(
            'Zmiana lokalu spowoduje wyczyszczenie produktów z koszyka. Czy chcesz kontynuować?'
        );
        if (!confirmChange) return;
        clearCart();
    }

    selectedLocation.value = loc;
};

// Stan modali i filtrowania
const isHalfHalfModalOpen = ref(false);
const isModifierModalOpen = ref(false);
const activeProduct = ref(null);
const activeVariant = ref(null);
const activeCategoryFilter = ref('Wszystko');

// Filtrowanie produktów pod wybrany lokal
const locationProducts = computed(() => {
    if (!props.hasMultiLocation || !selectedLocation.value) {
        return props.products;
    }
    return props.products.filter(p => !p.location_id || p.location_id === selectedLocation.value.id);
});

const uniqueCategories = computed(() => ['Wszystko', ...new Set(locationProducts.value.map(p => p.category))]);

const filteredProducts = computed(() => {
    if (activeCategoryFilter.value === 'Wszystko') return locationProducts.value;
    return locationProducts.value.filter(p => p.category === activeCategoryFilter.value);
});

const filterProducts = (cat) => {
    activeCategoryFilter.value = cat;
};

// Obsługa wyboru wariantu / dodawania do koszyka
const handleVariantSelect = (product, variant) => {
    if (!props.hasEcommerceModule) return;

    const isPizza = (product.category || '').toLowerCase() === 'pizza';
    const hasIngredients = variant.ingredients && variant.ingredients.length > 0;

    if (isPizza && hasIngredients) {
        activeProduct.value = product;
        activeVariant.value = variant;
        isModifierModalOpen.value = true;
    } else {
        addToCart({
            variantId: variant.id,
            name: product.name,
            size: variant.size_name,
            price: parseFloat(variant.price),
            quantity: 1,
            locationId: selectedLocation.value?.id || null,
            modifiers: []
        });
    }
};

// Obsługa dodania pizzy Pół na Pół
const handleHalfHalfAddToCart = (halfHalfItem) => {
    if (!props.hasEcommerceModule) return;

    addToCart({
        ...halfHalfItem,
        locationId: selectedLocation.value?.id || null,
    });
};

const scrollToSection = (id) => {
    const el = document.getElementById(id);
    if (el) el.scrollIntoView({ behavior: 'smooth' });
};
</script>

<template>
    <Head title="Zamów Online - Wybierz Lokal" />

    <div :class="[
        isLight ? 'bg-slate-50 text-slate-800' : 'bg-[#0B0F19] text-slate-300',
        'font-sans min-h-screen antialiased transition-colors duration-200'
    ]">
        <!-- HEADER -->
        <Header 
            :cart-count="cartItemsCount" 
            :has-ecommerce="hasEcommerceModule"
            :theme-mode="themeMode"
            @open-cart="scrollToSection('menu')" 
        />

        <main>
            <!-- HERO -->
            <HeroSection 
                :selected-location="selectedLocation" 
                :has-ecommerce="hasEcommerceModule"
                :theme-mode="themeMode"
                @scroll-to-menu="scrollToSection('menu')" 
            />

            <!-- BANER INFORMACYJNY DLA TENANTÓW BEZ E-COMMERCE -->
            <div v-if="!hasEcommerceModule" class="max-w-7xl mx-auto px-4 mt-6">
                <div class="bg-amber-500/10 border border-amber-500/20 rounded-2xl p-4 text-amber-600 dark:text-amber-400 flex items-center gap-3 justify-center text-sm font-medium">
                    <ShoppingBag class="w-5 h-5 shrink-0 opacity-80" />
                    <span>Zamawianie online jest obecnie wyłączone. Zapraszamy do składania zamówień telefonicznie lub lokalnie na miejscu.</span>
                </div>
            </div>

            <!-- LOKALE BADGE (WYBÓR LOKALIZACJI) -->
            <section class="relative z-20 -mt-14 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <!-- WARIANT 1: JEDEN LOKAL -->
                <div v-if="!hasMultiLocation || locations.length <= 1" class="max-w-xl mx-auto">
                    <div :class="[
                        isLight ? 'bg-white/95 border-slate-200 shadow-xl' : 'bg-slate-900/95 border-slate-800 shadow-2xl',
                        'border rounded-2xl p-5 backdrop-blur-md flex items-center space-x-4 transition-colors'
                    ]">
                        <div class="bg-red-500/10 border border-red-500/20 p-3.5 rounded-xl text-red-500 shrink-0">
                            <MapPin class="w-6 h-6" />
                        </div>
                        <div>
                            <h3 :class="isLight ? 'text-slate-900' : 'text-white'" class="font-bold text-base md:text-lg">
                                {{ locations[0]?.name || 'Nasz Lokal' }}
                            </h3>
                            <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs md:text-sm mt-0.5">
                                {{ locations[0]?.address || 'Skontaktuj się z nami w celu potwierdzenia adresu' }}
                            </p>
                            <p v-if="locations[0]?.phone" :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs flex items-center gap-1 mt-1">
                                <Phone class="w-3 h-3 text-amber-500" />
                                <span>{{ locations[0].phone }}</span>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- WARIANT 2: MULTI-LOKAL (KAFELKI DO WYBORU) -->
                <div v-else>
                    <div class="text-center mb-4">
                        <span class="text-amber-600 dark:text-amber-500 font-bold uppercase tracking-wider text-[11px] bg-amber-500/10 px-3 py-1 rounded-full border border-amber-500/20">
                            Krok 1: Wybierz punkt, z którego zamawiasz
                        </span>
                    </div>

                    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div 
                            v-for="loc in locations" 
                            :key="loc.id"
                            @click="selectLocation(loc)"
                            :class="[
                                selectedLocation?.id === loc.id
                                    ? (isLight ? 'bg-white border-amber-500 ring-2 ring-amber-500 shadow-lg' : 'bg-slate-900 border-amber-500 ring-1 ring-amber-500 shadow-amber-500/10')
                                    : (isLight ? 'bg-white/95 border-slate-200 hover:border-slate-300 opacity-90 hover:opacity-100 shadow-md' : 'bg-slate-900/95 border-slate-800 hover:border-slate-700 opacity-80 hover:opacity-100 shadow-2xl'),
                            ]"
                            class="border rounded-2xl p-5 backdrop-blur-md flex items-center justify-between space-x-4 transition cursor-pointer group"
                        >
                            <div class="flex items-center space-x-4 overflow-hidden">
                                <div 
                                    :class="selectedLocation?.id === loc.id ? 'bg-amber-500 text-slate-950' : (isLight ? 'bg-slate-100 text-slate-600 group-hover:text-amber-600' : 'bg-slate-800 text-slate-400 group-hover:text-amber-400')"
                                    class="p-3.5 rounded-xl shrink-0 transition"
                                >
                                    <MapPin class="w-6 h-6" />
                                </div>
                                <div class="overflow-hidden">
                                    <h3 :class="isLight ? 'text-slate-900' : 'text-white'" class="font-bold text-base truncate">{{ loc.name }}</h3>
                                    <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs truncate mt-0.5">{{ loc.address }}</p>
                                    <p v-if="loc.phone" :class="isLight ? 'text-slate-500' : 'text-slate-500'" class="text-[11px] mt-0.5">{{ loc.phone }}</p>
                                </div>
                            </div>

                            <div class="shrink-0">
                                <CheckCircle2 
                                    v-if="selectedLocation?.id === loc.id" 
                                    class="w-6 h-6 text-amber-500" 
                                />
                                <span v-else :class="isLight ? 'text-slate-400 group-hover:text-slate-600' : 'text-slate-500 group-hover:text-slate-300'" class="text-[10px] font-bold uppercase tracking-wider">
                                    Wybierz
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- KARTA DAŃ & MENU -->
            <section id="menu" :class="[
                isLight ? 'bg-slate-100/70 border-slate-200' : 'bg-slate-950/40 border-slate-900',
                'py-16 border-t border-b scroll-mt-20 transition-colors'
            ]">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    
                    <div class="text-center max-w-3xl mx-auto mb-10 space-y-3">
                        <span class="text-red-600 dark:text-red-500 font-bold uppercase tracking-wider text-xs">Odkryj Nasze Smaki</span>
                        <h2 :class="isLight ? 'text-slate-900' : 'text-white'" class="text-3xl md:text-4xl font-bold">
                            Karta Dań & Menu 
                            <span v-if="hasMultiLocation && selectedLocation" class="text-amber-600 dark:text-amber-400 block text-2xl mt-1">
                                ({{ selectedLocation.name }})
                            </span>
                        </h2>
                        <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-sm">Kliknij kafel kategorii, aby odfiltrować wybrane specjały.</p>
                    </div>

                    <!-- KAFELKI KATEGORII -->
                    <CategoryFilter 
                        :categories="uniqueCategories" 
                        :active-category="activeCategoryFilter" 
                        :theme-mode="themeMode"
                        @select-category="filterProducts" 
                    />

                    <!-- BANER PÓŁ NA PÓŁ -->
                    <HalfHalfBanner 
                        v-if="halfHalfSettings?.enabled" 
                        :theme-mode="themeMode"
                        @open-modal="isHalfHalfModalOpen = true" 
                    />

                    <!-- SIATKA PRODUKTÓW I KOSZYK -->
                    <div id="products-grid" :class="[hasEcommerceModule ? 'grid grid-cols-1 lg:grid-cols-3 gap-8' : 'block']" class="items-start scroll-mt-24">
                        
                        <!-- PRODUKTY -->
                        <div :class="[hasEcommerceModule ? 'lg:col-span-2' : 'max-w-5xl mx-auto']" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div 
                                v-for="product in filteredProducts" 
                                :key="product.id" 
                                :class="[
                                    isLight ? 'bg-white border-slate-200 shadow-md hover:border-slate-300' : 'bg-slate-900 border-slate-800 shadow-xl hover:border-slate-700',
                                    'rounded-2xl overflow-hidden border flex flex-col justify-between transition'
                                ]"
                            >
                                <div>
                                    <div :class="isLight ? 'bg-slate-100' : 'bg-slate-950'" class="h-52 overflow-hidden relative">
                                        <img v-if="product.image_path" :src="'/storage/' + product.image_path" :alt="product.name" class="w-full h-full object-cover opacity-90" />
                                        <div v-else :class="isLight ? 'text-slate-400' : 'text-slate-600'" class="h-full w-full flex flex-col items-center justify-center">
                                            <Pizza class="w-12 h-12" />
                                        </div>
                                        <span :class="isLight ? 'bg-white/90 border-slate-200 text-amber-700' : 'bg-slate-950/80 border-slate-800 text-amber-400'" class="absolute top-3 right-3 px-3 py-1 border rounded-full text-[10px] font-bold uppercase">
                                            {{ product.category }}
                                        </span>
                                    </div>

                                    <div class="p-6 space-y-3">
                                        <h4 :class="isLight ? 'text-slate-900' : 'text-white'" class="text-xl font-bold">{{ product.name }}</h4>
                                        <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs line-clamp-3">{{ product.description }}</p>
                                    </div>
                                </div>

                                <!-- WARIANTY CENOWE -->
                                <div class="p-6 pt-0 space-y-2">
                                    <button 
                                        v-for="variant in product.variants" 
                                        :key="variant.id"
                                        @click="handleVariantSelect(product, variant)"
                                        :disabled="!hasEcommerceModule"
                                        :class="[
                                            hasEcommerceModule 
                                                ? 'hover:bg-red-600 hover:text-white hover:border-red-500 cursor-pointer' 
                                                : 'opacity-70 cursor-not-allowed',
                                            isLight 
                                                ? 'bg-slate-50 border-slate-200 text-slate-800' 
                                                : 'bg-slate-950 border-slate-800 text-slate-300'
                                        ]"
                                        class="w-full border text-xs py-2.5 px-3 rounded-xl transition flex justify-between items-center group/btn"
                                    >
                                        <span class="font-medium">{{ variant.size_name }}</span>
                                        <span :class="isLight ? 'text-amber-700 group-hover/btn:text-white' : 'text-amber-400 group-hover/btn:text-white'" class="font-mono font-bold">{{ variant.price }} zł</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- BOCZNY KOSZYK -->
                        <CartSidebar 
                            v-if="hasEcommerceModule"
                            :cart="cart"
                            :products="locationProducts"
                            :min-order-amount="minOrderAmount"
                            :free-delivery-settings="freeDeliverySettings"
                            :upsell-settings="upsellSettings"
                            :selected-location="selectedLocation"
                            :theme-mode="themeMode"
                            @remove-item="removeFromCart"
                            @add-to-cart="addToCart"
                            @clear-cart="clearCart"
                        />

                    </div>

                </div>
            </section>

            <!-- KONTAKT -->
            <ContactSection :location="selectedLocation" :theme-mode="themeMode" />
        </main>

        <footer :class="[
            isLight ? 'bg-white border-slate-200 text-slate-500' : 'bg-slate-950 border-slate-900 text-slate-500',
            'text-xs py-8 border-t text-center transition-colors'
        ]">
            &copy; 2026 {{ selectedLocation?.name || 'Ingastro.pl' }}. Wszelkie prawa zastrzeżone.
        </footer>

        <!-- MODALE -->
        <HalfHalfModal 
            v-if="halfHalfSettings?.enabled && hasEcommerceModule"
            :is-open="isHalfHalfModalOpen" 
            :products="locationProducts" 
            :selected-location="selectedLocation"
            :theme-mode="themeMode"
            @close="isHalfHalfModalOpen = false" 
            @add-to-cart="handleHalfHalfAddToCart" 
        />

        <ModifierModal 
            v-if="hasEcommerceModule"
            :is-open="isModifierModalOpen" 
            :product="activeProduct" 
            :variant="activeVariant" 
            :theme-mode="themeMode"
            @close="isModifierModalOpen = false" 
            @add-to-cart="addToCart" 
        />
    </div>
</template>