<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { Gift, Percent, Tag, Sparkles } from 'lucide-vue-next';

const props = defineProps({
    selectedLocation: { type: Object, default: null },
    hasEcommerce: { type: Boolean, default: true },
    themeMode: { type: String, default: 'dark' },
    cmsSettings: { type: Object, default: () => ({}) },
    brandName: { type: String, default: 'Nasz Lokal' },
    promotions: { type: Array, default: () => [] }
});

defineEmits(['scroll-to-menu']);

const isLight = computed(() => props.themeMode === 'light');

const promoList = ref(props.promotions || []);
const isLoading = ref(!props.promotions || props.promotions.length === 0);

watch(() => props.promotions, (newVal) => {
    if (Array.isArray(newVal) && newVal.length > 0) {
        promoList.value = newVal;
        isLoading.value = false;
    }
});

const heroImageUrl = computed(() => {
    return props.cmsSettings?.hero_image_path
        || 'https://images.unsplash.com/photo-1513104890138-7c749659a591?q=80&w=1920&auto=format&fit=crop';
});

onMounted(async () => {
    try {
        const response = await axios.get(route('promotions.public'));
        if (Array.isArray(response.data)) {
            promoList.value = response.data;
        }
    } catch (e) {
        // Zachowaj promocje przekazane z propsów w razie błędu sieci
    } finally {
        isLoading.value = false;
    }
});
</script>

<template>
    <section
        id="hero-section"
        :class="[
            isLight ? 'bg-slate-100 text-slate-900' : 'bg-slate-950 text-white',
            'relative overflow-hidden py-24 lg:py-36 transition-colors duration-200'
        ]"
    >
        <!-- ZDJĘCIE W TLE (WYRAŹNIEJSZE W OBU MOTYWACH) -->
        <div :class="isLight ? 'opacity-65' : 'opacity-55'" class="absolute inset-0">
            <img :src="heroImageUrl" :alt="brandName" class="w-full h-full object-cover">
        </div>

        <!-- LEKKI GRADIENT BOCZNY DLA CZYTELNOŚCI TEKSTU -->
        <div
            :class="isLight
                ? 'bg-gradient-to-r from-white/90 via-white/55 to-white/15'
                : 'bg-gradient-to-r from-[#0B0F19]/90 via-slate-950/55 to-slate-950/15'"
            class="absolute inset-0"
        ></div>

        <!-- DELIKATNE PRZEJŚCIE NA DOLNEJ KRAWĘDZI -->
        <div
            :class="isLight
                ? 'bg-gradient-to-t from-slate-50 via-transparent to-transparent'
                : 'bg-gradient-to-t from-[#0B0F19] via-transparent to-transparent'"
            class="absolute inset-x-0 bottom-0 h-28"
        ></div>
        
        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 z-10">
            <div class="grid lg:grid-cols-12 gap-12 items-center">
                
                <!-- LEWA POŁOWA: TYTUŁ I PRZYCISKI Z CMS -->
                <div class="lg:col-span-7 text-center lg:text-left space-y-6">
                    <span
                        v-if="cmsSettings?.hero_badge"
                        :class="isLight ? 'text-amber-600' : 'text-amber-400'"
                        class="font-bold tracking-widest uppercase text-sm block drop-shadow-sm"
                    >
                        {{ cmsSettings.hero_badge }}
                    </span>

                    <h1
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-4xl md:text-6xl font-bold leading-tight drop-shadow-sm"
                    >
                        {{ cmsSettings?.hero_title || brandName }}
                    </h1>

                    <p
                        v-if="cmsSettings?.hero_subtitle"
                        :class="isLight ? 'text-slate-700 font-medium' : 'text-slate-200'"
                        class="text-lg max-w-xl mx-auto lg:mx-0"
                    >
                        {{ cmsSettings.hero_subtitle }}
                    </p>

                    <div class="pt-4 flex flex-col sm:flex-row justify-center lg:justify-start gap-4">
                        <Link
                            :href="route('shop.menu')"
                            class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-8 py-4 rounded-xl transition text-center shadow-lg shadow-amber-500/20 cursor-pointer"
                        >
                            Zobacz kartę dań
                        </Link>
                        <button 
                            v-if="hasEcommerce"
                            @click="$emit('scroll-to-menu')" 
                            :class="isLight
                                ? 'border-slate-300 hover:border-slate-400 text-slate-900 bg-white/90 hover:bg-white shadow-sm'
                                : 'border-slate-600 hover:border-slate-400 text-white bg-slate-950/60 hover:bg-slate-900/80'"
                            class="border-2 font-semibold px-8 py-4 rounded-xl transition text-center backdrop-blur-sm cursor-pointer"
                        >
                            Zamów przez Internet
                        </button>
                    </div>
                </div>
                
                <!-- PRAWA POŁOWA: DYNAMICZNE PROMOCJE -->
                <div class="lg:col-span-5 space-y-4 max-w-md mx-auto lg:mx-0 w-full">
                    <div class="text-center lg:text-left mb-1">
                        <span class="inline-flex items-center space-x-1.5 bg-red-600 text-white text-xs px-3 py-1 rounded-full font-bold uppercase tracking-wider shadow-md shadow-red-600/20">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span>Aktualne Promocje</span>
                        </span>
                    </div>
                    
                    <div v-if="!isLoading && promoList.length > 0" class="space-y-3">
                        <div 
                            v-for="promo in promoList" 
                            :key="promo.id" 
                            :class="isLight
                                ? 'bg-white/95 border-slate-200 shadow-lg hover:border-amber-500'
                                : 'bg-slate-900/85 border-white/20 shadow-xl hover:border-amber-500/50'"
                            class="border-2 backdrop-blur-md p-5 rounded-2xl flex items-start space-x-4 transition duration-300"
                        >
                            <div
                                class="p-3 rounded-xl border flex-shrink-0"
                                :class="promo.type === 'free_product'
                                    ? 'bg-red-500/10 border-red-500/20 text-red-500'
                                    : 'bg-amber-500/10 border-amber-500/20 text-amber-500'"
                            >
                                <Gift v-if="promo.type === 'free_product'" class="w-6 h-6" />
                                <Percent v-else-if="promo.type === 'percent_discount'" class="w-6 h-6" />
                                <Tag v-else class="w-6 h-6" />
                            </div>

                            <div class="space-y-1">
                                <h3
                                    :class="isLight ? 'text-amber-600' : 'text-amber-400'"
                                    class="font-bold tracking-wide uppercase text-xs"
                                >
                                    {{ promo.name }}
                                </h3>

                                <p
                                    :class="isLight ? 'text-slate-700' : 'text-white'"
                                    class="font-medium text-sm leading-snug"
                                >
                                    Kup <span :class="isLight ? 'text-amber-600' : 'text-amber-400'" class="font-bold">{{ promo.min_quantity || 1 }}x {{ promo.required_category || 'Danie' }}</span> 
                                    <template v-if="promo.required_size_name && promo.required_size_name !== 'Dowolny'"> (Rozmiar: {{ promo.required_size_name }})</template>
                                    <template v-if="promo.type === 'free_product' && promo.reward_variant">
                                        i odbierz <span :class="isLight ? 'text-emerald-600' : 'text-emerald-400'" class="font-bold">{{ promo.reward_variant.product?.name }} ({{ promo.reward_variant.size_name }}) GRATIS!</span>
                                    </template>
                                    <template v-else-if="promo.type === 'percent_discount'">
                                        , a zyskasz <span :class="isLight ? 'text-red-600' : 'text-red-400'" class="font-bold">{{ promo.value }}% RABATU</span> {{ promo.discount_target === 'cheapest_item' ? 'na najtańsze danie!' : 'na całe zamówienie!' }}
                                    </template>
                                    <template v-else>
                                        , a zyskasz <span :class="isLight ? 'text-emerald-600' : 'text-emerald-400'" class="font-bold">{{ promo.value }} zł RABATU!</span>
                                    </template>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else-if="!isLoading && promoList.length === 0"
                        :class="isLight
                            ? 'bg-white/95 border-slate-200 shadow-lg'
                            : 'bg-slate-900/80 border-slate-800 shadow-xl'"
                        class="border backdrop-blur-md p-6 rounded-2xl text-center space-y-2"
                    >
                        <Sparkles class="w-6 h-6 text-amber-500 mx-auto" />
                        <h4 :class="isLight ? 'text-slate-900' : 'text-white'" class="text-sm font-bold uppercase">
                            Wszystkie Dania w Dobrej Cenie
                        </h4>
                        <p :class="isLight ? 'text-slate-600' : 'text-slate-300'" class="text-xs">
                            Sprawdź nasz program lojalnościowy i zbieraj punkty za każde zamówienie!
                        </p>
                    </div>
                </div>
                
            </div>
        </div>
    </section>
</template>