<script setup>
import { ref, computed, onMounted } from 'vue';
import { Head, usePage, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { 
    MapPin, Ticket, Bell, CreditCard, ShieldCheck, Sparkles, 
    ShoppingCart, Pizza, ChefHat, Truck, PackageCheck, Gift, Clock, Calculator,
    Share2, Building2, Loader2, FileText, Check, ArrowUpRight, Palette, QrCode, Info, Receipt, MessageSquare, Globe, Utensils
} from 'lucide-vue-next';

// Komponenty cząstkowe
import GeneralSettingsForm from './Partials/GeneralSettingsForm.vue';
import CustomDomainSection from './Partials/CustomDomainSection.vue';
import ThemeSettingsForm from './Partials/ThemeSettingsForm.vue';
import StoreCmsForm from '@/Components/Admin/StoreCmsForm.vue';
import DiscountCodesManager from './Partials/DiscountCodesManager.vue';
import PushNotificationsSettings from './Partials/PushNotificationsSettings.vue';
import SmsGatewaySettings from './Partials/SmsGatewaySettings.vue';
import PaymentGatewaySettings from './Partials/PaymentGatewaySettings.vue';
import RolePermissionsMatrix from './Partials/RolePermissionsMatrix.vue';
import PyszneIntegrationSettings from './Partials/PyszneIntegrationSettings.vue';

const page = usePage();

const props = defineProps({
    restaurantName: { type: String, default: 'Lokal' },
    restaurantPhone: { type: String, default: '' },
    restaurantAddress: { type: String, default: '' },
    restaurantNip: { type: String, default: '' },
    minOrderAmount: { type: [Number, String], default: 40.00 },
    packagingFeeEnabled: { type: Boolean, default: false },
    packagingFeeAmount: { type: [Number, String], default: 0 },
    isEcommerceActive: { type: Boolean, default: true },
    freeDeliveryEnabled: { type: Boolean, default: false },
    freeDeliveryMinAmount: { type: [Number, String], default: 60.00 },
    upsellEnabled: { type: Boolean, default: true },
    halfHalfEnabled: { type: Boolean, default: true },
    currentGateway: { type: String, default: 'simulation' },
    payuEnv: { type: String, default: 'sandbox' },
    payuPosId: { type: String, default: '' },
    payuClientId: { type: String, default: '' },
    payuClientSecret: { type: String, default: '' },
    payuSecondKey: { type: String, default: '' },
    discountCodes: { type: Array, default: () => [] },
    notificationSettings: { type: Array, default: () => [] },
    availablePermissions: { type: Object, default: () => ({}) },
    rolePermissions: { type: Object, default: () => ({}) },
    authRole: { type: String, default: 'admin' },
    onlinePaymentsEnabled: { type: Boolean, default: false },
    payuWebhookUrl: { type: String, default: '' },
    
    subscription: { type: Object, default: () => null },
    allModules: { type: Array, default: () => [] },
    pyszneIntegration: { type: Object, default: () => null },
    customDomains: {
        type: Object,
        default: () => ({
            has_feature: false,
            domains: [],
            cname_target: '',
            server_ipv4: null,
            max_domains: 3,
        }),
    },
    cmsSettings: { type: Object, default: () => ({}) },
    fiscalSettings: {
        type: Object,
        default: () => ({
            fiscal_mode: 'manual',
            fiscal_bridge_url: 'http://localhost:9100/print',
            fiscal_printer_protocol: 'posnet',
            fiscal_virtual_api_key: '',
        })
    },
    smsSettings: {
        type: Object,
        default: () => ({
            sms_driver: 'log',
            sms_api_token: '',
            sms_api_secret: '',
            sms_sender_name: '',
        })
    }
});

const activeTab = ref('general');
const isProcessingPayment = ref(false);

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const requestedTab = params.get('tab');
    if (requestedTab) {
        activeTab.value = requestedTab;
    }
});

const fiscalForm = useForm({
    fiscal_mode: props.fiscalSettings?.fiscal_mode || 'manual',
    fiscal_bridge_url: props.fiscalSettings?.fiscal_bridge_url || 'http://localhost:9100/print',
    fiscal_printer_protocol: props.fiscalSettings?.fiscal_printer_protocol || 'posnet',
    fiscal_virtual_api_key: props.fiscalSettings?.fiscal_virtual_api_key || '',
});

const submitFiscalSettings = () => {
    fiscalForm.put(route('admin.settings.fiscal.update'), {
        preserveScroll: true,
    });
};

const hasFeature = (featureKey) => {
    const activeFeatures = page.props.tenant_modules
        || page.props.auth?.tenant_features
        || props.subscription?.features
        || [];
    return Array.isArray(activeFeatures) && activeFeatures.includes(featureKey);
};

const hasPermission = (permKey) => {
    if (props.authRole === 'admin') return true;
    return props.rolePermissions?.[props.authRole]?.includes(permKey) || false;
};

const moduleIcons = {
    pos: ShoppingCart,
    shop: Pizza,
    kds: ChefHat,
    delivery: Truck,
    inventory_bom: PackageCheck,
    loyalty: Gift,
    rcp: Clock,
    pyszne_integration: Share2,
    pyszne: Share2,
    multi_location: Building2,
    qr_ordering: QrCode,
    custom_domain: Globe,
};

const selectedModuleKeys = ref(props.subscription?.features || ['pos', 'shop', 'kds']);

const toggleModule = (key) => {
    if (selectedModuleKeys.value.includes(key)) {
        if (selectedModuleKeys.value.length === 1) {
            alert('Musisz wybrać przynajmniej jeden moduł.');
            return;
        }
        if (key === 'shop' && selectedModuleKeys.value.includes('qr_ordering')) {
            alert('Moduł „Zamawianie przy stoliku (QR Menu)” wymaga aktywnego modułu Sklep Online (E-Commerce). Najpierw odznacz moduł QR Menu.');
            return;
        }
        selectedModuleKeys.value = selectedModuleKeys.value.filter(k => k !== key);
    } else {
        selectedModuleKeys.value.push(key);
        if (key === 'qr_ordering' && !selectedModuleKeys.value.includes('shop')) {
            selectedModuleKeys.value.push('shop');
        }
    }
};

const calculatedTotalPrice = computed(() => {
    if (!props.allModules || props.allModules.length === 0) return 0;
    return props.allModules
        .filter(m => selectedModuleKeys.value.includes(m.key))
        .reduce((sum, m) => sum + Number(m.price_monthly || 0), 0);
});

const handleCheckoutModules = async () => {
    if (selectedModuleKeys.value.length === 0) {
        alert('Wybierz co najmniej jeden moduł, aby przejść do płatności.');
        return;
    }

    if (selectedModuleKeys.value.includes('qr_ordering') && !selectedModuleKeys.value.includes('shop')) {
        alert('Moduł „Zamawianie przy stoliku (QR Menu)” wymaga jednoczesnego aktywowania modułu Sklep Online (E-Commerce).');
        return;
    }

    if (isProcessingPayment.value) return;
    isProcessingPayment.value = true;

    try {
        const response = await axios.post('/subscription/checkout', { 
            modules: selectedModuleKeys.value 
        });

        if (response.data?.url) {
            window.location.assign(response.data.url);
        } else {
            alert('Nie udało się wygenerować sesji płatności Stripe.');
        }
    } catch (error) {
        console.error('Błąd Stripe Checkout:', error);
        alert(error.response?.data?.message || 'Błąd inicjalizacji płatności.');
    } finally {
        isProcessingPayment.value = false;
    }
};
</script>

<template>
    <Head :title="`Ustawienia Systemu - ${restaurantName}`" />

    <AuthenticatedLayout>
        <div class="p-6 max-w-6xl mx-auto space-y-6 font-sans bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 min-h-screen transition-colors duration-200">
            
            <!-- NAGŁÓWEK -->
            <header class="border-b border-slate-200 dark:border-slate-800 pb-4">
                <h1 class="text-xl font-black text-amber-600 dark:text-amber-500 uppercase tracking-wider">Ustawienia Globalne Systemu</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Centrum konfiguracji parametrów lokalu, własnej domeny, strony www, e-commerce, integracji, promocji, powiadomień, płatności i uprawnień.</p>
            </header>

            <!-- KOMUNIKATY FLASH -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-900 text-emerald-700 dark:text-emerald-400 p-3.5 rounded-2xl text-xs font-bold">
                {{ $page.props.flash.success }}
            </div>

            <div v-if="$page.props.flash?.error" class="bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900 text-red-700 dark:text-red-400 p-3.5 rounded-2xl text-xs font-bold">
                {{ $page.props.flash.error }}
            </div>

            <!-- PASEK ZAKŁADEK -->
            <div class="flex flex-wrap gap-2 border-b border-slate-200 dark:border-slate-800 pb-3">
                <button 
                    v-if="hasPermission('settings.general')"
                    @click="activeTab = 'general'"
                    :class="activeTab === 'general' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <MapPin class="w-4 h-4 text-amber-500" />
                    <span>Wizytówka & Zasady</span>
                </button>

                <!-- ZAKŁADKA WŁASNEJ DOMENY (CUSTOM DOMAIN) -->
                <button 
                    v-if="hasPermission('settings.general')"
                    @click="activeTab = 'domains'"
                    :class="activeTab === 'domains' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Globe class="w-4 h-4 text-amber-500" />
                    <span>Własna Domena</span>
                </button>

                <!-- ZAKŁADKA FISKALIZACJI -->
                <button 
                    v-if="hasPermission('settings.general')"
                    @click="activeTab = 'fiscal'"
                    :class="activeTab === 'fiscal' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Receipt class="w-4 h-4 text-amber-500" />
                    <span>Fiskalizacja & Paragony</span>
                </button>

                <!-- ZAKŁADKA WYGLĄDU I TREŚCI STRONY (MINI-CMS) -->
                <button 
                    v-if="hasPermission('settings.general')"
                    @click="activeTab = 'theme'"
                    :class="activeTab === 'theme' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Palette class="w-4 h-4 text-amber-500" />
                    <span>Wygląd i Treści Strony</span>
                </button>

                <!-- ZAKŁADKA SUBSKRYPCJI -->
                <button 
                    v-if="authRole === 'admin' && subscription"
                    @click="activeTab = 'subscription'"
                    :class="activeTab === 'subscription' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Sparkles class="w-4 h-4 text-amber-500" />
                    <span>Subskrypcja & Moduły</span>
                </button>

                <!-- ZAKŁADKA INTEGRACJI PYSZNE.PL -->
                <button 
                    v-if="hasPermission('integrations.manage')"
                    @click="activeTab = 'pyszne'"
                    :class="activeTab === 'pyszne' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Utensils class="w-4 h-4 text-amber-500" />
                    <span>Integracja Pyszne.pl</span>
                </button>

                <!-- KODY RABATOWE -->
                <button 
                    v-if="hasPermission('settings.discounts') && (hasFeature('loyalty') || hasFeature('shop'))"
                    @click="activeTab = 'discounts'"
                    :class="activeTab === 'discounts' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Ticket class="w-4 h-4 text-amber-500" />
                    <span>Kody Rabatowe</span>
                </button>

                <button 
                    v-if="hasPermission('settings.notifications')"
                    @click="activeTab = 'notifications'"
                    :class="activeTab === 'notifications' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <Bell class="w-4 h-4 text-amber-500" />
                    <span>Powiadomienia Push</span>
                </button>

                <!-- ZAKŁADKA BRAMKI SMS (WIDOCZNA GDY AKTYWNY MODUŁ LOYALTY) -->
                <button 
                    v-if="hasPermission('settings.general') && hasFeature('loyalty')"
                    @click="activeTab = 'sms'"
                    :class="activeTab === 'sms' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <MessageSquare class="w-4 h-4 text-amber-500" />
                    <span>Bramka SMS</span>
                </button>

                <button 
                    v-if="hasPermission('settings.payments')"
                    @click="activeTab = 'payments'"
                    :class="activeTab === 'payments' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <CreditCard class="w-4 h-4 text-amber-500" />
                    <span>Płatności</span>
                </button>

                <button 
                    v-if="authRole === 'admin'"
                    @click="activeTab = 'permissions'"
                    :class="activeTab === 'permissions' ? 'bg-red-600 text-white font-bold border-red-500 shadow-lg shadow-red-600/30' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800/50'"
                    class="px-4 py-2.5 rounded-xl text-xs uppercase tracking-wider font-bold border transition-all flex items-center space-x-2 cursor-pointer"
                >
                    <ShieldCheck class="w-4 h-4 text-amber-500" />
                    <span>Uprawnienia Ról</span>
                </button>
            </div>

            <!-- DYNAMICZNIE ŁADOWANE SEKCJE -->
            <main>
                <GeneralSettingsForm 
                    v-if="activeTab === 'general' && hasPermission('settings.general')"
                    :restaurant-name="restaurantName"
                    :restaurant-phone="restaurantPhone"
                    :restaurant-address="restaurantAddress"
                    :restaurant-nip="restaurantNip"
                    :min-order-amount="minOrderAmount"
                    :packaging-fee-enabled="packagingFeeEnabled"
                    :packaging-fee-amount="packagingFeeAmount"
                    :is-ecommerce-active="isEcommerceActive"
                    :free-delivery-enabled="freeDeliveryEnabled"
                    :free-delivery-min-amount="freeDeliveryMinAmount"
                    :upsell-enabled="upsellEnabled"
                    :half-half-enabled="halfHalfEnabled"
                    :current-gateway="currentGateway"
                    :payu-env="payuEnv"
                    :payu-pos-id="payuPosId"
                    :payu-client-id="payuClientId"
                    :payu-client-secret="payuClientSecret"
                    :payu-second-key="payuSecondKey"
                />

                <!-- ZARZĄDZANIE WŁASNĄ DOMENĄ (CUSTOM DOMAIN) -->
                <CustomDomainSection
                    v-if="activeTab === 'domains' && hasPermission('settings.general')"
                    :custom-domains="customDomains"
                    @open-subscription="activeTab = 'subscription'"
                />

                <!-- KONFIGURACJA FISKALIZACJI I PARAGONÓW -->
                <form
                    v-if="activeTab === 'fiscal' && hasPermission('settings.general')"
                    @submit.prevent="submitFiscalSettings"
                    class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 space-y-5 shadow-lg transition-colors"
                >
                    <div class="border-b border-slate-100 dark:border-slate-800 pb-4 flex items-center space-x-3">
                        <div class="p-2.5 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-600 dark:text-amber-500">
                            <Receipt class="w-5 h-5" />
                        </div>
                        <div>
                            <h2 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                                Fiskalizacja i Drukarki Paragonów
                            </h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                Skonfiguruj sposób wystawiania paragonów fiskalnych na stanowisku POS.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                                Tryb pracy fiskalnej
                            </label>
                            <select
                                v-model="fiscalForm.fiscal_mode"
                                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-amber-500 focus:outline-none cursor-pointer"
                            >
                                <option value="manual">Tryb ręczny (osobna kasa obok POS — oznaczanie kliknięciem)</option>
                                <option value="local_bridge">Lokalny mostek wydruku (Posnet / Novitus / Elzab po LAN/USB)</option>
                                <option value="virtual_pos">Kasa wirtualna + e-Paragon (API chmurowe)</option>
                                <option value="disabled">Wyłączone (ukryj przyciski fiskalizacji na POS)</option>
                            </select>
                            <span v-if="fiscalForm.errors.fiscal_mode" class="text-red-500 block mt-1">{{ fiscalForm.errors.fiscal_mode }}</span>
                        </div>

                        <div v-if="fiscalForm.fiscal_mode === 'local_bridge'">
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                                Protokół drukarki fiskalnej
                            </label>
                            <select
                                v-model="fiscalForm.fiscal_printer_protocol"
                                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-amber-500 focus:outline-none cursor-pointer"
                            >
                                <option value="posnet">Posnet (Thermal / Trio / Ergo)</option>
                                <option value="novitus">Novitus (XML / Zgodny)</option>
                                <option value="elzab">Elzab (Drukarki Online)</option>
                            </select>
                        </div>

                        <div v-if="fiscalForm.fiscal_mode === 'local_bridge'" class="md:col-span-2">
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                                Adres lokalnego mostka (Local Print Bridge URL)
                            </label>
                            <input
                                v-model="fiscalForm.fiscal_bridge_url"
                                type="url"
                                placeholder="http://localhost:9100/print"
                                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-amber-500 focus:outline-none"
                            />
                            <span v-if="fiscalForm.errors.fiscal_bridge_url" class="text-red-500 block mt-1">{{ fiscalForm.errors.fiscal_bridge_url }}</span>
                        </div>

                        <div v-if="fiscalForm.fiscal_mode === 'virtual_pos'" class="md:col-span-2">
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                                Klucz API operatora kasy wirtualnej
                            </label>
                            <input
                                v-model="fiscalForm.fiscal_virtual_api_key"
                                type="password"
                                placeholder="Wklej token autoryzacyjny kasy wirtualnej..."
                                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                        <button
                            type="submit"
                            :disabled="fiscalForm.processing"
                            class="px-6 py-3 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-bold rounded-xl text-xs uppercase tracking-wider shadow-lg transition cursor-pointer disabled:opacity-50"
                        >
                            {{ fiscalForm.processing ? 'Zapisywanie...' : 'Zapisz ustawienia fiskalizacji' }}
                        </button>
                    </div>
                </form>

                <!-- FORMULARZ MOTYWU ORAZ MINI-CMS TREŚCI STRONY LOKALU -->
                <div v-if="activeTab === 'theme' && hasPermission('settings.general')" class="space-y-6">
                    <ThemeSettingsForm />
                    <StoreCmsForm :cms-settings="cmsSettings" />
                </div>

                <!-- KALKULATOR SUBSKRYPCJI MODUŁÓW -->
                <div v-if="activeTab === 'subscription' && subscription" id="subscription-modules" class="space-y-6">
                    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-4 transition-colors">
                        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
                            <div>
                                <div class="flex items-center space-x-2">
                                    <h2 class="text-lg font-black text-slate-900 dark:text-white">Status Abonamentu</h2>
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border',
                                        subscription.status === 'active' 
                                            ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' 
                                            : 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20'
                                    ]">
                                        {{ subscription.status === 'active' ? 'Aktywny' : ['trial', 'trialing'].includes(subscription.status) ? 'Okres Próbny' : 'Wygaśnięta' }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                    Ważność do: <span class="text-amber-600 dark:text-amber-400 font-mono font-bold">{{ subscription.ends_at }}</span>
                                </p>
                            </div>
                        </div>

                        <!-- KALKULATOR MODUŁÓW -->
                        <div class="space-y-4 pt-2">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider flex items-center space-x-2">
                                        <Calculator class="w-4 h-4 text-amber-500" />
                                        <span>Skomponuj własny zestaw modułów:</span>
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Klikaj w moduły poniżej, aby je dodać lub usunąć z miesięcznej subskrypcji.</p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                <div 
                                    v-for="mod in allModules" 
                                    :key="mod.id"
                                    @click="toggleModule(mod.key)"
                                    :class="[
                                        'p-4 rounded-xl border transition-all cursor-pointer flex flex-col justify-between space-y-3 relative',
                                        selectedModuleKeys.includes(mod.key)
                                            ? 'bg-amber-500/10 border-amber-500 text-slate-900 dark:text-white shadow-md'
                                            : 'bg-slate-50 dark:bg-slate-950/60 border-slate-200 dark:border-slate-800 text-slate-500 opacity-60 hover:opacity-100'
                                    ]"
                                >
                                    <div class="space-y-2.5">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center space-x-2">
                                                <div class="p-2 bg-slate-200 dark:bg-slate-900 rounded-lg text-amber-600 dark:text-amber-400 border border-slate-300 dark:border-slate-800">
                                                    <component :is="moduleIcons[mod.key] || Sparkles" class="w-4 h-4" />
                                                </div>
                                                <span class="text-xs font-bold text-slate-900 dark:text-white">{{ mod.name }}</span>
                                            </div>

                                            <span class="text-xs font-mono font-bold text-amber-600 dark:text-amber-400 shrink-0 ml-2">
                                                +{{ Number(mod.price_monthly).toFixed(2) }} zł
                                            </span>
                                        </div>

                                        <p class="text-[11px] text-slate-600 dark:text-slate-400 leading-relaxed">{{ mod.description }}</p>

                                        <div
                                            v-if="mod.key === 'qr_ordering'"
                                            class="bg-amber-500/15 border border-amber-500/30 text-amber-700 dark:text-amber-300 rounded-lg px-2.5 py-1.5 text-[10px] font-semibold flex items-center space-x-1.5"
                                        >
                                            <Info class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                                            <span>Wymaga aktywnego modułu Sklep Online (E-Commerce)</span>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between pt-2 border-t border-slate-200 dark:border-slate-800/60">
                                        <span class="text-[10px] font-bold uppercase tracking-wider" :class="selectedModuleKeys.includes(mod.key) ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500'">
                                            {{ selectedModuleKeys.includes(mod.key) ? 'Wybrany' : 'Kliknij aby dodać' }}
                                        </span>
                                        <div class="w-4 h-4 rounded-md flex items-center justify-center border" :class="selectedModuleKeys.includes(mod.key) ? 'bg-amber-500 border-amber-500 text-slate-950' : 'border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900'">
                                            <Check v-if="selectedModuleKeys.includes(mod.key)" class="w-3 h-3 stroke-[3]" />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- PODSUMOWANIE MIESIĘCZNE -->
                            <div class="p-5 bg-slate-50 dark:bg-slate-950 rounded-2xl border border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-4 mt-6">
                                <div>
                                    <div class="text-[10px] text-slate-500 uppercase font-bold tracking-wider">Miesięczny koszt Twojego zestawu:</div>
                                    <div class="text-2xl font-black font-mono text-amber-600 dark:text-amber-400">
                                        {{ calculatedTotalPrice.toFixed(2) }} <span class="text-xs text-slate-500 dark:text-slate-400 font-sans font-normal">zł / mies. netto</span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">Liczba wybranych modułów: <strong class="text-slate-900 dark:text-white">{{ selectedModuleKeys.length }}</strong></div>
                                </div>

                                <button 
                                    @click="handleCheckoutModules"
                                    :disabled="isProcessingPayment || selectedModuleKeys.length === 0"
                                    class="w-full sm:w-auto px-6 py-3.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 disabled:opacity-50 flex items-center justify-center space-x-2 cursor-pointer"
                                >
                                    <Loader2 v-if="isProcessingPayment" class="w-4 h-4 animate-spin" />
                                    <ArrowUpRight v-else class="w-4 h-4" />
                                    <span>Opłać Zestaw Modułów</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- HISTORIA FAKTUR -->
                    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-4 transition-colors">
                        <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-4">
                            <div>
                                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center space-x-2">
                                    <FileText class="w-5 h-5 text-amber-500" />
                                    <span>Historia Faktur Subskrypcyjnych</span>
                                </h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pobierz archiwalne faktury VAT za opłacone okresy rozliczeniowe.</p>
                            </div>
                        </div>

                        <div v-if="subscription.invoices && subscription.invoices.length > 0" class="overflow-x-auto">
                            <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                                <thead class="bg-slate-100 dark:bg-slate-950 text-slate-600 dark:text-slate-400 font-bold uppercase border-b border-slate-200 dark:border-slate-800">
                                    <tr>
                                        <th class="p-3">Numer Faktury</th>
                                        <th class="p-3">Wykupiony Plan / Zestaw</th>
                                        <th class="p-3">Data Opłacenia</th>
                                        <th class="p-3">Kwota Brutto</th>
                                        <th class="p-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <tr v-for="invoice in subscription.invoices" :key="invoice.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition">
                                        <td class="p-3 font-mono font-bold text-slate-900 dark:text-white">{{ invoice.number }}</td>
                                        <td class="p-3 text-amber-600 dark:text-amber-400 font-semibold">{{ invoice.plan_name }}</td>
                                        <td class="p-3 font-mono text-slate-500 dark:text-slate-400">{{ invoice.paid_at }}</td>
                                        <td class="p-3 font-mono font-bold text-slate-900 dark:text-white">{{ Number(invoice.amount_gross).toFixed(2) }} zł</td>
                                        <td class="p-3">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                                                Opłacona
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-else class="p-6 bg-slate-50 dark:bg-slate-950/60 rounded-xl border border-slate-200 dark:border-slate-800/80 text-center">
                            <p class="text-xs text-slate-500 dark:text-slate-400">Brak zarejestrowanych historycznych faktur w bazie systemowej.</p>
                        </div>
                    </div>
                </div>

                <!-- INTEGRACJA PYSZNE.PL -->
                <PyszneIntegrationSettings
                    v-if="activeTab === 'pyszne' && hasPermission('integrations.manage')"
                    :integration="pyszneIntegration"
                />

                <DiscountCodesManager 
                    v-if="activeTab === 'discounts' && hasPermission('settings.discounts') && (hasFeature('loyalty') || hasFeature('shop'))"
                    :discount-codes="discountCodes"
                />

                <PushNotificationsSettings 
                    v-if="activeTab === 'notifications' && hasPermission('settings.notifications')"
                    :notification-settings="notificationSettings"
                />

                <SmsGatewaySettings 
                    v-if="activeTab === 'sms' && hasPermission('settings.general') && hasFeature('loyalty')"
                    :sms-settings="smsSettings"
                />

                <PaymentGatewaySettings 
                    v-if="activeTab === 'payments' && hasPermission('settings.payments')"
                    :online-payments-enabled="onlinePaymentsEnabled"
                    :payu-env="payuEnv"
                    :payu-pos-id="payuPosId"
                    :payu-client-id="payuClientId"
                    :payu-client-secret="payuClientSecret"
                    :payu-second-key="payuSecondKey"
                    :payu-webhook-url="payuWebhookUrl"
                />

                <RolePermissionsMatrix 
                    v-if="activeTab === 'permissions' && authRole === 'admin'"
                    :available-permissions="availablePermissions"
                    :role-permissions="rolePermissions"
                />
            </main>

        </div>
    </AuthenticatedLayout>
</template>