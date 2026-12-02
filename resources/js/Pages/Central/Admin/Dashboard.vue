<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router, Link } from '@inertiajs/vue3';
import { 
    Users, LayoutGrid, Settings, CheckCircle2, XCircle, Clock, 
    TrendingUp, Plus, Edit2, ShieldAlert, Building2, Mail, Send,
    Archive, RotateCcw, Trash2, Phone, FileText, LogOut
} from 'lucide-vue-next';

const props = defineProps({
    tenants: Array,
    modules: Array,
    emailTemplates: Array,
    stats: Object,
    currentTab: {
        type: String,
        default: 'active'
    }
});

const activeTab = ref('tenants');

const logoutSuperAdmin = () => {
    router.post(route('central.admin.logout'));
};

// ==========================
// TWORZENIE NOWEGO LOKALU
// ==========================
const isCreateTenantModalOpen = ref(false);
const createTenantForm = useForm({
    restaurant_name: '',
    subdomain: '',
    admin_name: '',
    email: '',
    phone: '',
    password: 'password123',
    enabled_features: ['pos', 'shop', 'kds'],
    subscription_ends_at: '',

    // Dane do faktury VAT PL
    company_name: '',
    nip: '',
    address: '',
    postal_code: '',
    city: '',

    // Powiadomienia e-mail
    send_welcome_email: true,
    send_invoice_email: false,
});

const submitCreateTenant = () => {
    if (!createTenantForm.enabled_features.includes('pos')) {
        createTenantForm.enabled_features.push('pos');
    }
    createTenantForm.post(route('central.admin.tenants.store'), {
        onSuccess: () => {
            isCreateTenantModalOpen.value = false;
            createTenantForm.reset();
        }
    });
};

// ==========================
// EDYCJA ISTNIEJĄCEGO LOKALU
// ==========================
const isEditTenantModalOpen = ref(false);
const editTenantForm = useForm({
    id: '',
    restaurant_name: '',
    admin_name: '',
    email: '',
    phone: '',
    company_name: '',
    nip: '',
    address: '',
    postal_code: '',
    city: '',
    subscription_status: 'active',
    subscription_ends_at: '',
    enabled_features: [],
});

const openEditTenant = (tenant) => {
    editTenantForm.id = tenant.id;
    editTenantForm.restaurant_name = tenant.restaurant_name || tenant.id;
    editTenantForm.admin_name = tenant.admin_name || '';
    editTenantForm.email = tenant.email || '';
    editTenantForm.phone = tenant.phone || '';
    editTenantForm.company_name = tenant.company_name || '';
    editTenantForm.nip = tenant.nip || '';
    editTenantForm.address = tenant.address || '';
    editTenantForm.postal_code = tenant.postal_code || '';
    editTenantForm.city = tenant.city || '';
    editTenantForm.subscription_status = tenant.subscription_status;
    editTenantForm.subscription_ends_at = (tenant.subscription_ends_at === 'Bezterminowo' || !tenant.subscription_ends_at) ? '' : tenant.subscription_ends_at;
    
    let features = [...tenant.enabled_features];
    if (!features.includes('pos')) features.push('pos');
    editTenantForm.enabled_features = features;
    
    isEditTenantModalOpen.value = true;
};

const submitEditTenant = () => {
    if (!editTenantForm.enabled_features.includes('pos')) {
        editTenantForm.enabled_features.push('pos');
    }
    editTenantForm.put(route('central.admin.tenants.subscription.update', editTenantForm.id), {
        onSuccess: () => isEditTenantModalOpen.value = false,
    });
};

// ==========================
// AKCJE ARCHIWIZACJI I KASACJI
// ==========================
const archiveTenant = (id) => {
    if (confirm(`Czy na pewno chcesz przenieść tenanta '${id}' do archiwum? Będzie miał 60 dni na odnowienie subskrypcji zanim dane zostaną usunięte.`)) {
        router.put(route('central.admin.tenants.archive', id));
    }
};

const restoreTenant = (id) => {
    router.put(route('central.admin.tenants.restore', id));
};

const forceDeleteTenant = (id) => {
    if (confirm(`UWAGA! Czy na pewno chcesz BEZPOWROTNIE usunąć tenanta '${id}' wraz z jego bazą danych i plikami? Tej operacji nie można cofnąć!`)) {
        router.delete(route('central.admin.tenants.force_delete', id));
    }
};

// ==========================
// ZARZĄDZANIE MODUŁAMI
// ==========================
const isEditModuleModalOpen = ref(false);
const editModuleForm = useForm({
    id: '',
    name: '',
    description: '',
    price_monthly: 0,
    is_active: true,
});

const openEditModule = (mod) => {
    editModuleForm.id = mod.id;
    editModuleForm.name = mod.name;
    editModuleForm.description = mod.description || '';
    editModuleForm.price_monthly = mod.price_monthly;
    editModuleForm.is_active = !!mod.is_active;
    isEditModuleModalOpen.value = true;
};

const submitEditModule = () => {
    editModuleForm.put(route('central.admin.modules.update', editModuleForm.id), {
        onSuccess: () => isEditModuleModalOpen.value = false,
    });
};

// ==========================
// ZARZĄDZANIE SZABLONAMI E-MAIL
// ==========================
const isEditEmailModalOpen = ref(false);
const editEmailForm = useForm({
    id: '',
    subject: '',
    body: '',
    is_active: true,
    available_variables: {},
    name: ''
});

const testEmailForm = useForm({
    test_email: 'kontakt@ingastro.pl'
});

const openEditEmail = (template) => {
    editEmailForm.id = template.id;
    editEmailForm.name = template.name;
    editEmailForm.subject = template.subject;
    editEmailForm.body = template.body;
    editEmailForm.is_active = !!template.is_active;
    editEmailForm.available_variables = template.available_variables || {};
    isEditEmailModalOpen.value = true;
};

const submitEditEmail = () => {
    editEmailForm.put(route('central.admin.email-templates.update', editEmailForm.id), {
        onSuccess: () => isEditEmailModalOpen.value = false,
    });
};

const sendTestEmail = () => {
    testEmailForm.post(route('central.admin.email-templates.test', editEmailForm.id), {
        preserveScroll: true,
        onSuccess: () => {
            alert(`Wysłano testowy e-mail na adres ${testEmailForm.test_email}!`);
        }
    });
};

// ==========================
// HELPERY DANYCH
// ==========================
const getTenantMrr = (features) => {
    return features.reduce((sum, key) => {
        const mod = props.modules.find(m => m.key === key);
        return sum + (mod ? Number(mod.price_monthly) : 0);
    }, 0);
};

const getStatusBadge = (status) => {
    const maps = {
        'active': { color: 'bg-emerald-100 text-emerald-800', label: 'Aktywny' },
        'trialing': { color: 'bg-blue-100 text-blue-800', label: 'Trial' },
        'expired': { color: 'bg-red-100 text-red-800', label: 'Wygasł' },
        'cancelled': { color: 'bg-gray-100 text-gray-800', label: 'Anulowany' },
    };
    return maps[status] || { color: 'bg-slate-100 text-slate-800', label: status };
};
</script>

<template>
    <Head title="Super Admin HQ - InGastro" />

    <div class="min-h-screen bg-slate-50 text-slate-800 font-sans p-6 lg:p-10">
        
        <!-- HEADER & METRYKI STATYSTYCZNE -->
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-4">
                <div class="flex items-center space-x-3">
                    <div class="p-3 bg-amber-500 rounded-xl text-slate-950 shadow-lg shadow-amber-500/20">
                        <ShieldAlert class="w-6 h-6" />
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Super Admin <span class="text-amber-500">HQ</span></h1>
                </div>

                <button
                    type="button"
                    @click="logoutSuperAdmin"
                    class="inline-flex items-center space-x-2 px-4 py-2.5 rounded-xl bg-white hover:bg-red-50 border border-slate-200 hover:border-red-200 text-slate-700 hover:text-red-600 text-xs font-bold uppercase tracking-wider transition shadow-sm cursor-pointer"
                    title="Wyloguj z panelu Central HQ"
                >
                    <LogOut class="w-4 h-4 text-red-500" />
                    <span>Wyloguj</span>
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-4 bg-blue-50 text-blue-600 rounded-xl"><Building2 class="w-6 h-6" /></div>
                    <div>
                        <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Lokale / Tenanci</div>
                        <div class="text-3xl font-black">{{ stats.total_tenants }}</div>
                    </div>
                </div>

                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-4 bg-emerald-50 text-emerald-600 rounded-xl"><CheckCircle2 class="w-6 h-6" /></div>
                    <div>
                        <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Aktywne Subskrypcje</div>
                        <div class="text-3xl font-black">{{ stats.active_subscriptions }}</div>
                    </div>
                </div>

                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-4 bg-red-50 text-red-600 rounded-xl"><Clock class="w-6 h-6" /></div>
                    <div>
                        <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">W Archiwum (60D)</div>
                        <div class="text-3xl font-black text-red-600">{{ stats.archived_tenants || 0 }}</div>
                    </div>
                </div>

                <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                    <div class="p-4 bg-amber-50 text-amber-600 rounded-xl"><TrendingUp class="w-6 h-6" /></div>
                    <div>
                        <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Miesięczny MRR</div>
                        <div class="text-3xl font-black font-mono text-amber-600">{{ stats.monthly_mrr }} <span class="text-base text-slate-500">zł</span></div>
                    </div>
                </div>
            </div>

            <!-- ZAKŁADKI NAWIGACJI GŁÓWNEJ -->
            <div class="flex items-center space-x-2 border-b border-slate-200 pt-4">
                <button @click="activeTab = 'tenants'" :class="['px-6 py-3 font-bold text-sm tracking-wider uppercase border-b-2 transition-all', activeTab === 'tenants' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    Lokale (Tenanci)
                </button>
                <button @click="activeTab = 'modules'" :class="['px-6 py-3 font-bold text-sm tracking-wider uppercase border-b-2 transition-all', activeTab === 'modules' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    Moduły i Cennik
                </button>
                <button @click="activeTab = 'emails'" :class="['px-6 py-3 font-bold text-sm tracking-wider uppercase border-b-2 transition-all', activeTab === 'emails' ? 'border-amber-500 text-amber-600' : 'border-transparent text-slate-500 hover:text-slate-800']">
                    Powiadomienia E-mail
                </button>
            </div>

            <!-- ========================== TAB 1: LISTA LOKALI ========================== -->
            <div v-if="activeTab === 'tenants'" class="space-y-6 pt-4">
                
                <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="flex items-center space-x-2 bg-slate-200/60 p-1 rounded-xl">
                        <Link 
                            :href="route('central.admin.dashboard', { status: 'active' })"
                            :class="[
                                'px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition-all',
                                (currentTab || 'active') === 'active' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
                            ]"
                        >
                            Aktywni Tenanci
                        </Link>

                        <Link 
                            :href="route('central.admin.dashboard', { status: 'archived' })"
                            :class="[
                                'px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition-all flex items-center space-x-2',
                                currentTab === 'archived' ? 'bg-red-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'
                            ]"
                        >
                            <span>Archiwum (60 Dni)</span>
                            <span v-if="stats.archived_tenants > 0" class="px-1.5 py-0.5 text-[10px] bg-red-100 text-red-800 rounded-full font-bold">
                                {{ stats.archived_tenants }}
                            </span>
                        </Link>
                    </div>

                    <button @click="isCreateTenantModalOpen = true" class="flex items-center space-x-2 bg-slate-900 hover:bg-slate-800 text-white px-5 py-2.5 rounded-xl font-bold text-sm transition cursor-pointer">
                        <Plus class="w-4 h-4" /> <span>Dodaj Nowy Lokal</span>
                    </button>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-slate-500 border-b border-slate-200 uppercase text-xs font-bold tracking-wider">
                            <tr>
                                <th class="px-6 py-4">Lokal / Domena</th>
                                <th class="px-6 py-4">Firma / NIP</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4">Wygasa</th>
                                <th class="px-6 py-4">Wykupione Moduły</th>
                                <th class="px-6 py-4">MRR (Netto)</th>
                                <th class="px-6 py-4 text-right">Akcje</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="tenant in tenants" :key="tenant.id" class="hover:bg-slate-50 transition">
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-900">{{ tenant.restaurant_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ tenant.domain }}</div>
                                </td>
                                <td class="px-6 py-4 text-xs">
                                    <div class="font-bold text-slate-800">{{ tenant.company_name || '-' }}</div>
                                    <div class="text-slate-500 font-mono" v-if="tenant.nip">NIP: {{ tenant.nip }}</div>
                                </td>
                                <td class="px-6 py-4">
                                    <span :class="['px-3 py-1 rounded-full text-xs font-bold uppercase', getStatusBadge(tenant.subscription_status).color]">
                                        {{ getStatusBadge(tenant.subscription_status).label }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-slate-600 font-mono text-xs">{{ tenant.subscription_ends_at || 'Bezterminowo' }}</td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap gap-1 w-48">
                                        <span v-for="feat in tenant.enabled_features" :key="feat" class="px-2 py-0.5 bg-slate-100 border border-slate-200 text-slate-600 rounded text-[10px] font-bold uppercase tracking-wider">
                                            {{ modules.find(m => m.key === feat)?.name || feat }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 font-mono font-bold text-amber-600">{{ getTenantMrr(tenant.enabled_features) }} zł</td>
                                <td class="px-6 py-4 text-right">
                                    
                                    <div v-if="!tenant.archived_at" class="flex items-center justify-end space-x-2">
                                        <button @click="openEditTenant(tenant)" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer" title="Pełna edycja lokalu">
                                            <Edit2 class="w-4 h-4" />
                                        </button>

                                        <button @click="archiveTenant(tenant.id)" class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer" title="Przenieś do archiwum">
                                            <Archive class="w-3.5 h-3.5" />
                                            <span>Archiwizuj</span>
                                        </button>
                                    </div>

                                    <div v-else class="flex items-center justify-end space-x-3">
                                        <span class="text-xs text-slate-500 font-mono">
                                            Kasacja za: <strong class="text-amber-600 font-bold">{{ tenant.days_left_to_purge }}d</strong>
                                        </span>

                                        <button @click="restoreTenant(tenant.id)" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer">
                                            <RotateCcw class="w-3.5 h-3.5" />
                                            <span>Przywróć</span>
                                        </button>

                                        <button @click="forceDeleteTenant(tenant.id)" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-bold transition flex items-center space-x-1 cursor-pointer">
                                            <Trash2 class="w-3.5 h-3.5" />
                                            <span>Usuń Trwale</span>
                                        </button>
                                    </div>

                                </td>
                            </tr>

                            <tr v-if="tenants.length === 0">
                                <td colspan="7" class="p-8 text-center text-slate-500 italic">
                                    Brak tenantów w wybranej kategorii.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ========================== TAB 2: MODUŁY ========================== -->
            <div v-if="activeTab === 'modules'" class="space-y-6 pt-4">
                <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 border-b border-slate-200 uppercase text-xs font-bold tracking-wider">
                            <tr>
                                <th class="px-6 py-4">Klucz / Kod</th>
                                <th class="px-6 py-4">Nazwa Modułu</th>
                                <th class="px-6 py-4">Cena Mies. (Netto)</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Akcje</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="mod in modules" :key="mod.id" class="hover:bg-slate-50 transition">
                                <td class="px-6 py-4 font-mono font-bold text-slate-600">{{ mod.key }}</td>
                                <td class="px-6 py-4 font-bold text-slate-900">{{ mod.name }}</td>
                                <td class="px-6 py-4 font-mono font-bold text-amber-600">{{ mod.price_monthly }} zł</td>
                                <td class="px-6 py-4">
                                    <span v-if="mod.is_active" class="px-3 py-1 bg-emerald-100 text-emerald-800 rounded-full text-xs font-bold uppercase">Aktywny</span>
                                    <span v-else class="px-3 py-1 bg-red-100 text-red-800 rounded-full text-xs font-bold uppercase">Wyłączony</span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <button @click="openEditModule(mod)" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer"><Edit2 class="w-4 h-4" /></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ========================== TAB 3: POWIADOMIENIA E-MAIL ========================== -->
            <div v-if="activeTab === 'emails'" class="space-y-6 pt-4">
                <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 border-b border-slate-200 uppercase text-xs font-bold tracking-wider">
                            <tr>
                                <th class="px-6 py-4">Zdarzenie / Powiadomienie</th>
                                <th class="px-6 py-4">Temat Wiadomości</th>
                                <th class="px-6 py-4">Stan wysyłki</th>
                                <th class="px-6 py-4 text-right">Edycja</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="tpl in emailTemplates" :key="tpl.id" class="hover:bg-slate-50 transition">
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-900">{{ tpl.name }}</div>
                                    <div class="text-xs font-mono text-slate-500 mt-0.5">{{ tpl.event_key }}</div>
                                </td>
                                <td class="px-6 py-4 font-medium text-slate-600 truncate max-w-xs">{{ tpl.subject }}</td>
                                <td class="px-6 py-4">
                                    <span v-if="tpl.is_active" class="px-3 py-1 bg-emerald-100 text-emerald-800 rounded-full text-xs font-bold uppercase">Włączone</span>
                                    <span v-else class="px-3 py-1 bg-slate-100 text-slate-600 rounded-full text-xs font-bold uppercase">Wstrzymane</span>
                                </td>
                                <td class="px-6 py-4 text-right space-x-2">
                                    <button @click="openEditEmail(tpl)" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer">
                                        <Edit2 class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

    <!-- ========================== MODAL: REJESTRACJA NOWEGO LOKALU ========================== -->
    <div v-if="isCreateTenantModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white z-10 shrink-0">
                <h3 class="font-black text-lg text-slate-900 flex items-center space-x-2">
                    <Building2 class="w-5 h-5 text-amber-500" />
                    <span>Dodaj Nowy Lokal Gastronomiczny</span>
                </h3>
                <button @click="isCreateTenantModalOpen = false"><XCircle class="w-5 h-5 text-slate-400 hover:text-slate-600" /></button>
            </div>
            
            <form @submit.prevent="submitCreateTenant" class="flex flex-col overflow-hidden">
                <div class="p-6 space-y-6 overflow-y-auto pr-2">
                    
                    <!-- SEKCJA 1: PODSTAWOWE DANE LOKALU -->
                    <div class="space-y-4">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                            1. Podstawowe Dane Lokalu & Dostęp Admina
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Nazwa Lokalu Gastronomicznego</label>
                                <input type="text" v-model="createTenantForm.restaurant_name" required placeholder="np. Pizzeria Bella Italia" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Subdomena (ID Lokalu)</label>
                                <div class="flex">
                                    <input type="text" v-model="createTenantForm.subdomain" required placeholder="bella-italia" class="w-full border-slate-200 rounded-l-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                                    <span class="bg-slate-100 border border-l-0 border-slate-200 text-slate-500 px-3 py-2 rounded-r-xl text-sm flex items-center font-mono">.ingastro.pl</span>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Imię Admina</label>
                                <input type="text" v-model="createTenantForm.admin_name" required placeholder="Jan Kowalski" class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Email Logowania</label>
                                <input type="email" v-model="createTenantForm.email" required placeholder="lokal@pizzeria.pl" class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Telefon Kontaktu</label>
                                <input type="text" v-model="createTenantForm.phone" placeholder="+48 600 000 000" class="w-full border-slate-200 rounded-xl text-sm font-mono" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Hasło Startowe</label>
                                <input type="password" v-model="createTenantForm.password" required minlength="8" class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                        </div>
                    </div>

                    <!-- SEKCJA 2: DANE FAKTUROWE PL -->
                    <div class="space-y-4 pt-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2 flex items-center space-x-2">
                            <FileText class="w-4 h-4" />
                            <span>2. Dane Firmowe do Faktury VAT (NIP PL)</span>
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Pełna Nazwa Firmy / Podmiotu</label>
                                <input type="text" v-model="createTenantForm.company_name" required placeholder="np. Bella Italia Sp. z o.o." class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">NIP (10 cyfr)</label>
                                <input type="text" v-model="createTenantForm.nip" required maxlength="10" placeholder="1234567890" class="w-full border-slate-200 rounded-xl text-sm font-mono" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Ulica i numer lokalu</label>
                                <input type="text" v-model="createTenantForm.address" required placeholder="ul. Długa 12/4" class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Kod Pocztowy</label>
                                <input type="text" v-model="createTenantForm.postal_code" required placeholder="00-001" class="w-full border-slate-200 rounded-xl text-sm font-mono" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Miejscowość</label>
                                <input type="text" v-model="createTenantForm.city" required placeholder="Warszawa" class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                        </div>
                    </div>

                    <!-- SEKCJA 3: SELEKCJA MODUŁÓW -->
                    <div class="space-y-3 pt-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                            3. Wybór Modułów Startowych
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 max-h-40 overflow-y-auto">
                            <label v-for="mod in modules" :key="mod.id" 
                                :class="[
                                    'flex items-center p-2.5 border rounded-xl transition',
                                    mod.key === 'pos' ? 'border-amber-300 bg-amber-50 cursor-not-allowed' : 'border-slate-200 cursor-pointer hover:bg-slate-50'
                                ]"
                            >
                                <input 
                                    type="checkbox" 
                                    :value="mod.key" 
                                    v-model="createTenantForm.enabled_features" 
                                    :disabled="mod.key === 'pos'"
                                    class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500 disabled:opacity-50"
                                >
                                <div class="ml-3 flex-1">
                                    <span class="flex items-center text-xs font-bold text-slate-900">
                                        {{ mod.name }}
                                        <span v-if="mod.key === 'pos'" class="ml-2 text-[8px] bg-amber-200 text-amber-900 px-1 py-0.5 rounded uppercase font-bold">
                                            Wymagany
                                        </span>
                                    </span>
                                    <span class="block text-[10px] text-slate-500">{{ mod.price_monthly }} zł / mies.</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- SEKCJA 4: OPCJE E-MAIL -->
                    <div class="p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3">
                        <h5 class="text-xs font-bold uppercase text-slate-700 tracking-wider flex items-center space-x-2">
                            <Mail class="w-4 h-4 text-amber-500" />
                            <span>Powiadomienia po Rejestracji</span>
                        </h5>
                        
                        <div class="space-y-2">
                            <label class="flex items-center space-x-2.5 cursor-pointer">
                                <input type="checkbox" v-model="createTenantForm.send_welcome_email" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                                <span class="text-xs font-bold text-slate-800">Wyślij e-mail powitalny z danymi logowania dla właściciela</span>
                            </label>

                            <label class="flex items-center space-x-2.5 cursor-pointer">
                                <input type="checkbox" v-model="createTenantForm.send_invoice_email" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                                <span class="text-xs font-bold text-slate-800">Wygeneruj i wyślij e-mail z fakturą VAT (załącznik PDF)</span>
                            </label>
                        </div>
                    </div>

                </div>

                <!-- PRZYCISKI AKCJI -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end space-x-3 shrink-0">
                    <button type="button" @click="isCreateTenantModalOpen = false" class="px-5 py-2 text-sm font-bold text-slate-600 hover:bg-slate-200 rounded-xl transition">Anuluj</button>
                    <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl transition shadow-lg shadow-amber-500/20" :disabled="createTenantForm.processing">
                        Utwórz lokal i skonfiguruj
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ========================== MODAL: PEŁNA EDYCJA ISTNIEJĄCEGO LOKALU ========================== -->
    <div v-if="isEditTenantModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white shrink-0">
                <h3 class="font-black text-lg text-slate-900 flex items-center space-x-2">
                    <Building2 class="w-5 h-5 text-amber-500" />
                    <span>Edycja Lokalu: <span class="font-mono text-amber-600">{{ editTenantForm.id }}</span></span>
                </h3>
                <button @click="isEditTenantModalOpen = false"><XCircle class="w-5 h-5 text-slate-400 hover:text-slate-600" /></button>
            </div>

            <form @submit.prevent="submitEditTenant" class="flex flex-col overflow-hidden">
                <div class="p-6 space-y-6 overflow-y-auto pr-2">

                    <!-- SEKCJA 1: DANE LOKALU I ADMINA -->
                    <div class="space-y-4">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                            1. Podstawowe Dane Lokalu & Konto Administratora
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Nazwa Lokalu Gastronomicznego</label>
                                <input type="text" v-model="editTenantForm.restaurant_name" required class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Telefon Kontaktowy</label>
                                <input type="text" v-model="editTenantForm.phone" placeholder="+48 600 000 000" class="w-full border-slate-200 rounded-xl text-sm font-mono" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Imię i Nazwisko Admina</label>
                                <input type="text" v-model="editTenantForm.admin_name" required class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Email Główny (Logowanie)</label>
                                <input type="email" v-model="editTenantForm.email" required class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                        </div>
                    </div>

                    <!-- SEKCJA 2: DANE FIRMOWE DO FAKTURY VAT -->
                    <div class="space-y-4 pt-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2 flex items-center space-x-2">
                            <FileText class="w-4 h-4" />
                            <span>2. Dane Firmowe do Faktury VAT (NIP PL)</span>
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Pełna Nazwa Firmy / Podmiotu</label>
                                <input type="text" v-model="editTenantForm.company_name" required class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">NIP (10 cyfr)</label>
                                <input type="text" v-model="editTenantForm.nip" required maxlength="10" class="w-full border-slate-200 rounded-xl text-sm font-mono" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Ulica i numer</label>
                                <input type="text" v-model="editTenantForm.address" required class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Kod Pocztowy</label>
                                <input type="text" v-model="editTenantForm.postal_code" required class="w-full border-slate-200 rounded-xl text-sm font-mono" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Miejscowość</label>
                                <input type="text" v-model="editTenantForm.city" required class="w-full border-slate-200 rounded-xl text-sm" />
                            </div>
                        </div>
                    </div>

                    <!-- SEKCJA 3: SUBSKRYPCJA I STATUS -->
                    <div class="space-y-4 pt-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                            3. Status Konta & Ważność Abonamentu
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Status Subskrypcji</label>
                                <select v-model="editTenantForm.subscription_status" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500">
                                    <option value="active">Aktywna</option>
                                    <option value="trialing">Trial</option>
                                    <option value="expired">Wygasła</option>
                                    <option value="cancelled">Anulowana</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Data wygaśnięcia (Puste = Bezterminowo)</label>
                                <input type="date" v-model="editTenantForm.subscription_ends_at" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                            </div>
                        </div>
                    </div>

                    <!-- SEKCJA 4: MODUŁY SYSTEMU -->
                    <div class="space-y-3 pt-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                            4. Dostępne Moduły Systemu (A La Carte)
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 max-h-48 overflow-y-auto pr-1">
                            <label v-for="mod in modules" :key="mod.id" 
                                :class="[
                                    'flex items-center p-2.5 border rounded-xl transition',
                                    mod.key === 'pos' ? 'border-amber-300 bg-amber-50 cursor-not-allowed' : 'border-slate-200 cursor-pointer hover:bg-slate-50'
                                ]"
                            >
                                <input 
                                    type="checkbox" 
                                    :value="mod.key" 
                                    v-model="editTenantForm.enabled_features" 
                                    :disabled="mod.key === 'pos'"
                                    class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500 disabled:opacity-50"
                                >
                                <div class="ml-3 flex-1">
                                    <span class="flex items-center text-xs font-bold text-slate-900">
                                        {{ mod.name }}
                                        <span v-if="mod.key === 'pos'" class="ml-2 text-[8px] bg-amber-200 text-amber-900 px-1 py-0.5 rounded uppercase font-bold">
                                            Wymagany
                                        </span>
                                    </span>
                                    <span class="block text-[10px] text-slate-500">{{ mod.price_monthly }} zł / mies.</span>
                                </div>
                            </label>
                        </div>
                    </div>

                </div>

                <!-- PRZYCISKI AKCJI -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end space-x-3 shrink-0">
                    <button type="button" @click="isEditTenantModalOpen = false" class="px-5 py-2 text-sm font-bold text-slate-600 hover:bg-slate-200 rounded-xl transition">Anuluj</button>
                    <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl transition shadow-lg shadow-amber-500/20" :disabled="editTenantForm.processing">
                        Zapisz Zmiany Lokalu
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ========================== MODAL: EDYCJA SZABLONU E-MAIL ========================== -->
    <div v-if="isEditEmailModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white z-10 shrink-0">
                <h3 class="font-black text-lg text-slate-900">Edycja: {{ editEmailForm.name }}</h3>
                <button @click="isEditEmailModalOpen = false"><XCircle class="w-5 h-5 text-slate-400" /></button>
            </div>
            
            <div class="flex flex-col md:flex-row overflow-hidden flex-1">
                <form @submit.prevent="submitEditEmail" class="flex-1 p-6 space-y-4 overflow-y-auto border-r border-slate-100">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Temat Wiadomości</label>
                        <input type="text" v-model="editEmailForm.subject" required class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Treść (wspiera HTML)</label>
                        <textarea v-model="editEmailForm.body" rows="10" required class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500"></textarea>
                    </div>

                    <label class="flex items-center space-x-2 cursor-pointer pt-2">
                        <input type="checkbox" v-model="editEmailForm.is_active" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                        <span class="text-sm font-bold text-slate-900">Wysyłka automatyczna aktywna</span>
                    </label>

                    <div class="pt-4 flex justify-end space-x-3">
                        <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl" :disabled="editEmailForm.processing">Zapisz Szablon</button>
                    </div>
                </form>

                <div class="w-full md:w-72 bg-slate-50 p-6 overflow-y-auto space-y-6">
                    <div>
                        <h4 class="text-xs font-bold uppercase text-slate-500 mb-3 border-b border-slate-200 pb-2">Dostępne zmienne</h4>
                        <ul class="space-y-2">
                            <li v-for="(desc, key) in editEmailForm.available_variables" :key="key" class="text-sm">
                                <code class="bg-amber-100 text-amber-900 px-1.5 py-0.5 rounded font-mono text-xs">{<span v-text="key"></span>}</code>
                                <span class="block text-xs text-slate-500 mt-0.5">{{ desc }}</span>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold uppercase text-slate-500 mb-3 border-b border-slate-200 pb-2 flex items-center"><Send class="w-4 h-4 mr-2"/> Wyślij Test</h4>
                        <div class="space-y-3">
                            <input type="email" v-model="testEmailForm.test_email" placeholder="Wpisz adres email" required class="w-full border-slate-200 rounded-lg text-sm" />
                            <button @click="sendTestEmail" :disabled="testEmailForm.processing" class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-2 rounded-lg transition flex items-center justify-center cursor-pointer">
                                Wyślij test
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- ========================== MODAL: EDYCJA MODUŁU ========================== -->
    <div v-if="isEditModuleModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center">
                <h3 class="font-black text-lg text-slate-900">Edycja Modułu Systemu</h3>
                <button @click="isEditModuleModalOpen = false"><XCircle class="w-5 h-5 text-slate-400" /></button>
            </div>
            <form @submit.prevent="submitEditModule" class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Nazwa Modułu</label>
                    <input type="text" v-model="editModuleForm.name" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Cena Miesięczna (Netto PLN)</label>
                    <input type="number" step="0.01" v-model="editModuleForm.price_monthly" class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Opis dla Klienta</label>
                    <textarea v-model="editModuleForm.description" rows="3" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"></textarea>
                </div>
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="checkbox" v-model="editModuleForm.is_active" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                    <span class="text-sm font-bold text-slate-900">Moduł dostępny w ofercie</span>
                </label>
                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" @click="isEditModuleModalOpen = false" class="px-5 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100 rounded-xl">Anuluj</button>
                    <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl" :disabled="editModuleForm.processing">Zapisz Cennik</button>
                </div>
            </form>
        </div>
    </div>
</template>