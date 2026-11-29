<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Phone, ShoppingBag } from 'lucide-vue-next';

const props = defineProps({
    cartCount: { type: Number, default: 0 },
    hasEcommerce: { type: Boolean, default: true },
    themeMode: { type: String, default: 'dark' },
    cmsSettings: { type: Object, default: () => ({}) },
    brandName: { type: String, default: 'Nasz Lokal' }
});

defineEmits(['open-cart']);

const page = usePage();
const isLight = computed(() => props.themeMode === 'light');

const isHomeActive = computed(() => page.url === '/' || page.url.startsWith('/#'));
const isMenuActive = computed(() => page.url.startsWith('/menu'));

const phoneNumber = computed(() => props.cmsSettings?.contact_phone || page.props.restaurant?.phone || '');
</script>

<template>
    <header :class="[
        isLight ? 'bg-white/95 border-slate-200 shadow-sm' : 'bg-[#0B0F19]/90 border-slate-900 shadow-xl',
        'sticky top-0 z-50 backdrop-blur-md border-b transition-colors'
    ]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            
            <!-- LOGO LUB NAZWA LOKALU -->
            <Link :href="route('shop.index')" class="flex items-center space-x-3 cursor-pointer overflow-hidden">
                <img
                    v-if="cmsSettings?.logo_path"
                    :src="cmsSettings.logo_path"
                    :alt="brandName"
                    class="h-10 w-auto object-contain rounded-lg"
                />
                <span class="text-xl sm:text-2xl font-black text-red-500 tracking-wider uppercase truncate">
                    {{ brandName }}
                </span>
            </Link>

            <!-- NAWIGACJA -->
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
            <div class="flex items-center space-x-3">
                <a 
                    v-if="phoneNumber"
                    :href="'tel:' + phoneNumber" 
                    :class="isLight ? 'border-slate-200 hover:border-slate-300 text-slate-700 bg-slate-50' : 'border-slate-800 hover:border-slate-700 text-slate-300 bg-slate-900/50'"
                    class="border px-3.5 py-2.5 rounded-full font-semibold transition inline-flex items-center space-x-2 text-xs sm:text-sm"
                >
                    <Phone class="w-4 h-4 text-amber-500" />
                    <span class="hidden sm:inline">{{ phoneNumber }}</span>
                </a>
                
                <button 
                    v-if="hasEcommerce"
                    @click="$emit('open-cart')" 
                    class="bg-red-600 hover:bg-red-700 text-white px-4 sm:px-5 py-2.5 rounded-full font-bold transition inline-flex items-center space-x-2 shadow-lg shadow-red-600/20 text-xs sm:text-sm cursor-pointer"
                >
                    <ShoppingBag class="w-4 h-4" />
                    <span>Koszyk</span>
                    <span v-if="cartCount > 0" class="bg-amber-500 text-slate-950 text-[11px] px-2 py-0.5 rounded-full font-black ml-1">
                        {{ cartCount }}
                    </span>
                </button>
            </div>

        </div>
    </header>
</template>