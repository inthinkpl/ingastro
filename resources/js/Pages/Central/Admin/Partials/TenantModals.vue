<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Building2, XCircle, FileText, Mail } from 'lucide-vue-next';

const props = defineProps({
    isCreateOpen: Boolean,
    editingTenant: Object,
    modules: Array,
});

const emit = defineEmits(['close-create', 'close-edit']);

// ==========================
// TWORZENIE NOWEGO LOKALU
// ==========================
const createTenantForm = useForm({
    restaurant_name: '',
    subdomain: '',
    admin_name: '',
    email: '',
    phone: '',
    password: 'password123',
    enabled_features: ['pos', 'shop', 'kds'],
    subscription_ends_at: '',
    company_name: '',
    nip: '',
    address: '',
    postal_code: '',
    city: '',
    send_welcome_email: true,
    send_invoice_email: false,
});

const submitCreateTenant = () => {
    if (!createTenantForm.enabled_features.includes('pos')) {
        createTenantForm.enabled_features.push('pos');
    }
    createTenantForm.post(route('central.admin.tenants.store'), {
        onSuccess: () => {
            emit('close-create');
            createTenantForm.reset();
        }
    });
};

// ==========================
// EDYCJA ISTNIEJĄCEGO LOKALU
// ==========================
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

watch(
    () => props.editingTenant,
    (tenant) => {
        if (!tenant) return;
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

        const features = [...(tenant.enabled_features || [])];
        if (!features.includes('pos')) features.push('pos');
        editTenantForm.enabled_features = features;
    },
    { immediate: true }
);

const submitEditTenant = () => {
    if (!editTenantForm.enabled_features.includes('pos')) {
        editTenantForm.enabled_features.push('pos');
    }
    editTenantForm.put(route('central.admin.tenants.subscription.update', editTenantForm.id), {
        onSuccess: () => emit('close-edit'),
    });
};
</script>

<template>
    <!-- MODAL: REJESTRACJA NOWEGO LOKALU -->
    <div v-if="isCreateOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white z-10 shrink-0">
                <h3 class="font-black text-lg text-slate-900 flex items-center space-x-2">
                    <Building2 class="w-5 h-5 text-amber-500" />
                    <span>Dodaj Nowy Lokal Gastronomiczny</span>
                </h3>
                <button @click="emit('close-create')"><XCircle class="w-5 h-5 text-slate-400 hover:text-slate-600 cursor-pointer" /></button>
            </div>
            
            <form @submit.prevent="submitCreateTenant" class="flex flex-col overflow-hidden">
                <div class="p-6 space-y-6 overflow-y-auto pr-2">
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

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end space-x-3 shrink-0">
                    <button type="button" @click="emit('close-create')" class="px-5 py-2 text-sm font-bold text-slate-600 hover:bg-slate-200 rounded-xl transition cursor-pointer">Anuluj</button>
                    <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl transition shadow-lg shadow-amber-500/20 cursor-pointer" :disabled="createTenantForm.processing">
                        Utwórz lokal i skonfiguruj
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: PEŁNA EDYCJA ISTNIEJĄCEGO LOKALU -->
    <div v-if="editingTenant" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white shrink-0">
                <h3 class="font-black text-lg text-slate-900 flex items-center space-x-2">
                    <Building2 class="w-5 h-5 text-amber-500" />
                    <span>Edycja Lokalu: <span class="font-mono text-amber-600">{{ editTenantForm.id }}</span></span>
                </h3>
                <button @click="emit('close-edit')"><XCircle class="w-5 h-5 text-slate-400 hover:text-slate-600 cursor-pointer" /></button>
            </div>

            <form @submit.prevent="submitEditTenant" class="flex flex-col overflow-hidden">
                <div class="p-6 space-y-6 overflow-y-auto pr-2">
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

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end space-x-3 shrink-0">
                    <button type="button" @click="emit('close-edit')" class="px-5 py-2 text-sm font-bold text-slate-600 hover:bg-slate-200 rounded-xl transition cursor-pointer">Anuluj</button>
                    <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl transition shadow-lg shadow-amber-500/20 cursor-pointer" :disabled="editTenantForm.processing">
                        Zapisz Zmiany Lokalu
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>