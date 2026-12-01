<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import OnboardingChecklist from '@/Components/Erp/OnboardingChecklist.vue';
import QrTableGeneratorModal from '@/Components/Erp/QrTableGeneratorModal.vue';
import {
    LayoutDashboard, ShoppingCart, ChefHat, Car, Package,
    TrendingUp, Receipt, Percent, Flame, Clock, CheckCircle2,
    Truck, AlertTriangle, ArrowRightLeft, Users, Utensils,
    ShoppingBag, Share2, Award, Lock, QrCode
} from 'lucide-vue-next';

const props = defineProps({
    kpi: {
        type: Object,
        default: () => ({
            today_revenue: 0,
            today_orders: 0,
            avg_order_value: 0,
            labor_cost_today: 0,
            labor_cost_percent: 0,
            payments: { gotowka: 0, karta: 0, online: 0 }
        })
    },
    livePulse: {
        type: Object,
        default: () => ({ nowe: 0, w_przygotowaniu: 0, gotowe: 0, w_dostawie: 0 })
    },
    channels: {
        type: Object,
        default: () => ({ lokal: 0, wynos: 0, dostawa: 0, pyszne_count: 0, pyszne_active: false })
    },
    lowStockIngredients: {
        type: Array,
        default: () => []
    },
    activeShifts: {
        type: Array,
        default: () => []
    },
    topProductsToday: {
        type: Array,
        default: () => []
    },
    onboarding: {
        type: Object,
        default: null
    }
});

const page = usePage();
const userName = computed(() => page.props.auth?.user?.name || 'Manager');
const restaurantName = computed(() => page.props.restaurant?.name || 'Nasz Lokal');

const isQrModalOpen = ref(false);

// Weryfikacja aktywnych modułów tenanta (A la Carte)
const tenantFeatures = computed(() => page.props.auth?.tenant_features || page.props.tenant_modules || []);

const hasFeature = (featureName) => {
    return Array.isArray(tenantFeatures.value) && tenantFeatures.value.includes(featureName);
};

const hasPos = computed(() => hasFeature('pos'));
const hasKds = computed(() => hasFeature('kds'));
const hasDelivery = computed(() => hasFeature('delivery'));
const hasInventory = computed(() => hasFeature('inventory_bom') || hasFeature('inventory'));
const hasRcp = computed(() => hasFeature('rcp'));
const hasQrOrdering = computed(() => hasFeature('qr_ordering'));

let refreshInterval = null;

onMounted(() => {
    refreshInterval = setInterval(() => {
        router.reload({
            only: ['kpi', 'livePulse', 'channels', 'lowStockIngredients', 'activeShifts', 'topProductsToday'],
            preserveScroll: true,
            preserveState: true
        });
    }, 15000);

    if (window.Echo) {
        window.Echo.channel('kds').listen('.order.placed', () => {
            router.reload({
                only: ['kpi', 'livePulse', 'channels', 'topProductsToday'],
                preserveScroll: true
            });
        });
    }
});

onUnmounted(() => {
    if (refreshInterval) clearInterval(refreshInterval);
    if (window.Echo) window.Echo.leaveChannel('kds');
});

const getChannelPercent = (val) => {
    const sum = (props.channels.lokal || 0) + (props.channels.wynos || 0) + (props.channels.dostawa || 0);
    if (sum === 0) return 0;
    return Math.round((val / sum) * 100);
};

const calculateLiveDuration = (clockIn) => {
    const start = new Date(clockIn).getTime();
    const now = new Date().getTime();
    const diff = Math.max(0, Math.floor((now - start) / 1000));
    const hours = Math.floor(diff / 3600);
    const minutes = Math.floor((diff % 3600) / 60);
    return `${hours}h ${minutes}m`;
};
</script>

<template>
    <Head title="Centrum Dowodzenia - Ingastro" />

    <AuthenticatedLayout>
        <div class="p-6 max-w-7xl mx-auto space-y-6 font-sans bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 min-h-screen transition-colors duration-200">
            
            <!-- NAGŁÓWEK + SZYBKIE SKRÓTY OPERACYJNE -->
            <header class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 border-b border-slate-200 dark:border-slate-800 pb-5">
                <div class="flex items-center space-x-3">
                    <div class="h-11 w-11 rounded-2xl bg-gradient-to-br from-red-600/15 to-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-600 dark:text-amber-500 shrink-0">
                        <LayoutDashboard class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-xl font-black text-slate-900 dark:text-white uppercase tracking-wider">
                            Centrum Dowodzenia Lokalu
                        </h1>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Witaj, <strong class="text-slate-800 dark:text-slate-200">{{ userName }}</strong> — podgląd operacyjny zmiany na żywo.
                        </p>
                    </div>
                </div>

                <!-- SZYBKIE PRZYCISKI STANOWISK Z OZNACZENIEM KŁÓDKĄ + GENERATOR QR -->
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="hasQrOrdering"
                        type="button"
                        @click="isQrModalOpen = true"
                        class="bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-800 font-bold text-xs uppercase tracking-wider px-3.5 py-2.5 rounded-xl transition shadow-sm flex items-center space-x-2 cursor-pointer"
                        title="Wygeneruj kod QR na stoliki lub ulotki"
                    >
                        <QrCode class="w-4 h-4 text-amber-500 shrink-0" />
                        <span>Kody QR</span>
                    </button>

                    <Link
                        v-else
                        :href="route('admin.settings.edit')"
                        class="bg-white dark:bg-slate-900 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-800 opacity-75 hover:opacity-100 font-bold text-xs uppercase tracking-wider px-3.5 py-2.5 rounded-xl transition shadow-sm flex items-center space-x-2"
                        title="Moduł QR Ordering nieaktywny — kliknij, aby aktywować"
                    >
                        <QrCode class="w-4 h-4 text-amber-500 shrink-0" />
                        <span>Kody QR</span>
                        <Lock class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                    </Link>

                    <Link
                        :href="route('pos.index')"
                        :title="hasPos ? 'Otwórz Kasę POS' : 'Moduł POS nieaktywny — kliknij, aby sprawdzić'"
                        :class="hasPos
                            ? 'bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white shadow-md'
                            : 'bg-white dark:bg-slate-900 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-800 opacity-80 hover:opacity-100'"
                        class="font-bold text-xs uppercase tracking-wider px-4 py-2.5 rounded-xl transition flex items-center space-x-2"
                    >
                        <Lock v-if="!hasPos" class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                        <ShoppingCart v-else class="w-4 h-4 shrink-0" />
                        <span>Kasa POS</span>
                    </Link>

                    <Link
                        :href="route('kds.index')"
                        :title="hasKds ? 'Otwórz Monitor KDS' : 'Moduł KDS nieaktywny — kliknij, aby sprawdzić'"
                        :class="!hasKds ? 'opacity-75 hover:opacity-100' : ''"
                        class="bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-800 font-bold text-xs uppercase tracking-wider px-3.5 py-2.5 rounded-xl transition shadow-sm flex items-center space-x-2"
                    >
                        <ChefHat class="w-4 h-4 text-amber-500 shrink-0" />
                        <span>Monitor KDS</span>
                        <Lock v-if="!hasKds" class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                    </Link>

                    <Link
                        :href="route('driver.dashboard')"
                        :title="hasDelivery ? 'Otwórz Panel Kuriera' : 'Moduł Dostaw nieaktywny — kliknij, aby sprawdzić'"
                        :class="!hasDelivery ? 'opacity-75 hover:opacity-100' : ''"
                        class="bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-800 font-bold text-xs uppercase tracking-wider px-3.5 py-2.5 rounded-xl transition shadow-sm flex items-center space-x-2"
                    >
                        <Car class="w-4 h-4 text-emerald-500 shrink-0" />
                        <span>Kurier</span>
                        <Lock v-if="!hasDelivery" class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                    </Link>

                    <Link
                        :href="route('manager.warehouse.index')"
                        :title="hasInventory ? 'Otwórz Magazyn' : 'Moduł Magazynu nieaktywny — kliknij, aby sprawdzić'"
                        :class="!hasInventory ? 'opacity-75 hover:opacity-100' : ''"
                        class="bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-800 font-bold text-xs uppercase tracking-wider px-3.5 py-2.5 rounded-xl transition shadow-sm flex items-center space-x-2"
                    >
                        <Package class="w-4 h-4 text-blue-500 shrink-0" />
                        <span>Magazyn</span>
                        <Lock v-if="!hasInventory" class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                    </Link>
                </div>
            </header>

            <!-- CHECKLISTA STARTOWA NOWEGO LOKALU (ONBOARDING) -->
            <OnboardingChecklist v-if="onboarding" :onboarding="onboarding" />

            <!-- SEKCJA 1: KARTY KPI DNIA -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Utarg dzisiaj -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 rounded-3xl shadow-md dark:shadow-xl space-y-2 transition-colors">
                    <div class="flex justify-between items-center">
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Utarg Dzisiaj</span>
                        <div class="p-2 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                            <TrendingUp class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="text-2xl font-black font-mono text-emerald-600 dark:text-emerald-400">
                        {{ Number(kpi.today_revenue).toFixed(2) }} zł
                    </div>
                    <div class="flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-100 dark:border-slate-800/80 font-mono">
                        <span>Got: {{ kpi.payments.gotowka }} zł</span>
                        <span>Karta: {{ kpi.payments.karta }} zł</span>
                        <span>Online: {{ kpi.payments.online }} zł</span>
                    </div>
                </div>

                <!-- Liczba zamówień -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 rounded-3xl shadow-md dark:shadow-xl space-y-2 transition-colors">
                    <div class="flex justify-between items-center">
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Zamówienia Dzisiaj</span>
                        <div class="p-2 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-500">
                            <Receipt class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="text-2xl font-black font-mono text-slate-900 dark:text-white">
                        {{ kpi.today_orders }} szt.
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-100 dark:border-slate-800/80">
                        W tym Pyszne.pl: <strong class="font-mono text-[#E04F00] dark:text-[#FF5A00]">{{ channels.pyszne_count }}</strong>
                    </div>
                </div>

                <!-- Średni koszyk (AOV) -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 rounded-3xl shadow-md dark:shadow-xl space-y-2 transition-colors">
                    <div class="flex justify-between items-center">
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Średni Rachunek (AOV)</span>
                        <div class="p-2 rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="text-2xl font-black font-mono text-blue-600 dark:text-blue-400">
                        {{ Number(kpi.avg_order_value).toFixed(2) }} zł
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-100 dark:border-slate-800/80">
                        Średnia wartość jednego bonu
                    </div>
                </div>

                <!-- Labor Cost % -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 rounded-3xl shadow-md dark:shadow-xl space-y-2 transition-colors">
                    <div class="flex justify-between items-center">
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center space-x-1.5">
                            <span>Labor Cost % (RCP)</span>
                            <Lock v-if="!hasRcp" class="w-3 h-3 text-amber-500" />
                        </span>
                        <div class="p-2 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400">
                            <Percent class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="flex items-baseline space-x-2">
                        <span
                            :class="kpi.labor_cost_percent > 30 ? 'text-red-600 dark:text-red-400' : 'text-purple-600 dark:text-purple-400'"
                            class="text-2xl font-black font-mono"
                        >
                            {{ kpi.labor_cost_percent }}%
                        </span>
                        <span class="text-xs font-mono text-slate-500 dark:text-slate-400">
                            ({{ Number(kpi.labor_cost_today).toFixed(2) }} zł)
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-100 dark:border-slate-800/80">
                        <span v-if="hasRcp">Udział kosztów zespołu w utargu</span>
                        <Link v-else :href="route('admin.rcp.index')" class="text-amber-600 dark:text-amber-400 font-bold hover:underline inline-flex items-center space-x-1">
                            <Lock class="w-3 h-3" />
                            <span>Wymaga aktywnego modułu RCP</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- SEKCJA 2: PULS KUCHNI I DOSTAW (LIVE STATUS) -->
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 shadow-md dark:shadow-xl transition-colors">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-200 flex items-center space-x-2">
                        <Flame class="w-4 h-4 text-amber-500" />
                        <span>Puls Kuchni i Dostaw (Na żywo)</span>
                    </h2>
                    <Link :href="route('admin.orders.index')" class="text-[11px] font-bold text-amber-600 dark:text-amber-400 hover:underline uppercase">
                        Wszystkie zamówienia &rarr;
                    </Link>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 block">Nowe (Oczekujące)</span>
                            <span class="text-2xl font-black font-mono text-red-600 dark:text-red-400">{{ livePulse.nowe }}</span>
                        </div>
                        <Clock class="w-6 h-6 text-red-500/60" />
                    </div>

                    <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 block">W piecu / KDS</span>
                            <span class="text-2xl font-black font-mono text-amber-600 dark:text-amber-400">{{ livePulse.w_przygotowaniu }}</span>
                        </div>
                        <Flame class="w-6 h-6 text-amber-500/60" />
                    </div>

                    <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 block">Gotowe do odbioru</span>
                            <span class="text-2xl font-black font-mono text-blue-600 dark:text-blue-400">{{ livePulse.gotowe }}</span>
                        </div>
                        <CheckCircle2 class="w-6 h-6 text-blue-500/60" />
                    </div>

                    <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 block">W trasie (Kurier)</span>
                            <span class="text-2xl font-black font-mono text-emerald-600 dark:text-emerald-400">{{ livePulse.w_dostawie }}</span>
                        </div>
                        <Truck class="w-6 h-6 text-emerald-500/60" />
                    </div>
                </div>
            </div>

            <!-- SEKCJA 3: ALERTY MAGAZYNOWE + STRUKTURA KANAŁÓW -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                
                <!-- ALERTY MAGAZYNOWE (NISKIE STANY W LOKALU) -->
                <div class="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 shadow-md dark:shadow-xl flex flex-col justify-between transition-colors">
                    <div>
                        <div class="flex justify-between items-center mb-4 border-b border-slate-100 dark:border-slate-800 pb-3">
                            <h2 class="text-xs font-black uppercase tracking-wider text-red-600 dark:text-red-400 flex items-center space-x-2">
                                <AlertTriangle class="w-4 h-4" />
                                <span>Alerty Magazynowe (Niski Stan w Lokalu)</span>
                                <span
                                    v-if="!hasInventory"
                                    class="inline-flex items-center space-x-1 bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/30 px-2 py-0.5 rounded-full text-[9px] font-bold"
                                >
                                    <Lock class="w-2.5 h-2.5" />
                                    <span>Moduł nieaktywny</span>
                                </span>
                            </h2>
                            <Link
                                :href="route('manager.warehouse.index')"
                                :class="hasInventory
                                    ? 'bg-red-50 hover:bg-red-100 dark:bg-red-950/60 dark:hover:bg-red-950 text-red-700 dark:text-red-400 border-red-200 dark:border-red-900'
                                    : 'bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/50 dark:hover:bg-amber-950 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-900'"
                                class="border px-3 py-1 rounded-xl text-[10px] font-bold uppercase transition flex items-center space-x-1.5"
                            >
                                <Lock v-if="!hasInventory" class="w-3 h-3 shrink-0" />
                                <ArrowRightLeft v-else class="w-3 h-3 shrink-0" />
                                <span>Przekaż MM</span>
                            </Link>
                        </div>

                        <div v-if="!hasInventory" class="py-8 px-4 text-center space-y-2 bg-slate-50 dark:bg-[#0B0F19] rounded-2xl border border-dashed border-slate-200 dark:border-slate-800">
                            <div class="h-9 w-9 rounded-xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-center mx-auto text-amber-600 dark:text-amber-500">
                                <Lock class="w-4 h-4" />
                            </div>
                            <p class="text-xs font-bold text-slate-800 dark:text-slate-200">
                                Gospodarka Magazynowa & Receptury BOM są zablokowane
                            </p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                Kliknij „Przekaż MM” lub przejdź do ustawień, aby aktywować automatyczne śledzenie stanów surowców.
                            </p>
                        </div>

                        <div v-else-if="lowStockIngredients.length > 0" class="divide-y divide-slate-100 dark:divide-slate-800/70">
                            <div
                                v-for="ing in lowStockIngredients"
                                :key="ing.id"
                                class="py-2.5 flex items-center justify-between text-xs"
                            >
                                <div>
                                    <span class="font-bold text-slate-900 dark:text-white">{{ ing.name }}</span>
                                    <span class="block text-[10px] text-slate-400 dark:text-slate-500">
                                        Magazyn główny: <strong class="font-mono text-amber-600 dark:text-amber-400">{{ Number(ing.stock_main).toFixed(2) }} {{ ing.unit }}</strong>
                                    </span>
                                </div>

                                <div class="text-right font-mono">
                                    <span class="font-black text-red-600 dark:text-red-400">
                                        {{ Number(ing.stock_local).toFixed(2) }} {{ ing.unit }}
                                    </span>
                                    <span class="block text-[10px] text-slate-400 dark:text-slate-500">
                                        Min: {{ Number(ing.min_stock_local).toFixed(2) }} {{ ing.unit }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="py-10 text-center text-xs text-slate-500 dark:text-slate-400 italic">
                            Wszystkie surowce w magazynie lokalnym powyżej stanu minimalnego.
                        </div>
                    </div>
                </div>

                <!-- STRUKTURA KANAŁÓW & PYSZNE.PL -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 shadow-md dark:shadow-xl flex flex-col justify-between space-y-5 transition-colors">
                    <div class="space-y-4">
                        <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-200 border-b border-slate-100 dark:border-slate-800 pb-3">
                            Kanały Sprzedaży Dzisiaj
                        </h2>

                        <!-- Lokal -->
                        <div class="space-y-1">
                            <div class="flex justify-between text-xs font-bold">
                                <span class="flex items-center space-x-1.5 text-blue-600 dark:text-blue-400">
                                    <Utensils class="w-3.5 h-3.5" />
                                    <span>Lokal (Stoliki)</span>
                                </span>
                                <span class="font-mono text-slate-800 dark:text-slate-200">{{ channels.lokal }} ({{ getChannelPercent(channels.lokal) }}%)</span>
                            </div>
                            <div class="w-full bg-slate-100 dark:bg-[#0B0F19] h-2 rounded-full overflow-hidden">
                                <div class="bg-blue-500 h-full rounded-full transition-all" :style="{ width: getChannelPercent(channels.lokal) + '%' }"></div>
                            </div>
                        </div>

                        <!-- Wynos -->
                        <div class="space-y-1">
                            <div class="flex justify-between text-xs font-bold">
                                <span class="flex items-center space-x-1.5 text-purple-600 dark:text-purple-400">
                                    <ShoppingBag class="w-3.5 h-3.5" />
                                    <span>Na wynos</span>
                                </span>
                                <span class="font-mono text-slate-800 dark:text-slate-200">{{ channels.wynos }} ({{ getChannelPercent(channels.wynos) }}%)</span>
                            </div>
                            <div class="w-full bg-slate-100 dark:bg-[#0B0F19] h-2 rounded-full overflow-hidden">
                                <div class="bg-purple-500 h-full rounded-full transition-all" :style="{ width: getChannelPercent(channels.wynos) + '%' }"></div>
                            </div>
                        </div>

                        <!-- Dostawa -->
                        <div class="space-y-1">
                            <div class="flex justify-between text-xs font-bold">
                                <span class="flex items-center space-x-1.5 text-amber-600 dark:text-amber-400">
                                    <Truck class="w-3.5 h-3.5" />
                                    <span>Dostawa</span>
                                </span>
                                <span class="font-mono text-slate-800 dark:text-slate-200">{{ channels.dostawa }} ({{ getChannelPercent(channels.dostawa) }}%)</span>
                            </div>
                            <div class="w-full bg-slate-100 dark:bg-[#0B0F19] h-2 rounded-full overflow-hidden">
                                <div class="bg-amber-500 h-full rounded-full transition-all" :style="{ width: getChannelPercent(channels.dostawa) + '%' }"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Status Integracji Pyszne.pl -->
                    <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-3.5 flex items-center justify-between">
                        <div class="flex items-center space-x-2.5">
                            <div class="p-2 rounded-xl bg-[#FF5A00]/15 text-[#E04F00] dark:text-[#FF5A00]">
                                <Share2 class="w-4 h-4" />
                            </div>
                            <div>
                                <span class="text-xs font-black text-slate-900 dark:text-white block">Integracja Pyszne.pl</span>
                                <span class="text-[10px] text-slate-500 dark:text-slate-400">
                                    Zamówień dzisiaj: <strong class="font-mono text-slate-800 dark:text-slate-200">{{ channels.pyszne_count }}</strong>
                                </span>
                            </div>
                        </div>

                        <span
                            :class="channels.pyszne_active
                                ? 'bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800'
                                : 'bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-300 dark:border-slate-700'"
                            class="text-[9px] font-black uppercase px-2.5 py-1 rounded-full border flex items-center space-x-1"
                        >
                            <span :class="channels.pyszne_active ? 'bg-emerald-500' : 'bg-slate-400'" class="w-1.5 h-1.5 rounded-full"></span>
                            <span>{{ channels.pyszne_active ? 'Online' : 'Wyłączona' }}</span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- SEKCJA 4: ZESPÓŁ NA ZMIANIE (MINI-RCP) + TOP 5 BESTSELLERÓW DNIA -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                
                <!-- ZESPÓŁ NA ZMIANIE -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 shadow-md dark:shadow-xl space-y-4 transition-colors">
                    <div class="flex justify-between items-center border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-200 flex items-center space-x-2">
                            <Users class="w-4 h-4 text-emerald-500" />
                            <span>Zespół na Zmianie ({{ activeShifts.length }})</span>
                        </h2>
                        <Link
                            :href="route('admin.rcp.index')"
                            class="text-[11px] font-bold text-amber-600 dark:text-amber-400 hover:underline uppercase inline-flex items-center space-x-1"
                        >
                            <Lock v-if="!hasRcp" class="w-3 h-3 shrink-0" />
                            <span>Ewidencja RCP &rarr;</span>
                        </Link>
                    </div>

                    <div v-if="!hasRcp" class="py-8 px-4 text-center space-y-2 bg-slate-50 dark:bg-[#0B0F19] rounded-2xl border border-dashed border-slate-200 dark:border-slate-800">
                        <div class="h-9 w-9 rounded-xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-center mx-auto text-amber-600 dark:text-amber-500">
                            <Lock class="w-4 h-4" />
                        </div>
                        <p class="text-xs font-bold text-slate-800 dark:text-slate-200">
                            Ewidencja Czasu Pracy (RCP) jest nieaktywna
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Aktywuj moduł RCP, aby śledzić obecność pracowników i wyliczać koszt pracy na żywo.
                        </p>
                    </div>

                    <div v-else-if="activeShifts.length > 0" class="space-y-2.5">
                        <div
                            v-for="shift in activeShifts"
                            :key="shift.id"
                            class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200/80 dark:border-slate-800 rounded-2xl p-3 flex items-center justify-between text-xs"
                        >
                            <div class="flex items-center space-x-2.5">
                                <div class="h-8 w-8 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center font-black font-mono text-slate-900 dark:text-white">
                                    {{ shift.user?.name?.charAt(0) }}
                                </div>
                                <div>
                                    <span class="font-bold text-slate-900 dark:text-white block">{{ shift.user?.name }}</span>
                                    <span class="text-[10px] uppercase font-bold text-slate-400 dark:text-slate-500">{{ shift.user?.role }}</span>
                                </div>
                            </div>

                            <div class="flex items-center space-x-3">
                                <span
                                    :class="shift.status === 'on_break'
                                        ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/30'
                                        : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/30'"
                                    class="px-2 py-0.5 rounded-full text-[9px] font-bold uppercase border"
                                >
                                    {{ shift.status === 'on_break' ? 'Przerwa' : 'W pracy' }}
                                </span>
                                <span class="font-mono font-bold text-slate-700 dark:text-slate-300">
                                    {{ calculateLiveDuration(shift.clock_in) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="py-10 text-center text-xs text-slate-500 dark:text-slate-400 italic">
                        Żaden pracownik nie rozpoczął jeszcze zmiany w RCP.
                    </div>
                </div>

                <!-- TOP 5 BESTSELLERÓW DNIA -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 shadow-md dark:shadow-xl space-y-4 transition-colors">
                    <div class="flex justify-between items-center border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-200 flex items-center space-x-2">
                            <Award class="w-4 h-4 text-amber-500" />
                            <span>Top 5 Bestsellerów Dnia</span>
                        </h2>
                        <Link :href="route('manager.dashboard')" class="text-[11px] font-bold text-amber-600 dark:text-amber-400 hover:underline uppercase">
                            Pełne BI &rarr;
                        </Link>
                    </div>

                    <div v-if="topProductsToday.length > 0" class="space-y-2.5">
                        <div
                            v-for="(prod, index) in topProductsToday"
                            :key="index"
                            class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200/80 dark:border-slate-800 rounded-2xl p-3 flex items-center justify-between text-xs"
                        >
                            <div class="flex items-center space-x-3">
                                <span
                                    :class="index === 0 ? 'bg-amber-500 text-slate-950' : 'bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300'"
                                    class="h-6 w-6 rounded-lg font-black font-mono text-[11px] flex items-center justify-center shrink-0"
                                >
                                    #{{ index + 1 }}
                                </span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ prod.name }}</span>
                            </div>

                            <span class="font-mono font-black text-amber-600 dark:text-amber-400">
                                {{ prod.qty }} szt.
                            </span>
                        </div>
                    </div>

                    <div v-else class="py-10 text-center text-xs text-slate-500 dark:text-slate-400 italic">
                        Brak zarejestrowanej sprzedaży w dniu dzisiejszym.
                    </div>
                </div>

            </div>

            <!-- MODAL GENERATORA KODÓW QR NA STOLIKI / ULOTKI -->
            <QrTableGeneratorModal
                v-if="hasQrOrdering"
                :is-open="isQrModalOpen"
                :restaurant-name="restaurantName"
                @close="isQrModalOpen = false"
            />

        </div>
    </AuthenticatedLayout>
</template>