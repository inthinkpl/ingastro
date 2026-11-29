<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const form = useForm({
    restaurant_name: '',
    subdomain: '',
    admin_name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',

    // Dane do faktury VAT (NIP PL)
    company_name: '',
    nip: '',
    address: '',
    postal_code: '',
    city: '',
});

// Automatyczne formatowanie subdomeny na żywo
const handleSubdomainInput = (e) => {
    const raw = e.target.value;
    form.subdomain = raw
        .toLowerCase()
        .replace(/[^a-z0-9-]/g, '')
        .replace(/--+/g, '-');
};

// Generowanie podglądu docelowego adresu URL
const previewUrl = computed(() => {
    const sub = form.subdomain || 'twoja-pizzeria';
    return `https://${sub}.ingastro.pl`;
});

const submit = () => {
    form.post('/register-restaurant', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Uruchom własny lokal z ingastro" />

    <div class="min-h-screen bg-slate-50 text-slate-800 font-sans flex flex-col justify-center items-center p-4 sm:p-6 lg:p-10 relative">
        
        <!-- Powrót do strony głównej SaaS -->
        <div class="w-full max-w-2xl mb-6">
            <Link 
                href="/" 
                class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500 hover:text-amber-600 transition"
            >
                <span>← Powrót do strony głównej</span>
            </Link>
        </div>

        <!-- Główna karta formularza -->
        <div class="w-full max-w-2xl bg-white border border-slate-200/80 rounded-3xl p-6 sm:p-10 shadow-xl shadow-slate-200/50 relative z-10">
            
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center p-3 bg-amber-500 text-slate-950 rounded-2xl shadow-lg shadow-amber-500/20 mb-3 text-3xl">
                    🍕
                </div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight mb-2">
                    Uruchom swój system w <span class="text-amber-500">30 sekund</span>
                </h1>
                <p class="text-slate-600 text-sm max-w-md mx-auto">
                    Testuj bezpłatnie przez 14 dni. Twoja subdomena, dedykowana baza danych i panel zostaną skonfigurowane automatycznie.
                </p>
            </div>

            <form @submit.prevent="submit" class="space-y-6">
                
                <!-- SEKCJA 1: DANE LOKALU I LOGOWANIA -->
                <div class="space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                        1. Podstawowe Dane Lokalu & Dostęp Admina
                    </h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Nazwa Lokalu / Restauracji
                            </label>
                            <input 
                                v-model="form.restaurant_name" 
                                type="text" 
                                placeholder="np. Pizzeria Bella Roma" 
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.restaurant_name" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.restaurant_name }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Adres Subdomeny Lokalu
                            </label>
                            <div class="flex items-center">
                                <input 
                                    :value="form.subdomain"
                                    @input="handleSubdomainInput"
                                    type="text" 
                                    placeholder="bella-roma" 
                                    class="w-full bg-slate-50 border border-slate-200 rounded-l-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm font-mono"
                                    required 
                                />
                                <span class="bg-slate-100 px-3.5 py-3 border border-l-0 border-slate-200 rounded-r-xl text-slate-500 text-sm font-mono whitespace-nowrap shrink-0">
                                    .ingastro.pl
                                </span>
                            </div>
                            <div class="mt-1.5 text-xs text-slate-500 flex items-center gap-1 font-mono">
                                <span>Adres lokalu:</span>
                                <span class="text-amber-600 font-semibold underline">{{ previewUrl }}</span>
                            </div>
                            <div v-if="form.errors.subdomain" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.subdomain }}
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Imię i Nazwisko
                            </label>
                            <input 
                                v-model="form.admin_name" 
                                type="text" 
                                placeholder="Jan Kowalski"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.admin_name" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.admin_name }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                E-mail (Logowanie)
                            </label>
                            <input 
                                v-model="form.email" 
                                type="email" 
                                placeholder="admin@bellaroma.pl"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.email" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.email }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Telefon Kontaktowy
                            </label>
                            <input 
                                v-model="form.phone" 
                                type="text" 
                                placeholder="+48 600 000 000"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm font-mono"
                                required 
                            />
                            <div v-if="form.errors.phone" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.phone }}
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Hasło
                            </label>
                            <input 
                                v-model="form.password" 
                                type="password" 
                                placeholder="••••••••"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.password" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.password }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Potwierdź Hasło
                            </label>
                            <input 
                                v-model="form.password_confirmation" 
                                type="password" 
                                placeholder="••••••••"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                        </div>
                    </div>
                </div>

                <!-- SEKCJA 2: DANE FIRMOWE DO FAKTURY VAT (NIP PL) -->
                <div class="space-y-4 pt-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-amber-600 border-b border-slate-100 pb-2">
                        2. Dane Firmowe do Faktury VAT
                    </h3>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Pełna Nazwa Firmy / Podmiotu
                            </label>
                            <input 
                                v-model="form.company_name" 
                                type="text" 
                                placeholder="np. Bella Italia Sp. z o.o."
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.company_name" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.company_name }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                NIP (10 cyfr)
                            </label>
                            <input 
                                v-model="form.nip" 
                                type="text" 
                                maxlength="10"
                                placeholder="1234567890"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm font-mono"
                                required 
                            />
                            <div v-if="form.errors.nip" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.nip }}
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Ulica i numer lokalu
                            </label>
                            <input 
                                v-model="form.address" 
                                type="text" 
                                placeholder="ul. Długa 12/4"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.address" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.address }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Kod Pocztowy
                            </label>
                            <input 
                                v-model="form.postal_code" 
                                type="text" 
                                placeholder="00-001"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm font-mono"
                                required 
                            />
                            <div v-if="form.errors.postal_code" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.postal_code }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                Miejscowość
                            </label>
                            <input 
                                v-model="form.city" 
                                type="text" 
                                placeholder="Warszawa"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-900 placeholder-slate-400 focus:bg-white focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 outline-none transition text-sm"
                                required 
                            />
                            <div v-if="form.errors.city" class="text-red-500 text-xs mt-1 font-medium">
                                {{ form.errors.city }}
                            </div>
                        </div>
                    </div>
                </div>

                <button 
                    type="submit" 
                    :disabled="form.processing" 
                    class="w-full py-4 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black uppercase tracking-wider rounded-xl transition shadow-lg shadow-amber-500/20 text-sm mt-4 flex items-center justify-center gap-2"
                >
                    <span v-if="form.processing" class="inline-block animate-spin">⏳</span>
                    <span>{{ form.processing ? 'Tworzenie lokalu i bazy danych...' : 'Załóż Konto i Uruchom System' }}</span>
                </button>
            </form>
        </div>
    </div>
</template>