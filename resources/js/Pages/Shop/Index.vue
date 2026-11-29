<script setup>
import { ref, computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Pizza, ShoppingBag, MapPin, Phone, Clock, CheckCircle2,
    Building2, ShieldCheck, X, ArrowRight
} from 'lucide-vue-next';
import { useCart } from '@/Composables/useCart';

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
    hasOnlinePayment: { type: Boolean, default: false },
    cmsSettings: { type: Object, default: () => ({}) },
    products: { type: Array, default: () => [] },
    locations: { type: Array, default: () => [] },
    hasMultiLocation: { type: Boolean, default: false },
    minOrderAmount: { type: Number, default: 40.00 },
    freeDeliverySettings: { type: Object, default: () => ({ enabled: true, minAmount: 60.00 }) },
    upsellSettings: { type: Object, default: () => ({ enabled: true }) },
    halfHalfSettings: { type: Object, default: () => ({ enabled: true }) }
});

const page = usePage();
const brandName = computed(() => props.cmsSettings?.restaurant_name || page.props.restaurant?.name || 'Nasz Lokal');
const activeThemeMode = computed(() => page.props.storeSettings?.theme_mode || 'dark');
const isLight = computed(() => activeThemeMode.value === 'light');

// Wybór aktywnego lokalu (dla sieci multi-location)
const selectedLocation = ref(props.locations?.[0] || null);

const selectLocation = (loc) => {
    selectedLocation.value = loc;
};

// Koszyk
const { cart, addToCart, removeFromCart, clearCart, cartItemsCount } = useCart();

// Modale
const isHalfHalfModalOpen = ref(false);
const isModifierModalOpen = ref(false);
const isPrivacyModalOpen = ref(false);
const activeProduct = ref(null);
const activeVariant = ref(null);

// Filtrowanie kategorii w menu
const activeCategoryFilter = ref('Wszystko');

const uniqueCategories = computed(() => {
    return ['Wszystko', ...new Set(props.products.map(p => p.category).filter(Boolean))];
});

const filteredProducts = computed(() => {
    if (activeCategoryFilter.value === 'Wszystko') return props.products;
    return props.products.filter(p => p.category === activeCategoryFilter.value);
});

const filterProducts = (cat) => {
    activeCategoryFilter.value = cat;
};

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

const scrollToSection = (id) => {
    const el = document.getElementById(id);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth' });
    }
};

// Domyślna treść Polityki Prywatności (jeśli właściciel nie wpisał własnej w Mini-CMS)
const privacyPolicyContent = computed(() => {
    if (props.cmsSettings?.privacy_policy && props.cmsSettings.privacy_policy.trim() !== '') {
        return props.cmsSettings.privacy_policy;
    }

    const address = selectedLocation.value?.address || page.props.restaurant?.address || '';
    const phone = props.cmsSettings?.contact_phone || page.props.restaurant?.phone || '';
    const email = props.cmsSettings?.contact_email || page.props.restaurant?.email || '';

    return `1. Administratorem Twoich danych osobowych jest ${brandName.value}${address ? ` (${address})` : ''}.
2. Dane podane podczas składania zamówienia (numer telefonu, adres dostawy, historia zamówień) przetwarzane są wyłącznie w celu realizacji zamówienia, dostawy oraz obsługi programu lojalnościowego.
3. Kontakt z Administratorem w sprawach ochrony danych osobowych możliwy jest${email ? ` pod adresem e-mail: ${email}` : ''}${phone ? ` lub telefonicznie: ${phone}` : ''}.
4. Masz prawo dostępu do swoich danych, ich sprostowania, usunięcia lub ograniczenia przetwarzania.`;
});
</script>

<template>
    <Head :title="brandName" />

    <div
        :class="isLight
            ? 'bg-slate-50 text-slate-700'
            : 'bg-[#0B0F19] text-slate-300'"
        class="font-sans antialiased selection:bg-red-500 selection:text-white min-h-screen flex flex-col justify-between transition-colors duration-200"
    >
        <div>
            <!-- NAGŁÓWEK -->
            <Header 
                :cart-count="cartItemsCount" 
                :has-ecommerce="hasEcommerceModule"
                :theme-mode="activeThemeMode"
                :cms-settings="cmsSettings"
                :brand-name="brandName"
                @open-cart="scrollToSection('cart-section')" 
            />

            <!-- SEKCJA HERO -->
            <HeroSection 
                :selected-location="selectedLocation" 
                :has-ecommerce="hasEcommerceModule"
                :theme-mode="activeThemeMode"
                :cms-settings="cmsSettings"
                :brand-name="brandName"
                @scroll-to-menu="scrollToSection('menu')" 
            />

            <!-- KARTA LOKALU / WYBÓR LOKALIZACJI (NACHODZI LEKKO NA DÓŁ HERO) -->
            <section
                v-if="locations.length > 0 || cmsSettings?.contact_phone || page.props.restaurant?.address"
                class="relative z-20 -mt-14 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8"
            >
                <!-- MULTI-LOCATION: PRZEŁĄCZNIK LOKALI -->
                <div
                    v-if="hasMultiLocation"
                    :class="isLight
                        ? 'bg-white border-slate-200 shadow-xl'
                        : 'bg-slate-900/95 border-slate-800 shadow-2xl'"
                    class="backdrop-blur-md border rounded-3xl p-5 sm:p-6 space-y-4"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-black uppercase tracking-wider text-amber-500 flex items-center gap-2">
                            <Building2 class="w-4 h-4" />
                            <span>Wybierz lokal, z którego zamawiasz:</span>
                        </span>
                        <span
                            :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                            class="text-[11px] hidden sm:inline"
                        >
                            Dostępne lokale: {{ locations.length }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                        <button
                            v-for="loc in locations"
                            :key="loc.id"
                            type="button"
                            @click="selectLocation(loc)"
                            :class="[
                                selectedLocation?.id === loc.id
                                    ? (isLight
                                        ? 'bg-amber-50 border-amber-500 text-slate-900 shadow-md'
                                        : 'bg-amber-500/15 border-amber-500 text-white shadow-lg')
                                    : (isLight
                                        ? 'bg-slate-50 border-slate-200 text-slate-600 hover:border-slate-300'
                                        : 'bg-[#0B0F19] border-slate-800 text-slate-400 hover:border-slate-700')
                            ]"
                            class="p-4 rounded-2xl border text-left transition cursor-pointer flex items-start justify-between gap-3"
                        >
                            <div class="space-y-1">
                                <div class="font-bold text-sm flex items-center gap-1.5">
                                    <MapPin class="w-4 h-4 text-red-500 shrink-0" />
                                    <span>{{ loc.name }}</span>
                                </div>
                                <p
                                    v-if="loc.address"
                                    :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                                    class="text-xs"
                                >
                                    {{ loc.address }}
                                </p>
                                <p
                                    v-if="loc.phone"
                                    class="text-xs font-mono text-amber-500 font-semibold"
                                >
                                    tel. {{ loc.phone }}
                                </p>
                            </div>
                            <CheckCircle2
                                v-if="selectedLocation?.id === loc.id"
                                class="w-5 h-5 text-emerald-500 shrink-0 mt-0.5"
                            />
                        </button>
                    </div>
                </div>

                <!-- POJEDYNCZY LOKAL: PASEK INFORMACYJNY -->
                <div
                    v-else
                    :class="isLight
                        ? 'bg-white border-slate-200 shadow-xl'
                        : 'bg-slate-900/95 border-slate-800 shadow-2xl'"
                    class="backdrop-blur-md border rounded-3xl p-5 sm:p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-4"
                >
                    <div class="flex items-start sm:items-center gap-3.5">
                        <div class="p-3 rounded-2xl bg-red-500/10 border border-red-500/20 text-red-500 shrink-0">
                            <MapPin class="w-6 h-6" />
                        </div>
                        <div>
                            <div
                                :class="isLight ? 'text-slate-900' : 'text-white'"
                                class="font-bold text-sm sm:text-base"
                            >
                                {{ selectedLocation?.name || brandName }}
                            </div>
                            <div
                                :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                                class="text-xs mt-0.5"
                            >
                                {{ selectedLocation?.address || page.props.restaurant?.address || 'Zapraszamy do składania zamówień!' }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 w-full md:w-auto justify-between md:justify-end">
                        <a
                            v-if="selectedLocation?.phone || cmsSettings?.contact_phone || page.props.restaurant?.phone"
                            :href="'tel:' + (selectedLocation?.phone || cmsSettings?.contact_phone || page.props.restaurant?.phone)"
                            :class="isLight
                                ? 'bg-slate-100 hover:bg-slate-200 text-slate-800 border-slate-200'
                                : 'bg-[#0B0F19] hover:bg-slate-800 text-white border-slate-800'"
                            class="px-4 py-2.5 rounded-xl border text-xs font-bold flex items-center gap-2 transition"
                        >
                            <Phone class="w-4 h-4 text-amber-500" />
                            <span>{{ selectedLocation?.phone || cmsSettings?.contact_phone || page.props.restaurant?.phone }}</span>
                        </a>

                        <div
                            v-if="cmsSettings?.opening_hours"
                            :class="isLight
                                ? 'bg-amber-50 text-amber-800 border-amber-200'
                                : 'bg-amber-500/10 text-amber-400 border-amber-500/20'"
                            class="px-3.5 py-2 rounded-xl border text-[11px] font-semibold flex items-center gap-1.5"
                        >
                            <Clock class="w-3.5 h-3.5 shrink-0" />
                            <span>{{ cmsSettings.opening_hours.split('\n')[0] }}</span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- BANER INFORMACYJNY DLA TENANTÓW BEZ E-COMMERCE (PONIŻEJ KARTY LOKALU) -->
            <div v-if="!hasEcommerceModule" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-6">
                <div
                    :class="isLight
                        ? 'bg-amber-50 border-amber-300 text-amber-800'
                        : 'bg-amber-500/10 border-amber-500/20 text-amber-400'"
                    class="border rounded-2xl p-4 flex items-center gap-3 justify-center text-xs sm:text-sm font-medium shadow-sm"
                >
                    <ShoppingBag class="w-5 h-5 shrink-0 opacity-80" />
                    <span>Zamawianie online jest obecnie wyłączone. Zapraszamy do składania zamówień telefonicznie lub lokalnie na miejscu.</span>
                </div>
            </div>

            <!-- SEKCJA O NAS (JEŚLI WYPEŁNIONA W MINI-CMS) -->
            <section
                v-if="cmsSettings?.about_text"
                class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14"
            >
                <div
                    :class="isLight
                        ? 'bg-white border-slate-200 shadow-md'
                        : 'bg-slate-900/70 border-slate-800 shadow-xl'"
                    class="rounded-3xl border p-6 sm:p-10 space-y-3"
                >
                    <span class="text-xs font-bold uppercase tracking-wider text-amber-500">Poznaj nas</span>
                    <h2
                        v-if="cmsSettings?.about_title"
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-2xl sm:text-3xl font-black"
                    >
                        {{ cmsSettings.about_title }}
                    </h2>
                    <p
                        :class="isLight ? 'text-slate-600' : 'text-slate-300'"
                        class="text-sm sm:text-base leading-relaxed whitespace-pre-line"
                    >
                        {{ cmsSettings.about_text }}
                    </p>
                </div>
            </section>

            <!-- SEKCJA MENU I ZAMÓWIEŃ ONLINE -->
            <section id="menu" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 space-y-8 scroll-mt-20">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 border-b pb-4" :class="isLight ? 'border-slate-200' : 'border-slate-900'">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-amber-500">Nasza oferta</span>
                        <h2
                            :class="isLight ? 'text-slate-900' : 'text-white'"
                            class="text-2xl sm:text-3xl font-black uppercase tracking-wide mt-0.5"
                        >
                            Karta Dań
                        </h2>
                    </div>

                    <Link
                        :href="route('shop.menu')"
                        class="text-xs font-bold uppercase tracking-wider text-amber-500 hover:text-amber-400 inline-flex items-center gap-1.5"
                    >
                        <span>Pełny widok karty</span>
                        <ArrowRight class="w-4 h-4" />
                    </Link>
                </div>

                <!-- FILTR KATEGORII -->
                <CategoryFilter 
                    :categories="uniqueCategories" 
                    :active-category="activeCategoryFilter" 
                    :theme-mode="activeThemeMode"
                    @select-category="filterProducts" 
                />

                <!-- BANER PIZZA PÓŁ NA PÓŁ -->
                <HalfHalfBanner 
                    v-if="halfHalfSettings?.enabled && hasEcommerceModule" 
                    :theme-mode="activeThemeMode"
                    @open-modal="isHalfHalfModalOpen = true" 
                />

                <!-- SIATKA PRODUKTÓW + KOSZYK -->
                <div :class="[hasEcommerceModule ? 'grid grid-cols-1 lg:grid-cols-3 gap-8' : 'block']" class="items-start">
                    
                    <div
                        :class="[hasEcommerceModule ? 'lg:col-span-2' : 'max-w-5xl mx-auto']"
                        class="grid grid-cols-1 md:grid-cols-2 gap-6"
                    >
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
                                        class="font-medium"
                                    >
                                        {{ variant.size_name }}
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

                    <!-- KOSZYK BOCZNY -->
                    <div v-if="hasEcommerceModule" id="cart-section">
                        <CartSidebar 
                            :cart="cart"
                            :products="products"
                            :min-order-amount="minOrderAmount"
                            :free-delivery-settings="freeDeliverySettings"
                            :upsell-settings="upsellSettings"
                            :selected-location="selectedLocation"
                            :has-online-payment="hasOnlinePayment"
                            :theme-mode="activeThemeMode"
                            @remove-item="removeFromCart"
                            @add-to-cart="addToCart"
                            @clear-cart="clearCart"
                            @open-privacy="isPrivacyModalOpen = true"
                        />
                    </div>

                </div>
            </section>

            <!-- SEKCJA KONTAKT I MAPA -->
            <ContactSection 
                :location="selectedLocation"
                :cms-settings="cmsSettings"
                :brand-name="brandName"
                :theme-mode="activeThemeMode"
            />
        </div>

        <!-- STOPKA Z POLITYKĄ PRYWATNOŚCI -->
        <footer
            :class="isLight
                ? 'bg-white border-slate-200 text-slate-500'
                : 'bg-slate-950 border-slate-900 text-slate-500'"
            class="border-t py-8 mt-8"
        >
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
                <div>
                    &copy; {{ new Date().getFullYear() }} <strong :class="isLight ? 'text-slate-800' : 'text-slate-300'">{{ brandName }}</strong>. Wszelkie prawa zastrzeżone.
                </div>

                <div class="flex items-center gap-6">
                    <Link :href="route('shop.menu')" class="hover:text-amber-500 transition">
                        Karta Dań
                    </Link>
                    <a href="#kontakt" class="hover:text-amber-500 transition">
                        Kontakt
                    </a>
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

        <!-- MODAL POLITYKI PRYWATNOŚCI -->
        <div
            v-if="isPrivacyModalOpen"
            class="fixed inset-0 bg-black/80 flex items-center justify-center p-4 backdrop-blur-sm z-50"
        >
            <div
                :class="isLight
                    ? 'bg-white border-slate-200 text-slate-700'
                    : 'bg-slate-900 border-slate-800 text-slate-300'"
                class="border rounded-2xl p-6 w-full max-w-2xl shadow-2xl flex flex-col max-h-[85vh]"
            >
                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                    class="border-b pb-3 mb-4 flex justify-between items-center"
                >
                    <h3 class="text-sm font-bold text-amber-500 uppercase tracking-wide flex items-center gap-2">
                        <ShieldCheck class="w-4 h-4" />
                        <span>Polityka Prywatności — {{ brandName }}</span>
                    </h3>
                    <button
                        type="button"
                        @click="isPrivacyModalOpen = false"
                        class="text-slate-500 hover:text-amber-500 transition cursor-pointer"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="overflow-y-auto pr-2 text-xs sm:text-sm leading-relaxed whitespace-pre-line flex-1">
                    {{ privacyPolicyContent }}
                </div>

                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                    class="pt-4 border-t mt-4 flex justify-end"
                >
                    <button
                        type="button"
                        @click="isPrivacyModalOpen = false"
                        class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        Zamknij
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL PÓŁ NA PÓŁ -->
        <HalfHalfModal 
            v-if="halfHalfSettings?.enabled && hasEcommerceModule"
            :is-open="isHalfHalfModalOpen" 
            :products="products" 
            @close="isHalfHalfModalOpen = false" 
            @add-to-cart="addToCart" 
        />

        <!-- MODAL SKŁADNIKÓW -->
        <ModifierModal 
            v-if="hasEcommerceModule"
            :is-open="isModifierModalOpen" 
            :product="activeProduct" 
            :variant="activeVariant" 
            @close="isModifierModalOpen = false" 
            @add-to-cart="addToCart" 
        />

    </div>
</template>