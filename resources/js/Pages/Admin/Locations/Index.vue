<script setup>
import { ref } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { 
    Building2, Plus, MapPin, Phone, Share2, Lock, 
    CheckCircle2, AlertTriangle, Edit2, Loader2, Sparkles, X
} from 'lucide-vue-next';

const props = defineProps({
    locations: { type: Array, default: () => [] },
    hasMultiLocationModule: { type: Boolean, default: false },
    activeLocationId: { type: [Number, String], default: null },
});

const showModal = ref(false);
const editingLocation = ref(null);

const form = useForm({
    name: '',
    address: '',
    phone: '',
    pyszne_restaurant_id: '',
    is_active: true,
});

const openAddModal = () => {
    editingLocation.value = null;
    form.reset();
    form.is_active = true;
    showModal.value = true;
};

const openEditModal = (loc) => {
    editingLocation.value = loc;
    form.name = loc.name;
    form.address = loc.address || '';
    form.phone = loc.phone || '';
    form.pyszne_restaurant_id = loc.pyszne_restaurant_id || '';
    form.is_active = !!loc.is_active;
    showModal.value = true;
};

const submitForm = () => {
    if (editingLocation.value) {
        form.put(route('admin.locations.update', editingLocation.value.id), {
            onSuccess: () => { showModal.value = false; form.reset(); }
        });
    } else {
        form.post(route('admin.locations.store'), {
            onSuccess: () => { showModal.value = false; form.reset(); }
        });
    }
};

const switchLocation = (locationId) => {
    useForm({ location_id: locationId }).post(route('admin.locations.switch'), {
        preserveScroll: true
    });
};
</script>

<template>
    <Head title="Zarządzanie Lokalami - Savona Admin" />

    <AuthenticatedLayout>
        <div class="p-6 max-w-6xl mx-auto space-y-6 font-sans bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 min-h-screen transition-colors duration-200">
            
            <!-- NAGŁÓWEK -->
            <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
                <div>
                    <h1 class="text-xl font-black text-amber-600 dark:text-amber-500 uppercase tracking-wider flex items-center space-x-2">
                        <Building2 class="w-6 h-6 text-amber-500" />
                        <span>Zarządzanie Lokalami i Punktami</span>
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Konfiguruj adresy, telefony i indywidualne integracje Pyszne.pl dla każdego lokalu.</p>
                </div>

                <button 
                    @click="openAddModal"
                    :disabled="!hasMultiLocationModule && locations.length >= 1"
                    class="px-5 py-2.5 bg-amber-500 hover:bg-amber-400 disabled:opacity-40 disabled:hover:bg-amber-500 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-2 cursor-pointer"
                >
                    <Plus class="w-4 h-4 stroke-[3]" />
                    <span>Dodaj Nowy Lokal</span>
                </button>
            </header>

            <!-- BANER INFORMACYJNY GDY BRAK MODUŁU MULTI-LOCATION -->
            <div v-if="!hasMultiLocationModule" class="p-4 bg-amber-500/10 border border-amber-500/30 rounded-2xl flex items-center justify-between gap-4">
                <div class="flex items-center space-x-3">
                    <div class="p-2 bg-amber-500/20 rounded-xl text-amber-600 dark:text-amber-400">
                        <Lock class="w-5 h-5" />
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">Moduł Sieciowy Multi-Lokal jest Nieaktywny</h4>
                        <p class="text-[11px] text-slate-600 dark:text-slate-400">Twój obecny plan pozwala na obsługę 1 lokalu. Wykup moduł w Ustawieniach Globalnych, aby dodawać kolejne punkty.</p>
                    </div>
                </div>

                <Link 
                    :href="route('admin.settings')" 
                    class="px-4 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl text-xs uppercase tracking-wider whitespace-nowrap"
                >
                    Aktywuj Moduł
                </Link>
            </div>

            <!-- BŁĄD Z BACKENDU -->
            <div v-if="form.errors.module" class="p-4 bg-red-500/10 border border-red-500/30 rounded-2xl text-red-600 dark:text-red-400 text-xs font-bold">
                {{ form.errors.module }}
            </div>

            <!-- SIATKA LOKALI -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div 
                    v-for="loc in locations" 
                    :key="loc.id"
                    :class="[
                        'p-5 rounded-2xl border transition-all flex flex-col justify-between space-y-4 relative bg-white dark:bg-slate-900 shadow-md dark:shadow-xl',
                        loc.id === activeLocationId ? 'border-amber-500 ring-1 ring-amber-500/50' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                    ]"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between">
                            <div class="flex items-center space-x-2">
                                <div class="p-2 bg-slate-100 dark:bg-slate-950 rounded-xl border border-slate-200 dark:border-slate-800 text-amber-500">
                                    <Building2 class="w-5 h-5" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-black text-slate-900 dark:text-white">{{ loc.name }}</h3>
                                    <span :class="[
                                        'px-2 py-0.5 rounded text-[9px] font-bold uppercase border',
                                        loc.is_active ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' : 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20'
                                    ]">
                                        {{ loc.is_active ? 'Aktywny' : 'Nieaktywny' }}
                                    </span>
                                </div>
                            </div>

                            <button @click="openEditModal(loc)" class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-lg transition cursor-pointer">
                                <Edit2 class="w-3.5 h-3.5" />
                            </button>
                        </div>

                        <div class="space-y-1.5 text-xs text-slate-600 dark:text-slate-400 pt-2 border-t border-slate-100 dark:border-slate-800/80">
                            <div class="flex items-center space-x-2">
                                <MapPin class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                                <span class="truncate">{{ loc.address || 'Brak adresu' }}</span>
                            </div>
                            <div class="flex items-center space-x-2">
                                <Phone class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                                <span>{{ loc.phone || 'Brak telefonu' }}</span>
                            </div>
                            <div class="flex items-center space-x-2">
                                <Share2 class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                                <span>Pyszne ID: <strong class="text-slate-900 dark:text-white font-mono">{{ loc.pyszne_restaurant_id || 'Nieaktywne' }}</strong></span>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <span v-if="loc.id === activeLocationId" class="text-[10px] font-bold uppercase text-emerald-600 dark:text-emerald-400 flex items-center space-x-1">
                            <CheckCircle2 class="w-3.5 h-3.5" />
                            <span>Aktywny Kontekst</span>
                        </span>
                        <button 
                            v-else 
                            @click="switchLocation(loc.id)"
                            class="w-full text-center py-2 bg-slate-50 dark:bg-slate-950 hover:bg-amber-500 hover:text-slate-950 text-slate-700 dark:text-slate-300 font-bold rounded-xl text-xs uppercase tracking-wider transition border border-slate-200 dark:border-slate-800 cursor-pointer"
                        >
                            Przełącz na ten lokal
                        </button>
                    </div>
                </div>
            </div>

            <!-- MODAL EDYCYJNY / DODAWANIA -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-5 shadow-2xl transition-colors">
                    <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                            {{ editingLocation ? 'Edycja Lokalu' : 'Dodaj Nowy Lokal' }}
                        </h3>
                        <button @click="showModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <form @submit.prevent="submitForm" class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">Nazwa Lokalu *</label>
                            <input type="text" v-model="form.name" required placeholder="np. Savona Rynek" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-xl text-sm text-slate-900 dark:text-white p-2.5 focus:ring-2 focus:ring-amber-500 transition" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">Adres</label>
                            <input type="text" v-model="form.address" placeholder="np. ul. Główna 12, Warszawa" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-xl text-sm text-slate-900 dark:text-white p-2.5 focus:ring-2 focus:ring-amber-500 transition" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">Telefon do Lokalu</label>
                            <input type="text" v-model="form.phone" placeholder="+48 123 456 789" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-xl text-sm text-slate-900 dark:text-white p-2.5 focus:ring-2 focus:ring-amber-500 transition" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">ID Restauracji Pyszne.pl</label>
                            <input type="text" v-model="form.pyszne_restaurant_id" placeholder="REST-102938" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 rounded-xl text-sm text-slate-900 dark:text-white p-2.5 focus:ring-2 focus:ring-amber-500 transition" />
                        </div>

                        <label class="flex items-center space-x-3 cursor-pointer pt-2 select-none">
                            <input type="checkbox" v-model="form.is_active" class="w-4 h-4 text-amber-500 bg-slate-50 dark:bg-slate-950 border-slate-300 dark:border-slate-800 rounded focus:ring-amber-500" />
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Lokal Aktywny</span>
                        </label>

                        <div class="pt-4 flex justify-end space-x-2 border-t border-slate-200 dark:border-slate-800">
                            <button type="button" @click="showModal = false" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold rounded-xl text-xs uppercase cursor-pointer transition">Anuluj</button>
                            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl text-xs uppercase flex items-center space-x-2 cursor-pointer transition disabled:opacity-50">
                                <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                                <span>Zapisz</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </AuthenticatedLayout>
</template>