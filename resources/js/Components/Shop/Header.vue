<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Phone, ShoppingBag, Menu, X, QrCode, Sun, Moon } from 'lucide-vue-next';

const props = defineProps({
    cartCount: { type: Number, default: 0 },
    hasEcommerce: { type: Boolean, default: true },
    themeMode: { type: String, default: 'dark' },
    cmsSettings: { type: Object, default: () => ({}) },
    brandName: { type: String, default: 'Nasz Lokal' }
});

const emit = defineEmits(['open-cart', 'toggle-theme']);

const page = usePage();
const isLight = computed(() => props.themeMode === 'light');
const isMobileMenuOpen = ref(false);
const storageTableNumber = ref(null);

const isHomeActive = computed(() => page.url === '/' || page.url.startsWith('/#'));
const isMenuActive = computed(() => page.url.startsWith('/menu'));

const phoneNumber = computed(() => props.cmsSettings?.contact_phone || page.props.restaurant?.phone || '');

// Wykrywanie aktywnego numeru stolika QR (propsy Inertia, URL ?table= lub storage przeglądarki)
const activeQrTable = computed(() => {
    const fromProps = page.props.qr_table
        ?? page.props.qrTable
        ?? page.props.table_number
        ?? page.props.tableNumber
        ?? null;

    if (fromProps) return String(fromProps);
    return storageTableNumber.value;
});

onMounted(() => {
    try {
        const params = new URLSearchParams(window.location.search);
        const urlTable = params.get('table') || params.get('stolik');
        if (urlTable) {
            sessionStorage.setItem('qr_table_number', urlTable);
            storageTableNumber.value = urlTable;
            return;
        }

        storageTableNumber.value =
            sessionStorage.getItem('qr_table_number') ||
            sessionStorage.getItem('table_number') ||
            localStorage.getItem('qr_table_number') ||
            localStorage.getItem('table_number') ||
            null;
    } catch {
        storageTableNumber.value = null;
    }
});

const handleToggleTheme = () => {
    const nextMode = isLight.value ? 'dark' : 'light';
    try {
        localStorage.setItem('shop_theme_mode', nextMode);
    } catch {
        // Ignoruj błąd w trybie prywatnym
    }
    emit('toggle-theme', nextMode);
};
</script>

<template>
    <header :class="[
        isLight ? 'bg-white/95 border-slate-200 shadow-sm' : 'bg-[#0B0F19]/90 border-slate-900 shadow-xl',
        'sticky top-0 z-50 backdrop-blur-md border-b transition-colors'
    ]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-2">
            
            <!-- LOGO LUB NAZWA LOKALU -->
            <Link
                :href="route('shop.index')"
                @click="isMobileMenuOpen = false"
                class="flex items-center space-x-3 cursor-pointer overflow-hidden min-w-0"
            >
                <img
                    v-if="cmsSettings?.logo_path"
                    :src="cmsSettings.logo_path"
                    :alt="brandName"
                    class="h-10 w-auto object-contain rounded-lg shrink-0"
                />
                <span class="text-xl sm:text-2xl font-black text-red-500 tracking-wider uppercase truncate">
                    {{ brandName }}
                </span>
            </Link>

            <!-- NAWIGACJA DESKTOP -->
            <nav class="hidden md:flex space-x-8 text-sm font-semibold">
                <Link 
                    :href="route('shop.index')" 
                    :class="isHomeActive ? 'text-amber-500 font-bold' : (isLight ? 'text-slate-600 hover:text-slate-900' : 'text-slate-300 hover:text-white')"
                    class="transition"
                >
                    Strona Główna
                </Link>

                <Link 
                    :href="route('shop.menu')" 
                    :class="isMenuActive ? 'text-amber-500 font-bold' : (isLight ? 'text-slate-600 hover:text-slate-900' : 'text-slate-300 hover:text-white')"
                    class="transition"
                >
                    Karta Dań
                </Link>

                <a 
                    href="/#kontakt" 
                    :class="isLight ? 'text-slate-600 hover:text-slate-900' : 'text-slate-300 hover:text-white'"
                    class="transition"
                >
                    Kontakt
                </a>
            </nav>

            <!-- AKCJE -->
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <!-- Pigułka stolika QR na desktopie -->
                <span
                    v-if="activeQrTable"
                    class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-black uppercase bg-amber-500/15 text-amber-500 border border-amber-500/30"
                >
                    <QrCode class="w-3.5 h-3.5" />
                    <span>Stolik #{{ activeQrTable }}</span>
                </span>

                <!-- PRZEŁĄCZNIK MOTYWU DESKTOP -->
                <button
                    type="button"
                    @click="handleToggleTheme"
                    :class="isLight
                        ? 'border-slate-200 hover:border-slate-300 text-slate-700 bg-slate-50'
                        : 'border-slate-800 hover:border-slate-700 text-slate-300 bg-slate-900/50'"
                    class="hidden md:inline-flex border p-2.5 rounded-full transition items-center justify-center cursor-pointer"
                    :title="isLight ? 'Przełącz na motyw ciemny' : 'Przełącz na motyw jasny'"
                    :aria-label="isLight ? 'Przełącz na motyw ciemny' : 'Przełącz na motyw jasny'"
                >
                    <Moon v-if="isLight" class="w-4 h-4 text-slate-700" />
                    <Sun v-else class="w-4 h-4 text-amber-400" />
                </button>

                <a 
                    v-if="phoneNumber"
                    :href="'tel:' + phoneNumber" 
                    :class="isLight ? 'border-slate-200 hover:border-slate-300 text-slate-700 bg-slate-50' : 'border-slate-800 hover:border-slate-700 text-slate-300 bg-slate-900/50'"
                    class="border px-3 sm:px-3.5 py-2.5 rounded-full font-semibold transition inline-flex items-center gap-2 text-xs sm:text-sm"
                    :aria-label="'Zadzwoń: ' + phoneNumber"
                >
                    <Phone class="w-4 h-4 text-amber-500 shrink-0" />
                    <span class="hidden sm:inline">{{ phoneNumber }}</span>
                </a>
                
                <button 
                    v-if="hasEcommerce"
                    type="button"
                    @click="$emit('open-cart'); isMobileMenuOpen = false" 
                    class="bg-red-600 hover:bg-red-700 text-white px-3.5 sm:px-5 py-2.5 rounded-full font-bold transition inline-flex items-center gap-1.5 sm:gap-2 shadow-lg shadow-red-600/20 text-xs sm:text-sm cursor-pointer"
                    aria-label="Koszyk"
                >
                    <ShoppingBag class="w-4 h-4 shrink-0" />
                    <span class="hidden sm:inline">Koszyk</span>
                    <span class="bg-amber-500 text-slate-950 text-[11px] px-2 py-0.5 rounded-full font-black">
                        {{ cartCount }}
                    </span>
                </button>

                <!-- PRZYCISK HAMBURGERA (TYLKO MOBILE) -->
                <button
                    type="button"
                    @click="isMobileMenuOpen = !isMobileMenuOpen"
                    :class="isLight
                        ? 'border-slate-200 hover:border-slate-300 text-slate-700 bg-slate-50'
                        : 'border-slate-800 hover:border-slate-700 text-slate-300 bg-slate-900/70'"
                    class="md:hidden border p-2.5 rounded-full transition inline-flex items-center justify-center cursor-pointer relative"
                    :aria-expanded="isMobileMenuOpen"
                    aria-label="Menu nawigacji"
                >
                    <X v-if="isMobileMenuOpen" class="w-5 h-5 text-amber-500" />
                    <Menu v-else class="w-5 h-5" />
                    <span
                        v-if="activeQrTable && !isMobileMenuOpen"
                        class="absolute -top-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-amber-500 ring-2"
                        :class="isLight ? 'ring-white' : 'ring-[#0B0F19]'"
                    />
                </button>
            </div>

        </div>

        <!-- ROZWIJANE MENU MOBILNE -->
        <div
            v-if="isMobileMenuOpen"
            :class="isLight
                ? 'bg-white border-slate-200 text-slate-700'
                : 'bg-[#0B0F19] border-slate-900 text-slate-300'"
            class="md:hidden border-t px-4 py-4 space-y-3 shadow-xl"
        >
            <!-- BANER AKTYWNEGO STOLIKA QR -->
            <div
                v-if="activeQrTable"
                :class="isLight
                    ? 'bg-amber-50 border-amber-300 text-amber-900'
                    : 'bg-amber-500/10 border-amber-500/30 text-amber-300'"
                class="border rounded-xl px-3.5 py-2.5 flex items-center justify-between text-xs font-bold"
            >
                <span class="flex items-center gap-2">
                    <QrCode class="w-4 h-4 text-amber-500 shrink-0" />
                    <span>Zamówienie do stolika (QR)</span>
                </span>
                <span class="bg-amber-500 text-slate-950 font-black px-2.5 py-0.5 rounded-lg text-xs">
                    Stolik #{{ activeQrTable }}
                </span>
            </div>

            <!-- LINKI NAWIGACYJNE -->
            <div class="space-y-1">
                <Link
                    :href="route('shop.index')"
                    @click="isMobileMenuOpen = false"
                    :class="isHomeActive
                        ? 'bg-amber-500/15 text-amber-500 font-bold'
                        : (isLight ? 'hover:bg-slate-100 text-slate-700' : 'hover:bg-slate-900 text-slate-300')"
                    class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold transition"
                >
                    Strona Główna
                </Link>

                <Link
                    :href="route('shop.menu')"
                    @click="isMobileMenuOpen = false"
                    :class="isMenuActive
                        ? 'bg-amber-500/15 text-amber-500 font-bold'
                        : (isLight ? 'hover:bg-slate-100 text-slate-700' : 'hover:bg-slate-900 text-slate-300')"
                    class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold transition"
                >
                    Karta Dań
                </Link>

                <a
                    href="/#kontakt"
                    @click="isMobileMenuOpen = false"
                    :class="isLight ? 'hover:bg-slate-100 text-slate-700' : 'hover:bg-slate-900 text-slate-300'"
                    class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold transition"
                >
                    Kontakt
                </a>
            </div>

            <!-- PRZEŁĄCZNIK MOTYWU -->
            <div
                :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                class="pt-3 border-t flex items-center justify-between px-1"
            >
                <span
                    :class="isLight ? 'text-slate-500' : 'text-slate-400'"
                    class="text-xs font-semibold"
                >
                    Motyw wyglądu
                </span>

                <button
                    type="button"
                    @click="handleToggleTheme"
                    :class="isLight
                        ? 'bg-slate-100 hover:bg-slate-200 text-slate-800 border-slate-200'
                        : 'bg-slate-900 hover:bg-slate-800 text-slate-200 border-slate-800'"
                    class="border px-3 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-2 transition cursor-pointer"
                >
                    <Moon v-if="isLight" class="w-3.5 h-3.5 text-slate-700" />
                    <Sun v-else class="w-3.5 h-3.5 text-amber-400" />
                    <span>{{ isLight ? 'Ciemny' : 'Jasny' }}</span>
                </button>
            </div>
        </div>
    </header>
</template>