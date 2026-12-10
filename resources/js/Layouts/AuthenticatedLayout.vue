<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import { useTheme } from '@/Composables/useTheme';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DemoRoleSwitcher from '@/Components/DemoRoleSwitcher.vue';
import { 
    LayoutDashboard, ShoppingCart, ChefHat, ShoppingBag, TrendingUp, Pizza, 
    Package, Users, Banknote, MapPin, Settings, LogOut, Clock, Truck,
    Play, Pause, Square, ChevronDown, ChevronRight, UserCheck, Gift, Tag, 
    Sparkles, AlertTriangle, Building2, Lock, X, Utensils, ArrowRight, BarChart3
} from 'lucide-vue-next';

const props = defineProps({
    hideSidebar: {
        type: Boolean,
        default: false
    }
});

const { isDark, initTheme } = useTheme();

const page = usePage();
const user = computed(() => page.props.auth?.user);
const userRole = computed(() => page.props.auth?.role || user.value?.role);
const userPermissions = computed(() => page.props.auth?.permissions || []);

// GLOBALNY KOMUNIKAT OD SUPER ADMINA (BROADCAST)
const globalAnnouncement = computed(() => page.props.global_announcement || null);
const dismissedVersionKey = ref(
    typeof window !== 'undefined' ? localStorage.getItem('dismissed_global_announcement') : null
);

const isAnnouncementVisible = computed(() => {
    if (!globalAnnouncement.value) return false;
    if (!globalAnnouncement.value.is_dismissible) return true;
    return dismissedVersionKey.value !== globalAnnouncement.value.version_key;
});

const dismissAnnouncement = () => {
    if (!globalAnnouncement.value) return;
    dismissedVersionKey.value = globalAnnouncement.value.version_key;
    localStorage.setItem('dismissed_global_announcement', globalAnnouncement.value.version_key);
};

// WYKRYWANIE TRYBU DEMO (subdomena demo.*)
const isDemoMode = ref(false);

const centralRegisterUrl = computed(() => {
    if (typeof window === 'undefined') return '/register-restaurant';
    const protocol = window.location.protocol;
    const centralHost = window.location.host.replace(/^demo\./, '');
    return `${protocol}//${centralHost}/register-restaurant`;
});

const switchDemoRole = (roleKey) => {
    router.post(route('demo.switch', roleKey));
};

// Dynamiczne dane restauracji, subskrypcji oraz archiwizacji
const restaurantName = computed(() => page.props.restaurant?.name || 'Lokal');
const subscription = computed(() => page.props.restaurant?.subscription || {
    plan_id: 1,
    plan_name: 'Pakiet Modułowy',
    ends_at: 'Bezterminowo',
    status: 'expired'
});

// Informacje o stanie archiwizacji konta z backendu (HandleInertiaRequests)
const archiveInfo = computed(() => page.props.archive_info || null);

// LOGIKA OKRESU PRÓBNEGO (TRIAL)
const isTrialing = computed(() => !isDemoMode.value && subscription.value.status === 'trialing');

const daysLeft = computed(() => {
    if (!subscription.value.ends_at || subscription.value.ends_at === 'Bezterminowo') return 0;
    
    const end = new Date(subscription.value.ends_at);
    const now = new Date();
    const diffTime = end - now;
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    
    return diffDays > 0 ? diffDays : 0;
});

// BEZPIECZNE PRZEKIEROWANIE DO USTAWIEŃ SUBSKRYPCJI
const redirectToStripe = (event) => {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }

    router.get(route('admin.settings.edit'));
};

// MODUŁY ODBLOKOWANE DLA TENANTA
const tenantFeatures = computed(() => page.props.auth?.tenant_features || page.props.tenant_modules || []);

const hasFeature = (featureName) => {
    return Array.isArray(tenantFeatures.value) && tenantFeatures.value.includes(featureName);
};

// LICZNIK AKTYWNYCH MODUŁÓW (A LA CARTE)
const activeModulesCount = computed(() => {
    return Array.isArray(tenantFeatures.value) ? tenantFeatures.value.length : 0;
});

// POPUP ZABLOKOWANEGO MODUŁU
const lockedFeatureModal = ref(null);

watch(
    () => page.props.flash?.locked_feature,
    (newVal) => {
        if (newVal) {
            lockedFeatureModal.value = newVal;
        }
    },
    { immediate: true }
);

const closeLockedModal = () => {
    lockedFeatureModal.value = null;
};

// STAN I LOGIKA RCP (REJESTRACJA CZASU PRACY)
const activeShift = computed(() => page.props.auth?.active_shift || null);
const elapsedTime = ref('00:00:00');
let timerInterval = null;
let removeInvalidListener = null;

const updateTimer = () => {
    if (!activeShift.value || !activeShift.value.clock_in) {
        elapsedTime.value = '00:00:00';
        return;
    }

    const start = new Date(activeShift.value.clock_in).getTime();
    const now = new Date().getTime();
    const diff = Math.max(0, Math.floor((now - start) / 1000));

    const hours = String(Math.floor(diff / 3600)).padStart(2, '0');
    const minutes = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
    const seconds = String(diff % 60).padStart(2, '0');

    elapsedTime.value = `${hours}:${minutes}:${seconds}`;
};

onMounted(() => {
    isDemoMode.value = Boolean(page.props.is_demo) || window.location.hostname.startsWith('demo.');
    initTheme();
    updateTimer();
    timerInterval = setInterval(updateTimer, 1000);

    // Zabezpieczenie awaryjne, gdyby jakikolwiek kontroler zwrócił czysty JSON 403 z kluczem "feature"
    removeInvalidListener = router.on('invalid', (event) => {
        const response = event.detail.response;
        if (response?.status === 403 && response?.data?.feature) {
            event.preventDefault();
            lockedFeatureModal.value = {
                message: response.data.message,
                feature: response.data.feature,
            };
        }
    });
});

onUnmounted(() => {
    if (timerInterval) clearInterval(timerInterval);
    if (removeInvalidListener) removeInvalidListener();
});

const startShift = () => {
    router.post(route('rcp.clock-in'), {}, { preserveScroll: true });
};

const pauseShift = () => {
    router.post(route('rcp.toggle-pause'), {}, { preserveScroll: true });
};

const stopShift = () => {
    if (confirm('Czy na pewno chcesz zakończyć dzisiejszą zmianę?')) {
        router.post(route('rcp.clock-out'), {}, { preserveScroll: true });
    }
};

const can = (permission) => {
    if (userRole.value === 'admin' || userPermissions.value.includes('*')) return true;
    return userPermissions.value.includes(permission);
};

const canAny = (permissionsArray) => permissionsArray.some(p => can(p));

// STAN ROZSUWANEGO SUBMENU "ZARZĄDZANIE ZESPOŁEM"
const isTeamMenuOpen = ref(
    route().current('admin.users.*') || route().current('admin.rcp.*')
);

const toggleTeamMenu = () => {
    isTeamMenuOpen.value = !isTeamMenuOpen.value;
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 flex flex-col md:flex-row font-sans antialiased transition-colors duration-200">
        
        <!-- SIDEBAR -->
        <aside v-if="!hideSidebar" class="w-full md:w-64 bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 flex flex-col justify-between p-4 shrink-0 shadow-xl transition-colors duration-200">
            <div>
                <!-- NAGŁÓWEK SIDEBARU -->
                <div class="mb-6 px-2 py-3 border-b border-slate-100 dark:border-slate-800 space-y-3">

                    <div class="flex items-center justify-between">
                        <ApplicationLogo />
                        <span v-if="isDemoMode" class="text-[9px] bg-indigo-600 text-white px-2 py-0.5 rounded-full font-black uppercase tracking-wider shrink-0">
                            DEMO
                        </span>
                    </div>

                    <div class="flex items-center">
                        <div class="flex items-center space-x-2">
                            <ThemeToggle />
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                {{ isDark ? 'Ciemny' : 'Jasny' }}
                            </span>
                        </div>
                    </div>

                    <div class="pt-1">
                        <h2 class="text-base font-black text-slate-900 dark:text-white tracking-wide truncate max-w-[200px]" :title="restaurantName">
                            {{ restaurantName }}
                        </h2>
                    </div>

                    <!-- KARTA STATUSU MODUŁÓW (A LA CARTE) -->
                    <div class="p-2.5 bg-slate-100 dark:bg-slate-950/70 border border-slate-200 dark:border-slate-800 rounded-xl flex items-center justify-between text-[10px]">
                        <div class="flex items-center space-x-2 overflow-hidden">
                            <span 
                                class="h-2 w-2 rounded-full shrink-0" 
                                :class="
                                    isDemoMode ? 'bg-indigo-500 animate-pulse' :
                                    archiveInfo?.is_archived ? 'bg-red-500 animate-ping' :
                                    subscription.status === 'active' ? 'bg-emerald-500' :
                                    isTrialing ? 'bg-amber-500 animate-pulse' : 'bg-red-500'
                                "
                            ></span>
                            <div class="flex flex-col truncate">
                                <span class="font-bold text-slate-900 dark:text-white truncate">
                                    {{ isDemoMode ? 'Wszystkie moduły (Demo)' : archiveInfo?.is_archived ? 'Konto w archiwum' : `${activeModulesCount} ${activeModulesCount === 1 ? 'aktywny moduł' : 'aktywne moduły'}` }}
                                </span>
                                <span class="text-slate-500 dark:text-slate-500 text-[9px] uppercase tracking-wider">A la Carte</span>
                            </div>
                        </div>

                        <Link 
                            v-if="can('settings.general')"
                            :href="route('admin.settings.edit')"
                            class="bg-amber-500/10 hover:bg-amber-500/20 text-amber-600 dark:text-amber-400 border border-amber-500/30 px-2 py-1 rounded-lg font-bold text-[9px] uppercase tracking-wider transition shrink-0"
                        >
                            + Zmień
                        </Link>
                    </div>
                </div>

                <!-- DANE ZALOGOWANEGO UŻYTKOWNIKA -->
                <div class="mb-4 p-3 bg-slate-100 dark:bg-[#0B0F19] rounded-2xl border border-slate-200 dark:border-slate-800 flex items-center space-x-3">
                    <div class="h-9 w-9 rounded-xl bg-slate-200 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 flex items-center justify-center font-bold text-sm text-amber-600 dark:text-amber-500 shrink-0">
                        {{ user?.name?.charAt(0) }}
                    </div>
                    <div class="overflow-hidden">
                        <div class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ user?.name }}</div>
                        <span class="text-[9px] px-2 py-0.5 rounded-lg border font-bold uppercase tracking-wider block w-max mt-0.5 bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-400 border-amber-200 dark:border-amber-900">
                            {{ userRole }}
                        </span>
                    </div>
                </div>

                <!-- WIDGET REJESTRACJI CZASU PRACY (RCP) IN-SIDEBAR -->
                <div v-if="hasFeature('rcp')" class="mb-6 p-3 bg-slate-100 dark:bg-[#0B0F19] rounded-2xl border border-slate-200 dark:border-slate-800 space-y-2.5">
                    <div class="flex justify-between items-center border-b border-slate-200 dark:border-slate-800/80 pb-2">
                        <div class="flex items-center space-x-1.5">
                            <Clock class="w-3.5 h-3.5 text-amber-500" />
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Czas Zmiany (RCP)</span>
                        </div>
                        <div class="flex items-center space-x-1">
                            <span v-if="activeShift?.status === 'working'" class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                            </span>
                            <span :class="{
                                'text-emerald-600 dark:text-emerald-400': activeShift?.status === 'working',
                                'text-amber-600 dark:text-amber-400': activeShift?.status === 'on_break',
                                'text-slate-400 dark:text-slate-500': !activeShift
                            }" class="text-[9px] font-bold uppercase">
                                {{ activeShift?.status === 'working' ? 'Praca' : activeShift?.status === 'on_break' ? 'Pauza' : 'Offline' }}
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-black font-mono text-slate-900 dark:text-white tracking-wider">{{ elapsedTime }}</span>

                        <div class="flex items-center space-x-1">
                            <button 
                                v-if="!activeShift" 
                                @click="startShift" 
                                class="bg-emerald-600 hover:bg-emerald-500 text-white px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase transition flex items-center space-x-1 cursor-pointer"
                            >
                                <Play class="w-3 h-3 fill-current" />
                                <span>Start</span>
                            </button>

                            <template v-else>
                                <button 
                                    @click="pauseShift" 
                                    :class="activeShift.status === 'on_break' ? 'bg-amber-500 text-black' : 'bg-slate-200 dark:bg-slate-800 text-amber-600 dark:text-amber-400 hover:bg-slate-300 dark:hover:bg-slate-700'"
                                    class="p-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                                    :title="activeShift.status === 'on_break' ? 'Wznów pracę' : 'Rozpocznij przerwę'"
                                >
                                    <Pause class="w-3 h-3 fill-current" />
                                </button>

                                <button 
                                    @click="stopShift" 
                                    class="bg-red-600/10 dark:bg-red-600/20 hover:bg-red-600 text-red-600 dark:text-red-400 hover:text-white border border-red-200 dark:border-red-500/30 px-2 py-1 rounded-xl text-[10px] font-bold uppercase transition flex items-center space-x-1 cursor-pointer"
                                >
                                    <Square class="w-3 h-3 fill-current" />
                                    <span>Stop</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- NAWIGACJA -->
                <nav class="space-y-1">
                    <Link 
                        v-if="['admin', 'manager'].includes(userRole)"
                        :href="route('dashboard')" 
                        :class="route().current('dashboard') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <LayoutDashboard class="w-4 h-4 shrink-0" :class="route().current('dashboard') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Panel główny</span>
                    </Link>

                    <Link 
                        v-if="hasFeature('pos') && can('pos.access')"
                        :href="route('order.pos')" 
                        :class="route().current('order.pos') || route().current('pos.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <ShoppingCart class="w-4 h-4 shrink-0" :class="route().current('order.pos') || route().current('pos.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Kasa POS (Kelner)</span>
                    </Link>

                    <Link 
                        v-if="hasFeature('kds') && can('kds.access')"
                        :href="route('kds.index')" 
                        :class="route().current('kds.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <ChefHat class="w-4 h-4 shrink-0" :class="route().current('kds.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Ekran Kuchenny KDS</span>
                    </Link>

                    <Link
                        v-if="(hasFeature('delivery') || isTrialing) && can('delivery.access')"
                        :href="route('driver.dashboard')"
                        target="_blank"
                        :class="route().current('driver.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Truck class="w-4 h-4 shrink-0" :class="route().current('driver.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Panel Kurierów</span>
                    </Link>

                    <Link 
                        v-if="can('orders.view')"
                        :href="route('admin.orders.index')" 
                        :class="route().current('admin.orders.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <ShoppingBag class="w-4 h-4 shrink-0" :class="route().current('admin.orders.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Lista Zamówień</span>
                    </Link>

                    <Link 
                        v-if="can('dashboard.financial')"
                        :href="route('manager.dashboard')" 
                        :class="route().current('manager.dashboard') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <TrendingUp class="w-4 h-4 shrink-0" :class="route().current('manager.dashboard') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Dashboard Finansowy</span>
                    </Link>

                    <Link 
                        v-if="can('products.manage')"
                        :href="route('manager.products.index')" 
                        :class="route().current('manager.products.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Pizza class="w-4 h-4 shrink-0" :class="route().current('manager.products.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Kreator Menu</span>
                    </Link>

                    <Link 
                        v-if="(hasFeature('inventory_bom') || hasFeature('inventory')) && can('inventory.manage')"
                        :href="route('manager.inventory')" 
                        :class="route().current('manager.inventory*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Package class="w-4 h-4 shrink-0" :class="route().current('manager.inventory*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Magazyn Surowców & BOM</span>
                    </Link>

                    <Link 
                        v-if="hasFeature('loyalty') && can('loyalty.manage')"
                        :href="route('manager.loyalty.index')" 
                        :class="route().current('manager.loyalty.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Gift class="w-4 h-4 shrink-0" :class="route().current('manager.loyalty.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Program Lojalnościowy</span>
                    </Link>

                    <Link 
                        v-if="(hasFeature('loyalty') || hasFeature('promotions')) && can('promotions.manage')"
                        :href="route('manager.promotions.index')" 
                        :class="route().current('manager.promotions.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Tag class="w-4 h-4 shrink-0" :class="route().current('manager.promotions.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Promocje & Gratisy</span>
                    </Link>

                    <div v-if="canAny(['users.manage', 'rcp.view'])" class="space-y-1">
                        <button 
                            @click="toggleTeamMenu"
                            :class="route().current('admin.users.*') || route().current('admin.rcp.*') ? 'text-slate-900 dark:text-white font-bold bg-slate-100 dark:bg-slate-800/80 border-slate-200 dark:border-slate-700' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                            class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all cursor-pointer"
                        >
                            <div class="flex items-center space-x-3">
                                <Users class="w-4 h-4 text-amber-500 shrink-0" />
                                <span>Zarządzanie Zespołem</span>
                            </div>
                            <component :is="isTeamMenuOpen ? ChevronDown : ChevronRight" class="w-4 h-4 text-slate-400 dark:text-slate-500" />
                        </button>

                        <div v-show="isTeamMenuOpen" class="pl-4 space-y-1 pt-1 border-l-2 border-slate-200 dark:border-slate-800 ml-3">
                            <Link 
                                v-if="can('users.manage')"
                                :href="route('admin.users.index')"
                                :class="route().current('admin.users.*') ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                                class="w-full flex items-center space-x-2 px-3 py-2 rounded-lg text-[11px] uppercase tracking-wider transition-all"
                            >
                                <UserCheck class="w-3.5 h-3.5 shrink-0" :class="route().current('admin.users.*') ? 'text-slate-950' : 'text-amber-500'" />
                                <span>Lista Pracowników</span>
                            </Link>

                            <Link 
                                v-if="hasFeature('rcp') && can('rcp.view')"
                                :href="route('admin.rcp.index')"
                                :class="route().current('admin.rcp.*') ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                                class="w-full flex items-center space-x-2 px-3 py-2 rounded-lg text-[11px] uppercase tracking-wider transition-all"
                            >
                                <Clock class="w-3.5 h-3.5 shrink-0" :class="route().current('admin.rcp.*') ? 'text-slate-950' : 'text-amber-500'" />
                                <span>Ewidencja Czasu Pracy (RCP)</span>
                            </Link>
                        </div>
                    </div>

                    <Link 
                        v-if="hasFeature('delivery') && can('reconciliation.view')"
                        :href="route('manager.reconciliation.index')" 
                        :class="route().current('manager.reconciliation.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Banknote class="w-4 h-4 shrink-0" :class="route().current('manager.reconciliation.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Rozliczenia Kurierów</span>
                    </Link>

                    <Link 
                        v-if="hasFeature('delivery') && can('delivery_zones.manage')"
                        :href="route('manager.delivery_zones.index')" 
                        :class="route().current('manager.delivery_zones.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <MapPin class="w-4 h-4 shrink-0" :class="route().current('manager.delivery_zones.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Strefy Dostaw</span>
                    </Link>

                    <Link 
                        v-if="hasFeature('multi_location') && can('locations.manage')"
                        :href="route('admin.locations.index')" 
                        :class="[route().current('admin.locations.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent']"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Building2 class="w-4 h-4 shrink-0" :class="route().current('admin.locations.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Lokale & Punkty</span>
                    </Link>

                    <Link 
                        v-if="can('integrations.manage')"
                        :href="route('admin.integrations.pyszne')" 
                        :class="[route().current('admin.integrations.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent']"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Utensils class="w-4 h-4 shrink-0" :class="route().current('admin.integrations.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Integracja Pyszne.pl</span>
                    </Link>

                    <Link 
                        v-if="canAny(['settings.general', 'settings.discounts', 'settings.payments'])"
                        :href="route('admin.settings.edit')" 
                        :class="route().current('admin.settings.*') ? 'bg-amber-500 text-slate-950 font-bold shadow-lg shadow-amber-500/20' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white border-transparent'"
                        class="w-full flex items-center space-x-3 px-3.5 py-2.5 rounded-xl text-xs uppercase tracking-wider transition-all"
                    >
                        <Settings class="w-4 h-4 shrink-0" :class="route().current('admin.settings.*') ? 'text-slate-950' : 'text-amber-500'" />
                        <span>Ustawienia Globalne</span>
                    </Link>
                </nav>
            </div>

            <!-- PRZYCISK WYLOGOWANIA -->
            <div class="pt-4 border-t border-slate-200 dark:border-slate-800 mt-6">
                <Link :href="route('logout')" method="post" as="button" class="w-full bg-slate-100 dark:bg-[#0B0F19] hover:bg-red-50 dark:hover:bg-red-950/40 text-red-600 dark:text-red-400 border border-slate-200 dark:border-slate-800 hover:border-red-300 dark:hover:border-red-900 text-xs font-bold py-2.5 rounded-xl uppercase tracking-wider transition flex items-center justify-center space-x-2 cursor-pointer">
                    <LogOut class="w-4 h-4" />
                    <span>Wyloguj pracownika</span>
                </Link>
            </div>
        </aside>

        <!-- WIDOK GŁÓWNY -->
        <main class="flex-1 overflow-y-auto max-h-screen flex flex-col pb-16">

            <!-- GLOBALNY KOMUNIKAT SYSTEMOWY (SUPER ADMIN BROADCAST) -->
            <div
                v-if="isAnnouncementVisible"
                :class="{
                    'bg-indigo-950 border-indigo-500/40 text-indigo-100': globalAnnouncement.type === 'info',
                    'bg-emerald-950 border-emerald-500/40 text-emerald-100': globalAnnouncement.type === 'success',
                    'bg-amber-950 border-amber-500/40 text-amber-100': globalAnnouncement.type === 'warning',
                    'bg-red-950 border-red-500/50 text-red-100': globalAnnouncement.type === 'danger',
                }"
                class="border-b px-4 sm:px-6 py-2.5 flex items-center justify-between gap-3 text-xs shrink-0 shadow-md z-40"
            >
                <div class="flex items-center space-x-2.5">
                    <span
                        :class="{
                            'bg-indigo-500 text-white': globalAnnouncement.type === 'info',
                            'bg-emerald-500 text-slate-950': globalAnnouncement.type === 'success',
                            'bg-amber-500 text-slate-950': globalAnnouncement.type === 'warning',
                            'bg-red-600 text-white': globalAnnouncement.type === 'danger',
                        }"
                        class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider shrink-0"
                    >
                        {{
                            globalAnnouncement.type === 'danger' ? 'Pilne' :
                            globalAnnouncement.type === 'warning' ? 'Ważne' :
                            globalAnnouncement.type === 'success' ? 'Nowość' : 'Info'
                        }}
                    </span>
                    <div>
                        <strong class="font-bold text-white mr-1.5">{{ globalAnnouncement.title }}:</strong>
                        <span>{{ globalAnnouncement.message }}</span>
                    </div>
                </div>

                <div class="flex items-center space-x-3 shrink-0">
                    <a
                        v-if="globalAnnouncement.link_url && globalAnnouncement.link_text"
                        :href="globalAnnouncement.link_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline font-bold text-white hover:opacity-80 transition"
                    >
                        {{ globalAnnouncement.link_text }} →
                    </a>
                    <button
                        v-if="globalAnnouncement.is_dismissible"
                        type="button"
                        @click="dismissAnnouncement"
                        class="p-1 rounded hover:bg-white/10 text-white/75 hover:text-white transition cursor-pointer"
                        title="Zamknij komunikat"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <!-- BANER INFORMACYJNY TRYBU DEMO (demo.*) Z PRZEŁĄCZNIKAMI RÓL -->
            <div
                v-if="isDemoMode"
                class="bg-gradient-to-r from-indigo-950 via-slate-900 to-indigo-950 border-b border-indigo-500/40 px-4 sm:px-6 py-2.5 flex flex-col xl:flex-row items-center justify-between gap-3 text-xs shrink-0 shadow-lg text-white z-30"
            >
                <div class="flex items-center space-x-2.5 text-center sm:text-left">
                    <span class="px-2 py-0.5 rounded-md bg-indigo-500 text-white font-black uppercase tracking-wider text-[10px] shrink-0">
                        Tryb Demo ({{ userRole }})
                    </span>
                    <span class="text-slate-200">
                        Przełączaj stanowiska jednym kliknięciem. Dane resetują się automatycznie co 3 godziny.
                    </span>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-1.5 shrink-0">
                    <button
                        type="button"
                        @click="switchDemoRole('shop')"
                        class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-[11px] uppercase tracking-wider transition flex items-center gap-1 cursor-pointer"
                    >
                        <Utensils class="w-3.5 h-3.5 text-amber-400" />
                        <span>Sklep</span>
                    </button>

                    <button
                        type="button"
                        @click="switchDemoRole('staff')"
                        :class="userRole === 'staff' ? 'bg-amber-500 text-slate-950' : 'bg-white/10 hover:bg-white/20 text-white'"
                        class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] uppercase tracking-wider transition flex items-center gap-1 cursor-pointer"
                    >
                        <ShoppingCart class="w-3.5 h-3.5" :class="userRole === 'staff' ? 'text-slate-950' : 'text-amber-400'" />
                        <span>POS</span>
                    </button>

                    <button
                        type="button"
                        @click="switchDemoRole('chef')"
                        :class="userRole === 'chef' ? 'bg-amber-500 text-slate-950' : 'bg-white/10 hover:bg-white/20 text-white'"
                        class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] uppercase tracking-wider transition flex items-center gap-1 cursor-pointer"
                    >
                        <ChefHat class="w-3.5 h-3.5" :class="userRole === 'chef' ? 'text-slate-950' : 'text-amber-400'" />
                        <span>KDS</span>
                    </button>

                    <button
                        type="button"
                        @click="switchDemoRole('driver')"
                        :class="userRole === 'driver' ? 'bg-amber-500 text-slate-950' : 'bg-white/10 hover:bg-white/20 text-white'"
                        class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] uppercase tracking-wider transition flex items-center gap-1 cursor-pointer"
                    >
                        <Truck class="w-3.5 h-3.5" :class="userRole === 'driver' ? 'text-slate-950' : 'text-emerald-400'" />
                        <span>Kurier</span>
                    </button>

                    <button
                        type="button"
                        @click="switchDemoRole('manager')"
                        :class="userRole === 'manager' ? 'bg-amber-500 text-slate-950' : 'bg-white/10 hover:bg-white/20 text-white'"
                        class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] uppercase tracking-wider transition flex items-center gap-1 cursor-pointer"
                    >
                        <BarChart3 class="w-3.5 h-3.5" :class="userRole === 'manager' ? 'text-slate-950' : 'text-amber-400'" />
                        <span>Manager</span>
                    </button>

                    <button
                        type="button"
                        @click="switchDemoRole('admin')"
                        :class="userRole === 'admin' ? 'bg-amber-500 text-slate-950' : 'bg-white/10 hover:bg-white/20 text-white'"
                        class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] uppercase tracking-wider transition flex items-center gap-1 cursor-pointer"
                    >
                        <LayoutDashboard class="w-3.5 h-3.5" :class="userRole === 'admin' ? 'text-slate-950' : 'text-amber-400'" />
                        <span>Admin</span>
                    </button>

                    <a
                        :href="centralRegisterUrl"
                        class="px-3.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-[11px] uppercase tracking-wider transition shadow-md flex items-center gap-1.5"
                    >
                        <span>Załóż własny lokal (14 dni za darmo)</span>
                        <ArrowRight class="w-3.5 h-3.5" />
                    </a>
                </div>
            </div>
            
            <!-- BANER OSTRZEGAWCZY I LICZNIK DLA ZARCHIWIZOWANEGO TENANTA -->
            <div 
                v-if="!isDemoMode && archiveInfo?.is_archived" 
                class="bg-gradient-to-r from-red-950 via-red-900 to-slate-900 border-b border-red-600/50 px-6 py-3.5 flex flex-col md:flex-row items-center justify-between gap-4 text-xs shrink-0 shadow-2xl"
            >
                <div class="flex items-center space-x-3">
                    <div class="p-2 bg-red-600/20 border border-red-500/50 rounded-xl text-red-400 shrink-0 animate-pulse">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="text-white font-black uppercase tracking-wider text-sm flex items-center space-x-2">
                            <span>Konto w trakcie 60-dniowej archiwizacji!</span>
                        </div>
                        <p class="text-slate-300 mt-0.5">
                            Dostęp do modułów jest ograniczony. Opłać wybrane moduły, aby natychmiast przywrócić pełen dostęp do systemu.
                        </p>
                    </div>
                </div>

                <div class="flex items-center space-x-3">
                    <div class="flex items-center space-x-2 bg-slate-950/80 border border-red-500/40 px-3.5 py-1.5 rounded-xl">
                        <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Usuwanie za:</span>
                        <div class="flex items-center space-x-1 font-mono font-black text-amber-400 text-sm">
                            <span class="bg-red-950 px-2 py-0.5 rounded border border-red-800 text-white">
                                {{ archiveInfo.days_left }}d
                            </span>
                            <span>:</span>
                            <span class="bg-red-950 px-2 py-0.5 rounded border border-red-800 text-white">
                                {{ archiveInfo.hours_left }}h
                            </span>
                        </div>
                    </div>

                    <button 
                        type="button"
                        @click="redirectToStripe"
                        class="bg-amber-500 hover:bg-amber-400 text-slate-950 font-black px-4 py-2 rounded-xl transition-all shadow-lg shadow-amber-500/20 text-xs tracking-wider uppercase shrink-0 cursor-pointer flex items-center space-x-1.5"
                    >
                        <span>Odblokuj Konto</span>
                    </button>
                </div>
            </div>

            <!-- BANER INFORMACYJNY O 14-DNIOWYM OKRESIE PRÓBNYM (TRIAL) -->
            <div 
                v-else-if="isTrialing" 
                class="bg-gradient-to-r from-amber-500/20 via-amber-500/10 to-transparent border-b border-amber-500/30 px-6 py-3 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs shrink-0 shadow-lg"
            >
                <div class="flex items-center space-x-2.5">
                    <div class="p-1.5 bg-amber-500/20 border border-amber-500/40 rounded-lg shrink-0">
                        <Sparkles class="w-4 h-4 text-amber-500 dark:text-amber-400 animate-pulse" />
                    </div>
                    <div>
                        <span class="text-slate-900 dark:text-white font-bold">Korzystasz z 14-dniowego okresu próbnego!</span>
                        <span class="text-slate-600 dark:text-amber-200/80 ml-1">
                            Pozostało jeszcze <strong>{{ daysLeft }} dni</strong> bezpłatnego dostępu do wybranych modułów.
                        </span>
                    </div>
                </div>

                <button 
                    type="button"
                    @click="redirectToStripe"
                    class="bg-amber-500 hover:bg-amber-400 text-slate-950 font-black px-4 py-2 rounded-xl transition-all shadow-md shadow-amber-500/20 text-xs tracking-wider uppercase shrink-0 cursor-pointer flex items-center space-x-1"
                >
                    <span>Zarządzaj subskrypcją</span>
                </button>
            </div>

            <!-- PASEK GÓRNY GDY SIDEBAR JEST UKRYTY -->
            <header v-if="hideSidebar" class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 px-6 py-3 flex items-center justify-between shrink-0 shadow-lg transition-colors duration-200">
                <div class="flex items-center space-x-3">
                    <ThemeToggle />
                    <span class="text-lg font-black text-slate-900 dark:text-white tracking-wider">{{ restaurantName }}</span>
                    <span v-if="isDemoMode" class="text-[9px] bg-indigo-600 text-white px-2 py-0.5 rounded-full font-black uppercase">demo</span>
                    <span class="text-[9px] bg-amber-500 text-slate-950 px-2 py-0.5 rounded-full font-bold uppercase">erp</span>
                </div>

                <div class="flex items-center space-x-4">
                    <div v-if="hasFeature('rcp')" class="bg-slate-100 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 px-3.5 py-1.5 rounded-2xl flex items-center space-x-3 shadow-inner">
                        <div class="flex items-center space-x-2">
                            <span v-if="activeShift?.status === 'working'" class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                            </span>
                            <Clock class="w-4 h-4 text-amber-500" />
                            <div class="flex flex-col">
                                <span class="text-[9px] font-bold uppercase tracking-wider text-slate-500">Czas pracy</span>
                                <span class="text-xs font-mono font-black text-slate-900 dark:text-white">{{ elapsedTime }}</span>
                            </div>
                        </div>
                        
                        <div class="h-6 w-px bg-slate-200 dark:bg-slate-800"></div>

                        <div class="flex items-center space-x-1.5">
                            <button 
                                v-if="!activeShift" 
                                @click="startShift" 
                                class="bg-emerald-600 hover:bg-emerald-500 text-white px-3 py-1 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center space-x-1 cursor-pointer"
                            >
                                <Play class="w-3.5 h-3.5 fill-current" />
                                <span>Start Pracy</span>
                            </button>

                            <template v-else>
                                <button 
                                    @click="pauseShift" 
                                    :class="activeShift.status === 'on_break' ? 'bg-amber-500 text-black' : 'bg-slate-200 dark:bg-slate-800 text-amber-600 dark:text-amber-400 hover:bg-slate-300 dark:hover:bg-slate-700'"
                                    class="px-2.5 py-1 rounded-xl text-xs font-bold transition cursor-pointer"
                                    :title="activeShift.status === 'on_break' ? 'Wznów pracę' : 'Rozpocznij przerwę'"
                                >
                                    <Pause class="w-3.5 h-3.5 fill-current" />
                                </button>

                                <button 
                                    @click="stopShift" 
                                    class="bg-red-600/10 dark:bg-red-600/20 hover:bg-red-600 text-red-600 dark:text-red-400 hover:text-white border border-red-200 dark:border-red-500/30 px-2.5 py-1 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center space-x-1 cursor-pointer"
                                >
                                    <Square class="w-3.5 h-3.5 fill-current" />
                                    <span>Koniec</span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <div class="flex items-center space-x-3 border-l border-slate-200 dark:border-slate-800 pl-4">
                        <span class="text-xs font-bold text-slate-800 dark:text-white hidden sm:inline">{{ user?.name }}</span>
                        <Link :href="route('logout')" method="post" as="button" class="text-slate-400 hover:text-red-500 p-1.5 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition" title="Wyloguj">
                            <LogOut class="w-4 h-4" />
                        </Link>
                    </div>
                </div>
            </header>

            <div class="flex-1">
                <slot />
            </div>
        </main>

        <!-- GLOBALNY POPUP ZABLOKOWANEGO MODUŁU (A LA CARTE) -->
        <div 
            v-if="lockedFeatureModal" 
            class="fixed inset-0 bg-black/75 dark:bg-black/85 backdrop-blur-sm flex items-center justify-center p-4 z-50 transition-colors"
        >
            <div class="bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-900/60 rounded-3xl p-6 w-full max-w-md shadow-2xl space-y-5 text-center transition-colors duration-200">
                <div class="flex justify-end -mb-2">
                    <button 
                        @click="closeLockedModal" 
                        class="text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-white p-1 cursor-pointer transition-colors"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="h-14 w-14 rounded-2xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-center mx-auto text-amber-600 dark:text-amber-500">
                    <Lock class="w-7 h-7" />
                </div>

                <div class="space-y-2">
                    <h3 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                        Moduł nieaktywny w Twoim planie
                    </h3>
                    <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                        {{ lockedFeatureModal.message }}
                    </p>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500">
                        Aktywuj ten moduł w konfiguratorze A la Carte, aby odblokować pełną funkcjonalność.
                    </p>
                </div>

                <div class="flex space-x-3 pt-2">
                    <button 
                        type="button" 
                        @click="closeLockedModal" 
                        :class="userRole === 'admin' ? 'w-1/2' : 'w-full'"
                        class="bg-slate-100 hover:bg-slate-200 dark:bg-[#0B0F19] dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 font-bold py-2.5 rounded-xl text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        Zamknij
                    </button>

                    <Link 
                        v-if="userRole === 'admin'"
                        :href="route('admin.settings.edit')"
                        @click="closeLockedModal"
                        class="w-1/2 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-bold py-2.5 rounded-xl text-xs uppercase tracking-wider transition shadow-lg flex items-center justify-center space-x-1.5"
                    >
                        <Sparkles class="w-3.5 h-3.5" />
                        <span>Odblokuj moduł</span>
                    </Link>
                </div>
            </div>
        </div>

        <!-- PŁYWAJĄCY PRZEŁĄCZNIK RÓL W TRYBIE DEMO -->
        <DemoRoleSwitcher />

    </div>
</template>