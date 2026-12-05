<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { X } from 'lucide-vue-next';
import CookieBanner from '@/Components/CookieBanner.vue';

const legalModalType = ref(null); // 'terms' | 'privacy' | null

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

    // Zgoda na Regulamin i Politykę Prywatności
    terms_accepted: false,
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
    if (!form.terms_accepted) return;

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

                <!-- SEKCJA 3: AKCEPTACJA REGULAMINU I POLITYKI PRYWATNOŚCI -->
                <div class="pt-2 border-t border-slate-100 space-y-1.5">
                    <label class="flex items-start gap-3 cursor-pointer select-none">
                        <input
                            v-model="form.terms_accepted"
                            type="checkbox"
                            required
                            class="mt-0.5 h-4 w-4 rounded border-slate-300 text-amber-500 focus:ring-amber-500 cursor-pointer shrink-0"
                        />
                        <span class="text-xs text-slate-600 leading-relaxed">
                            Oświadczam, że zapoznałem się i akceptuję
                            <button
                                type="button"
                                @click.prevent="legalModalType = 'terms'"
                                class="text-amber-600 hover:text-amber-500 font-bold underline cursor-pointer"
                            >
                                Regulamin świadczenia usług InGastro SaaS
                            </button>
                            oraz
                            <button
                                type="button"
                                @click.prevent="legalModalType = 'privacy'"
                                class="text-amber-600 hover:text-amber-500 font-bold underline cursor-pointer"
                            >
                                Politykę Prywatności i Plików Cookies (RODO)
                            </button>.
                            <span class="text-red-500 font-bold">*</span>
                        </span>
                    </label>

                    <div v-if="form.errors.terms_accepted" class="text-red-500 text-xs font-medium pl-7">
                        {{ form.errors.terms_accepted }}
                    </div>
                </div>

                <button 
                    type="submit" 
                    :disabled="form.processing || !form.terms_accepted" 
                    class="w-full py-4 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 disabled:cursor-not-allowed text-slate-950 font-black uppercase tracking-wider rounded-xl transition shadow-lg shadow-amber-500/20 text-sm mt-4 flex items-center justify-center gap-2 cursor-pointer"
                >
                    <span v-if="form.processing" class="inline-block animate-spin">⏳</span>
                    <span>{{ form.processing ? 'Tworzenie lokalu i bazy danych...' : 'Załóż Konto i Uruchom System' }}</span>
                </button>
            </form>
        </div>

        <!-- MODAL REGULAMINU / POLITYKI PRYWATNOŚCI -->
        <div v-if="legalModalType" class="fixed inset-0 bg-slate-950/75 flex items-center justify-center p-4 backdrop-blur-sm z-50">
            <div class="bg-white border border-slate-200 rounded-2xl p-6 w-full max-w-3xl shadow-2xl flex flex-col max-h-[85vh]">
                <div class="border-b border-slate-200 pb-3 mb-4 flex justify-between items-center">
                    <h3 class="text-sm font-black text-slate-900 uppercase tracking-wider">
                        {{ legalModalType === 'terms' ? 'Regulamin świadczenia usług InGastro SaaS' : 'Polityka Prywatności i Plików Cookies (RODO)' }}
                    </h3>
                    <button type="button" @click="legalModalType = null" class="text-slate-400 hover:text-slate-800 cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="overflow-y-auto pr-2 text-xs sm:text-sm text-slate-600 leading-relaxed space-y-4 flex-1">
                    <template v-if="legalModalType === 'terms'">
                        <p class="font-bold text-slate-900">§ 1. Postanowienia ogólne i definicje</p>
                        <p>1. Niniejszy Regulamin określa zasady korzystania z aplikacji internetowej InGastro dostępnej w modelu SaaS (Software as a Service) pod adresem <strong>https://ingastro.pl</strong>, świadczonej przez <strong>Mariusz Niewiński Existcode, Józefowo 40 16-420 Raczki, NIP:9661789012</strong> (dalej: „Usługodawca”).</p>
                        <p>2. Usługi świadczone są wyłącznie na rzecz przedsiębiorców w rozumieniu art. 43¹ Kodeksu cywilnego prowadzących działalność gospodarczą (dalej: „Usługobiorca” lub „Kontrahent”).</p>
                        <p>3. System obejmuje moduły chmurowe wspierające obsługę lokalu gastronomicznego, w tym w szczególności: POS, KDS, E-Commerce, QR Menu, dostawy, magazyn i receptury BOM, program lojalnościowy, RCP, integracje z portalami zamówień oraz obsługę wielu lokali.</p>

                        <p class="font-bold text-slate-900">§ 2. Wymagania techniczne</p>
                        <p>1. Do korzystania z Systemu niezbędne jest urządzenie z dostępem do Internetu, aktualna przeglądarka internetowa z obsługą JavaScript, plików cookies oraz mechanizmu localStorage, a także aktywny adres e-mail.</p>
                        <p>2. Współpraca z urządzeniami zewnętrznymi (np. drukarki fiskalne Posnet, Novitus, Elzab przez lokalny mostek LAN/USB, drukarki bonowe 80 mm) wymaga posiadania kompatybilnego sprzętu po stronie Usługobiorcy.</p>

                        <p class="font-bold text-slate-900">§ 3. Rejestracja Konta i okres próbny (Trial)</p>
                        <p>1. Zawarcie umowy następuje z chwilą utworzenia Konta w Systemie poprzez formularz rejestracyjny.</p>
                        <p>2. Nowy Usługobiorca otrzymuje 14-dniowy bezpłatny okres próbny bez konieczności podawania danych karty płatniczej. Po jego zakończeniu dalsze korzystanie z Systemu wymaga wyboru płatnego zestawu modułów i opłacenia abonamentu.</p>
                        <p>3. Usługobiorca odpowiada za poufność danych logowania oraz za działania pracowników i współpracowników, którym nadał dostęp do Konta.</p>

                        <p class="font-bold text-slate-900">§ 4. Opłaty modułowe i rozliczenia</p>
                        <p>1. Wysokość miesięcznej opłaty abonamentowej zależy wyłącznie od zestawu modułów wybranych przez Usługobiorcę zgodnie z aktualnym Cennikiem. Usługodawca nie pobiera prowizji od wartości sprzedaży realizowanej przez lokal Usługobiorcy.</p>
                        <p>2. Opłaty pobierane są z góry za miesięczny okres rozliczeniowy na podstawie faktury VAT wystawianej i przesyłanej drogą elektroniczną.</p>
                        <p>3. W przypadku braku płatności w terminie Usługodawca może zawiesić dostęp do płatnych modułów po uprzednim wezwaniu drogą e-mailową z wyznaczeniem dodatkowego 7-dniowego terminu.</p>

                        <p class="font-bold text-slate-900">§ 5. Licencja i obowiązki Usługobiorcy</p>
                        <p>1. Usługodawca udziela Usługobiorcy niewyłącznej, niezbywalnej licencji na korzystanie z Systemu na potrzeby własnej działalności gospodarczej na czas trwania umowy.</p>
                        <p>2. Usługobiorca ponosi wyłączną odpowiedzialność za treść publikowanej oferty gastronomicznej, ceny, wykaz alergenów (Rozporządzenie UE 1169/2011), własny regulamin sklepu dla klientów końcowych oraz prawidłowe stosowanie stawek VAT i obowiązków fiskalnych.</p>

                        <p class="font-bold text-slate-900">§ 6. Powierzenie przetwarzania danych (RODO)</p>
                        <p>1. W zakresie danych osobowych klientów lokalu (m.in. numery telefonów, adresy dostaw, historia zamówień) administratorem danych jest Usługobiorca, a Usługodawca działa jako podmiot przetwarzający w rozumieniu art. 28 RODO.</p>
                        <p>2. Dane każdego lokalu przechowywane są w odizolowanej bazie danych z wykorzystaniem szyfrowanej transmisji SSL oraz kopii zapasowych.</p>

                        <p class="font-bold text-slate-900">§ 7. Rozwiązanie umowy i reklamacje</p>
                        <p>1. Usługobiorca może zrezygnować z subskrypcji w dowolnym momencie ze skutkiem na koniec opłaconego okresu rozliczeniowego.</p>
                        <p>2. Reklamacje dotyczące działania Systemu można zgłaszać na adres <strong>kontakt@ingastro.pl</strong>. Usługodawca rozpatruje je w terminie do 14 dni roboczych.</p>
                    </template>

                    <template v-else>
                        <p class="font-bold text-slate-900">1. Administrator Danych Osobowych</p>
                        <p>Administratorem danych osobowych zbieranych za pośrednictwem serwisu i platformy InGastro SaaS jest <strong>Mariusz Niewiński Existcode, Józefowo 40 16-420 Raczki, NIP:9661789012</strong>, kontakt e-mail: <strong>kontakt@ingastro.pl</strong>.</p>

                        <p class="font-bold text-slate-900">2. Cele i podstawy przetwarzania danych</p>
                        <p>• <strong>Założenie i obsługa Konta SaaS oraz realizacja umowy</strong> (dane firmy, NIP, adres e-mail, numer telefonu, dane użytkowników panelu) – art. 6 ust. 1 lit. b RODO.</p>
                        <p>• <strong>Wystawianie faktur VAT i obowiązki księgowo-podatkowe</strong> – art. 6 ust. 1 lit. c RODO (przez okres 5 lat od końca roku podatkowego).</p>
                        <p>• <strong>Obsługa zapytań, wsparcie techniczne (Helpdesk) oraz bezpieczeństwo systemu i dochodzenie roszczeń</strong> (adres IP, logi zdarzeń) – art. 6 ust. 1 lit. f RODO (prawnie uzasadniony interes Administratora).</p>

                        <p class="font-bold text-slate-900">3. Dane klientów lokali gastronomicznych (rola Procesora)</p>
                        <p>W odniesieniu do danych klientów końcowych składających zamówienia w lokalach korzystających z systemu InGastro, administratorem danych jest właściwy lokal gastronomiczny (Kontrahent), natomiast operator platformy InGastro przetwarza te dane wyłącznie w jego imieniu jako podmiot przetwarzający (art. 28 RODO).</p>

                        <p class="font-bold text-slate-900">4. Odbiorcy danych i Twoje prawa</p>
                        <p>Dane mogą być powierzane wyłącznie zaufanym podmiotom technologicznym (hosting na terenie EOG, bramki SMS/e-mail, operatorzy płatności, biuro rachunkowe). Przysługuje Ci prawo dostępu do danych, ich sprostowania, usunięcia, ograniczenia przetwarzania, przenoszenia danych, wniesienia sprzeciwu oraz złożenia skargi do Prezesa Urzędu Ochrony Danych Osobowych (PUODO).</p>

                        <p class="font-bold text-slate-900">5. Pliki Cookies i pamięć lokalna (localStorage)</p>
                        <p>Serwis oraz aplikacja wykorzystują pliki cookies i pamięć lokalną przeglądarki w celu utrzymania sesji logowania, zabezpieczenia formularzy przed atakami CSRF oraz zapisania Twojej decyzji dotyczącej zgody na pliki cookies. Ustawieniami cookies możesz zarządzać z poziomu banera na stronie oraz w ustawieniach swojej przeglądarki internetowej.</p>
                    </template>
                </div>

                <div class="pt-4 border-t border-slate-200 mt-4 flex items-center justify-end gap-3">
                    <button
                        type="button"
                        @click="legalModalType = null"
                        class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        Zamknij
                    </button>
                    <button
                        type="button"
                        @click="form.terms_accepted = true; legalModalType = null"
                        class="px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        Akceptuję i zamykam
                    </button>
                </div>
            </div>
        </div>

        <!-- BANER INFORMACYJNY COOKIES -->
        <CookieBanner
            theme-mode="light"
            @open-privacy="legalModalType = 'privacy'"
        />
    </div>
</template>